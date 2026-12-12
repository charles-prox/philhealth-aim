<?php

namespace App\Livewire\Procurement;

use App\Models\ProcurementAttachment;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Supplier;
use App\Services\TransmittalService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Spatie\LaravelPdf\Facades\Pdf;

#[Layout('layouts.app')]
class CanvassAndAocWorkspace extends Component
{
    use WithFileUploads;

    public ProcurementFolder $folder;

    #[Url(as: 'tab')]
    public string $activeTab = 'rfqs';

    // RFQ Quotation Entry Form
    public ?string $editingQuotationId = null;

    public string $selectedSupplierId = '';

    public string $deliveryPeriod = '';

    public string $warrantyTerms = '';

    public string $priceValidityText = '';

    public string $termsOfPayment = '';

    public string $bidRemarks = '';

    public array $bidUnitPrices = [];

    public $scannedRfqFile;

    // Interactive AOC Builder State
    public string $aocNumber = '';

    public string $aocCanvassDate = '';

    public string $aocDeliveryPeriod = '';

    public string $aocWarranty = '';

    public string $aocPriceValidity = '';

    public string $aocTermsOfPayment = '';

    public array $selectedWinners = [];

    public array $overrideReasons = [];

    public function mount(string $folderId): void
    {
        $this->folder = ProcurementFolder::with([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'quotations.scannedRfqAttachment',
            'quotations.recordedByEmployee',
            'requestedBy',
            'creator.employee',
            'aocSignedBy',
        ])->findOrFail($folderId);

        if (!$this->folder->canUserManageCanvass(auth()->user())) {
            abort(403, 'Access Denied: Only the PR Creator, designated Canvassers, or Procurement Officers may access Canvass & AOC for this request.');
        }

        if (in_array($this->folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'], true)) {
            abort(403, 'Purchase Request must be submitted before recording RFQs or building the Abstract of Canvass.');
        }

        $canBuildAoc = $this->folder->canUserFinalizeAoc(auth()->user());

        if (!in_array($this->activeTab, ['rfqs', 'aoc'], true)) {
            $this->activeTab = ($canBuildAoc && in_array($this->folder->status, ['FOR_AOC', 'AWARDED'], true)) ? 'aoc' : 'rfqs';
        }

        // AOC Builder is exclusive to the Regional Canvasser and System Admin
        if (!$canBuildAoc) {
            $this->activeTab = 'rfqs';
        }

        $this->initBidInputs();
        $this->syncAocStateFromFolder();
    }

    protected function initBidInputs(): void
    {
        $this->bidUnitPrices = [];
        foreach ($this->folder->prItems as $item) {
            $this->bidUnitPrices[(string) $item->id] = '';
        }
    }

    protected function syncAocStateFromFolder(): void
    {
        $this->folder->load([
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'quotations.scannedRfqAttachment',
            'aocSignedBy',
        ]);

        $this->aocNumber = (string) ($this->folder->aoc_number ?: ProcurementFolder::generateNextAocNumber());
        $this->aocCanvassDate = (string) ($this->folder->aoc_canvass_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
        $this->aocDeliveryPeriod = (string) ($this->folder->aoc_delivery_period ?? '');
        $this->aocWarranty = (string) ($this->folder->aoc_warranty ?? '');
        $this->aocPriceValidity = (string) ($this->folder->aoc_price_validity ?? '');
        $this->aocTermsOfPayment = (string) ($this->folder->aoc_terms_of_payment ?? '');

        $lowestMap = $this->computeLowestQuotationMap();
        $this->selectedWinners = [];
        $this->overrideReasons = [];

        foreach ($this->folder->prItems as $item) {
            $awardedQi = null;
            foreach ($this->folder->quotations as $quotation) {
                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                if ($qi && $qi->is_awarded) {
                    $awardedQi = $qi;
                    break;
                }
            }

            if ($awardedQi) {
                $this->selectedWinners[(string) $item->id] = (string) $awardedQi->quotation_id;
                $this->overrideReasons[(string) $item->id] = (string) ($awardedQi->override_reason ?? '');
            } else {
                $lowest = $lowestMap[(string) $item->id] ?? null;
                $this->selectedWinners[(string) $item->id] = $lowest ? (string) $lowest['quotation_id'] : '';
                $this->overrideReasons[(string) $item->id] = '';
            }
        }
    }

    /**
     * Compute the lowest positive bid quotation for each PR item.
     *
     * @return array<string, array{quotation_id: string, unit_price: float, total_price: float, supplier_name: string}|null>
     */
    public function computeLowestQuotationMap(): array
    {
        $map = [];
        foreach ($this->folder->prItems as $item) {
            $best = null;
            foreach ($this->folder->quotations as $quotation) {
                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                if (!$qi || (float) $qi->unit_price <= 0) {
                    continue;
                }
                if ($best === null || (float) $qi->total_price < $best['total_price']) {
                    $best = [
                        'quotation_id' => (string) $quotation->id,
                        'unit_price' => (float) $qi->unit_price,
                        'total_price' => (float) $qi->total_price,
                        'supplier_name' => (string) ($quotation->supplier?->name ?? 'Supplier'),
                    ];
                }
            }
            $map[(string) $item->id] = $best;
        }

        return $map;
    }

    public function startNewQuotation(): void
    {
        $this->resetErrorBag();
        $this->editingQuotationId = null;
        $this->selectedSupplierId = '';
        $this->deliveryPeriod = '';
        $this->warrantyTerms = '';
        $this->priceValidityText = '';
        $this->termsOfPayment = '';
        $this->bidRemarks = '';
        $this->scannedRfqFile = null;
        $this->initBidInputs();
    }

    public function editQuotation(string $quotationId): void
    {
        if ($this->folder->aoc_signed_at) {
            $this->dispatch('toast', type: 'error', message: 'Cannot modify RFQs once the Abstract of Canvass has been signed.');

            return;
        }

        $this->resetErrorBag();
        $quotation = Quotation::with('items')->where('folder_id', $this->folder->id)->findOrFail($quotationId);

        $this->editingQuotationId = $quotation->id;
        $this->selectedSupplierId = (string) $quotation->supplier_id;
        $this->deliveryPeriod = (string) ($quotation->delivery_period ?? '');
        $this->warrantyTerms = (string) ($quotation->warranty_terms ?? '');
        $this->priceValidityText = (string) ($quotation->price_validity_text ?? '');
        $this->termsOfPayment = (string) ($quotation->terms_of_payment ?? '');
        $this->bidRemarks = (string) ($quotation->remarks ?? '');
        $this->scannedRfqFile = null;

        $this->bidUnitPrices = [];
        foreach ($this->folder->prItems as $item) {
            $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
            $this->bidUnitPrices[(string) $item->id] = $qi ? (string) $qi->unit_price : '';
        }
    }

    public function saveQuotation(): void
    {
        if ($this->folder->aoc_signed_at) {
            $this->dispatch('toast', type: 'error', message: 'Abstract of Canvass is already signed and locked.');

            return;
        }

        $rules = [
            'selectedSupplierId' => 'required|exists:suppliers,id',
            'deliveryPeriod' => 'nullable|string|max:255',
            'warrantyTerms' => 'nullable|string|max:255',
            'priceValidityText' => 'nullable|string|max:255',
            'termsOfPayment' => 'nullable|string|max:255',
            'bidRemarks' => 'nullable|string|max:500',
            'scannedRfqFile' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];

        foreach ($this->folder->prItems as $item) {
            $rules["bidUnitPrices.{$item->id}"] = 'required|numeric|min:0.01';
        }

        $this->validate($rules, [
            'selectedSupplierId.required' => 'Please select an Active Supplier.',
            'bidUnitPrices.*.required' => 'Please enter a valid unit price for every PR item.',
            'bidUnitPrices.*.min' => 'Unit price must be greater than zero.',
        ]);

        // Prevent duplicate supplier bid on the same PR unless editing that quotation
        $duplicate = Quotation::where('folder_id', $this->folder->id)
            ->where('supplier_id', $this->selectedSupplierId)
            ->when($this->editingQuotationId, fn ($q) => $q->where('id', '!=', $this->editingQuotationId))
            ->exists();

        if ($duplicate) {
            $this->addError('selectedSupplierId', 'This supplier already has a recorded RFQ bid on this PR. Edit their existing bid instead.');

            return;
        }

        $user = auth()->user();
        $supplier = Supplier::findOrFail($this->selectedSupplierId);

        DB::transaction(function () use ($user, $supplier): void {
            $attachmentId = null;

            if ($this->editingQuotationId) {
                $existing = Quotation::where('folder_id', $this->folder->id)->findOrFail($this->editingQuotationId);
                $attachmentId = $existing->scanned_rfq_attachment_id;
            }

            if ($this->scannedRfqFile) {
                $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $this->folder->tracking_number);
                $safeSupplier = preg_replace('/[^A-Za-z0-9\-]/', '_', $supplier->name);
                $ext = strtolower($this->scannedRfqFile->getClientOriginalExtension() ?: 'pdf');
                $filename = "RFQ_{$safeSupplier}_" . time() . ".{$ext}";
                $storedPath = $this->scannedRfqFile->storeAs("{$folderDir}/rfqs", $filename, 'secure_procurement');

                $disk = Storage::disk('secure_procurement');
                $attachment = ProcurementAttachment::create([
                    'procurement_folder_id' => $this->folder->id,
                    'attachment_type' => 'RFQ_BID_SCAN',
                    'file_path' => $storedPath,
                    'original_name' => $this->scannedRfqFile->getClientOriginalName() ?: $filename,
                    'mime_type' => $this->scannedRfqFile->getMimeType() ?: 'application/pdf',
                    'file_size' => $disk->exists($storedPath) ? $disk->size($storedPath) : 0,
                    'uploaded_by_employee_id' => $user->employee_id ?: ($this->folder->requested_by_id ?: 1),
                ]);

                $attachmentId = $attachment->id;
            }

            $quotation = Quotation::updateOrCreate(
                ['id' => $this->editingQuotationId],
                [
                    'folder_id' => $this->folder->id,
                    'supplier_id' => $supplier->id,
                    'delivery_period' => trim($this->deliveryPeriod) !== '' ? trim($this->deliveryPeriod) : null,
                    'warranty_terms' => trim($this->warrantyTerms) !== '' ? trim($this->warrantyTerms) : null,
                    'price_validity_text' => trim($this->priceValidityText) !== '' ? trim($this->priceValidityText) : null,
                    'terms_of_payment' => trim($this->termsOfPayment) !== '' ? trim($this->termsOfPayment) : null,
                    'remarks' => trim($this->bidRemarks) !== '' ? trim($this->bidRemarks) : null,
                    'scanned_rfq_attachment_id' => $attachmentId,
                    'recorded_by_user_id' => $user->id,
                    'recorded_by_employee_id' => $user->employee_id,
                ]
            );

            foreach ($this->folder->prItems as $item) {
                $unitPrice = round((float) ($this->bidUnitPrices[(string) $item->id] ?? 0), 2);
                $qty = max(1, (int) $item->total_qty);

                QuotationItem::updateOrCreate(
                    [
                        'quotation_id' => $quotation->id,
                        'pr_item_id' => $item->id,
                    ],
                    [
                        'unit_price' => $unitPrice,
                        'total_price' => round($unitPrice * $qty, 2),
                    ]
                );
            }

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action' => 'RFQ_RECORDED',
                'actor_id' => $user->employee_id ?: ($this->folder->requested_by_id ?: 1),
                'remarks' => "Recorded supplier RFQ bid from {$supplier->name}" . ($this->scannedRfqFile ? ' (with scanned RFQ copy saved inside PR folder).' : '.'),
            ]);
        });

