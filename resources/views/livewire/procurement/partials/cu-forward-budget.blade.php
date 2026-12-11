<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
    {{-- Bulk Forward Stamped PRs to Budget Officer --}}
    <div class="xl:col-span-8 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-bold text-[#001e40] text-lg">Forward Stamped PRs to Budget Officer</h3>
                <p class="text-xs text-[#43474f] mt-0.5">Select stamped PRs to bundle into a Transmittal and route to the Budget Officer for actual budget verification & signature.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @php
                    $cuForwardOfficeOptions = ['all' => 'All Offices'] + $offices->mapWithKeys(fn ($office) => [
                        (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                    ])->all();
                @endphp
                <div class="w-56">
                    <x-form-select
                        size="sm"
                        icon="apartment"
                        searchable
                        placeholder="All Offices"
                        wire:model.live="officeFilter"
                        :options="$cuForwardOfficeOptions"
                    />
                </div>
                @if ($stampedFolders->isNotEmpty())
                    <button type="button"
                            wire:click="toggleSelectAllForBudget"
                            class="px-3 py-2 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] rounded-lg transition-all">
                        {{ count($selectedForBudget) === $stampedFolders->count() ? 'Clear Selection' : 'Select All (' . $stampedFolders->count() . ')' }}
                    </button>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding w-10 text-center">
                            <input type="checkbox"
                                   wire:click="toggleSelectAllForBudget"
                                   @checked($stampedFolders->isNotEmpty() && count($selectedForBudget) === $stampedFolders->count())
                                   class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                        </th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR Number</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">COB / Expense / PPA</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($stampedFolders as $folder)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding text-center">
                                <input type="checkbox"
                                       wire:model.live="selectedForBudget"
                                       value="{{ $folder->id }}"
                                       class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                            </td>
                            <td class="p-table-cell-padding font-mono font-bold text-[#001e40]">{{ $folder->pr_number }}</td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                            </td>
                            <td class="p-table-cell-padding text-xs text-[#43474f]">
                                <span class="font-bold text-[#001e40]">{{ $folder->budget_cob_year }}</span> · {{ $folder->budget_code }} · {{ $folder->budget_ppa_code }}
                            </td>
                            <td class="p-table-cell-padding text-right font-bold text-[#001e40]">₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                    <x-icon name="send" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">No Stamped PRs Ready</p>
                                    <p class="text-xs max-w-sm">Stamp received PRs in the Check & Stamp tab first before forwarding them to the Budget Officer.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($stampedFolders->isNotEmpty())
            <div class="p-gutter border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                <input type="text"
                       wire:model="forwardRemarks"
                       placeholder="Optional transmittal remarks for Budget Officer..."
                       class="flex-1 px-4 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none"/>

                <button type="button"
                        @disabled(empty($selectedForBudget))
                        @click="$dispatch('confirm', {
                            title: 'Create Transmittal & Forward to Budget Officer?',
                            message: 'Generate an official Transmittal Slip and forward ' + {{ count($selectedForBudget) }} + ' stamped PR(s) to the Budget Officer? Please print 2 copies of the transmittal so the receiving officer can sign both (1 copy for the receiving officer and 1 copy for the forwarding officer).',
                            type: 'success',
                            icon: 'send',
                            confirmLabel: 'Create & Forward',
                            onConfirm: () => $wire.forwardBulkToBudget()
                        })"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                    <x-icon name="send" class="text-[18px]" />
                    <span>Create Transmittal & Forward ({{ count($selectedForBudget) }})</span>
                </button>
            </div>
        @endif
    </div>

    {{-- Forwarded to Budget Officer History (Right-Side List) --}}
    <div class="xl:col-span-4 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-[#001e40] text-base">Transmittals Forwarded to Budget Officer</h3>
                <p class="text-[11px] text-[#43474f] mt-0.5">Recent outgoing batches to Budget</p>
            </div>
            @if ($budgetTransmittals->isNotEmpty())
                <span class="px-2 py-0.5 rounded-full bg-[#eeedf2] text-[#001e40] text-[10px] font-bold">
                    {{ $budgetTransmittals->count() }}
                </span>
            @endif
        </div>
        <div class="divide-y divide-[#eeedf2] max-h-[540px] overflow-y-auto custom-scrollbar">
            @forelse ($budgetTransmittals as $trm)
                <div class="p-4 hover:bg-[#f4f3f8] transition-colors flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-xs text-[#001e40]">{{ $trm->transmittal_number }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-[#eeedf2] text-[#001e40] text-[10px] font-bold">
                                {{ $trm->folders->count() }} {{ Str::plural('PR', $trm->folders->count()) }}
                            </span>
                        </div>
                        <p class="text-xs font-semibold text-[#1a1c1f] truncate">
                            Forwarded by {{ $trm->forwardedBy?->fullname ?? '—' }}
                        </p>
                        <p class="text-[11px] text-[#43474f]">
                            {{ $trm->forwarded_at?->format('M d, Y h:i A') ?? '—' }}
                        </p>
                    </div>
                    <x-icon-button href="{{ route('procurement.transmittal.pdf', $trm->id) }}"
                                   target="_blank"
                                   icon="print"
                                   variant="tertiary"
                                   size="sm"
                                   tooltip="View / Print Transmittal" />
                </div>
            @empty
                <div class="px-6 py-12 text-center flex flex-col items-center gap-2 text-[#43474f]/70">
                    <x-icon name="outbox" class="text-[36px] text-[#c3c6d1]" />
                    <p class="text-xs font-bold text-[#001e40]">No Transmittals Forwarded Yet</p>
                    <p class="text-[11px]">Forwarded transmittals to the Budget Officer will appear here.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
