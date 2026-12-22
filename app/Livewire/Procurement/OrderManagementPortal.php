<?php

namespace App\Livewire\Procurement;

use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Services\DeliveryAndIarService;
use App\Services\DocumentLifecycleService;
use App\Services\SignatoryService;
use App\Services\TransmittalService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class OrderManagementPortal extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $orderType = 'PO';

    public string $search = '';

    #[Url(as: 'filter')]
    public string $statusFilter = 'all';

    public string $originFilter = 'all';

    public string $officeFilter = 'all';

    public ?string $successMessage = null;

    public ?string $errorMessage = null;

    #[Url(as: 'create_folder')]
    public ?string $createFolder = null;

    #[Url(as: 'create_supplier')]
    public ?string $createSupplier = null;

    // PO / JO Creation & Edit Wizard state (Procurement Officer only)
    public bool $isCreatingOrEditingOrder = false;

    public ?string $wizardFolderId = null;

    public ?string $wizardSupplierId = null;

    public ?string $wizardPoId = null;

    // PR Selection Modal before launching Create Wizard
    public bool $showCreateSelectModal = false;

    public string $createPrSearch = '';

    // View Order Details Modal
    public bool $showDetailsModal = false;

    public ?string $viewingPoId = null;

    // Modal 1: Mark Supplier Receipt & Start Aging
    public bool $showServeModal = false;

    public ?string $activePoId = null;

    public string $activePoNumber = '';

    public string $activeSupplierName = '';

    public string $activeDeliveryPeriod = '';

    public string $supplierReceivedDate = '';

    public string $supplierReceiverName = '';

    // Modal 2: Record Delivery (DR & S.I.) & Generate IAR
    public bool $showDeliveryModal = false;

    public bool $activeIsFood = false;

    public string $drNumber = '';

    public string $drDate = '';

    public $drFile = null;

    public string $siNumber = '';

    public string $siDate = '';

    public $siFile = null;

    public string $acceptanceType = 'COMPLETE';

    public string $partialRemarks = '';

    public string $iarDate = '';

    public string $inspectionRemarks = '';

    public string $acceptanceRemarks = '';

    public ?int $qualityRating = null;

    public function mount(DeliveryAndIarService $deliveryService): void
    {
        if (!auth()->check()) {
            abort(403);
        }

        if (Cache::add('aim_po_delivery_alert_scan', true, now()->addMinutes(15))) {
            $deliveryService->checkAndSendDeliveryAlerts();
        }

        if ($this->createFolder && $this->canManageOrders()) {
            $folderId = $this->createFolder;
            $supplierId = $this->createSupplier;
            $this->createFolder = null;
            $this->createSupplier = null;
            $this->launchCreateWizard($folderId, $supplierId);
        }
    }

    /**
     * Strictly only the Procurement Officer may create, edit, or forward POs/JOs.
     */
    public function canManageOrders(): bool
    {
        return (bool) auth()->user()?->hasRole('Procurement Officer');
    }

    /**
     * Global viewers see all offices' orders; everyone else is strictly scoped to their own office.
     */
    public function canViewAllOffices(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        $gsuHeadId = SignatoryService::getGsuHeadSignatory();
        $hasRegionalSlot = $user->employee_id && SignatoryRegistry::whereNull('office_id')
            ->get()
            ->contains(fn ($reg) => (int) $reg->getActiveSignatoryId() === (int) $user->employee_id);

        return $user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Regional Canvasser',
            'CU Admin Officer',
            'Budget Officer',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
        ]) || ($gsuHeadId && (int) $user->employee_id === (int) $gsuHeadId) || $hasRegionalSlot;
    }

    public function canRecordDelivery(): bool
    {
        return (bool) auth()->user()?->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
            'Canvasser',
            'Regional Canvasser',
        ]);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedOriginFilter(): void
    {
        $this->resetPage();
    }

    public function updatedOfficeFilter(): void
    {
        $this->resetPage();
    }

    #[On('po-created')]
    public function onPoCreated(?string $message = null, ?string $url = null): void
    {
        $this->isCreatingOrEditingOrder = false;
        $this->wizardFolderId = null;
        $this->wizardSupplierId = null;
        $this->wizardPoId = null;
        $this->errorMessage = null;
        $this->successMessage = $message ?: "{$this->orderType} saved successfully.";

        if ($url) {
            $this->dispatch('open-pdf', url: $url);
        }
    }

    #[On('po-cancelled')]
    public function onPoCancelled(): void
    {
        $this->isCreatingOrEditingOrder = false;
        $this->wizardFolderId = null;
        $this->wizardSupplierId = null;
        $this->wizardPoId = null;
    }

    public function openCreateOrderModal(): void
    {
        if (!$this->canManageOrders()) {
            abort(403, "Only the Procurement Officer can create a {$this->orderType}.");
        }

        $this->resetValidation();
        $this->errorMessage = null;
        $this->createPrSearch = '';
        $this->closeModals();
        $this->showCreateSelectModal = true;
    }

    public function launchCreateWizard(string $folderId, ?string $supplierId = null): void
    {
        if (!$this->canManageOrders()) {
            abort(403, "Only the Procurement Officer can create a {$this->orderType}.");
        }

        $this->errorMessage = null;
        $folder = ProcurementFolder::with(['purchaseOrders', 'quotations.supplier', 'quotations.items', 'prItems'])->findOrFail($folderId);

        if (!$folder->requiresPoJo()) {
            $this->errorMessage = 'This request type does not require a Purchase Order or Job Order.';
            $this->showCreateSelectModal = false;

            return;
        }

        if (!in_array($folder->status, ['AWARDED', 'PO_RELEASED'], true)) {
            $this->errorMessage = "{$this->orderType} can only be created after the Abstract of Canvass (AOC) is approved and returned to Procurement.";
            $this->showCreateSelectModal = false;

            return;
        }

        $awards = $folder->winningSupplierAwards();
        if ($awards->isEmpty()) {
            $this->errorMessage = "No AOC winning supplier found on this PR. Finalize and approve the Abstract of Canvass (AOC) first.";
            $this->showCreateSelectModal = false;

            return;
        }

        if ($supplierId !== null && $supplierId !== '' && !$awards->has((string) $supplierId)) {
            $this->errorMessage = 'Selected supplier is not an awarded winner in the approved AOC. Amend the AOC first to change the winning supplier.';
            $this->showCreateSelectModal = false;

            return;
        }

        if (!$folder->isPhilgepsAwardReadyForOrder()) {
            $this->errorMessage = 'MPhilGEPS Award Notice Required: This PR is ₱50,000.00 or above. Please record the MPhilGEPS Award Reference Number on the MPhilGEPS Monitor page first.';
            $this->showCreateSelectModal = false;

            return;
        }

        try {
            app(DocumentLifecycleService::class)->assertNoUnreservedImminentEvents($folder->id);
        } catch (\RuntimeException $e) {
            $this->errorMessage = $e->getMessage();
            $this->showCreateSelectModal = false;

            return;
        }

        $this->showCreateSelectModal = false;
        $this->wizardFolderId = $folder->id;
        $this->wizardSupplierId = $supplierId;
        $this->wizardPoId = null;
        $this->isCreatingOrEditingOrder = true;
    }

    public function openEditOrder(string $poId): void
    {
        if (!$this->canManageOrders()) {
            abort(403, "Only the Procurement Officer can edit a {$this->orderType}.");
        }

        $this->errorMessage = null;
        $po = PurchaseOrder::with('folder')->findOrFail($poId);
        if (strtoupper((string) ($po->order_type ?: 'PO')) !== $this->orderType) {
            abort(404);
        }

        if ($po->isPoApprovedForDelivery()) {
            $this->errorMessage = "{$this->orderType} {$po->po_number} has already completed RVP approval and cannot be edited.";

            return;
        }

        $folder = $po->folder;
        if (!$folder) {
            abort(404);
        }

        if ($po->isReserved() && !in_array($folder->status, ['AWARDED', 'PO_RELEASED'], true)) {
            $this->errorMessage = "Reserved {$this->orderType} {$po->po_number} can only be formally issued once its PR & AOC are approved.";

            return;
        }

        try {
            app(DocumentLifecycleService::class)->assertNoUnreservedImminentEvents($folder->id);
        } catch (\RuntimeException $e) {
            $this->errorMessage = $e->getMessage();

            return;
        }

        $this->wizardFolderId = $folder->id;
        $this->wizardSupplierId = $po->supplier_id ? (string) $po->supplier_id : null;
        $this->wizardPoId = $po->id;
        $this->isCreatingOrEditingOrder = true;
    }

    public function viewOrderDetails(string $poId): void
    {
        $po = PurchaseOrder::with('folder')->findOrFail($poId);
        if (strtoupper((string) ($po->order_type ?: 'PO')) !== $this->orderType) {
            abort(404);
        }

        $this->assertCanViewOrder($po);

        $this->closeModals();
        $this->viewingPoId = $po->id;
        $this->showDetailsModal = true;
    }

    public function forwardPoToServing(string $poId, TransmittalService $transmittalService): void
    {
        if (!$this->canManageOrders()) {
            abort(403, 'Only the Procurement Officer can forward approved orders for supplier serving.');
        }

        $this->errorMessage = null;
        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = 'Your account must be linked to an Employee record to forward an order.';

            return;
        }

        try {
            $po = PurchaseOrder::with('folder.office')->findOrFail($poId);
            if (!$po->isPoApprovedForDelivery()) {
                throw new \RuntimeException('This PO/JO must complete CU → Budget → MSD → RVP approval before forwarding for supplier serving.');
            }

            $isLhio = (bool) $po->folder?->isFromLhio();
            $stage = $isLhio ? 'PO_TO_LHIO_END_USER' : 'PO_TO_CANVASSER';

            $transmittal = $transmittalService->createBulkPoTransmittal(
                [$po->id],
                $stage,
                $actor->id,
                $isLhio
                    ? "Returned approved {$po->order_type} {$po->po_number} to LHIO End-User for canvasser serving & supplier signature."
                    : "Forwarded approved {$po->order_type} {$po->po_number} to Official Canvasser for supplier acknowledgement & signature."
            );

            $targetDesc = $isLhio ? 'LHIO End-User' : 'Official Canvasser';
            $this->successMessage = "Transmittal {$transmittal->transmittal_number} created — {$po->order_type} {$po->po_number} forwarded to {$targetDesc}.";
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openServeModal(string $poId): void
    {
        $po = PurchaseOrder::with(['supplier', 'folder'])->findOrFail($poId);
        $this->assertCanViewOrder($po);

        $this->resetValidation();
        $this->activePoId = $po->id;
        $this->activePoNumber = (string) $po->po_number;
        $this->activeSupplierName = (string) ($po->supplier?->name ?? 'Supplier');
        $this->activeDeliveryPeriod = (string) ($po->delivery_period ?: '15 days');
        $this->supplierReceivedDate = now('Asia/Manila')->toDateString();
        $this->supplierReceiverName = '';
        $this->showDeliveryModal = false;
        $this->showDetailsModal = false;
        $this->showCreateSelectModal = false;
        $this->showServeModal = true;
    }

    public function submitServeToSupplier(DeliveryAndIarService $service): void
    {
        $this->validate([
            'supplierReceivedDate' => 'required|date',
            'supplierReceiverName' => 'nullable|string|max:150',
        ], [
            'supplierReceivedDate.required' => 'Please enter the date the supplier received & acknowledged the order.',
        ]);

        try {
            $po = PurchaseOrder::findOrFail($this->activePoId);
            $updated = $service->markServedToSupplier(
                $po,
                auth()->user(),
                $this->supplierReceivedDate,
                $this->supplierReceiverName ?: null
            );

            $this->closeModals();
            $this->successMessage = "{$updated->order_type} {$updated->po_number} supplier receipt recorded. Delivery aging countdown started (Due: " . $updated->delivery_due_date?->format('M d, Y') . ').';
            $this->dispatch('sidebar-badges-updated');
        } catch (\Throwable $e) {
            $this->addError('supplierReceivedDate', $e->getMessage());
        }
    }

    public function openDeliveryModal(string $poId): void
    {
        if (!$this->canRecordDelivery()) {
            abort(403, 'Unauthorized to record deliveries or generate IAR.');
        }

        $po = PurchaseOrder::with(['supplier', 'folder'])->findOrFail($poId);
        $this->assertCanViewOrder($po);

        $this->resetValidation();
        $this->activePoId = $po->id;
        $this->activePoNumber = (string) $po->po_number;
        $this->activeSupplierName = (string) ($po->supplier?->name ?? 'Supplier');
        $this->activeIsFood = (bool) $po->folder?->isFoodCategory();
        $this->drNumber = (string) ($po->dr_number ?? '');
        $this->drDate = $po->dr_date?->toDateString() ?? now('Asia/Manila')->toDateString();
        $this->drFile = null;
        $this->siNumber = (string) ($po->si_number ?? '');
        $this->siDate = $po->si_date?->toDateString() ?? now('Asia/Manila')->toDateString();
        $this->siFile = null;
        $this->acceptanceType = 'COMPLETE';
        $this->partialRemarks = '';
        $this->iarDate = now('Asia/Manila')->toDateString();
        $this->inspectionRemarks = '';
        $this->acceptanceRemarks = '';
        $this->qualityRating = null;
        $this->showServeModal = false;
        $this->showDetailsModal = false;
        $this->showCreateSelectModal = false;
        $this->showDeliveryModal = true;
    }

    public function submitDeliveryAndIar(DeliveryAndIarService $service): void
    {
        if (!$this->canRecordDelivery()) {
            abort(403);
        }

        $rules = [
            'siNumber' => 'required|string|max:100',
            'siDate' => 'required|date',
            'siFile' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ];

        if (!$this->activeIsFood) {
            $rules['drNumber'] = 'required|string|max:100';
            $rules['drDate'] = 'required|date';
            $rules['drFile'] = 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240';
            $rules['iarDate'] = 'required|date';
            $rules['acceptanceType'] = 'required|in:COMPLETE,PARTIAL';
            $rules['partialRemarks'] = 'nullable|string|max:255';
        }

        $this->validate($rules, [
            'drNumber.required' => 'Delivery Receipt (D.R.) No. is required for non-food deliveries.',
            'siNumber.required' => 'Sales Invoice (S.I.) No. is required.',
        ]);

        try {
            $po = PurchaseOrder::findOrFail($this->activePoId);
            $result = $service->recordDeliveryAndGenerateIar(
                $po,
                auth()->user(),
                [
                    'dr_number' => $this->drNumber,
                    'dr_date' => $this->drDate,
                    'si_number' => $this->siNumber,
                    'si_date' => $this->siDate,
                    'iar_date' => $this->iarDate,
                    'acceptance_type' => $this->acceptanceType,
                    'partial_remarks' => $this->partialRemarks,
                    'inspection_remarks' => $this->inspectionRemarks,
                    'acceptance_remarks' => $this->acceptanceRemarks,
                    'quality_rating' => $this->qualityRating,
                ],
                $this->drFile,
                $this->siFile
            );

            $this->closeModals();
            if ($result['skipped_iar_for_food']) {
                $this->successMessage = "Food/Catering delivery recorded for {$result['po']->po_number} (S.I. {$result['po']->si_number}). No IAR/DR required.";
            } else {
                $iar = $result['iar'];
                $this->successMessage = "Delivery recorded and IAR {$iar->iar_number} generated for {$result['po']->po_number}!";
                $this->dispatch('open-pdf', url: route('procurement.iar.pdf', $iar->id));
            }
            $this->dispatch('sidebar-badges-updated');
        } catch (\Throwable $e) {
            $this->addError('siNumber', $e->getMessage());
        }
    }

    public function runAlertCheckNow(DeliveryAndIarService $service): void
    {
        if (!$this->canManageOrders()) {
            abort(403);
        }

        $count = $service->checkAndSendDeliveryAlerts();
        $this->successMessage = $count > 0
            ? "Auto-alert dispatched for {$count} order(s) due within 3 days or overdue."
            : 'All active deliveries checked — no new 3-day deadline alerts pending.';
    }

    public function closeModals(): void
    {
        $this->showServeModal = false;
        $this->showDeliveryModal = false;
        $this->showDetailsModal = false;
        $this->showCreateSelectModal = false;
        $this->activePoId = null;
        $this->viewingPoId = null;
        $this->drFile = null;
        $this->siFile = null;
        $this->resetValidation();
    }

    protected function assertCanViewOrder(PurchaseOrder $po): void
    {
        if ($this->canViewAllOffices()) {
            return;
        }

        $user = auth()->user();
        $userOfficeId = $user?->office_id ?: $user?->employee?->office_id;
        $folder = $po->folder;

        if ($folder && (int) $folder->created_by_id === (int) $user?->id) {
            return;
        }

        if ($folder && $userOfficeId && (int) $folder->office_id === (int) $userOfficeId) {
            return;
        }

        abort(403, 'Access Denied: You can only view orders belonging to your own office.');
    }

    /**
     * Awarded PRs eligible for creating a new PO or JO matching $this->orderType.
     */
    protected function getEligiblePrsForOrderCreation(): \Illuminate\Support\Collection
    {
        if (!$this->canManageOrders() || !$this->showCreateSelectModal) {
            return collect();
        }

        $term = mb_strtolower(trim($this->createPrSearch));

        return ProcurementFolder::with(['office.parent', 'quotations.supplier', 'quotations.items', 'purchaseOrders', 'prItems'])
            ->whereIn('status', ['AWARDED', 'PO_RELEASED'])
            ->where(function ($q) {
                $q->whereNull('request_type')
                    ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
            })
            ->when($term !== '', function ($q) use ($term) {
                $like = "%{$term}%";
                $q->where(function ($sub) use ($like) {
                    $sub->where(DB::raw("LOWER(COALESCE(pr_number, ''))"), 'like', $like)
                        ->orWhere(DB::raw("LOWER(COALESCE(tracking_number, ''))"), 'like', $like)
                        ->orWhere(DB::raw("LOWER(COALESCE(overall_purpose, ''))"), 'like', $like);
                });
            })
            ->orderByDesc('updated_at')
            ->get()
            ->filter(function (ProcurementFolder $folder) {
                if ($folder->order_document_type !== $this->orderType) {
                    return false;
                }

                $awards = $folder->winningSupplierAwards();
                if ($awards->isEmpty()) {
                    return false;
                }

                $issuedSupIds = $folder->purchaseOrders
                    ->where('status', 'ISSUED')
                    ->where('order_type', $this->orderType)
                    ->pluck('supplier_id')
                    ->filter()
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $hasPendingAwardSupplier = $awards->keys()->contains(fn ($supId) => !in_array((string) $supId, $issuedSupIds, true));
                $hasReservedOrder = $folder->purchaseOrders->contains(fn ($po) => $po->isReserved());

                return $hasPendingAwardSupplier || $hasReservedOrder;
            })
            ->values();
    }

    public function render()
    {
        $user = auth()->user();
        $canViewAll = $this->canViewAllOffices();
        $canManage = $this->canManageOrders();
        $userOfficeId = $user->office_id ?: $user->employee?->office_id;

        $today = now('Asia/Manila')->startOfDay();
        $thresholdDate = $today->copy()->addDays(3)->toDateString();

        $applyOfficeScope = function ($q) use ($canViewAll, $user, $userOfficeId) {
            if ($canViewAll) {
                return;
            }

            $q->whereHas('folder', function ($fq) use ($user, $userOfficeId) {
                if ($userOfficeId) {
                    $fq->where('office_id', $userOfficeId);
                } else {
                    $fq->where('created_by_id', $user->id);
                }
            });
        };

        $query = PurchaseOrder::with([
            'folder.office.parent',
            'folder.creator',
            'supplier',
            'latestIar',
            'servedBy',
            'reservedBy',
        ])
            ->where('order_type', $this->orderType)
            ->whereIn('status', ['ISSUED', 'RESERVED']);

        $applyOfficeScope($query);

        if ($canViewAll && $this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $query->whereHas('folder', fn ($fq) => $fq->where('office_id', (int) $this->officeFilter));
        }

        if ($canViewAll && $this->originFilter === 'regional') {
            $query->whereHas('folder.office', function ($oq) {
                $oq->where(DB::raw("LOWER(COALESCE(acronym, ''))"), 'not like', 'lhio%')
                    ->where(DB::raw("LOWER(COALESCE(name, ''))"), 'not like', '%local health insurance office%');
            });
        } elseif ($canViewAll && $this->originFilter === 'lhio') {
            $query->whereHas('folder.office', function ($oq) {
                $oq->where(DB::raw("LOWER(COALESCE(acronym, ''))"), 'like', 'lhio%')
                    ->orWhere(DB::raw("LOWER(COALESCE(name, ''))"), 'like', '%local health insurance office%');
            });
        }

        if ($this->statusFilter === 'reserved') {
            $query->where('status', 'RESERVED');
        } elseif ($this->statusFilter === 'in_routing') {
            $query->where('status', 'ISSUED')
                ->whereNotIn('routing_status', ['PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT']);
        } elseif ($this->statusFilter === 'awaiting_serve') {
            $query->where('status', 'ISSUED')
                ->whereIn('routing_status', ['PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT'])
                ->whereIn('delivery_status', ['PENDING_APPROVAL', 'PENDING_FORWARD', 'FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER', 'FORWARDED_TO_LHIO_END_USER', 'RECEIVED_BY_LHIO_END_USER']);
        } elseif ($this->statusFilter === 'monitoring') {
            $query->where('status', 'ISSUED')
                ->where('delivery_status', 'SERVED_TO_SUPPLIER');
        } elseif ($this->statusFilter === 'due_soon') {
            $query->where('status', 'ISSUED')
                ->where('delivery_status', 'SERVED_TO_SUPPLIER')
                ->whereNotNull('delivery_due_date')
                ->whereDate('delivery_due_date', '<=', $thresholdDate);
        } elseif ($this->statusFilter === 'delivered') {
            $query->where('status', 'ISSUED')
                ->whereIn('delivery_status', ['DELIVERED', 'PARTIALLY_DELIVERED']);
        }

        if (trim($this->search) !== '') {
            $term = '%' . mb_strtolower(trim($this->search)) . '%';
            $query->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(po_number)'), 'like', $term)
                    ->orWhere(DB::raw("LOWER(COALESCE(obligation_number, ''))"), 'like', $term)
                    ->orWhere(DB::raw("LOWER(COALESCE(dr_number, ''))"), 'like', $term)
                    ->orWhere(DB::raw("LOWER(COALESCE(si_number, ''))"), 'like', $term)
                    ->orWhere(DB::raw("LOWER(COALESCE(purpose, ''))"), 'like', $term)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where(DB::raw('LOWER(name)'), 'like', $term))
                    ->orWhereHas('folder', fn ($fq) => $fq
                        ->where(DB::raw("LOWER(COALESCE(pr_number, ''))"), 'like', $term)
                        ->orWhere(DB::raw("LOWER(COALESCE(overall_purpose, ''))"), 'like', $term));
            });
        }

        $orders = $query->orderByRaw("CASE
            WHEN status = 'ISSUED' AND delivery_status = 'SERVED_TO_SUPPLIER' AND delivery_due_date IS NOT NULL THEN 0
            WHEN status = 'ISSUED' AND routing_status IN ('PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT') AND delivery_status != 'DELIVERED' THEN 1
            WHEN status = 'ISSUED' THEN 2
            ELSE 3
        END ASC")
            ->orderBy('delivery_due_date', 'asc')
            ->orderByDesc('created_at')
            ->paginate(12);

        $base = PurchaseOrder::where('order_type', $this->orderType)->where('status', 'ISSUED');
        $applyOfficeScope($base);

        $reservedBase = PurchaseOrder::where('order_type', $this->orderType)->where('status', 'RESERVED');
        $applyOfficeScope($reservedBase);

        $kpis = [
            'in_routing' => (clone $base)
                ->whereNotIn('routing_status', ['PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT'])
                ->count() + (clone $reservedBase)->count(),
            'awaiting_serve' => (clone $base)
                ->whereIn('routing_status', ['PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT'])
                ->whereIn('delivery_status', ['PENDING_APPROVAL', 'PENDING_FORWARD', 'FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER', 'FORWARDED_TO_LHIO_END_USER', 'RECEIVED_BY_LHIO_END_USER'])
                ->count(),
            'due_soon' => (clone $base)
                ->where('delivery_status', 'SERVED_TO_SUPPLIER')
                ->whereNotNull('delivery_due_date')
                ->whereDate('delivery_due_date', '<=', $thresholdDate)
                ->count(),
            'delivered' => (clone $base)
                ->whereIn('delivery_status', ['DELIVERED', 'PARTIALLY_DELIVERED'])
                ->count(),
        ];

        $viewingPo = ($this->showDetailsModal && $this->viewingPoId)
            ? PurchaseOrder::with([
                'folder.office.parent',
                'folder.prItems',
                'folder.logs.actor',
                'supplier',
                'latestIar',
                'cuStampedBy',
                'budgetSignedBy',
                'msdSignedBy',
                'rvpSignedBy',
                'generatedBy',
                'reservedBy',
                'servedBy',
                'deliveryRecordedBy',
            ])->find($this->viewingPoId)
            : null;

        $readyToCreateCount = $canManage
            ? ProcurementFolder::whereIn('status', ['AWARDED'])
                ->where(function ($q) {
                    $q->whereNull('request_type')
                        ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
                })
                ->get(['id', 'procurement_category', 'request_type'])
                ->filter(fn ($f) => $f->order_document_type === $this->orderType)
                ->count()
            : 0;

        $officeOptions = $canViewAll
            ? ['all' => 'All Offices'] + Office::orderBy('name')->get(['id', 'name', 'acronym'])->mapWithKeys(fn ($o) => [
                (string) $o->id => ($o->acronym ? "{$o->acronym} — {$o->name}" : $o->name),
            ])->all()
            : [];

        return view('livewire.procurement.order-management-portal', [
            'orders' => $orders,
            'kpis' => $kpis,
            'isJo' => $this->orderType === 'JO',
            'docLabel' => $this->orderType === 'JO' ? 'Job Order' : 'Purchase Order',
            'docPlural' => $this->orderType === 'JO' ? 'Job Orders' : 'Purchase Orders',
            'canManageOrders' => $canManage,
            'canViewAllOffices' => $canViewAll,
            'canRecordDelivery' => $this->canRecordDelivery(),
            'isAdminOrProc' => $user->hasAnyRole(['System Admin', 'Procurement Officer']),
            'officeOptions' => $officeOptions,
            'eligiblePrs' => $this->getEligiblePrsForOrderCreation(),
            'readyToCreateCount' => $readyToCreateCount,
            'viewingPo' => $viewingPo,
            'userOfficeLabel' => $user->office?->acronym ?: ($user->office?->name ?: ($user->employee?->office?->name ?? 'Your Office')),
        ]);
    }
}
