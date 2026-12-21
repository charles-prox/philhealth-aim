<?php

use App\Models\PurchaseOrder;
use App\Services\DeliveryAndIarService;
use App\Services\SignatoryService;
use App\Services\TransmittalService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $search = '';
    public string $statusFilter = 'all';
    public ?string $successMessage = null;
    public ?string $errorMessage = null;

    // Modal 1: Mark Served to Supplier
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
        $user = auth()->user();
        $gsuHeadId = SignatoryService::getGsuHeadSignatory();
        $allowed = $user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Canvasser',
            'Regional Canvasser',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
        ]) || ($gsuHeadId && $user->employee_id === $gsuHeadId);

        if (!$allowed) {
            abort(403, 'Unauthorized access to PO Delivery & IAR Monitor.');
        }

        // Auto-scan for POs within 3 days of max delivery deadline (rate-limited to every 15 mins)
        if (Cache::add('aim_po_delivery_alert_scan', true, now()->addMinutes(15))) {
            $deliveryService->checkAndSendDeliveryAlerts();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function forwardPoToCanvasser(string $poId, TransmittalService $transmittalService): void
    {
        $this->errorMessage = null;
        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = 'Your account must be linked to an Employee record to forward a PO.';
            return;
        }

        try {
            $po = PurchaseOrder::with('folder')->findOrFail($poId);
            $transmittal = $transmittalService->createBulkTransmittal(
                [$po->folder_id],
                'PO_TO_CANVASSER',
                $actor->id,
                "Forwarded approved {$po->order_type} {$po->po_number} to Official Canvasser for serving to supplier."
            );

            $this->successMessage = "Transmittal {$transmittal->transmittal_number} created — {$po->order_type} {$po->po_number} forwarded to Canvasser.";
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openServeModal(string $poId): void
    {
        $po = PurchaseOrder::with(['supplier', 'folder'])->findOrFail($poId);
        $this->resetValidation();
        $this->activePoId = $po->id;
        $this->activePoNumber = (string) $po->po_number;
        $this->activeSupplierName = (string) ($po->supplier?->name ?? 'Supplier');
        $this->activeDeliveryPeriod = (string) ($po->delivery_period ?: '15 days');
        $this->supplierReceivedDate = now('Asia/Manila')->toDateString();
        $this->supplierReceiverName = '';
        $this->showDeliveryModal = false;
        $this->showServeModal = true;
    }

    public function submitServeToSupplier(DeliveryAndIarService $service): void
    {
        $this->validate([
            'supplierReceivedDate' => 'required|date',
            'supplierReceiverName' => 'nullable|string|max:150',
        ], [
            'supplierReceivedDate.required' => 'Please enter the date the supplier received the PO/JO.',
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
            $this->successMessage = "{$updated->order_type} {$updated->po_number} marked as served to supplier. Delivery countdown active (Due: " . $updated->delivery_due_date?->format('M d, Y') . ').';
            $this->dispatch('sidebar-badges-updated');
        } catch (\Throwable $e) {
            $this->addError('supplierReceivedDate', $e->getMessage());
        }
    }

    public function openDeliveryModal(string $poId): void
    {
        $po = PurchaseOrder::with(['supplier', 'folder'])->findOrFail($poId);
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
        $this->showDeliveryModal = true;
    }

    public function submitDeliveryAndIar(DeliveryAndIarService $service): void
    {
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

    public function closeModals(): void
    {
        $this->showServeModal = false;
        $this->showDeliveryModal = false;
        $this->activePoId = null;
        $this->drFile = null;
        $this->siFile = null;
        $this->resetValidation();
    }

    public function runAlertCheckNow(DeliveryAndIarService $service): void
    {
        $count = $service->checkAndSendDeliveryAlerts();
        $this->successMessage = $count > 0
            ? "Auto-alert dispatched for {$count} PO(s) due within 3 days or overdue."
            : 'All active deliveries checked — no new 3-day deadline alerts pending.';
    }

    public function with(): array
    {
        $today = now('Asia/Manila')->startOfDay();
        $thresholdDate = $today->copy()->addDays(3)->toDateString();

        $query = PurchaseOrder::with(['folder.office', 'supplier', 'latestIar', 'servedBy'])
            ->where('status', 'ISSUED');

        if ($this->statusFilter === 'awaiting_serve') {
            $query->whereIn('delivery_status', ['PENDING_FORWARD', 'FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER']);
        } elseif ($this->statusFilter === 'monitoring') {
            $query->where('delivery_status', 'SERVED_TO_SUPPLIER');
        } elseif ($this->statusFilter === 'due_soon') {
            $query->where('delivery_status', 'SERVED_TO_SUPPLIER')
                ->whereNotNull('delivery_due_date')
                ->whereDate('delivery_due_date', '<=', $thresholdDate);
        } elseif ($this->statusFilter === 'delivered') {
            $query->whereIn('delivery_status', ['DELIVERED', 'PARTIALLY_DELIVERED']);
        }

        if (trim($this->search) !== '') {
            $term = '%' . mb_strtolower(trim($this->search)) . '%';
            $query->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(po_number)'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(dr_number, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(si_number, \'\'))'), 'like', $term)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where(DB::raw('LOWER(name)'), 'like', $term))
                    ->orWhereHas('folder', fn ($fq) => $fq
                        ->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', $term)
                        ->orWhere(DB::raw('LOWER(COALESCE(overall_purpose, \'\'))'), 'like', $term));
            });
        }

        $orders = $query->orderByRaw("CASE
            WHEN delivery_status = 'SERVED_TO_SUPPLIER' AND delivery_due_date IS NOT NULL THEN 0
            WHEN delivery_status IN ('RECEIVED_BY_CANVASSER', 'FORWARDED_TO_CANVASSER', 'PENDING_FORWARD') THEN 1
            ELSE 2
        END ASC")
            ->orderBy('delivery_due_date', 'asc')
            ->orderByDesc('created_at')
            ->paginate(12);

        $base = PurchaseOrder::where('status', 'ISSUED');
        $kpis = [
            'awaiting_serve' => (clone $base)->whereIn('delivery_status', ['PENDING_FORWARD', 'FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER'])->count(),
            'monitoring' => (clone $base)->where('delivery_status', 'SERVED_TO_SUPPLIER')->count(),
            'due_soon' => (clone $base)->where('delivery_status', 'SERVED_TO_SUPPLIER')->whereNotNull('delivery_due_date')->whereDate('delivery_due_date', '<=', $thresholdDate)->count(),
            'delivered' => (clone $base)->whereIn('delivery_status', ['DELIVERED', 'PARTIALLY_DELIVERED'])->count(),
        ];

        $user = auth()->user();

        return [
            'orders' => $orders,
            'kpis' => $kpis,
            'canForwardPo' => $user->hasAnyRole(['System Admin', 'Procurement Officer']),
            'canServePo' => $user->hasAnyRole(['System Admin', 'Procurement Officer', 'Canvasser', 'Regional Canvasser']),
            'canRecordDelivery' => $user->hasAnyRole([
                'System Admin',
                'Procurement Officer',
                'Inventory Manager',
                'Inspection Committee Chairman',
                'Inspection Committee Member',
                'Canvasser',
                'Regional Canvasser',
            ]),
        ];
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-5">
    @section('header_title', 'PO Deliveries & IAR Monitor')

    {{-- Flash Feedback --}}
    @if($successMessage)
        <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold shadow-sm">
            <x-icon name="check_circle" class="text-[18px] shrink-0" />
            <span>{{ $successMessage }}</span>
            <button wire:click="$set('successMessage', null)" class="ml-auto text-emerald-700 hover:text-emerald-950"><x-icon name="close" class="text-[16px]" /></button>
        </div>
    @endif
    @if($errorMessage)
        <div class="flex items-center gap-3 px-4 py-3 bg-red-50 border border-red-200 text-[#ba1a1a] rounded-xl text-xs font-bold shadow-sm">
            <x-icon name="error" class="text-[18px] shrink-0" />
            <span>{{ $errorMessage }}</span>
            <button wire:click="$set('errorMessage', null)" class="ml-auto text-[#ba1a1a]"><x-icon name="close" class="text-[16px]" /></button>
        </div>
    @endif

    {{-- Minimal Standard KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <x-kpi-card label="Awaiting Serving" :value="$kpis['awaiting_serve']" icon="send" color="navy" sub="To Canvasser / Supplier" />
        <x-kpi-card label="In Delivery (Aging)" :value="$kpis['monitoring']" icon="local_shipping" color="teal" sub="Served to Supplier" />
        <x-kpi-card label="Due ≤ 3 Days / Overdue" :value="$kpis['due_soon']" icon="warning" color="red" sub="Auto-alert threshold" />
        <x-kpi-card label="Delivered & IAR" :value="$kpis['delivered']" icon="fact_check" color="emerald" sub="DR / S.I. recorded" />
    </div>

    {{-- Toolbar --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[260px]">
            <div class="relative flex-1 max-w-sm">
                <x-icon name="search" class="text-[18px] text-[#43474f]/60 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search PO/JO No., PR No., Supplier, DR, S.I..."
                       class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
            </div>

            <div class="w-52">
                <x-form-select
                    wire:model.live="statusFilter"
                    size="sm"
                    :options="[
                        'all' => 'All Issued POs / JOs',
                        'awaiting_serve' => 'Awaiting Serving',
                        'monitoring' => 'In Delivery (Monitoring)',
                        'due_soon' => 'Due ≤ 3 Days / Overdue',
                        'delivered' => 'Delivered / IAR Ready',
                    ]"
                />
            </div>
        </div>

        @if($canForwardPo)
            <x-secondary-button wire:click="runAlertCheckNow" class="text-xs">
                <x-icon name="notifications" class="text-[15px]" />
                <span>Check 3-Day Alerts</span>
            </x-secondary-button>
        @endif
    </div>

    {{-- Delivery & IAR Table --}}
    <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div wire:loading.delay.short class="p-4">
            <x-skeleton variant="table" :rows="5" />
        </div>

        <div wire:loading.remove class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#f4f3f8] border-b border-[#c3c6d1] text-[10px] font-bold uppercase tracking-wider text-[#001e40]">
                        <th class="px-4 py-3">PO / JO &amp; PR</th>
                        <th class="px-4 py-3">Supplier &amp; Purpose</th>
                        <th class="px-4 py-3">Serving &amp; Delivery Aging</th>
                        <th class="px-4 py-3">DR / Invoice / IAR</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eeedf2] text-xs">
                    @forelse($orders as $po)
                        @php
                            $folder = $po->folder;
                            $isFood = (bool) $folder?->isFoodCategory();
                            $remaining = $po->delivery_days_remaining;
                            $aging = $po->delivery_aging_days;
                            $iar = $po->latestIar;
                        @endphp
                        <tr class="hover:bg-[#f9f9fe] transition-colors">
                            <td class="px-4 py-3 align-top">
                                <div class="font-mono font-bold text-[#001e40]">{{ $po->po_number }}</div>
                                <div class="text-[10px] text-[#43474f] mt-0.5">
                                    PR: <span class="font-semibold">{{ $folder?->pr_number ?: $folder?->tracking_number }}</span>
                                </div>
                                <div class="text-[10px] font-semibold text-[#001e40]/80 mt-0.5">
                                    ₱{{ number_format((float) $po->total_amount, 2) }}
                                </div>
                            </td>

                            <td class="px-4 py-3 align-top max-w-[280px]">
                                <div class="font-bold text-[#1a1c1f] truncate">{{ $po->supplier?->name ?? '—' }}</div>
                                <div class="text-[11px] text-[#43474f] line-clamp-2 mt-0.5">{{ $folder?->overall_purpose }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-[#eeedf2] text-[#43474f] text-[9px] font-bold">
                                        {{ $folder?->office?->acronym ?? $folder?->requesting_unit ?? 'Office' }}
                                    </span>
                                    @if($isFood)
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[9px] font-bold">
                                            <x-icon name="restaurant" class="text-[11px]" />
                                            Food · No IAR/DR
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3 align-top">
                                @if($po->delivery_status === 'PENDING_FORWARD')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold">
                                        Pending Forward to Canvasser
                                    </span>
                                @elseif($po->delivery_status === 'FORWARDED_TO_CANVASSER')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-50 text-blue-800 border border-blue-200 text-[10px] font-bold">
                                        Forwarded to Canvasser
                                    </span>
                                    <div class="text-[10px] text-[#43474f] mt-1">Awaiting Canvasser receipt on Transmittals</div>
                                @elseif($po->delivery_status === 'RECEIVED_BY_CANVASSER')
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-bold">
                                        With Canvasser · Ready to Serve
                                    </span>
                                    <div class="text-[10px] text-[#43474f] mt-1">Term: {{ $po->delivery_period ?: '15 days' }}</div>
                                @elseif($po->delivery_status === 'SERVED_TO_SUPPLIER')
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @if($remaining !== null && $remaining < 0)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-100 text-[#ba1a1a] border border-red-300 text-[10px] font-extrabold">
                                                <x-icon name="warning" class="text-[12px]" />
                                                Overdue by {{ abs($remaining) }}d
                                            </span>
                                        @elseif($remaining !== null && $remaining <= 3)
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-extrabold">
                                                <x-icon name="schedule" class="text-[12px]" />
                                                {{ $remaining === 0 ? 'Due TODAY' : "Due in {$remaining}d" }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-bold">
                                                In Delivery · {{ $remaining }}d left
                                            </span>
                                        @endif
                                        @if($po->delivery_alert_sent_at)
                                            <span title="Auto-alert sent {{ $po->delivery_alert_sent_at->timezone('Asia/Manila')->format('M d, g:i A') }}" class="text-[9px] font-bold text-[#ba1a1a]">
                                                Alert Sent
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-[#43474f] mt-1">
                                        Served: <strong>{{ $po->supplier_received_at?->format('M d, Y') }}</strong>
                                        @if($aging !== null)
                                            · Aging: <strong>{{ $aging }}d / {{ $po->delivery_max_days ?? 15 }}d</strong>
                                        @endif
                                    </div>
                                    <div class="text-[10px] text-[#43474f]">
                                        Max Due: <strong>{{ $po->delivery_due_date?->format('M d, Y') }}</strong>
                                    </div>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                        <x-icon name="check_circle" class="text-[12px]" />
                                        {{ $po->delivery_status === 'PARTIALLY_DELIVERED' ? 'Partially Delivered' : 'Delivered' }}
                                    </span>
                                    <div class="text-[10px] text-[#43474f] mt-1">
                                        {{ $po->delivered_at?->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top text-[11px] text-[#43474f]">
                                @if($isFood)
                                    <div><span class="font-semibold">S.I.:</span> {{ $po->si_number ?: '—' }}</div>
                                    <div class="text-[10px] text-amber-800 mt-0.5">IAR &amp; DR exempt (Food)</div>
                                @else
                                    <div><span class="font-semibold">D.R.:</span> {{ $po->dr_number ?: '—' }}</div>
                                    <div><span class="font-semibold">S.I.:</span> {{ $po->si_number ?: '—' }}</div>
                                    @if($iar)
                                        <div class="mt-0.5 text-emerald-800 font-bold">IAR: {{ $iar->iar_number }}</div>
                                    @endif
                                @endif
                            </td>

                            <td class="px-4 py-3 align-top text-right">
                                <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                    @if($canForwardPo && $po->delivery_status === 'PENDING_FORWARD')
                                        <button type="button"
                                                wire:click="forwardPoToCanvasser('{{ $po->id }}')"
                                                class="px-2.5 py-1.5 rounded-lg bg-[#001e40] text-white text-[10px] font-bold hover:bg-[#1f477b] inline-flex items-center gap-1">
                                            <x-icon name="send" class="text-[13px]" />
                                            Forward to Canvasser
                                        </button>
                                    @endif

                                    @if($canServePo && in_array($po->delivery_status, ['PENDING_FORWARD', 'FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER'], true))
                                        <button type="button"
                                                wire:click="openServeModal('{{ $po->id }}')"
                                                class="px-2.5 py-1.5 rounded-lg bg-teal-700 text-white text-[10px] font-bold hover:bg-teal-800 inline-flex items-center gap-1">
                                            <x-icon name="local_shipping" class="text-[13px]" />
                                            Mark Served
                                        </button>
                                    @endif

                                    @if($canRecordDelivery && in_array($po->delivery_status, ['SERVED_TO_SUPPLIER', 'PARTIALLY_DELIVERED'], true))
                                        <button type="button"
                                                wire:click="openDeliveryModal('{{ $po->id }}')"
                                                class="px-2.5 py-1.5 rounded-lg bg-emerald-700 text-white text-[10px] font-bold hover:bg-emerald-800 inline-flex items-center gap-1">
                                            <x-icon name="fact_check" class="text-[13px]" />
                                            {{ $isFood ? 'Record Invoice' : 'Receive Delivery & IAR' }}
                                        </button>
                                    @endif

                                    @if($iar)
                                        <a href="{{ route('procurement.iar.pdf', $iar->id) }}" target="_blank"
                                           class="px-2.5 py-1.5 rounded-lg bg-[#f4f3f8] border border-[#c3c6d1] text-[#001e40] text-[10px] font-bold hover:bg-[#eeedf2] inline-flex items-center gap-1">
                                            <x-icon name="print" class="text-[13px]" />
                                            Print IAR
                                        </a>
                                    @endif

                                    <a href="{{ route('procurement.po-jo.pdf', ['folder' => $po->folder_id, 'po' => $po->id]) }}" target="_blank"
                                       title="Print PO/JO"
                                       class="p-1.5 rounded-lg border border-[#c3c6d1] text-[#43474f] hover:text-[#001e40] hover:bg-[#f4f3f8]">
                                        <x-icon name="receipt_long" class="text-[15px]" />
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-xs text-[#43474f]/70 italic">
                                No issued Purchase Orders or Job Orders match this filter yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="px-4 py-3 border-t border-[#eeedf2]">
                <x-pagination :paginator="$orders" />
            </div>
        @endif
    </div>

    {{-- Modal 1: Mark PO Served to Supplier --}}
    @if($showServeModal)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm">
                <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden">
                    <div class="px-5 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold">Mark PO / JO Served to Supplier</h3>
                            <p class="text-[11px] text-white/75">{{ $activePoNumber }} · {{ $activeSupplierName }}</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white"><x-icon name="close" class="text-[20px]" /></button>
                    </div>
                    <form wire:submit.prevent="submitServeToSupplier" class="p-5 space-y-4">
                        <div class="p-3 rounded-xl bg-[#f4f3f8] border border-[#eeedf2] text-[11px] text-[#43474f]">
                            Delivery term on PO: <strong class="text-[#001e40]">{{ $activeDeliveryPeriod }}</strong>.
                            Auto-alerts will be sent to the <strong>Procurement Officer, System Admin, and GSU Head</strong> 3 days before the max delivery deadline.
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Date Received by Supplier <span class="text-[#ba1a1a]">*</span></label>
                            <input type="date" wire:model="supplierReceivedDate" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                            @error('supplierReceivedDate') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Supplier Representative Name (Optional)</label>
                            <input type="text" wire:model="supplierReceiverName" placeholder="Name of supplier personnel who signed receipt" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                            <x-secondary-button type="button" wire:click="closeModals">Cancel</x-secondary-button>
                            <x-primary-button type="submit">Confirm Served &amp; Start Aging</x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        @endteleport
    @endif

    {{-- Modal 2: Record Delivery (DR & Invoice) & Generate IAR --}}
    @if($showDeliveryModal)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm">
                <div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden max-h-[90vh] flex flex-col">
                    <div class="px-5 py-4 bg-gradient-to-r from-emerald-800 to-teal-700 text-white flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-sm font-bold">{{ $activeIsFood ? 'Record Food / Catering Delivery (Invoice Only)' : 'Record Delivery & Generate IAR' }}</h3>
                            <p class="text-[11px] text-white/80">{{ $activePoNumber }} · {{ $activeSupplierName }}</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white"><x-icon name="close" class="text-[20px]" /></button>
                    </div>
                    <form wire:submit.prevent="submitDeliveryAndIar" class="p-5 space-y-4 overflow-y-auto">
                        @if($activeIsFood)
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-start gap-2">
                                <x-icon name="restaurant" class="text-[18px] shrink-0 mt-0.5" />
                                <span><strong>Food / Catering Rule:</strong> Inspection and Acceptance Report (IAR) and Delivery Receipt (D.R.) are not required. Record the Sales Invoice / Official Receipt below.</span>
                            </div>
                        @else
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">D.R. No. (Delivery Receipt) <span class="text-[#ba1a1a]">*</span></label>
                                    <input type="text" wire:model="drNumber" placeholder="e.g. 19890" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                    @error('drNumber') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">D.R. Date <span class="text-[#ba1a1a]">*</span></label>
                                    <input type="date" wire:model="drDate" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                    @error('drDate') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#001e40] mb-1">Upload Scanned D.R. (PDF/Image, optional)</label>
                                <input type="file" wire:model="drFile" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-[#43474f]" />
                            </div>
                        @endif

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-[#001e40] mb-1">S.I. No. (Sales Invoice / OR) <span class="text-[#ba1a1a]">*</span></label>
                                <input type="text" wire:model="siNumber" placeholder="e.g. 1230" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                @error('siNumber') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#001e40] mb-1">S.I. Date <span class="text-[#ba1a1a]">*</span></label>
                                <input type="date" wire:model="siDate" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                @error('siDate') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Upload Scanned Sales Invoice (PDF/Image, optional)</label>
                            <input type="file" wire:model="siFile" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-[#43474f]" />
                        </div>

                        @if(!$activeIsFood)
                            <div class="pt-3 border-t border-[#eeedf2] grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">IAR Date <span class="text-[#ba1a1a]">*</span></label>
                                    <input type="date" wire:model="iarDate" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">Acceptance Status</label>
                                    <x-form-select
                                        wire:model="acceptanceType"
                                        size="sm"
                                        :options="[
                                            'COMPLETE' => 'Complete Delivery',
                                            'PARTIAL' => 'Partial Delivery',
                                        ]"
                                    />
                                </div>
                            </div>

                            @if($acceptanceType === 'PARTIAL')
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">Partial Quantity / Notes</label>
                                    <input type="text" wire:model="partialRemarks" placeholder="Specify delivered quantities" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                </div>
                            @endif

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">Inspection Remarks (Optional)</label>
                                    <input type="text" wire:model="inspectionRemarks" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-[#001e40] mb-1">Acceptance Remarks (Optional)</label>
                                    <input type="text" wire:model="acceptanceRemarks" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                                </div>
                            </div>
                        @endif

                        <div class="flex justify-end gap-2 pt-3 border-t border-[#eeedf2]">
                            <x-secondary-button type="button" wire:click="closeModals">Cancel</x-secondary-button>
                            <x-primary-button type="submit">
                                {{ $activeIsFood ? 'Save Food Delivery (Invoice)' : 'Save Delivery & Generate IAR PDF' }}
                            </x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        @endteleport
    @endif
</div>
