<?php

namespace App\Livewire\Procurement;

use App\Models\ApprovalTask;
use App\Models\ProcurementAttachment;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SignatoryRegistry;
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

    public string $deliveryPeriod = '15 days';

    public string $warrantyTerms = '';

    public string $priceValidityText = '';

    public string $termsOfPayment = '30 days';

    public string $bidRemarks = '';

    public array $bidUnitPrices = [];

    public array $bidNotAvailable = [];

    public $scannedRfqFile;

    // Interactive AOC Builder State
    public string $aocNumber = '';

    public string $aocCanvassDate = '';

    public string $aocDeliveryPeriod = '15 days';

    public string $aocWarranty = '';

    public string $aocPriceValidity = '';

    public string $aocTermsOfPayment = '30 days';

    public array $selectedWinners = [];

    public array $overrideReasons = [];

    // Amend AOC Modal state (Major Revision) & Clerical Edit Mode + Show All RFQ Modal state
    public bool $showAmendAocModal = false;

    public string $amendAocReason = '';

    #[Url(as: 'clerical_edit')]
    public bool $clericalEditMode = false;

    public ?string $viewingQuotationId = null;

    // PS-DBM Agency Procurement Request (APR) State (Common-Use Supplies & Equipment)
    public string $aprControlNo = '';

    public string $aprPsNo = '';

    public string $aprAgencyAcctCode = '';

    public string $aprDate = '';

    public array $aprActions = ['issue_common_use'];

    public string $aprOtherAction = '';

    public array $aprUnitPrices = [];

    public function mount(string $folderId): void
    {
        $this->folder = ProcurementFolder::with([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'quotations.scannedRfqAttachment',
            'quotations.recordedByEmployee',
            'purchaseOrders',
            'requestedBy',
            'creator.employee',
            'aocSignedBy',
            'transmittals',
        ])->findOrFail($folderId);

        if (!$this->folder->canUserManageCanvass(auth()->user())) {
            abort(403, 'Access Denied: Only the PR Creator, designated Canvassers, or Procurement Officers may access Canvass & AOC for this request.');
        }

        if (in_array($this->folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'], true)) {
            abort(403, 'Purchase Request must be submitted before recording RFQs or building the Abstract of Canvass.');
        }

        $canBuildAoc = $this->folder->canUserFinalizeAoc(auth()->user());
        $isSignedAoc = !is_null($this->folder->aoc_signed_at);
        $canAccessAoc = $isSignedAoc || ($canBuildAoc && $this->folder->isPrApprovedForAoc() && $this->folder->isReceivedByRegionalCanvasser());
        $canManageApr = $this->folder->canUserManageApr(auth()->user());

        if ($this->clericalEditMode && !$this->canEnterClericalEditMode()) {
            $this->clericalEditMode = false;
        }

        if (!in_array($this->activeTab, ['rfqs', 'aoc', 'apr'], true)) {
            $this->activeTab = ($canAccessAoc && in_array($this->folder->status, ['FOR_AOC', 'AWARDED'], true))
                ? 'aoc'
                : ($canManageApr && !$this->folder->apr_created_at ? 'apr' : 'rfqs');
        }

        // AOC Creation is completely inaccessible until PR is approved and received by Regional Canvasser
        if ($this->activeTab === 'aoc' && !$canAccessAoc) {
            $this->activeTab = $canManageApr ? 'apr' : 'rfqs';
        }

        if ($this->activeTab === 'apr' && !$canManageApr) {
            $this->activeTab = 'rfqs';
        }

        $this->initBidInputs();
        $this->initAprInputs();
        $this->syncAocStateFromFolder();
    }

    protected function initAprInputs(): void
    {
        $this->aprControlNo = $this->folder->apr_number ?: ProcurementFolder::generateNextAprNumber();
        $this->aprPsNo = (string) ($this->folder->apr_ps_no ?? '');
        $this->aprAgencyAcctCode = (string) ($this->folder->apr_agency_acct_code ?? '');
        $this->aprDate = $this->folder->apr_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->aprActions = !empty($this->folder->apr_actions) ? $this->folder->apr_actions : ['issue_common_use'];
        $this->aprOtherAction = (string) ($this->folder->apr_other_action ?? '');

        $this->aprUnitPrices = [];
        foreach ($this->folder->prItems as $item) {
            $this->aprUnitPrices[(string) $item->id] = $item->apr_unit_price !== null
                ? number_format((float) $item->apr_unit_price, 2, '.', '')
                : '';
        }
    }

    public function createFinalApr(): void
    {
        $user = auth()->user();
        if (!$this->folder->canUserManageApr($user)) {
            abort(403, 'Access Denied: Only the Regional Canvasser, Procurement Officer, or System Admin may create an APR.');
        }

        if ($this->folder->apr_created_at) {
            $this->dispatch('toast', type: 'error', message: 'Final APR has already been created for this Purchase Request.');

            return;
        }

        if (!$this->folder->isPhilgepsAwardReadyForOrder()) {
            $this->addError('aprControlNo', 'MPhilGEPS Award Notice Required: This PR is ₱50,000.00 or above. Please record the MPhilGEPS Award Reference Number on the MPhilGEPS Monitor page before creating the Final APR.');

            return;
        }

        $this->validate([
            'aprControlNo' => 'required|string|max:100|unique:procurement_folders,apr_number,' . $this->folder->id,
            'aprDate' => 'required|date',
        ], [
            'aprControlNo.required' => 'Agency Control No. is required.',
            'aprControlNo.unique' => 'This APR Control No. already exists.',
            'aprDate.required' => 'Date Prepared is required.',
        ]);

        $quotedEntries = [];
        $aprTotal = 0.0;

        foreach ($this->folder->prItems as $item) {
            $raw = trim((string) ($this->aprUnitPrices[(string) $item->id] ?? ''));
            $price = is_numeric($raw) ? (float) $raw : 0.0;
            if ($price > 0) {
                $qty = (float) ($item->quantity ?: $item->total_qty ?: 1);
                $lineTotal = round($qty * $price, 2);
                $quotedEntries[] = [
                    'item' => $item,
                    'unit_price' => round($price, 2),
                    'total_price' => $lineTotal,
                ];
                $aprTotal += $lineTotal;
            }
        }

        if (empty($quotedEntries)) {
            $this->addError('aprControlNo', 'Enter at least one PS-DBM quoted unit price (> 0). Items left blank remain for regular RFQ/AOC.');

            return;
        }

        $actorEmpId = $user->employee_id ?: ($this->folder->requested_by_id ?: 1);
        $msdHeadId = SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
        $now = now();

        DB::transaction(function () use ($quotedEntries, $aprTotal, $actorEmpId, $msdHeadId, $now): void {
            foreach ($this->folder->prItems as $item) {
                $item->update([
                    'is_apr_quoted' => false,
                    'apr_unit_price' => null,
                    'apr_total_price' => null,
                ]);
            }

            foreach ($quotedEntries as $entry) {
                $entry['item']->update([
                    'is_apr_quoted' => true,
                    'apr_unit_price' => $entry['unit_price'],
                    'apr_total_price' => $entry['total_price'],
                ]);
            }

            $this->folder->update([
                'apr_number' => trim($this->aprControlNo),
                'apr_ps_no' => trim($this->aprPsNo) !== '' ? trim($this->aprPsNo) : null,
                'apr_agency_acct_code' => trim($this->aprAgencyAcctCode) !== '' ? trim($this->aprAgencyAcctCode) : null,
                'apr_date' => $this->aprDate,
                'apr_total_amount' => round($aprTotal, 2),
                'apr_is_urgent' => true,
                'request_type' => 'KALIWAAN',
                'apr_actions' => array_values($this->aprActions),
                'apr_other_action' => trim($this->aprOtherAction) !== '' ? trim($this->aprOtherAction) : null,
                'apr_created_at' => $now,
                'apr_created_by_id' => $actorEmpId,
                'apr_status' => $msdHeadId ? 'FOR_MSD_REVIEW' : 'APPROVED',
                'apr_current_signatory_id' => $msdHeadId,
            ]);

            if ($msdHeadId) {
                ApprovalTask::create([
                    'target_employee_id' => $msdHeadId,
                    'document_type' => ProcurementFolder::class,
                    'document_id' => $this->folder->id,
                    'tracking_number' => trim($this->aprControlNo),
                    'document_label' => 'Agency Procurement Request (APR)',
                    'originating_office' => $this->folder->requesting_unit ?? 'PRO X',
                    'received_at' => $now,
                    'received_by_employee_id' => $msdHeadId,
                    'status' => 'PENDING',
                ]);
            }

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action' => 'APR_CREATED',
                'actor_id' => $actorEmpId,
                'remarks' => "Final APR ({$this->aprControlNo}) created for " . count($quotedEntries) . ' PS-DBM quoted item(s) — marked KALIWAAN (Urgent) and routed to MSD Head → Budget Officer → RVP.',
            ]);
        });

        $freshFolder = $this->folder->fresh([
            'office.parent',
            'prItems',
            'aprCreatedBy',
            'aprMsdSignedBy',
            'aprBudgetSignedBy',
            'aprRvpSignedBy',
        ]);

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $freshFolder->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $aprPath = "{$folderDir}/generated/APR_{$freshFolder->id}.pdf";
        Pdf::view('pdf.templates.agency-procurement-request', [
            'folder' => $freshFolder,
            'isBlank' => false,
        ])->format('a4')->save($disk->path($aprPath));

        $freshFolder->attachments()->updateOrCreate(
            ['attachment_type' => 'SYSTEM_APR'],
            [
                'file_path' => $aprPath,
                'original_name' => "APR_{$freshFolder->apr_number}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($aprPath) ? $disk->size($aprPath) : 0,
                'uploaded_by_employee_id' => $actorEmpId,
            ]
        );

        $this->folder = $freshFolder;
        $this->initAprInputs();
        $this->initBidInputs();
        $this->syncAocStateFromFolder();
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('open-pdf', url: route('procurement.apr.pdf', $freshFolder->id));
        $this->dispatch('toast', type: 'success', message: "Final APR {$freshFolder->apr_number} created (Kaliwaan / Urgent) and routed to MSD Head → Budget Officer → RVP.");
    }

    protected function initBidInputs(): void
    {
        $this->bidUnitPrices = [];
        $this->bidNotAvailable = [];
        foreach ($this->folder->nonAprPrItems() as $item) {
            $this->bidUnitPrices[(string) $item->id] = '';
            $this->bidNotAvailable[(string) $item->id] = false;
        }
    }

    public function updatedBidNotAvailable($value, string $key): void
    {
        if ($value) {
            $this->bidUnitPrices[$key] = '';
            $this->resetErrorBag("bidUnitPrices.{$key}");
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
            'transmittals',
        ]);

        $this->aocNumber = (string) ($this->folder->aoc_number ?: ProcurementFolder::generateNextAocNumber());
        $this->aocCanvassDate = (string) ($this->folder->aoc_canvass_date?->format('Y-m-d') ?? now()->format('Y-m-d'));
        $this->aocDeliveryPeriod = (string) ($this->folder->aoc_delivery_period ?: '15 days');
        $this->aocWarranty = (string) ($this->folder->aoc_warranty ?? '');
        $this->aocPriceValidity = (string) ($this->folder->aoc_price_validity ?? '');
        $this->aocTermsOfPayment = (string) ($this->folder->aoc_terms_of_payment ?: '30 days');

        $lowestMap = $this->computeLowestQuotationMap();
        $this->selectedWinners = [];
        $this->overrideReasons = [];

        foreach ($this->folder->nonAprPrItems() as $item) {
            $awardedQi = null;
            foreach ($this->folder->quotations as $quotation) {
                if (!$quotation->isActive()) {
                    continue;
                }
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
        foreach ($this->folder->nonAprPrItems() as $item) {
            $best = null;
            foreach ($this->folder->quotations as $quotation) {
                if (!$quotation->isActive()) {
                    continue;
                }
                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                if (!$qi || !$qi->isQuoted()) {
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
        $this->deliveryPeriod = '15 days';
        $this->warrantyTerms = '';
        $this->priceValidityText = '';
        $this->termsOfPayment = '30 days';
        $this->bidRemarks = '';
        $this->scannedRfqFile = null;
        $this->initBidInputs();
    }

    public function canEnterClericalEditMode(): bool
    {
        if (is_null($this->folder->aoc_signed_at)) {
            return false;
        }

        if (!$this->folder->canUserManageCanvass(auth()->user())) {
            return false;
        }

        $this->folder->loadMissing('purchaseOrders');

        return !$this->folder->purchaseOrders->contains(function (\App\Models\PurchaseOrder $po) {
            if ($po->isCancelled()) {
                return false;
            }

            return $po->isPoApprovedForDelivery()
                || in_array($po->delivery_status, ['SERVED_TO_SUPPLIER', 'PARTIALLY_DELIVERED', 'DELIVERED'], true);
        });
    }

    public function enableClericalEditMode(): void
    {
        if (!$this->canEnterClericalEditMode()) {
            abort(403, 'Clerical Edit Mode is only permitted for authorized canvass/procurement/end-user roles before PO/JO RVP approval.');
        }

        $this->clericalEditMode = true;
        $this->dispatch('toast', type: 'info', message: 'Clerical Edit Mode enabled — edits to existing RFQs automatically sync to the AOC and connected PO/JO.');
    }

    public function disableClericalEditMode(): void
    {
        $this->clericalEditMode = false;
        $this->startNewQuotation();
    }

    public function openRfqDetailsModal(string $quotationId): void
    {
        $this->viewingQuotationId = $quotationId;
    }

    public function closeRfqDetailsModal(): void
    {
        $this->viewingQuotationId = null;
    }

    public function editQuotation(string $quotationId): void
    {
        if ($this->folder->aoc_signed_at && !($this->clericalEditMode && $this->canEnterClericalEditMode())) {
            $this->dispatch('toast', type: 'error', message: 'RFQs are locked after AOC signing. Enable Clerical Edit Mode for minor clerical syncs or use Amend AOC for major revisions.');

            return;
        }

        $this->resetErrorBag();
        $quotation = Quotation::with('items')->where('folder_id', $this->folder->id)->findOrFail($quotationId);

        $this->editingQuotationId = $quotation->id;
        $this->selectedSupplierId = (string) $quotation->supplier_id;
        $this->deliveryPeriod = (string) ($quotation->delivery_period ?: '15 days');
        $this->warrantyTerms = (string) ($quotation->warranty_terms ?? '');
        $this->priceValidityText = (string) ($quotation->price_validity_text ?? '');
        $this->termsOfPayment = (string) ($quotation->terms_of_payment ?: '30 days');
        $this->bidRemarks = (string) ($quotation->remarks ?? '');
        $this->scannedRfqFile = null;

        $this->bidUnitPrices = [];
        $this->bidNotAvailable = [];
        foreach ($this->folder->nonAprPrItems() as $item) {
            $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
            $isNa = (bool) ($qi?->is_not_available ?? false);
            $this->bidNotAvailable[(string) $item->id] = $isNa;
            $this->bidUnitPrices[(string) $item->id] = ($qi && !$isNa && $qi->unit_price !== null) ? (string) $qi->unit_price : '';
        }
    }

    public function saveQuotation(): void
    {
        $isSignedAoc = !is_null($this->folder->aoc_signed_at);
        if ($isSignedAoc && !($this->clericalEditMode && $this->canEnterClericalEditMode())) {
            $this->dispatch('toast', type: 'error', message: 'Abstract of Canvass is already signed and RFQs are locked. Enable Clerical Edit Mode or Amend AOC.');

            return;
        }

        if ($isSignedAoc) {
            if (!$this->editingQuotationId) {
                $this->addError('selectedSupplierId', 'Adding a new supplier is a Major Revision and is blocked in Clerical Edit Mode. Use Amend AOC instead.');

                return;
            }

            $existingQuotation = Quotation::where('folder_id', $this->folder->id)->findOrFail($this->editingQuotationId);
            if ((string) $existingQuotation->supplier_id !== (string) $this->selectedSupplierId) {
                $this->addError('selectedSupplierId', 'Changing the supplier on an awarded RFQ is a Major Revision. Use Amend AOC instead.');

                return;
            }
        }

        $existingHasScan = $this->editingQuotationId
            ? Quotation::where('folder_id', $this->folder->id)
                ->where('id', $this->editingQuotationId)
                ->whereNotNull('scanned_rfq_attachment_id')
                ->exists()
            : false;

        $rules = [
            'selectedSupplierId' => 'required|exists:suppliers,id',
            'deliveryPeriod' => 'nullable|string|max:255',
            'warrantyTerms' => 'nullable|string|max:255',
            'priceValidityText' => 'nullable|string|max:255',
            'termsOfPayment' => 'nullable|string|max:255',
            'bidRemarks' => 'nullable|string|max:500',
            'scannedRfqFile' => ($existingHasScan ? 'nullable' : 'required') . '|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];

        $canvassItems = $this->folder->nonAprPrItems();
        $quotedItemCount = 0;

        foreach ($canvassItems as $item) {
            $itemId = (string) $item->id;
            $isNa = !empty($this->bidNotAvailable[$itemId]);
            if (!$isNa) {
                $quotedItemCount++;
                $rules["bidUnitPrices.{$item->id}"] = 'required|numeric|min:0.01';
            }
        }

        $this->validate($rules, [
            'selectedSupplierId.required' => 'Please select an Active Supplier.',
            'bidUnitPrices.*.required' => 'Enter a unit price or mark this item as N/A (Cannot Quote).',
            'bidUnitPrices.*.min' => 'Unit price must be greater than zero.',
            'scannedRfqFile.required' => 'Please upload the scanned signed RFQ (PDF or image) before saving this bid.',
            'scannedRfqFile.mimes' => 'The scanned RFQ must be a PDF, JPG, or PNG file.',
        ]);

        if ($canvassItems->isNotEmpty() && $quotedItemCount === 0) {
            $this->addError('selectedSupplierId', 'At least one item must have a quoted unit price (cannot mark all items as Not Available / Cannot Quote).');

            return;
        }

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
        $savedQuotation = null;

        DB::transaction(function () use ($user, $supplier, &$savedQuotation): void {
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
                $stored = app(\App\Services\FileCompressionService::class)->storeCompressed(
                    $this->scannedRfqFile,
                    "{$folderDir}/rfqs",
                    $filename,
                    'secure_procurement'
                );
                $storedPath = $stored['path'];

                $attachment = ProcurementAttachment::create([
                    'procurement_folder_id' => $this->folder->id,
                    'attachment_type' => 'RFQ_BID_SCAN',
                    'file_path' => $storedPath,
                    'original_name' => $this->scannedRfqFile->getClientOriginalName() ?: $filename,
                    'mime_type' => $this->scannedRfqFile->getMimeType() ?: 'application/pdf',
                    'file_size' => $stored['size'],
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

            foreach ($this->folder->nonAprPrItems() as $item) {
                $itemId = (string) $item->id;
                $isNa = !empty($this->bidNotAvailable[$itemId]);

                if ($isNa) {
                    QuotationItem::updateOrCreate(
                        [
                            'quotation_id' => $quotation->id,
                            'pr_item_id' => $item->id,
                        ],
                        [
                            'is_not_available' => true,
                            'unit_price' => null,
                            'total_price' => null,
                            'is_awarded' => false,
                            'override_reason' => null,
                        ]
                    );
                } else {
                    $unitPrice = round((float) ($this->bidUnitPrices[$itemId] ?? 0), 2);
                    $qty = max(1, (int) $item->total_qty);

                    QuotationItem::updateOrCreate(
                        [
                            'quotation_id' => $quotation->id,
                            'pr_item_id' => $item->id,
                        ],
                        [
                            'is_not_available' => false,
                            'unit_price' => $unitPrice,
                            'total_price' => round($unitPrice * $qty, 2),
                        ]
                    );
                }
            }

            $savedQuotation = $quotation->fresh(['supplier', 'items']);
        });

        $this->folder->refresh();
        if ($isSignedAoc && $savedQuotation) {
            $syncedOrders = $this->syncClericalRfqChangesToAocAndOrders($savedQuotation, $user->employee_id ?: ($this->folder->requested_by_id ?: 1));
            $this->folder->refresh();
            $this->startNewQuotation();
            $this->syncAocStateFromFolder();
            $syncMsg = $syncedOrders > 0
                ? "Clerical RFQ update for {$supplier->name} synced to AOC and {$syncedOrders} active PO/JO(s)."
                : "Clerical RFQ update for {$supplier->name} synced to AOC.";
            $this->dispatch('toast', type: 'success', message: $syncMsg);

            return;
        }

        $this->startNewQuotation();
        $this->syncAocStateFromFolder();
        $this->dispatch('toast', type: 'success', message: "Saved RFQ quotation from {$supplier->name}.");
    }

    protected function syncClericalRfqChangesToAocAndOrders(Quotation $quotation, int $actorEmpId): int
    {
        $freshFolder = $this->folder->fresh([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders.supplier',
            'aocSignedBy',
            'aocGsuSignedBy',
            'aocAssSignedBy',
        ]);

        if ($quotation->is_winning_bid) {
            $folderUpdates = array_filter([
                'aoc_delivery_period' => $quotation->delivery_period ?: $freshFolder->aoc_delivery_period,
                'aoc_warranty' => $quotation->warranty_terms ?? $freshFolder->aoc_warranty,
                'aoc_price_validity' => $quotation->price_validity_text ?? $freshFolder->aoc_price_validity,
                'aoc_terms_of_payment' => $quotation->terms_of_payment ?: $freshFolder->aoc_terms_of_payment,
            ], fn ($v) => $v !== null);

            if (!empty($folderUpdates)) {
                $freshFolder->update($folderUpdates);
                $freshFolder->refresh();
            }
        }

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
                'original_name' => 'AOC_' . ($freshFolder->aoc_number ?: $freshFolder->tracking_number) . '.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($aocPath) ? $disk->size($aocPath) : 0,
                'uploaded_by_employee_id' => $actorEmpId,
            ]
        );

        $syncedCount = 0;
        $awards = $freshFolder->winningSupplierAwards();
        $poRouting = app(\App\Services\PoRoutingService::class);
        $award = $awards->get((string) $quotation->supplier_id);

        foreach ($freshFolder->purchaseOrders as $po) {
            if ($po->isCancelled() || $po->isPoApprovedForDelivery()) {
                continue;
            }
            if ((string) $po->supplier_id !== (string) $quotation->supplier_id) {
                continue;
            }

            if ($award && $award['items']->isNotEmpty()) {
                $finalItems = $award['items']->map(function ($entry) {
                    $prItem = $entry['pr_item'];
                    $qi = $entry['quotation_item'];
                    $qty = (float) ($prItem->total_qty ?: $prItem->quantity ?: 1);
                    $price = round((float) $qi->unit_price, 2);

                    return [
                        'pr_item_id' => (string) $prItem->id,
                        'description' => trim((string) $prItem->item_desc),
                        'unit' => trim((string) ($prItem->unit ?: 'pc')),
                        'qty' => $qty,
                        'unit_price' => $price,
                        'total_price' => round((float) $qi->total_price ?: ($qty * $price), 2),
                    ];
                })->values()->all();

                $totalAmount = round((float) collect($finalItems)->sum('total_price'), 2);
                $po->update([
                    'items_json' => $finalItems,
                    'total_amount' => $totalAmount,
                    'delivery_period' => $quotation->delivery_period ?: $po->delivery_period,
                    'term_of_payment' => $quotation->terms_of_payment ?: $po->term_of_payment,
                ]);

                $poRouting->regeneratePoPdf($po->fresh());
                $syncedCount++;
            }
        }

        ProcurementLog::create([
            'procurement_folder_id' => $freshFolder->id,
            'action' => 'CLERICAL_SYNC_RFQ_AOC_PO',
            'actor_id' => $actorEmpId,
            'remarks' => "Clerical RFQ update for {$quotation->supplier?->name} synced to signed AOC" . ($syncedCount > 0 ? " and {$syncedCount} connected PO/JO document(s)." : '.'),
        ]);

        return $syncedCount;
    }

    public function saveAocClericalEdits(): void
    {
        if (is_null($this->folder->aoc_signed_at) || !$this->clericalEditMode || !$this->canEnterClericalEditMode()) {
            abort(403, 'Clerical AOC edits require active Clerical Edit Mode prior to PO/JO RVP approval.');
        }

        $actorEmpId = auth()->user()->employee_id ?: ($this->folder->requested_by_id ?: 1);

        $this->folder->update([
            'aoc_delivery_period' => trim($this->aocDeliveryPeriod) !== '' ? trim($this->aocDeliveryPeriod) : null,
            'aoc_warranty' => trim($this->aocWarranty) !== '' ? trim($this->aocWarranty) : null,
            'aoc_price_validity' => trim($this->aocPriceValidity) !== '' ? trim($this->aocPriceValidity) : null,
            'aoc_terms_of_payment' => trim($this->aocTermsOfPayment) !== '' ? trim($this->aocTermsOfPayment) : null,
        ]);

        $freshFolder = $this->folder->fresh([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders.supplier',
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

        $poRouting = app(\App\Services\PoRoutingService::class);
        $syncedCount = 0;
        foreach ($freshFolder->purchaseOrders as $po) {
            if ($po->isCancelled() || $po->isPoApprovedForDelivery()) {
                continue;
            }
            $po->update([
                'delivery_period' => $freshFolder->aoc_delivery_period ?: $po->delivery_period,
                'term_of_payment' => $freshFolder->aoc_terms_of_payment ?: $po->term_of_payment,
            ]);
            $poRouting->regeneratePoPdf($po->fresh());
            $syncedCount++;
        }

        ProcurementLog::create([
            'procurement_folder_id' => $freshFolder->id,
            'action' => 'CLERICAL_SYNC_AOC_PO',
            'actor_id' => $actorEmpId,
            'remarks' => 'Clerical AOC terms updated & synced across signed AOC' . ($syncedCount > 0 ? " and {$syncedCount} connected PO/JO(s)." : '.'),
        ]);

        $this->folder = $freshFolder;
        $this->syncAocStateFromFolder();
        $this->dispatch('toast', type: 'success', message: 'Clerical AOC metadata synced to AOC' . ($syncedCount > 0 ? " and {$syncedCount} PO/JO(s)." : '.'));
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

        if (!$this->folder->isPrApprovedForAoc()) {
            $this->addError('aocNumber', 'This Abstract of Canvass cannot be created until the Purchase Request has been approved.');

            return;
        }

        if (!$this->folder->isReceivedByRegionalCanvasser()) {
            $this->addError('aocNumber', 'Receive-First Policy: The Regional Canvasser must physically receive the Approved PR via Transmittals before creating an Abstract of Canvass.');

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

        if (!$this->folder->isPrApprovedForAoc()) {
            $this->addError('aocNumber', 'This Abstract of Canvass cannot be finalized until the Purchase Request has been approved.');

            return;
        }

        if (!$this->folder->isReceivedByRegionalCanvasser()) {
            $this->addError('aocNumber', 'Receive-First Policy: The Regional Canvasser must physically receive the Approved PR via Transmittals before finalizing the Abstract of Canvass.');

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

        foreach ($this->folder->nonAprPrItems() as $item) {
            $chosenQuotationId = (string) ($this->selectedWinners[(string) $item->id] ?? '');
            if ($chosenQuotationId === '') {
                $this->addError("selectedWinners.{$item->id}", 'Please select an awarded supplier for this item.');

                return;
            }

            $chosenQuotation = $this->folder->quotations->firstWhere('id', $chosenQuotationId);
            $chosenQi = $chosenQuotation?->items?->firstWhere('pr_item_id', $item->id);
            if (!$chosenQi || !$chosenQi->isQuoted()) {
                $this->addError("selectedWinners.{$item->id}", 'Selected supplier marked this item as Not Available / Cannot Quote. Please choose a supplier that quoted this item.');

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

        foreach ($this->folder->nonAprPrItems() as $item) {
            $chosenQuotationId = (string) ($this->selectedWinners[(string) $item->id] ?? '');
            $lowest = $lowestMap[(string) $item->id] ?? null;
            $isOverridden = $lowest && $chosenQuotationId !== '' && $chosenQuotationId !== $lowest['quotation_id'];
            $reason = $isOverridden ? trim((string) ($this->overrideReasons[(string) $item->id] ?? '')) : null;

            foreach ($this->folder->quotations as $quotation) {
                if (!$quotation->isActive()) {
                    continue;
                }
                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                if (!$qi) {
                    continue;
                }

                $awarded = ((string) $quotation->id === $chosenQuotationId) && $chosenQuotationId !== '' && $qi->isQuoted();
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

    public function canAmendApprovedAoc(): bool
    {
        if (is_null($this->folder->aoc_signed_at)) {
            return false;
        }

        $user = auth()->user();
        if (!$user || (!$user->hasRole('Procurement Officer') && !$this->folder->canUserFinalizeAoc($user))) {
            return false;
        }

        $this->folder->loadMissing('purchaseOrders');

        return !$this->folder->purchaseOrders->contains(function (\App\Models\PurchaseOrder $po) {
            if ($po->isCancelled()) {
                return false;
            }

            return $po->isPoApprovedForDelivery()
                || in_array($po->delivery_status, ['SERVED_TO_SUPPLIER', 'PARTIALLY_DELIVERED', 'DELIVERED'], true);
        });
    }

    public function openAmendAocModal(): void
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('Procurement Officer') && !$this->folder->canUserFinalizeAoc($user))) {
            abort(403, 'Only the Regional Canvasser, System Admin, or Procurement Officer may amend an Abstract of Canvass.');
        }

        if (!$this->canAmendApprovedAoc()) {
            $this->dispatch('toast', type: 'error', message: 'Cannot amend AOC because a resulting PO/JO has already been approved by the RVP or served/delivered.');

            return;
        }

        $this->resetErrorBag('amendAocReason');
        $this->amendAocReason = '';
        $this->showAmendAocModal = true;
    }

    public function closeAmendAocModal(): void
    {
        $this->showAmendAocModal = false;
        $this->amendAocReason = '';
        $this->resetErrorBag('amendAocReason');
    }

    public function confirmAmendAoc(): void
    {
        $user = auth()->user();
        if (!$user || (!$user->hasRole('Procurement Officer') && !$this->folder->canUserFinalizeAoc($user))) {
            abort(403);
        }

        if (!$this->canAmendApprovedAoc()) {
            $this->dispatch('toast', type: 'error', message: 'Cannot amend AOC because a resulting PO/JO has already been approved by the RVP or served/delivered.');
            $this->closeAmendAocModal();

            return;
        }

        $this->validate([
            'amendAocReason' => 'required|string|min:10|max:1000',
        ], [
            'amendAocReason.required' => 'Please state why the Abstract of Canvass must be amended.',
            'amendAocReason.min' => 'Please provide a clear amendment explanation (at least 10 characters).',
        ]);

        $actorEmpId = $user->employee_id ?: ($this->folder->requested_by_id ?: 1);
        $reason = trim($this->amendAocReason);
        $voidedPos = [];

        DB::transaction(function () use ($actorEmpId, $reason, &$voidedPos): void {
            $folder = ProcurementFolder::lockForUpdate()
                ->with(['purchaseOrders'])
                ->findOrFail($this->folder->id);

            foreach ($folder->purchaseOrders as $po) {
                if ($po->isIssued() && !$po->isPoApprovedForDelivery()) {
                    $po->update([
                        'status' => 'CANCELLED',
                        'routing_status' => 'CANCELLED',
                        'cancelled_at' => now(),
                        'cancelled_by_id' => $actorEmpId,
                        'cancellation_reason' => "Voided due to AOC amendment: {$reason}",
                        'current_signatory_id' => null,
                    ]);

                    ApprovalTask::where('document_type', \App\Models\PurchaseOrder::class)
                        ->where('document_id', $po->id)
                        ->where('status', 'PENDING')
                        ->update(['status' => 'REJECTED']);

                    $voidedPos[] = $po->po_number;
                }
            }

            ApprovalTask::where('document_type', ProcurementFolder::class)
                ->where('document_id', $folder->id)
                ->where('status', 'PENDING')
                ->where('document_label', 'like', '%Abstract of Canvass%')
                ->update(['status' => 'REJECTED']);

            $prevAoc = $folder->aoc_number ?: 'N/A';

            $folder->update([
                'aoc_signed_at' => null,
                'aoc_signed_by_id' => null,
                'aoc_gsu_signed_at' => null,
                'aoc_gsu_signed_by_id' => null,
                'aoc_ass_signed_at' => null,
                'aoc_ass_signed_by_id' => null,
                'aoc_returned_to_procurement_at' => null,
                'current_signatory_id' => null,
                'status' => 'FOR_AOC',
                'rfq_status' => 'FOR_AOC_AMENDMENT',
            ]);

            $voidedNote = !empty($voidedPos)
                ? ' Voided unapproved order(s): ' . implode(', ', $voidedPos) . '.'
                : '';

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'AOC_AMENDED_REOPENED',
                'actor_id' => $actorEmpId,
                'remarks' => "AOC ({$prevAoc}) reopened for amendment — Reason: {$reason}.{$voidedNote} Re-signing and GSU Head → ASS Head re-approval required before PO/JO issuance.",
            ]);
        });

        $this->folder = $this->folder->fresh(['purchaseOrders']);
        $this->syncAocStateFromFolder();
        $this->closeAmendAocModal();
        $this->activeTab = $this->folder->canUserFinalizeAoc($user) ? 'aoc' : 'rfqs';
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('toast', type: 'success', message: 'AOC reopened for amendment. Regional Canvasser may now update winning suppliers/bids and re-sign for approval.');
    }

    public function updatedActiveTab(string $value): void
    {
        if ($value === 'aoc') {
            $canAccessAoc = !is_null($this->folder->aoc_signed_at)
                || ($this->folder->canUserFinalizeAoc(auth()->user())
                    && $this->folder->isPrApprovedForAoc()
                    && $this->folder->isReceivedByRegionalCanvasser());

            if (!$canAccessAoc) {
                $this->activeTab = 'rfqs';
            }
        }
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
            'purchaseOrders.supplier',
            'aocSignedBy',
            'transmittals',
        ]);

        $supplierOptions = Supplier::active()
            ->orderBy('name')
            ->get(['id', 'name', 'address'])
            ->mapWithKeys(fn (Supplier $s) => [
                (string) $s->id => $s->address ? "{$s->name} — {$s->address}" : $s->name,
            ])
            ->all();

        $disabledSupplierIds = $this->folder->quotations
            ->when($this->editingQuotationId, fn ($col) => $col->where('id', '!=', $this->editingQuotationId))
            ->pluck('supplier_id')
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $canFinalizeAoc = $this->folder->canUserFinalizeAoc(auth()->user());
        $isPrApproved = $this->folder->isPrApprovedForAoc();
        $isReceivedByRegionalCanvasser = $this->folder->isReceivedByRegionalCanvasser();
        $canAccessAoc = !is_null($this->folder->aoc_signed_at) || ($canFinalizeAoc && $isPrApproved && $isReceivedByRegionalCanvasser);

        $editingQuotationHasScan = $this->editingQuotationId
            ? (bool) $this->folder->quotations->firstWhere('id', $this->editingQuotationId)?->scanned_rfq_attachment_id
            : false;

        $viewingQuotation = $this->viewingQuotationId
            ? $this->folder->quotations->firstWhere('id', $this->viewingQuotationId)
            : null;

        return view('livewire.procurement.canvass-and-aoc-workspace', [
            'supplierOptions' => $supplierOptions,
            'disabledSupplierIds' => $disabledSupplierIds,
            'lowestMap' => $this->computeLowestQuotationMap(),
            'canFinalizeAoc' => $canFinalizeAoc,
            'canAccessAoc' => $canAccessAoc,
            'canManageApr' => $this->folder->canUserManageApr(auth()->user()),
            'canvassItems' => $this->folder->nonAprPrItems(),
            'isPrApproved' => $isPrApproved,
            'isReceivedByRegionalCanvasser' => $isReceivedByRegionalCanvasser,
            'editingQuotationHasScan' => $editingQuotationHasScan,
            'winningAwards' => $this->folder->winningSupplierAwards(),
            'canAmendAoc' => $this->canAmendApprovedAoc(),
            'canEnterClericalEdit' => $this->canEnterClericalEditMode(),
            'viewingQuotation' => $viewingQuotation,
            'isProcurementOfficer' => (bool) auth()->user()?->hasRole('Procurement Officer'),
            'isAocApproved' => in_array($this->folder->status, ['AWARDED', 'PO_RELEASED'], true),
        ]);
    }
}