        $this->folder->refresh();
        $this->startNewQuotation();
        $this->syncAocStateFromFolder();
        $this->dispatch('toast', type: 'success', message: "Saved RFQ quotation from {$supplier->name}.");
    }

    public function deleteQuotation(string $quotationId): void
    {
        if ($this->folder->aoc_signed_at) {
            $this->dispatch('toast', type: 'error', message: 'Cannot remove RFQs after the AOC has been signed.');

            return;
        }

        $quotation = Quotation::where('folder_id', $this->folder->id)->findOrFail($quotationId);
        $quotation->delete();

        $this->folder->refresh();
        $this->syncAocStateFromFolder();
        $this->dispatch('toast', type: 'success', message: 'Removed supplier quotation.');
    }

    public function saveAocDraft(): void
    {
        if (!$this->folder->canUserFinalizeAoc(auth()->user())) {
            abort(403, 'Access Denied: Only the Regional Canvasser or System Admin may edit the Abstract of Canvass.');
        }

        if ($this->folder->aoc_signed_at) {
            $this->dispatch('toast', type: 'error', message: 'This Abstract of Canvass is already signed and finalized.');

            return;
        }

        $this->persistAocSelectionsAndMetadata();
        $this->syncAocStateFromFolder();
        $this->dispatch('toast', type: 'success', message: 'Saved Abstract of Canvass draft selections and terms.');
    }

    public function finalizeAndSignAoc(): void
    {
        $user = auth()->user();
        if (!$this->folder->canUserFinalizeAoc($user)) {
            abort(403, 'Access Denied: Only the Regional Office Canvasser may finalize and sign the Abstract of Canvass.');
        }

        if ($this->folder->aoc_signed_at) {
            $this->dispatch('toast', type: 'error', message: 'This Abstract of Canvass has already been signed.');

            return;
        }

        $this->folder->loadMissing(['office.parent', 'prItems', 'quotations.supplier', 'quotations.items']);
        $rfqCount = $this->folder->quotations->count();

        if ($rfqCount < 1) {
            $this->addError('aocNumber', 'At least one supplier RFQ bid must be recorded before creating an Abstract of Canvass.');

            return;
        }

        if ($this->folder->isFromLhio() && $rfqCount < 3) {
            $this->addError('aocNumber', "LHIO Purchase Requests require at least 3 recorded RFQs before finalizing the AOC (currently {$rfqCount}/3).");

            return;
        }

        $this->validate([
            'aocNumber' => 'required|string|max:100|unique:procurement_folders,aoc_number,' . $this->folder->id,
            'aocCanvassDate' => 'required|date',
        ], [
            'aocNumber.required' => 'AOC Number is required.',
            'aocNumber.unique' => 'This AOC Number is already used on another request.',
            'aocCanvassDate.required' => 'Canvass Date is required.',
        ]);

        // Validate every PR item has an awarded quotation AND any override of lowest bid has an explanation
        $lowestMap = $this->computeLowestQuotationMap();
        $overrideNotes = [];

        foreach ($this->folder->prItems as $item) {
            $chosenQuotationId = (string) ($this->selectedWinners[(string) $item->id] ?? '');
            if ($chosenQuotationId === '') {
                $this->addError("selectedWinners.{$item->id}", 'Please select an awarded supplier for this item.');

                return;
            }

            $lowest = $lowestMap[(string) $item->id] ?? null;
            if ($lowest && $chosenQuotationId !== $lowest['quotation_id']) {
                $reason = trim((string) ($this->overrideReasons[(string) $item->id] ?? ''));
                if ($reason === '') {
                    $this->addError("overrideReasons.{$item->id}", 'Explanation is required when awarding an item to a supplier other than the lowest bidder.');

                    return;
                }
                $chosenSupplier = $this->folder->quotations->firstWhere('id', $chosenQuotationId)?->supplier?->name ?? 'Selected Supplier';
                $overrideNotes[] = "{$item->item_desc}: Awarded to {$chosenSupplier} instead of lowest bidder ({$lowest['supplier_name']}) — {$reason}";
            }
        }

        $actorEmpId = $user->employee_id ?: ($this->folder->requested_by_id ?: 1);

        DB::transaction(function () use ($actorEmpId, $overrideNotes): void {
            $this->persistAocSelectionsAndMetadata($overrideNotes);

            $this->folder->update([
                'aoc_signed_at' => now(),
                'aoc_signed_by_id' => $actorEmpId,
                'status' => 'AOC_FOR_GSU_TRANSMITTAL',
                'rfq_status' => 'AOC_SIGNED_FOR_GSU',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action' => 'AOC_FINALIZED',
                'actor_id' => $actorEmpId,
                'remarks' => "Abstract of Canvass ({$this->aocNumber}) finalized and digitally signed by Regional Office Canvasser. Ready to forward with PR, RFQs, and attachments to GSU Head."
                    . (!empty($overrideNotes) ? ' With lowest-bid override explanation.' : ''),
            ]);
        });

        // Generate & store landscape AOC PDF
        $freshFolder = $this->folder->fresh([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'aocSignedBy',
            'aocGsuSignedBy',
            'aocAssSignedBy',
        ]);

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $freshFolder->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $aocPath = "{$folderDir}/generated/AOC_{$freshFolder->id}.pdf";
        Pdf::view('pdf.templates.abstract-of-canvass', ['folder' => $freshFolder])
            ->landscape()
            ->save($disk->path($aocPath));

        $freshFolder->attachments()->updateOrCreate(
            ['attachment_type' => 'SYSTEM_AOC'],
            [
                'file_path' => $aocPath,
                'original_name' => "AOC_{$freshFolder->aoc_number}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($aocPath) ? $disk->size($aocPath) : 0,
                'uploaded_by_employee_id' => $actorEmpId,
            ]
        );

        app(TransmittalService::class)->notifyReadyToForward($freshFolder);

        $this->folder = $freshFolder;
        $this->syncAocStateFromFolder();
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('open-pdf', url: route('procurement.aoc.pdf', $freshFolder->id));
        $this->dispatch('toast', type: 'success', message: "Abstract of Canvass {$freshFolder->aoc_number} signed! Forward AOC, PR, RFQs, and attachments to GSU Head via Transmittals.");
    }

    protected function persistAocSelectionsAndMetadata(array $overrideNotes = []): void
    {
        $lowestMap = $this->computeLowestQuotationMap();
        $winningQuotationIds = [];

        foreach ($this->folder->prItems as $item) {
            $chosenQuotationId = (string) ($this->selectedWinners[(string) $item->id] ?? '');
            $lowest = $lowestMap[(string) $item->id] ?? null;
            $isOverridden = $lowest && $chosenQuotationId !== '' && $chosenQuotationId !== $lowest['quotation_id'];
            $reason = $isOverridden ? trim((string) ($this->overrideReasons[(string) $item->id] ?? '')) : null;

            foreach ($this->folder->quotations as $quotation) {
                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                if (!$qi) {
                    continue;
                }

                $awarded = ((string) $quotation->id === $chosenQuotationId) && $chosenQuotationId !== '';
                if ($awarded) {
                    $winningQuotationIds[$quotation->id] = true;
                }

                $qi->update([
                    'is_awarded' => $awarded,
                    'override_reason' => $awarded ? $reason : null,
                ]);
            }
        }

        foreach ($this->folder->quotations as $quotation) {
            $quotation->update([
                'is_winning_bid' => isset($winningQuotationIds[$quotation->id]),
            ]);
        }

        $this->folder->update([
            'aoc_number' => trim($this->aocNumber) !== '' ? trim($this->aocNumber) : null,
            'aoc_canvass_date' => trim($this->aocCanvassDate) !== '' ? $this->aocCanvassDate : null,
            'aoc_delivery_period' => trim($this->aocDeliveryPeriod) !== '' ? trim($this->aocDeliveryPeriod) : null,
            'aoc_warranty' => trim($this->aocWarranty) !== '' ? trim($this->aocWarranty) : null,
            'aoc_price_validity' => trim($this->aocPriceValidity) !== '' ? trim($this->aocPriceValidity) : null,
            'aoc_terms_of_payment' => trim($this->aocTermsOfPayment) !== '' ? trim($this->aocTermsOfPayment) : null,
            'aoc_override_justification' => !empty($overrideNotes) ? implode("\n", $overrideNotes) : null,
        ]);
    }

    public function render()
    {
        $this->folder->loadMissing([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'quotations.scannedRfqAttachment',
            'quotations.recordedByEmployee',
            'aocSignedBy',
        ]);

        $supplierOptions = Supplier::active()
            ->orderBy('name')
            ->get(['id', 'name', 'address'])
            ->mapWithKeys(fn (Supplier $s) => [
                (string) $s->id => $s->address ? "{$s->name} — {$s->address}" : $s->name,
            ])
            ->all();

        return view('livewire.procurement.canvass-and-aoc-workspace', [
            'supplierOptions' => $supplierOptions,
            'lowestMap' => $this->computeLowestQuotationMap(),
            'canFinalizeAoc' => $this->folder->canUserFinalizeAoc(auth()->user()),
        ]);
    }
}
