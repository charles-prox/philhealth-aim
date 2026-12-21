<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'CU Admin Officer Desk')

    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif
    @if (session('error'))
        <x-alert type="error">{{ session('error') }}</x-alert>
    @endif

    {{-- Compact Standard KPI Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 aim-stagger">
        <x-kpi-card
            label="Pending Action"
            :value="number_format($stats['pending'])"
            icon="pending_actions"
            color="amber"
        />
        <x-kpi-card
            label="Checked &amp; Stamped"
            :value="number_format($stats['stamped'])"
            icon="verified_user"
            color="emerald"
        />
        <x-kpi-card
            label="Ready to Forward"
            :value="number_format($stats['ready_to_forward'])"
            icon="send"
            color="teal"
        />
    </div>

    {{-- Main Document Table --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">Documents for Your Check &amp; Stamp</h3>
                <p class="text-xs text-[#43474f] mt-1">Receive incoming packages on the Transmittals page first, then stamp account codes here before forwarding via Transmittals.</p>
            </div>
            @php
                $cuOfficeOptions = ['all' => 'All Offices'] + $offices->mapWithKeys(fn ($office) => [
                    (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                ])->all();
            @endphp
            <div class="w-full sm:w-60">
                <x-form-select
                    size="sm"
                    icon="apartment"
                    searchable
                    placeholder="All Offices"
                    wire:model.live="officeFilter"
                    :options="$cuOfficeOptions"
                />
            </div>
        </div>

        {{-- Tabs Selector --}}
        <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] px-6 py-2 gap-2 flex-shrink-0">
            <button type="button" wire:click="$set('activeTab', 'PENDING')"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'PENDING' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="pending_actions" class="text-[16px]" />
                <span>Pending Stamping</span>
                @if($stats['pending'] > 0)
                    <span class="bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $stats['pending'] }}</span>
                @endif
            </button>
            <button type="button" wire:click="$set('activeTab', 'HISTORY')"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'HISTORY' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="history" class="text-[16px]" />
                <span>Action History</span>
                @if($stats['stamped'] > 0)
                    <span class="bg-[#c3c6d1] text-[#43474f] text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $stats['stamped'] }}</span>
                @endif
            </button>
        </div>

        <x-skeleton variant="table" :rows="5" :cols="6" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="activeTab, officeFilter" />
        <div wire:loading.remove wire:target="activeTab, officeFilter" class="overflow-x-auto custom-scrollbar">
            <table class="w-full border-collapse text-left bg-white">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">PR / Tracking No.</th>
                        <th class="p-table-cell-padding">End-User / Office</th>
                        <th class="p-table-cell-padding">Purpose</th>
                        <th class="p-table-cell-padding text-right">Amount</th>
                        <th class="p-table-cell-padding">Status</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse($folders as $folder)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding">
                                <div class="font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</div>
                                @if($folder->pr_number)
                                    <div class="font-mono text-[11px] text-[#43474f]">{{ $folder->tracking_number }}</div>
                                @endif
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                            </td>
                            <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $folder->overall_purpose ?: '—' }}</td>
                            <td class="p-table-cell-padding text-right font-bold text-[#001e40] whitespace-nowrap">
                                ₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}
                            </td>
                            <td class="p-table-cell-padding">
                                <x-status-badges :folder="$folder" />
                            </td>
                            <td class="p-table-cell-padding text-right">
                                <div class="flex items-center justify-end gap-1">
                                    @if($activeTab === 'PENDING')
                                        @if($folder->status === 'FOR_CU_RECEIVING')
                                            <x-icon-button href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                                                           wire:navigate
                                                           icon="move_to_inbox"
                                                           variant="secondary"
                                                           size="sm"
                                                           tooltip="Receive on Transmittals Page First" />
                                        @else
                                            <x-icon-button wire:click="openStampModal('{{ $folder->id }}')"
                                                           icon="approval"
                                                           variant="primary"
                                                           size="sm"
                                                           tooltip="Check & Stamp PR" />
                                        @endif
                                    @else
                                        @if($folder->status === 'CU_STAMPED')
                                            <x-icon-button wire:click="openStampModal('{{ $folder->id }}')"
                                                           icon="edit"
                                                           variant="secondary"
                                                           size="sm"
                                                           tooltip="Update CU Stamp" />
                                            <x-icon-button href="{{ route('transmittals.index', ['tab' => 'forward']) }}"
                                                           wire:navigate
                                                           icon="send"
                                                           variant="tertiary"
                                                           size="sm"
                                                           tooltip="Forward via Transmittals" />
                                        @else
                                            <x-icon-button href="{{ route('procurement.pr.pdf', $folder->id) }}"
                                                           target="_blank"
                                                           icon="visibility"
                                                           variant="tertiary"
                                                           size="sm"
                                                           tooltip="View PR PDF" />
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-16 text-center text-[#43474f]/60 italic">
                                <div class="flex flex-col items-center gap-3">
                                    <x-icon :name="$activeTab === 'PENDING' ? 'task_alt' : 'history'" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">
                                        {{ $activeTab === 'PENDING' ? 'No Pending Documents to Stamp' : 'No Action History Found' }}
                                    </p>
                                    <p class="text-xs">
                                        {{ $activeTab === 'PENDING'
                                            ? 'All CU Admin Officer requests have been processed. Enjoy your empty inbox!'
                                            : 'You have not stamped any Purchase Requests in this cycle yet.' }}
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- PO / JO Obligation Stamping Queue --}}
    @if($poOrders->isNotEmpty())
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
            <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                <div>
                    <h3 class="font-h2 text-h2 text-[#001e40]">PO / JO Obligation Number Stamping</h3>
                    <p class="text-xs text-[#43474f] mt-0.5">Receive forwarded POs/JOs on Transmittals first, then stamp a unique Obligation Number before forwarding to the Budget Officer.</p>
                </div>
                <span class="px-2.5 py-1 rounded-full bg-[#001e40] text-white text-[10px] font-bold">{{ $poOrders->count() }} {{ \Illuminate\Support\Str::plural('order', $poOrders->count()) }}</span>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full border-collapse text-left bg-white">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                            <th class="p-table-cell-padding">PO / JO &amp; PR No.</th>
                            <th class="p-table-cell-padding">Supplier &amp; Office</th>
                            <th class="p-table-cell-padding">Obligation No.</th>
                            <th class="p-table-cell-padding text-right">Total Amount</th>
                            <th class="p-table-cell-padding">Status</th>
                            <th class="p-table-cell-padding text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                        @foreach($poOrders as $poOrder)
                            <tr class="hover:bg-[#f4f3f8] transition-colors">
                                <td class="p-table-cell-padding">
                                    <div class="font-mono font-bold text-[#001e40]">{{ $poOrder->po_number }}</div>
                                    <div class="font-mono text-[11px] text-[#43474f]">PR: {{ $poOrder->folder?->pr_number ?: $poOrder->folder?->tracking_number }}</div>
                                </td>
                                <td class="p-table-cell-padding">
                                    <div class="font-bold text-[#001e40]">{{ $poOrder->supplier?->name ?? '—' }}</div>
                                    <div class="text-[11px] text-[#43474f]">{{ $poOrder->folder?->office_display_label }}</div>
                                </td>
                                <td class="p-table-cell-padding font-mono font-bold text-[#001e40]">
                                    {{ $poOrder->obligation_number ?: '— Pending Stamp —' }}
                                </td>
                                <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                    ₱{{ number_format((float) $poOrder->total_amount, 2) }}
                                </td>
                                <td class="p-table-cell-padding">
                                    <x-status-badges :badges="[$poOrder->routing_status_badge]" />
                                </td>
                                <td class="p-table-cell-padding text-right">
                                    <div class="flex items-center justify-end gap-1">
                                        @if($poOrder->routing_status === 'PO_FOR_CU_RECEIVING')
                                            <x-icon-button href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                                                           wire:navigate
                                                           icon="move_to_inbox"
                                                           variant="secondary"
                                                           size="sm"
                                                           tooltip="Receive PO on Transmittals Page First" />
                                        @elseif(in_array($poOrder->routing_status, ['PO_CU_PROCESSING', 'PO_CU_STAMPED'], true))
                                            <x-icon-button wire:click="openPoStampModal('{{ $poOrder->id }}')"
                                                           icon="approval"
                                                           variant="primary"
                                                           size="sm"
                                                           :tooltip="$poOrder->routing_status === 'PO_CU_STAMPED' ? 'Edit Obligation Stamp' : 'Stamp Obligation No.'" />
                                            @if($poOrder->routing_status === 'PO_CU_STAMPED')
                                                <x-icon-button href="{{ route('transmittals.index', ['tab' => 'forward']) }}"
                                                               wire:navigate
                                                               icon="send"
                                                               variant="tertiary"
                                                               size="sm"
                                                               tooltip="Forward to Budget Officer" />
                                            @endif
                                        @endif
                                        <x-icon-button href="{{ route('procurement.po-jo.pdf', ['folder' => $poOrder->folder_id, 'po' => $poOrder->id]) }}"
                                                       target="_blank"
                                                       icon="visibility"
                                                       variant="tertiary"
                                                       size="sm"
                                                       tooltip="View PO / JO PDF" />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @include('livewire.procurement.partials.cu-stamp-modal')
</div>
