<?php

namespace App\Livewire\Procurement;

use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Services\DocumentLifecycleService;
use App\Services\PoRoutingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class PoJoCreationWizard extends Component
{
    public ProcurementFolder $folder;

    public int $step = 1;

    public string $orderType = 'PO';

    public string $poDate = '';

    public string $poNumber = '';

    public string $selectedSupplierId = '';

    public string $deliveryPeriod = '15 days';

    public string $termOfPayment = '30 days';

    public string $purpose = '';

    public string $remarks = '';

    public string $philgepsAwardRef = '';

    /** @var array<int, array<string, mixed>> */
    public array $poItems = [];

    /** @var array<int, array<string, mixed>> */
    public array $availableSuppliers = [];

    public ?string $existingIssuedPoId = null;

    public ?string $existingReservedPoId = null;

    // Step 3 Mandatory Pre-Finalization Checklist
    public bool $checkAbcApproved = false;

    public bool $checkApprovedPr = false;

    public bool $checkPhilgepsAwardPrinted = false;

    public function mount(
        string $folderId,
        ?string $supplierId = null,
        ?string $poId = null,
        ?string $forcedOrderType = null
    ): void {
        if (!auth()->user()->hasRole('Procurement Officer')) {
            abort(403, 'Only the Procurement Officer may create or edit a Purchase Order or Job Order.');
        }

        $this->folder = ProcurementFolder::with([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders',
        ])->findOrFail($folderId);

        if (!$this->folder->requiresPoJo()) {
            abort(422, 'This request type does not require a Purchase Order or Job Order.');
        }

        $targetPo = $poId ? $this->folder->purchaseOrders->firstWhere('id', $poId) : null;
        if ($targetPo && $targetPo->isPoApprovedForDelivery()) {
            abort(403, 'Approved or delivered PO/JO records cannot be edited.');
        }

        $normalizedType = strtoupper((string) ($forcedOrderType ?: ($targetPo?->order_type ?: $this->folder->order_document_type)));
        $this->orderType = in_array($normalizedType, ['PO', 'JO'], true)
            ? $normalizedType
            : $this->folder->order_document_type;

        $this->poDate = ($targetPo?->po_date ?? now('Asia/Manila'))->toDateString();
        $this->purpose = (string) ($targetPo?->purpose ?: ($this->folder->overall_purpose ?? ''));
        $this->philgepsAwardRef = (string) ($targetPo?->philgeps_award_reference_number ?: ($this->folder->philgeps_award_reference_number ?? ''));

        $awards = $this->folder->winningSupplierAwards();
        $awardSupplierIds = $awards->keys()->map(fn ($id) => (string) $id)->all();

        // Include winning AOC suppliers first, then other active RFQ suppliers on this folder
        $rfqSuppliers = $this->folder->quotations
            ->filter(fn ($q) => $q->isActive() && $q->supplier)
            ->map(function ($q) use ($awards, $awardSupplierIds) {
                $supId = (string) $q->supplier_id;
                $award = $awards->get($supId);
                $existingIssued = $this->folder->purchaseOrders
                    ->first(fn ($po) => (string) $po->supplier_id === $supId && $po->isIssued());

                return [
                    'supplier_id' => $supId,
                    'name' => $q->supplier->name,
                    'is_aoc_winner' => in_array($supId, $awardSupplierIds, true),
                    'item_count' => $award ? $award['items']->count() : $this->folder->prItems->count(),
                    'total' => $award ? (float) $award['total'] : (float) $q->total_bid_amount,
                    'existing_po_id' => $existingIssued?->id,
                    'existing_po_number' => $existingIssued?->po_number,
                ];
            })
            ->unique('supplier_id')
            ->sortByDesc('is_aoc_winner')
            ->values();

        // Fallback if AOC came directly from awarded PR items
        if ($rfqSuppliers->isEmpty() && $awards->isNotEmpty()) {
            $rfqSuppliers = $awards->map(fn ($award, $supId) => [
                'supplier_id' => (string) $supId,
                'name' => $award['supplier']->name,
                'is_aoc_winner' => true,
                'item_count' => $award['items']->count(),
                'total' => (float) $award['total'],
                'existing_po_id' => $award['existing_order']?->id,
                'existing_po_number' => $award['existing_order']?->po_number,
            ])->values();
        }

        $this->availableSuppliers = $rfqSuppliers->all();

        $pendingWinner = $rfqSuppliers->first(fn ($s) => $s['is_aoc_winner'] && empty($s['existing_po_id']))
            ?: $rfqSuppliers->first(fn ($s) => empty($s['existing_po_id']))
            ?: $rfqSuppliers->first();

        $chosenSupplierId = $supplierId
            ?: ($targetPo?->supplier_id ? (string) $targetPo->supplier_id : '')
            ?: ($pendingWinner['supplier_id'] ?? '');
        if ($chosenSupplierId !== '') {
            $this->selectSupplier($chosenSupplierId);
        } else {
            $reserved = ($targetPo && $targetPo->isReserved())
                ? $targetPo
                : $this->folder->purchaseOrders->first(fn ($po) => $po->isReserved());
            $this->existingReservedPoId = $reserved?->id;
            $this->poNumber = $reserved?->po_number ?: PurchaseOrder::generateNextOrderNumber($this->orderType, $this->poDate);
            $this->loadItemsForSupplier('');
        }
    }

    public function updatedPoDate(string $value): void
    {
        if ($value !== '' && !$this->existingIssuedPoId && !$this->existingReservedPoId) {
            $this->poNumber = PurchaseOrder::generateNextOrderNumber($this->orderType, $value);
        }
    }

    public function updatedSelectedSupplierId(string $value): void
    {
        $this->selectSupplier($value);
    }

    public function selectSupplier(string $supplierId): void
    {
        $this->selectedSupplierId = $supplierId;
        $this->resetErrorBag();

        $existingIssued = $this->folder->purchaseOrders
            ->first(fn ($po) => (string) $po->supplier_id === $supplierId && $po->isIssued());
        $reserved = $this->folder->purchaseOrders->first(fn ($po) => $po->isReserved());
        $quotation = $this->folder->quotations
            ->first(fn ($q) => (string) $q->supplier_id === $supplierId && $q->isActive());

        $this->existingIssuedPoId = $existingIssued?->id;
        $this->existingReservedPoId = !$existingIssued ? $reserved?->id : null;

        $this->poNumber = $existingIssued?->po_number
            ?: ($reserved?->po_number ?: PurchaseOrder::generateNextOrderNumber($this->orderType, $this->poDate));

        if ($existingIssued?->po_date) {
            $this->poDate = $existingIssued->po_date->toDateString();
        } elseif ($reserved?->po_date) {
            $this->poDate = $reserved->po_date->toDateString();
        }

        // Default delivery period & terms of payment from the winning/selected supplier's RFQ -> AOC -> defaults
        $this->deliveryPeriod = $existingIssued?->delivery_period
            ?: ($quotation?->delivery_period ?: ($this->folder->aoc_delivery_period ?: '15 days'));
        $this->termOfPayment = $existingIssued?->term_of_payment
            ?: ($quotation?->terms_of_payment ?: ($this->folder->aoc_terms_of_payment ?: '30 days'));
        $this->purpose = (string) ($existingIssued?->purpose ?: ($this->folder->overall_purpose ?? ''));
        $this->remarks = (string) ($existingIssued?->remarks ?? '');
        $this->philgepsAwardRef = (string) ($existingIssued?->philgeps_award_reference_number ?: ($this->folder->philgeps_award_reference_number ?? ''));

        if ($existingIssued && is_array($existingIssued->pre_checklist)) {
            $this->checkAbcApproved = !empty($existingIssued->pre_checklist['abc_approved']);
            $this->checkApprovedPr = !empty($existingIssued->pre_checklist['approved_pr']);
            $this->checkPhilgepsAwardPrinted = !empty($existingIssued->pre_checklist['philgeps_award_printed']);
        }

        if ($existingIssued && !empty($existingIssued->items_json)) {
            $this->poItems = collect($existingIssued->items_json)
                ->map(function ($item) {
                    $item['included'] = $item['included'] ?? true;

                    return $item;
                })
                ->values()
                ->all();
        } else {
            $this->loadItemsForSupplier($supplierId);
        }
    }

    protected function loadItemsForSupplier(string $supplierId): void
    {
        $awards = $this->folder->winningSupplierAwards();
        $award = $supplierId !== '' ? $awards->get($supplierId) : null;
        $quotation = $supplierId !== ''
            ? $this->folder->quotations->first(fn ($q) => (string) $q->supplier_id === $supplierId && $q->isActive())
            : null;

        $itemsSource = $award && $award['items']->isNotEmpty()
            ? $award['items']
            : $this->folder->prItems;

        $this->poItems = $itemsSource->map(function ($entry) use ($quotation) {
            $prItem = is_array($entry) ? ($entry['pr_item'] ?? null) : $entry;
            if (!$prItem) {
                return null;
            }

            $qi = is_array($entry)
                ? ($entry['quotation_item'] ?? null)
                : $quotation?->items?->firstWhere('pr_item_id', $prItem->id);
            $qty = (float) ($prItem->total_qty ?: $prItem->quantity ?: 1);
            $unitPrice = ($qi && $qi->isQuoted())
                ? (float) $qi->unit_price
                : (float) ($prItem->estimated_unit_cost ?? $prItem->unit_cost ?? 0);

            return [
                'pr_item_id' => (string) $prItem->id,
                'description' => (string) $prItem->item_desc,
                'unit' => (string) ($prItem->unit ?: 'pc'),
                'qty' => $qty,
                'unit_price' => round($unitPrice, 2),
                'total_price' => round($qty * $unitPrice, 2),
                'included' => true,
            ];
        })->filter()->values()->all();
    }

    public function updatedPoItems(): void
    {
        foreach ($this->poItems as $idx => $item) {
            $qty = max(0.01, (float) ($item['qty'] ?? 1));
            $unitPrice = max(0, (float) ($item['unit_price'] ?? 0));
            $this->poItems[$idx]['total_price'] = round($qty * $unitPrice, 2);
        }
    }

    public function getComputedTotalProperty(): float
    {
        return round(
            (float) collect($this->poItems)
                ->filter(fn ($item) => !empty($item['included']))
                ->sum(fn ($item) => ((float) ($item['qty'] ?? 0)) * ((float) ($item['unit_price'] ?? 0))),
            2
        );
    }

    public function getRequiresPhilgepsAwardProperty(): bool
    {
        return $this->computedTotal >= 50000.0;
    }

    public function goToStep(int $targetStep, DocumentLifecycleService $lifecycle): void
    {
        if ($targetStep <= $this->step) {
            $this->step = max(1, $targetStep);

            return;
        }

        if ($this->step === 1) {
            $this->validateStepOne($lifecycle);
            $this->step = $targetStep === 3 ? 2 : $targetStep;
        }

        if ($targetStep === 3 && $this->step === 2) {
            $this->validateStepTwo();
            $this->step = 3;
        }
    }

    protected function validateStepOne(DocumentLifecycleService $lifecycle): void
    {
        try {
            $lifecycle->assertNoUnreservedImminentEvents($this->folder->id);
        } catch (\RuntimeException $e) {
            $this->addError('poNumber', $e->getMessage());
            throw \Illuminate\Validation\ValidationException::withMessages(['poNumber' => $e->getMessage()]);
        }

        $ignoreId = $this->existingIssuedPoId ?: $this->existingReservedPoId;

        $rules = [
            'selectedSupplierId' => 'required|exists:suppliers,id',
            'poNumber' => 'required|string|max:100|unique:purchase_orders,po_number,' . ($ignoreId ?: 'NULL'),
            'poDate' => 'required|date',
            'deliveryPeriod' => 'required|string|max:100',
            'termOfPayment' => 'required|string|max:100',
            'purpose' => 'required|string|max:2000',
        ];

        if ($this->requiresPhilgepsAward) {
            $rules['philgepsAwardRef'] = 'required|string|max:100';
        }

        $this->validate($rules, [
            'selectedSupplierId.required' => 'Please select the assigned Supplier.',
            'poNumber.unique' => 'This PO/JO Number is already in use.',
            'poDate.required' => 'PO/JO Date is required.',
            'purpose.required' => 'Purpose is required.',
            'philgepsAwardRef.required' => 'MPhilGEPS Bid Award Notice Reference No. is required for orders ₱50,000.00 and above.',
        ]);

        if ($this->folder->event_start_date) {
            $parsedPoDate = Carbon::parse($this->poDate, 'Asia/Manila')->startOfDay();
            $eventDate = $this->folder->event_start_date->copy()->timezone('Asia/Manila')->startOfDay();
            if ($parsedPoDate->gt($eventDate)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'poDate' => "PO Date ({$parsedPoDate->format('M d, Y')}) cannot be past the PR's event date ({$eventDate->format('M d, Y')}).",
                ]);
            }
        }
    }

    protected function validateStepTwo(): void
    {
        $included = collect($this->poItems)->filter(fn ($i) => !empty($i['included']));
        if ($included->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'poItems' => 'At least one item must be included in the PO/JO.',
            ]);
        }

        foreach ($this->poItems as $idx => $item) {
            if (empty($item['included'])) {
                continue;
            }
            if (trim((string) ($item['description'] ?? '')) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "poItems.{$idx}.description" => 'Item description cannot be empty.',
                ]);
            }
            if ((float) ($item['qty'] ?? 0) <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "poItems.{$idx}.qty" => 'Quantity must be greater than zero.',
                ]);
            }
            if ((float) ($item['unit_price'] ?? 0) <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "poItems.{$idx}.unit_price" => 'Unit price must be greater than zero.',
                ]);
            }
        }
    }

    public function finalizeOrder(DocumentLifecycleService $lifecycle, PoRoutingService $routing): void
    {
        $this->validateStepOne($lifecycle);
        $this->validateStepTwo();

        $checkRules = [
            'checkAbcApproved' => 'accepted',
            'checkApprovedPr' => 'accepted',
        ];
        if ($this->requiresPhilgepsAward) {
            $checkRules['checkPhilgepsAwardPrinted'] = 'accepted';
        }

        $this->validate($checkRules, [
            'checkAbcApproved.accepted' => 'Confirm Approved ABC attachment before finalizing.',
            'checkApprovedPr.accepted' => 'Confirm Approved Purchase Request (PR) attachment before finalizing.',
            'checkPhilgepsAwardPrinted.accepted' => 'Confirm Printed PhilGEPS Bid Award Notice before finalizing (required for ₱50,000+).',
        ]);

        $finalItems = collect($this->poItems)
            ->filter(fn ($i) => !empty($i['included']))
            ->map(function ($i) {
                $qty = (float) $i['qty'];
                $price = round((float) $i['unit_price'], 2);

                return [
                    'pr_item_id' => $i['pr_item_id'] ?? null,
                    'description' => trim((string) $i['description']),
                    'unit' => trim((string) ($i['unit'] ?: 'pc')),
                    'qty' => $qty,
                    'unit_price' => $price,
                    'total_price' => round($qty * $price, 2),
                ];
            })
            ->values()
            ->all();

        $totalAmount = round((float) collect($finalItems)->sum('total_price'), 2);
        $actorEmpId = auth()->user()->employee_id;
        $checklistSnapshot = [
            'abc_approved' => $this->checkAbcApproved,
            'approved_pr' => $this->checkApprovedPr,
            'philgeps_award_printed' => $this->requiresPhilgepsAward ? $this->checkPhilgepsAwardPrinted : null,
            'verified_at' => now('Asia/Manila')->toIso8601String(),
        ];

        $po = DB::transaction(function () use ($finalItems, $totalAmount, $actorEmpId, $checklistSnapshot) {
            $folder = ProcurementFolder::lockForUpdate()->with(['purchaseOrders', 'quotations'])->findOrFail($this->folder->id);

            if ($this->requiresPhilgepsAward && trim($this->philgepsAwardRef) !== '') {
                $folderUpdates = ['philgeps_award_reference_number' => trim($this->philgepsAwardRef)];
                if (is_null($folder->philgeps_awarded_at)) {
                    $folderUpdates['philgeps_awarded_at'] = now();
                }
                $folder->update($folderUpdates);
            }

            $existingIssued = $folder->purchaseOrders->first(fn ($o) => (string) $o->supplier_id === $this->selectedSupplierId && $o->isIssued());
            $reservedPo = $folder->purchaseOrders->first(fn ($o) => $o->isReserved());

            $payload = [
                'supplier_id' => $this->selectedSupplierId,
                'po_number' => trim($this->poNumber),
                'order_type' => $this->orderType,
                'po_date' => $this->poDate,
                'purpose' => trim($this->purpose),
                'items_json' => $finalItems,
                'pre_checklist' => $checklistSnapshot,
                'philgeps_award_reference_number' => $this->requiresPhilgepsAward ? trim($this->philgepsAwardRef) : null,
                'status' => 'ISSUED',
                'routing_status' => $existingIssued ? ($existingIssued->routing_status ?: 'PO_CREATED') : 'PO_CREATED',
                'delivery_status' => $existingIssued ? ($existingIssued->delivery_status ?: 'PENDING_APPROVAL') : 'PENDING_APPROVAL',
                'total_amount' => $totalAmount,
                'mode_of_procurement' => 'Small value Procurement - Sec 53.9',
                'delivery_period' => trim($this->deliveryPeriod),
                'term_of_payment' => trim($this->termOfPayment),
                'remarks' => trim($this->remarks) !== '' ? trim($this->remarks) : null,
                'budget_cob_year' => $existingIssued?->budget_cob_year ?: $folder->budget_cob_year,
                'budget_code' => $existingIssued?->budget_code ?: $folder->budget_code,
                'budget_ppa_code' => $existingIssued?->budget_ppa_code ?: $folder->budget_ppa_code,
                'budget_remarks' => $existingIssued?->budget_remarks ?: $folder->budget_remarks,
                'generated_by_id' => $actorEmpId,
            ];

            if (!$existingIssued && $reservedPo) {
                $reservedPo->update($payload);
                $po = $reservedPo->fresh('supplier');
            } else {
                $po = PurchaseOrder::updateOrCreate(
                    [
                        'folder_id' => $folder->id,
                        'supplier_id' => $this->selectedSupplierId,
                    ],
                    $payload
                );
            }

            $awards = $folder->winningSupplierAwards();
            $generatedSupplierIds = $folder->purchaseOrders()
                ->where('status', 'ISSUED')
                ->whereNotNull('supplier_id')
                ->pluck('supplier_id')
                ->map(fn ($id) => (string) $id)
                ->all();
            $allSuppliersCovered = $awards->isEmpty() || $awards->keys()->every(fn ($supId) => in_array((string) $supId, $generatedSupplierIds, true));

            if ($allSuppliersCovered) {
                $folder->update(['status' => 'PO_RELEASED']);
            }

            $reservedNote = (!$existingIssued && $reservedPo) ? ' (converted from reserved number)' : '';
            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $this->orderType === 'JO' ? 'JO_GENERATED' : 'PO_GENERATED',
                'actor_id' => $actorEmpId,
                'remarks' => ($this->orderType === 'JO' ? 'Job Order' : 'Purchase Order') . " ({$po->po_number}) created via PO/JO Wizard for {$po->supplier?->name}{$reservedNote}. Ready to forward to CU Admin Officer for Obligation Number stamping.",
            ]);

            return $po->fresh('supplier');
        });

        $routing->regeneratePoPdf($po);

        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('po-created', message: ($this->orderType === 'JO' ? 'Job Order' : 'Purchase Order') . " {$po->po_number} created! Forward it to the CU Admin Officer via Transmittals.", url: route('procurement.po-jo.pdf', ['folder' => $this->folder->id, 'po' => $po->id]));
    }

    public function cancelWizard(): void
    {
        $this->dispatch('po-cancelled');
    }

    public function render()
    {
        $supplierSelectOptions = collect($this->availableSuppliers)
            ->mapWithKeys(fn ($s) => [
                $s['supplier_id'] => $s['name']
                    . ($s['is_aoc_winner'] ? ' [AOC Winner]' : '')
                    . ' — ₱' . number_format((float) $s['total'], 2)
                    . ($s['existing_po_number'] ? " ({$s['existing_po_number']})" : ''),
            ])
            ->all();

        $selectedSupplierMeta = collect($this->availableSuppliers)
            ->firstWhere('supplier_id', $this->selectedSupplierId);

        return view('livewire.procurement.po-jo-creation-wizard', [
            'supplierSelectOptions' => $supplierSelectOptions,
            'selectedSupplierMeta' => $selectedSupplierMeta,
            'computedTotal' => $this->computedTotal,
            'requiresPhilgepsAward' => $this->requiresPhilgepsAward,
        ]);
    }
}
