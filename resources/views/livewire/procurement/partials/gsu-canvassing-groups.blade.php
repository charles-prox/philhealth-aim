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
                                            <th class="p-table-cell-padding">PR / Tracking No.</th>
                                            <th class="p-table-cell-padding">End-User / Office</th>
                                            <th class="p-table-cell-padding">Purpose</th>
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
                                                $canForwardRegional = !$isLhio || $rfqCount >= 3;
                                            @endphp
                                            <tr class="hover:bg-[#f4f3f8] transition-colors">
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
                                                <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $folder->overall_purpose ?: '—' }}</td>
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
                                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                                        <a href="{{ route('procurement.canvass', $folder->id) }}"
                                                           wire:navigate
                                                           class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] text-[11px] font-bold transition-colors">
                                                            <x-icon name="gavel" class="text-[14px]" />
                                                            <span>{{ auth()->user()->canBuildAoc() ? 'RFQs & AOC' : 'Record RFQs' }}</span>
                                                        </a>

                                                        @if ($folder->requiresPoJo() && !$folder->purchaseOrders->contains(fn ($po) => $po->isReserved() || $po->isIssued()))
                                                            <button type="button"
                                                                    wire:click="openReserveOrderModal('{{ $folder->id }}')"
                                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 hover:bg-indigo-100 text-indigo-800 text-[11px] font-bold transition-colors">
                                                                <x-icon name="lock_clock" class="text-[14px]" />
                                                                <span>Reserve {{ $folder->order_document_type }}</span>
                                                            </button>
                                                        @endif

                                                        @if ($isLhio && $rfqCount < 3 && $folder->status === 'APPROVED')
                                                            <button type="button"
                                                                    wire:click="markAwaitingRfqs('{{ $folder->id }}')"
                                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold transition-colors">
                                                                <x-icon name="pending_actions" class="text-[14px]" />
                                                                <span>Set Awaiting RFQs</span>
                                                            </button>
                                                        @endif

                                                        @if ($canForwardRegional && in_array($folder->status, ['APPROVED', 'AWAITING_RFQS'], true))
                                                            <button type="button"
                                                                    wire:click="forwardToRegionalCanvasser('{{ $folder->id }}')"
                                                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#001e40] hover:bg-[#003366] text-white text-[11px] font-bold transition-colors">
                                                                <x-icon name="send" class="text-[14px]" />
                                                                <span>{{ $isLhio ? 'Forward for AOC' : 'Forward to Canvasser' }}</span>
                                                            </button>
                                                        @endif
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
