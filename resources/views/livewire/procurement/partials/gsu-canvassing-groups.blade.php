<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-[#001e40] text-lg">Approved PRs — Grouped by Request Type &amp; Origin</h3>
            <p class="text-[11px] text-[#43474f] mt-0.5">
                LHIO PRs require at least 3 recorded RFQs before forwarding to the Regional Canvasser for AOC (or can be marked <strong>Awaiting RFQs</strong>). Regional Office PRs route directly to the Regional Canvasser to attach RFQs and build the AOC.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-52">
                @php
                    $requestTypeOptions = ['all' => 'All Request Types'] + collect(\App\Models\ProcurementFolder::REQUEST_TYPES)->mapWithKeys(fn ($meta, $key) => [$key => $meta['label']])->all();
                @endphp
                <x-form-select
                    size="sm"
                    icon="category"
                    wire:model.live="requestTypeFilter"
                    :options="$requestTypeOptions"
                />
            </div>
            <div class="w-56">
                <x-form-select
                    size="sm"
                    icon="apartment"
                    searchable
                    wire:model.live="originGroupFilter"
                    :options="$originGroupOptions"
                />
            </div>

            @if (!empty($selectedCanvassFolders))
                <x-primary-button type="button"
                                  size="sm"
                                  icon="send"
                                  wire:click="bulkForwardToRegionalCanvasser"
                                  wire:loading.attr="disabled">
                    Forward Selected to Canvasser ({{ count($selectedCanvassFolders) }})
                </x-primary-button>
            @endif
        </div>
    </div>

    <div class="p-gutter space-y-6">
        @forelse ($groupedApprovedFolders as $requestTypeLabel => $originGroups)
            <div class="border border-[#c3c6d1] rounded-xl overflow-hidden">
                <div class="px-4 py-2.5 bg-[#001e40] text-white flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider">{{ $requestTypeLabel }}</span>
                    <span class="text-[11px] font-semibold text-white/80">
                        {{ $originGroups->flatten(1)->count() }} PR(s)
                    </span>
                </div>

                <div class="divide-y divide-[#c3c6d1]">
                    @foreach ($originGroups as $originLabel => $items)
                        @php
                            $forwardableGroupIds = $items
                                ->filter(function ($f) {
                                    $rfqs = $f->quotations->count();
                                    $lhio = $f->isFromLhio();
                                    return (!$lhio || $rfqs >= 3) && in_array($f->status, ['APPROVED', 'AWAITING_RFQS'], true);
                                })
                                ->pluck('id')
                                ->values()
                                ->all();
                            $groupAllChecked = !empty($forwardableGroupIds) && empty(array_diff($forwardableGroupIds, $selectedCanvassFolders));
                        @endphp
                        <div class="bg-[#f9f9fe]/60">
                            <div class="px-4 py-2 bg-[#eeedf2] border-b border-[#c3c6d1] flex items-center justify-between">
                                <div class="flex items-center gap-2 text-xs font-bold text-[#001e40]">
                                    <x-icon name="apartment" class="text-[16px]" />
                                    <span>{{ $originLabel }}</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white border border-[#c3c6d1] text-[#43474f]">
                                        {{ $originLabel === 'Regional Office' ? 'Direct to Regional Canvasser' : 'LHIO (Min. 3 RFQs)' }}
                                    </span>
                                </div>
                                <span class="text-[11px] font-bold text-[#43474f]">{{ $items->count() }} request(s)</span>
                            </div>

                            <div class="overflow-x-auto custom-scrollbar bg-white">
                                <table class="w-full text-left border-collapse">
                                    <thead>
                                        <tr class="border-b border-[#eeedf2] text-[11px] font-bold text-[#43474f] uppercase tracking-wider">
                                            <th class="p-table-cell-padding w-10 text-center">
                                                @if (!empty($forwardableGroupIds))
                                                    <input type="checkbox"
                                                           wire:click='toggleSelectCanvassGroup(@json($forwardableGroupIds))'
                                                           @checked($groupAllChecked)
                                                           title="Select all forwardable PRs in {{ $originLabel }}"
                                                           class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]" />
                                                @endif
                                            </th>
                                            <th class="p-table-cell-padding">PR / Tracking No.</th>
                                            <th class="p-table-cell-padding">End-User / Office</th>
                                            <th class="p-table-cell-padding">Purpose</th>
                                            <th class="p-table-cell-padding text-right">Total Amount</th>
                                            <th class="p-table-cell-padding text-center">RFQs Attached</th>
                                            <th class="p-table-cell-padding">Status</th>
                                            <th class="p-table-cell-padding text-right">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                                        @foreach ($items as $folder)
                                            @php
                                                $rfqCount = $folder->quotations->count();
                                                $isLhio = $folder->isFromLhio();
                                                $canForwardRegional = (!$isLhio || $rfqCount >= 3) && in_array($folder->status, ['APPROVED', 'AWAITING_RFQS'], true);
                                                $totalAmt = (float) $folder->prItems->sum('estimated_total_cost');
                                            @endphp
                                            <tr class="{{ $folder->urgency_row_class }}">
                                                <td class="p-table-cell-padding text-center">
                                                    @if ($canForwardRegional)
                                                        <input type="checkbox"
                                                               wire:model.live="selectedCanvassFolders"
                                                               value="{{ $folder->id }}"
                                                               class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]" />
                                                    @else
                                                        <span class="text-[#c3c6d1]" title="Complete 3 RFQs or reach forwardable stage first">—</span>
                                                    @endif
                                                </td>
                                                <td class="p-table-cell-padding">
                                                    <div class="font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</div>
                                                    @if ($folder->pr_number)
                                                        <div class="font-mono text-[11px] text-[#43474f]">{{ $folder->tracking_number }}</div>
                                                    @endif
                                                </td>
                                                <td class="p-table-cell-padding">
                                                    <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                                    <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                                                </td>
                                                <td class="p-table-cell-padding text-[#43474f] max-w-xs">
                                                    <div class="truncate" title="{{ $folder->overall_purpose ?: '—' }}">{{ $folder->overall_purpose ?: '—' }}</div>
                                                    @if(!empty($folder->resolved_event_dates))
                                                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] {{ $folder->needs_po_reservation ? 'font-bold text-[#ba1a1a]' : ($folder->event_urgency_level === 'soon' ? 'font-bold text-amber-800' : 'font-medium text-[#43474f]') }}">
                                                            <x-icon name="event" class="text-[13px] shrink-0" />
                                                            <span>Event: {{ $folder->formatted_event_dates }}</span>
                                                            @if($folder->needs_po_reservation)
                                                                <button type="button"
                                                                        wire:click="openReserveOrderModal('{{ $folder->id }}')"
                                                                        class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-[#ba1a1a] text-white hover:bg-red-800 text-[9px] font-bold uppercase tracking-wide transition-colors">
                                                                    Reserve {{ $folder->order_document_type }}
                                                                </button>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </td>
                                                <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                                    ₱{{ number_format($totalAmt, 2) }}
                                                </td>
                                                <td class="p-table-cell-padding text-center">
                                                    @if ($rfqCount >= 3)
                                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                            {{ $rfqCount }} / 3 RFQs
                                                        </span>
                                                    @else
                                                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $isLhio ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-blue-50 text-[#001e40] border border-blue-200' }}">
                                                            {{ $rfqCount }} {{ $isLhio ? '/ 3 RFQs' : 'RFQ(s)' }}
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="p-table-cell-padding">
                                                    <x-status-badges :folder="$folder" />
                                                </td>
                                                <td class="p-table-cell-padding text-right">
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
                                                                class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-all flex items-center justify-center"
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
                                                                    <a href="{{ route('procurement.canvass', $folder->id) }}"
                                                                       wire:navigate
                                                                       class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                        <x-icon name="gavel" class="text-[18px]" />
                                                                        <span>{{ auth()->user()->canBuildAoc() ? 'RFQs & AOC' : 'Record RFQs' }}</span>
                                                                    </a>

                                                                    @if ($folder->requiresPoJo() && !$folder->purchaseOrders->contains(fn ($po) => $po->isReserved() || $po->isIssued()))
                                                                        <button type="button"
                                                                                wire:click="openReserveOrderModal('{{ $folder->id }}')"
                                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-indigo-800 hover:bg-indigo-50 rounded-lg transition-all whitespace-nowrap">
                                                                            <x-icon name="lock_clock" class="text-[18px]" />
                                                                            <span>Reserve {{ $folder->order_document_type }} Number</span>
                                                                        </button>
                                                                    @endif

                                                                    @if ($isLhio && $rfqCount < 3 && $folder->status === 'APPROVED')
                                                                        <button type="button"
                                                                                wire:click="markAwaitingRfqs('{{ $folder->id }}')"
                                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-amber-800 hover:bg-amber-50 rounded-lg transition-all whitespace-nowrap">
                                                                            <x-icon name="pending_actions" class="text-[18px]" />
                                                                            <span>Set Awaiting RFQs</span>
                                                                        </button>
                                                                    @endif

                                                                    @if ($canForwardRegional)
                                                                        <button type="button"
                                                                                wire:click="forwardToRegionalCanvasser('{{ $folder->id }}')"
                                                                                class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-emerald-50 rounded-lg transition-all whitespace-nowrap">
                                                                            <x-icon name="send" class="text-[18px]" />
                                                                            <span>{{ $isLhio ? 'Forward for AOC' : 'Forward to Canvasser' }}</span>
                                                                        </button>
                                                                    @endif

                                                                    <button type="button"
                                                                            wire:click="viewDetails('{{ $folder->id }}')"
                                                                            class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all whitespace-nowrap">
                                                                        <x-icon name="info" class="text-[18px]" />
                                                                        <span>View PR Details</span>
                                                                    </button>

                                                                    <button type="button"
                                                                            wire:click="viewHistory('{{ $folder->id }}')"
                                                                            class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all whitespace-nowrap">
                                                                        <x-icon name="history" class="text-[18px]" />
                                                                        <span>View Audit Trail</span>
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </template>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @empty
            <div class="py-16 text-center text-xs text-[#43474f]/70">
                <x-icon name="gavel" class="text-[44px] text-[#c3c6d1] mx-auto mb-2" />
                <p class="font-bold text-[#001e40]">No Approved PRs Matching Filter</p>
                <p class="mt-1">Approved PRs returned to Procurement will appear here grouped by Request Type and Origin.</p>
            </div>
        @endforelse
    </div>
</div>
