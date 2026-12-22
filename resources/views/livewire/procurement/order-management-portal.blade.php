<div class="p-container-padding bg-background flex flex-col gap-5"
     x-on:open-pdf.window="window.open($event.detail.url, '_blank')">

    @section('header_title', $isCreatingOrEditingOrder ? (($wizardPoId ? 'Edit ' : 'Create ') . $docLabel) : $docPlural)

    @push('header_actions')
        @if($isCreatingOrEditingOrder)
            <x-secondary-button type="button" icon="arrow_back" wire:click="onPoCancelled">
                Back to {{ $docPlural }}
            </x-secondary-button>
        @endif
    @endpush

    @if($isCreatingOrEditingOrder && $wizardFolderId)
        @livewire('procurement.po-jo-creation-wizard', [
            'folderId' => $wizardFolderId,
            'supplierId' => $wizardSupplierId,
            'poId' => $wizardPoId,
            'forcedOrderType' => $orderType,
        ], key('order-wizard-' . $wizardFolderId . '-' . ($wizardPoId ?: ($wizardSupplierId ?: 'new'))))
    @else
        {{-- Flash Feedback --}}
        @if($successMessage)
            <div class="flex items-center gap-3 px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-bold shadow-sm">
                <x-icon name="check_circle" class="text-[18px] shrink-0" />
                <span>{{ $successMessage }}</span>
                <button wire:click="$set('successMessage', null)" class="ml-auto text-emerald-700 hover:text-emerald-950">
                    <x-icon name="close" class="text-[16px]" />
                </button>
            </div>
        @endif
        @if($errorMessage)
            <div class="flex items-center gap-3 px-4 py-3 bg-red-50 border border-red-200 text-[#ba1a1a] rounded-xl text-xs font-bold shadow-sm">
                <x-icon name="error" class="text-[18px] shrink-0" />
                <span>{{ $errorMessage }}</span>
                <button wire:click="$set('errorMessage', null)" class="ml-auto text-[#ba1a1a]">
                    <x-icon name="close" class="text-[16px]" />
                </button>
            </div>
        @endif

        @if($canManageOrders && isset($unreservedUrgentPrs) && $unreservedUrgentPrs->isNotEmpty())
            <div class="bg-red-50 border border-red-300 border-l-4 border-l-[#ba1a1a] rounded-xl px-4 py-3 shadow-sm flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 text-[#ba1a1a]">
                        <x-icon name="warning" class="text-[18px] shrink-0" />
                        <span class="text-xs font-bold">
                            {{ $unreservedUrgentPrs->count() }} PR(s) with Past / Tomorrow Event Still Need PO/JO Reservation
                        </span>
                    </div>
                    <a href="{{ route('procurement.admin') }}" wire:navigate
                       class="text-[11px] font-bold text-[#ba1a1a] underline hover:text-red-900">
                        Open GSU Desk to Reserve &rarr;
                    </a>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    @foreach($unreservedUrgentPrs->take(6) as $urgentPr)
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-white border border-red-300 text-[11px]">
                            <span class="font-mono font-bold text-[#001e40]">{{ $urgentPr->pr_number ?: $urgentPr->tracking_number }}</span>
                            <span class="font-semibold text-[#ba1a1a]">{{ $urgentPr->event_start_date?->format('M d, Y') }}</span>
                            <span class="text-[10px] font-bold uppercase text-[#43474f]">({{ $urgentPr->order_document_type }})</span>
                        </span>
                    @endforeach
                    @if($unreservedUrgentPrs->count() > 6)
                        <span class="text-[11px] font-bold text-[#ba1a1a]">+{{ $unreservedUrgentPrs->count() - 6 }} more</span>
                    @endif
                </div>
            </div>
        @endif

        {{-- Minimal Standard KPI Strip --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 aim-stagger">
            <x-kpi-card
                label="In Routing / Reserved"
                :value="$kpis['in_routing']"
                icon="receipt_long"
                color="navy"
                sub="CU → Budget → MSD → RVP"
            />
            <x-kpi-card
                label="Approved · Awaiting Serving"
                :value="$kpis['awaiting_serve']"
                icon="send"
                color="teal"
                sub="LHIO / Non-LHIO Serving"
            />
            <x-kpi-card
                label="Due ≤ 3 Days / Overdue"
                :value="$kpis['due_soon']"
                icon="warning"
                color="red"
                sub="Call supplier to confirm"
            />
            <x-kpi-card
                label="Delivered & IAR"
                :value="$kpis['delivered']"
                icon="fact_check"
                color="emerald"
                sub="DR / S.I. recorded"
            />
        </div>

        {{-- Search, Filters & Create PO/JO Action --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[260px]">
                <div class="relative flex-1 min-w-[220px] max-w-sm">
                    <x-icon name="search" class="text-[18px] text-[#43474f]/60 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input type="text"
                           wire:model.live.debounce.300ms="search"
                           placeholder="Search {{ $orderType }} No., Obligation, PR, Supplier, DR, S.I..."
                           class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                </div>

                @if($canViewAllOffices)
                    <div class="w-48">
                        <x-form-select
                            wire:model.live="officeFilter"
                            size="sm"
                            searchable
                            icon="apartment"
                            :options="$officeOptions"
                        />
                    </div>

                    <div class="w-44">
                        <x-form-select
                            wire:model.live="originFilter"
                            size="sm"
                            icon="apartment"
                            :options="[
                                'all' => 'All Origins',
                                'regional' => 'Regional / Non-LHIO',
                                'lhio' => 'LHIO Offices',
                            ]"
                        />
                    </div>
                @endif

                <div class="w-52">
                    <x-form-select
                        wire:model.live="statusFilter"
                        size="sm"
                        :options="[
                            'all' => 'All ' . $docPlural,
                            'reserved' => 'Reserved ' . $orderType . ' Numbers',
                            'in_routing' => 'In CU/Budget/MSD/RVP Routing',
                            'awaiting_serve' => 'Approved · Awaiting Serving',
                            'monitoring' => 'In Delivery (Aging Active)',
                            'due_soon' => 'Due ≤ 3 Days / Overdue',
                            'delivered' => 'Delivered / IAR Ready',
                        ]"
                    />
                </div>
            </div>

            <div class="flex items-center gap-2">
                @if($canManageOrders)
                    <x-secondary-button type="button" size="sm" icon="notifications" wire:click="runAlertCheckNow">
                        Check 3-Day Alerts
                    </x-secondary-button>

                    <x-primary-button type="button" size="sm" icon="add" wire:click="openCreateOrderModal">
                        Create {{ $orderType }}
                        @if($readyToCreateCount > 0)
                            <span class="ml-1 px-1.5 py-0.5 rounded-full bg-white/20 text-white text-[10px] font-bold leading-none">{{ $readyToCreateCount }}</span>
                        @endif
                    </x-primary-button>
                @endif
            </div>
        </div>

        {{-- Orders Table --}}
        <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
            <div wire:loading.delay.short class="p-4">
                <x-skeleton variant="table" :rows="5" />
            </div>

            <div wire:loading.remove class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#f4f3f8] border-b border-[#c3c6d1] text-[10px] font-bold uppercase tracking-wider text-[#001e40]">
                            <th class="px-4 py-3">{{ $orderType }} &amp; Obligation No.</th>
                            <th class="px-4 py-3">Supplier, Purpose &amp; Office</th>
                            <th class="px-4 py-3 text-right">Total Amount</th>
                            <th class="px-4 py-3">Status &amp; Delivery Aging</th>
                            <th class="px-4 py-3">DR / Invoice / IAR</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eeedf2] text-xs">
                        @forelse($orders as $po)
                            @php
                                $folder = $po->folder;
                                $isLhio = (bool) $folder?->isFromLhio();
                                $isFood = (bool) $folder?->isFoodCategory();
                                $isReserved = $po->isReserved();
                                $remaining = $po->delivery_days_remaining;
                                $aging = $po->delivery_aging_days;
                                $iar = $po->latestIar;
                                $currentUser = auth()->user();
                                $canRecordReceiptHere = !$isReserved && $po->isPoApprovedForDelivery() && (
                                    $isAdminOrProc || ($isLhio && $currentUser->hasRole('Admin Designate') && ((int) $currentUser->office_id === (int) $folder?->office_id || (int) $currentUser->id === (int) $folder?->created_by_id))
                                );
                                $canEditThisOrder = $canManageOrders && (
                                    ($po->isIssued() && !$po->isPoApprovedForDelivery())
                                    || ($isReserved && $folder && in_array($folder->status, ['AWARDED', 'PO_RELEASED'], true))
                                );
                                $canForwardThisOrder = $canManageOrders
                                    && !$isReserved
                                    && $po->isPoApprovedForDelivery()
                                    && in_array($po->delivery_status, ['PENDING_APPROVAL', 'PENDING_FORWARD'], true);
                                $canReceiveDeliveryHere = $canRecordDelivery
                                    && !$isReserved
                                    && in_array($po->delivery_status, ['SERVED_TO_SUPPLIER', 'PARTIALLY_DELIVERED'], true);
                            @endphp
                            <tr class="hover:bg-[#f9f9fe] transition-colors">
                                <td class="px-4 py-3 align-top">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-mono font-bold text-[#001e40]">{{ $po->po_number }}</span>
                                        @if($isReserved)
                                            <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-800 border border-indigo-200 text-[9px] font-bold uppercase">Reserved</span>
                                        @endif
                                    </div>
                                    @if($po->obligation_number)
                                        <div class="text-[10px] font-mono text-teal-800 font-semibold mt-0.5">Ob: {{ $po->obligation_number }}</div>
                                    @endif
                                    <div class="text-[10px] text-[#43474f] mt-0.5">
                                        PR: <span class="font-semibold">{{ $folder?->pr_number ?: $folder?->tracking_number }}</span>
                                        @if($po->po_date)
                                            · {{ $po->po_date->format('M d, Y') }}
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3 align-top max-w-[280px]">
                                    <div class="font-bold text-[#1a1c1f] truncate">
                                        {{ $po->supplier?->name ?? ($isReserved ? 'Reserved ahead of AOC' : '—') }}
                                    </div>
                                    <div class="text-[11px] text-[#43474f] line-clamp-1 mt-0.5">{{ $po->purpose ?: $folder?->overall_purpose }}</div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-bold {{ $isLhio ? 'bg-indigo-50 border border-indigo-200 text-indigo-800' : 'bg-[#eeedf2] text-[#001e40]' }}">
                                            {{ $isLhio ? 'LHIO' : 'Non-LHIO / RO' }} · {{ $folder?->office?->acronym ?? $folder?->requesting_unit ?? 'Office' }}
                                        </span>
                                        @if($isFood)
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-800 text-[9px] font-bold">
                                                <x-icon name="restaurant" class="text-[11px]" />
                                                Food · No IAR/DR
                                            </span>
                                        @endif
                                    </div>
                                </td>

                                <td class="px-4 py-3 align-top text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                    {{ $isReserved && (float) $po->total_amount <= 0 ? '—' : '₱' . number_format((float) $po->total_amount, 2) }}
                                </td>

                                <td class="px-4 py-3 align-top">
                                    @if($isReserved)
                                        <x-status-badges :badges="[$po->routing_status_badge]" />
                                        @if($po->reservation_reason)
                                            <div class="text-[10px] text-[#43474f] mt-1 line-clamp-1">{{ $po->reservation_reason }}</div>
                                        @endif
                                    @elseif(!$po->isPoApprovedForDelivery())
                                        <x-status-badges :badges="[$po->routing_status_badge]" />
                                        <div class="text-[10px] text-[#43474f] mt-1">Must complete CU → Budget → MSD → RVP approval</div>
                                    @elseif(in_array($po->delivery_status, ['PENDING_APPROVAL', 'PENDING_FORWARD'], true))
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-slate-100 text-slate-800 text-[10px] font-bold">
                                            {{ $isLhio ? 'Approved · Return to LHIO End-User' : 'Approved · Forward to Canvasser' }}
                                        </span>
                                        <div class="text-[10px] text-[#43474f] mt-1">Term: {{ $po->delivery_period ?: '15 days' }}</div>
                                    @elseif(in_array($po->delivery_status, ['FORWARDED_TO_CANVASSER', 'RECEIVED_BY_CANVASSER', 'FORWARDED_TO_LHIO_END_USER', 'RECEIVED_BY_LHIO_END_USER'], true))
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-bold">
                                            {{ $isLhio ? 'With LHIO · Awaiting Supplier Ack.' : 'With Canvasser · Awaiting Signed PO' }}
                                        </span>
                                        <div class="text-[10px] text-[#43474f] mt-1">
                                            {{ $isLhio ? 'LHIO Admin Designate records supplier receipt date' : 'Return signed order to Procurement to start aging' }}
                                        </div>
                                    @elseif($po->delivery_status === 'SERVED_TO_SUPPLIER')
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @if($remaining !== null && $remaining < 0)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-100 text-[#ba1a1a] border border-red-300 text-[10px] font-extrabold">
                                                    <x-icon name="warning" class="text-[12px]" />
                                                    Overdue {{ abs($remaining) }}d — Call Supplier
                                                </span>
                                            @elseif($remaining !== null && $remaining <= 3)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-extrabold">
                                                    <x-icon name="schedule" class="text-[12px]" />
                                                    {{ $remaining === 0 ? 'Due TODAY' : "{$remaining}d left" }} — Call Supplier
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-teal-50 text-teal-800 border border-teal-200 text-[10px] font-bold">
                                                    In Delivery · {{ $remaining }}d left
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-[10px] text-[#43474f] mt-1">
                                            Ack: <strong>{{ $po->supplier_received_at?->format('M d, Y') }}</strong>
                                            @if($aging !== null)
                                                · Aging: <strong>{{ $aging }}d / {{ $po->delivery_max_days ?? 15 }}d</strong>
                                            @endif
                                        </div>
                                        <div class="text-[10px] text-[#43474f]">
                                            Due: <strong>{{ $po->delivery_due_date?->format('M d, Y') }}</strong>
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
                                    @if($isReserved)
                                        <span class="text-[#43474f]/60">—</span>
                                    @elseif($isFood)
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
                                    <div class="relative inline-block text-left"
                                         x-data="{
                                             open: false,
                                             top: 0,
                                             left: 0,
                                             place() {
                                                 const rect = this.$refs.trigger.getBoundingClientRect();
                                                 const menu = this.$refs.menu;
                                                 const menuW = menu ? (menu.offsetWidth || 240) : 240;
                                                 const menuH = menu ? (menu.offsetHeight || 220) : 220;
                                                 const pad = 12;
                                                 const gap = 6;
                                                 let top;
                                                 if (rect.bottom + gap + menuH <= window.innerHeight - pad) {
                                                     top = rect.bottom + gap;
                                                 } else if (rect.top - gap - menuH >= pad) {
                                                     top = rect.top - gap - menuH;
                                                 } else {
                                                     top = Math.max(pad, window.innerHeight - menuH - pad);
                                                 }
                                                 const left = Math.max(pad, Math.min(rect.right - menuW, window.innerWidth - menuW - pad));
                                                 this.top = top;
                                                 this.left = left;
                                             },
                                             toggle() {
                                                 this.open = !this.open;
                                                 if (this.open) {
                                                     this.place();
                                                     this.$nextTick(() => this.place());
                                                 }
                                             }
                                         }"
                                         @resize.window="if (open) place()"
                                         @scroll.window="if (open) place()">
                                        <button type="button"
                                                x-ref="trigger"
                                                @click="toggle()"
                                                class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-all inline-flex items-center justify-center"
                                                title="Actions">
                                            <x-icon name="more_vert" class="text-[20px]" />
                                        </button>

                                        <template x-teleport="body">
                                            <div x-show="open"
                                                 x-ref="menu"
                                                 @click.outside="open = false"
                                                 @keydown.escape.window="open = false"
                                                 x-transition:enter="transition ease-out duration-150"
                                                 x-transition:enter-start="opacity-0 scale-95"
                                                 x-transition:enter-end="opacity-100 scale-100"
                                                 x-transition:leave="transition ease-in duration-75"
                                                 x-transition:leave-start="opacity-100 scale-100"
                                                 x-transition:leave-end="opacity-0 scale-95"
                                                 class="fixed z-[99999] w-60 max-h-[calc(100vh-24px)] overflow-y-auto custom-scrollbar rounded-xl shadow-xl bg-white border border-[#c3c6d1]"
                                                 style="display: none;"
                                                 :style="`top: ${top}px; left: ${left}px;`"
                                                 @click="open = false">
                                                <div class="p-1.5 space-y-1 text-left">
                                                    <button type="button"
                                                            wire:click="viewOrderDetails('{{ $po->id }}')"
                                                            class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-[#f4f3f8] rounded-lg transition-all whitespace-nowrap">
                                                        <x-icon name="visibility" class="text-[18px]" />
                                                        <span>View {{ $orderType }} Details</span>
                                                    </button>

                                                    @if(!$isReserved)
                                                        <a href="{{ route('procurement.po-jo.pdf', ['folder' => $po->folder_id, 'po' => $po->id]) }}"
                                                           target="_blank"
                                                           class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="print" class="text-[18px]" />
                                                            <span>Print {{ $orderType }} PDF</span>
                                                        </a>
                                                    @endif

                                                    @if($iar)
                                                        <a href="{{ route('procurement.iar.pdf', $iar->id) }}"
                                                           target="_blank"
                                                           class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="fact_check" class="text-[18px]" />
                                                            <span>Print IAR ({{ $iar->iar_number }})</span>
                                                        </a>
                                                    @endif

                                                    @if($canEditThisOrder)
                                                        <button type="button"
                                                                wire:click="openEditOrder('{{ $po->id }}')"
                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-indigo-800 hover:bg-indigo-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="edit" class="text-[18px]" />
                                                            <span>{{ $isReserved ? "Issue {$orderType} from Reserved" : "Edit {$orderType}" }}</span>
                                                        </button>
                                                    @endif

                                                    @if($canForwardThisOrder)
                                                        <button type="button"
                                                                wire:click="forwardPoToServing('{{ $po->id }}')"
                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="send" class="text-[18px]" />
                                                            <span>{{ $isLhio ? 'Return to LHIO End-User' : 'Forward to Canvasser' }}</span>
                                                        </button>
                                                    @endif

                                                    @if($canRecordReceiptHere)
                                                        <button type="button"
                                                                wire:click="openServeModal('{{ $po->id }}')"
                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-teal-800 hover:bg-teal-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="local_shipping" class="text-[18px]" />
                                                            <span>Record Supplier Receipt Date</span>
                                                        </button>
                                                    @endif

                                                    @if($canReceiveDeliveryHere)
                                                        <button type="button"
                                                                wire:click="openDeliveryModal('{{ $po->id }}')"
                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-emerald-800 hover:bg-emerald-50 rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="fact_check" class="text-[18px]" />
                                                            <span>{{ $isFood ? 'Record Invoice' : 'Receive Delivery & IAR' }}</span>
                                                        </button>
                                                    @endif
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-xs text-[#43474f]/70 italic">
                                    No {{ strtolower($docPlural) }} found matching your current filter.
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
    @endif

    {{-- Modal: Select Awarded PR to Create PO / JO (Procurement Officer Only) --}}
    @if($showCreateSelectModal && $canManageOrders)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm">
                <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden max-h-[88vh] flex flex-col">
                    <div class="px-5 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-sm font-bold">Select Awarded PR for {{ $docLabel }} ({{ $orderType }})</h3>
                            <p class="text-[11px] text-white/75">Showing approved &amp; awarded PRs classified under {{ $orderType }} with pending suppliers or reserved numbers.</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>

                    <div class="p-4 border-b border-[#eeedf2] bg-[#f9f9fe] shrink-0">
                        <div class="relative">
                            <x-icon name="search" class="text-[18px] text-[#43474f]/60 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input type="text"
                                   wire:model.live.debounce.250ms="createPrSearch"
                                   placeholder="Search awarded PR No., Tracking No., or purpose..."
                                   class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                        </div>
                    </div>

                    <div class="p-4 overflow-y-auto space-y-2.5">
                        @forelse($eligiblePrs as $eligiblePr)
                            @php
                                $totalAmt = (float) $eligiblePr->prItems->sum('estimated_total_cost');
                                $reservedOrder = $eligiblePr->purchaseOrders->first(fn ($o) => $o->isReserved());
                                $awards = $eligiblePr->winningSupplierAwards();
                            @endphp
                            <div class="p-3.5 rounded-xl border border-[#c3c6d1] hover:border-[#001e40] hover:bg-[#f9f9fe] transition-all space-y-2.5">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-mono font-bold text-xs text-[#001e40]">{{ $eligiblePr->pr_number ?: $eligiblePr->tracking_number }}</span>
                                            @if($eligiblePr->aoc_number)
                                                <span class="px-2 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 font-mono text-[10px] font-bold">
                                                    AOC: {{ $eligiblePr->aoc_number }}
                                                </span>
                                            @endif
                                            <span class="px-2 py-0.5 rounded bg-[#eeedf2] text-[#001e40] text-[10px] font-bold">{{ $eligiblePr->office_display_label }}</span>
                                            @if($reservedOrder)
                                                <span class="px-2 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-indigo-800 text-[10px] font-bold">
                                                    Reserved: {{ $reservedOrder->po_number }}
                                                </span>
                                            @endif
                                        </div>
                                        <p class="text-xs font-semibold text-[#1a1c1f] mt-1 truncate">{{ $eligiblePr->overall_purpose ?: '—' }}</p>
                                    </div>
                                    <a href="{{ route('procurement.canvass', ['folderId' => $eligiblePr->id, 'tab' => 'aoc']) }}"
                                       wire:navigate
                                       class="text-[11px] font-bold text-[#43474f] hover:text-[#001e40] underline shrink-0">
                                        Open / Amend AOC
                                    </a>
                                </div>

                                <div class="space-y-1.5 pt-2 border-t border-[#eeedf2]">
                                    @foreach($awards as $supId => $award)
                                        @php $existingOrder = $award['existing_order']; @endphp
                                        <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-lg bg-[#f9f9fe] border border-[#eeedf2]">
                                            <div class="text-xs">
                                                <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[9px] font-extrabold uppercase mr-1">AOC Winner</span>
                                                <strong class="text-[#001e40]">{{ $award['supplier']->name }}</strong>
                                                <span class="text-[#43474f] ml-1.5">· ₱{{ number_format((float) $award['total'], 2) }} ({{ $award['items']->count() }} items)</span>
                                            </div>
                                            @if($existingOrder)
                                                <span class="px-2 py-1 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                                    Issued: {{ $existingOrder->po_number }}
                                                </span>
                                            @else
                                                <x-primary-button type="button" size="sm" icon="add" wire:click="launchCreateWizard('{{ $eligiblePr->id }}', '{{ $supId }}')">
                                                    Generate {{ $orderType }}
                                                </x-primary-button>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div class="py-10 text-center text-xs text-[#43474f]/70 italic">
                                No approved AOCs pending {{ $orderType }} creation right now. Finalize &amp; approve the Abstract of Canvass first.
                            </div>
                        @endforelse
                    </div>

                    <div class="px-5 py-3 border-t border-[#eeedf2] flex justify-end shrink-0">
                        <x-secondary-button type="button" wire:click="closeModals">Close</x-secondary-button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif

    {{-- Modal: Order Details Viewer --}}
    @if($showDetailsModal && $viewingPo)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm">
                <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden max-h-[90vh] flex flex-col">
                    <div class="px-5 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between shrink-0">
                        <div>
                            <h3 class="text-sm font-bold">{{ $docLabel }} Details · {{ $viewingPo->po_number }}</h3>
                            <p class="text-[11px] text-white/75">
                                PR {{ $viewingPo->folder?->pr_number ?: $viewingPo->folder?->tracking_number }}
                                · {{ $viewingPo->folder?->office_display_label }}
                            </p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto space-y-5 text-xs">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="p-3.5 rounded-xl bg-[#f9f9fe] border border-[#eeedf2] space-y-1.5">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">Supplier &amp; Terms</p>
                                <p class="font-bold text-sm text-[#001e40]">{{ $viewingPo->supplier?->name ?? '—' }}</p>
                                @if($viewingPo->supplier?->contact_number)
                                    <p class="text-[#43474f]">Contact: <strong class="text-[#001e40]">{{ $viewingPo->supplier->contact_number }}</strong></p>
                                @endif
                                <p class="text-[#43474f]">PO Date: <strong>{{ $viewingPo->po_date?->format('M d, Y') ?? '—' }}</strong></p>
                                <p class="text-[#43474f]">Delivery Term: <strong>{{ $viewingPo->delivery_period ?: '—' }}</strong> · Payment: <strong>{{ $viewingPo->term_of_payment ?: '—' }}</strong></p>
                            </div>

                            <div class="p-3.5 rounded-xl bg-[#f9f9fe] border border-[#eeedf2] space-y-1.5">
                                <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">Obligation &amp; Budget Allocation</p>
                                <p class="text-[#43474f]">Obligation No.: <strong class="font-mono text-[#001e40]">{{ $viewingPo->obligation_number ?: 'Pending CU Stamp' }}</strong></p>
                                <p class="text-[#43474f]">Budget Code: <strong class="font-mono">{{ $viewingPo->budget_code ?: '—' }}</strong> (COB {{ $viewingPo->budget_cob_year ?: '—' }})</p>
                                <p class="text-[#43474f]">PPA Code: <strong class="font-mono">{{ $viewingPo->budget_ppa_code ?: '—' }}</strong></p>
                                @if($viewingPo->philgeps_award_reference_number)
                                    <p class="text-[#43474f]">MPhilGEPS Award Ref: <strong class="font-mono">{{ $viewingPo->philgeps_award_reference_number }}</strong></p>
                                @endif
                            </div>
                        </div>

                        <div class="p-3.5 rounded-xl bg-[#f4f3f8] border border-[#eeedf2]">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Purpose</p>
                            <p class="text-[#1a1c1f] font-medium">{{ $viewingPo->purpose ?: $viewingPo->folder?->overall_purpose ?: '—' }}</p>
                        </div>

                        {{-- Line Items --}}
                        @php
                            $detailItems = is_array($viewingPo->items_json) && !empty($viewingPo->items_json)
                                ? collect($viewingPo->items_json)
                                : $viewingPo->folder?->prItems->map(fn ($i) => [
                                    'description' => $i->item_desc,
                                    'unit' => $i->unit,
                                    'qty' => $i->total_qty,
                                    'unit_price' => $i->estimated_unit_cost,
                                    'total_price' => $i->estimated_total_cost,
                                ]);
                        @endphp
                        @if($detailItems && $detailItems->isNotEmpty())
                            <div class="border border-[#c3c6d1] rounded-xl overflow-hidden">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="bg-[#f4f3f8] border-b border-[#c3c6d1] text-[10px] font-bold uppercase text-[#001e40]">
                                            <th class="px-3 py-2">Item Description</th>
                                            <th class="px-3 py-2 text-center">Unit</th>
                                            <th class="px-3 py-2 text-right">Qty</th>
                                            <th class="px-3 py-2 text-right">Unit Cost</th>
                                            <th class="px-3 py-2 text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#eeedf2] text-[11px]">
                                        @foreach($detailItems as $item)
                                            <tr>
                                                <td class="px-3 py-2 text-[#1a1c1f]">{{ $item['description'] ?? '—' }}</td>
                                                <td class="px-3 py-2 text-center text-[#43474f]">{{ $item['unit'] ?? 'pc' }}</td>
                                                <td class="px-3 py-2 text-right font-mono">{{ number_format((float) ($item['qty'] ?? 0), 2) }}</td>
                                                <td class="px-3 py-2 text-right font-mono">₱{{ number_format((float) ($item['unit_price'] ?? 0), 2) }}</td>
                                                <td class="px-3 py-2 text-right font-mono font-bold text-[#001e40]">₱{{ number_format((float) ($item['total_price'] ?? 0), 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="bg-[#f9f9fe] border-t border-[#c3c6d1] font-bold text-[#001e40]">
                                            <td colspan="4" class="px-3 py-2 text-right uppercase text-[10px] tracking-wider">Total Amount</td>
                                            <td class="px-3 py-2 text-right font-mono text-sm">₱{{ number_format((float) $viewingPo->total_amount, 2) }}</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @endif

                        {{-- Approval & Delivery Milestones --}}
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            <div class="p-2.5 rounded-lg border border-[#eeedf2]">
                                <p class="text-[9px] font-bold uppercase text-[#43474f]">CU Stamped</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingPo->cuStampedBy?->fullname ?: 'Pending' }}</p>
                                <p class="text-[10px] text-[#43474f]">{{ $viewingPo->cu_stamped_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? '—' }}</p>
                            </div>
                            <div class="p-2.5 rounded-lg border border-[#eeedf2]">
                                <p class="text-[9px] font-bold uppercase text-[#43474f]">Budget Signed</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingPo->budgetSignedBy?->fullname ?: 'Pending' }}</p>
                                <p class="text-[10px] text-[#43474f]">{{ $viewingPo->budget_signed_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? '—' }}</p>
                            </div>
                            <div class="p-2.5 rounded-lg border border-[#eeedf2]">
                                <p class="text-[9px] font-bold uppercase text-[#43474f]">MSD Head</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingPo->msdSignedBy?->fullname ?: 'Pending' }}</p>
                                <p class="text-[10px] text-[#43474f]">{{ $viewingPo->msd_signed_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? '—' }}</p>
                            </div>
                            <div class="p-2.5 rounded-lg border border-[#eeedf2]">
                                <p class="text-[9px] font-bold uppercase text-[#43474f]">RVP Approval</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingPo->rvpSignedBy?->fullname ?: 'Pending' }}</p>
                                <p class="text-[10px] text-[#43474f]">{{ $viewingPo->rvp_signed_at?->timezone('Asia/Manila')->format('M d, Y g:i A') ?? '—' }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 py-3 border-t border-[#eeedf2] flex items-center justify-between gap-2 shrink-0">
                        <div class="flex items-center gap-2">
                            @if($viewingPo->isIssued())
                                <a href="{{ route('procurement.po-jo.pdf', ['folder' => $viewingPo->folder_id, 'po' => $viewingPo->id]) }}"
                                   target="_blank"
                                   class="px-3 py-1.5 rounded-lg bg-[#001e40] text-white text-xs font-bold hover:bg-[#1f477b] inline-flex items-center gap-1.5">
                                    <x-icon name="print" class="text-[15px]" />
                                    <span>Print {{ $orderType }} PDF</span>
                                </a>
                            @endif
                        </div>
                        <x-secondary-button type="button" wire:click="closeModals">Close</x-secondary-button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif

    {{-- Modal 1: Record Supplier Acknowledgement & Start Aging --}}
    @if($showServeModal)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm">
                <div class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden">
                    <div class="px-5 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between">
                        <div>
                            <h3 class="text-sm font-bold">Record Supplier {{ $orderType }} Acknowledgement</h3>
                            <p class="text-[11px] text-white/75">{{ $activePoNumber }} · {{ $activeSupplierName }}</p>
                        </div>
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>
                    <form wire:submit.prevent="submitServeToSupplier" class="p-5 space-y-4">
                        <div class="p-3 rounded-xl bg-[#f4f3f8] border border-[#eeedf2] text-[11px] text-[#43474f]">
                            Delivery term on {{ $orderType }}: <strong class="text-[#001e40]">{{ $activeDeliveryPeriod }}</strong>.
                            Recording the date signed/received by the supplier starts delivery aging. Global alerts will trigger <strong>3 days before</strong> the max delivery deadline advising to call the supplier.
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Date Received / Signed by Supplier <span class="text-[#ba1a1a]">*</span></label>
                            <input type="date" wire:model="supplierReceivedDate" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                            @error('supplierReceivedDate') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Supplier Representative Name (Optional)</label>
                            <input type="text" wire:model="supplierReceiverName" placeholder="Name of supplier personnel who signed Conforme" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                        </div>
                        <div class="flex justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                            <x-secondary-button type="button" wire:click="closeModals">Cancel</x-secondary-button>
                            <x-primary-button type="submit">Start Delivery Aging</x-primary-button>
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
                        <button type="button" wire:click="closeModals" class="text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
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
