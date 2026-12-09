<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-[#001e40] text-lg">Check & Stamp Received PRs</h3>
            <p class="text-xs text-[#43474f] mt-0.5">Verify each received Purchase Request and affix the Comptrollership Unit stamp before forwarding to the Budget Officer.</p>
        </div>
        @php
            $cuStampOfficeOptions = ['all' => 'All Offices'] + $offices->mapWithKeys(fn ($office) => [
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
                :options="$cuStampOfficeOptions"
            />
        </div>
    </div>

    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR Number</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">CU Status</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                @forelse ($processingFolders as $folder)
                    <tr class="hover:bg-[#f4f3f8] transition-colors">
                        <td class="p-table-cell-padding font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</td>
                        <td class="p-table-cell-padding">
                            <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                            <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                        </td>
                        <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $folder->overall_purpose ?: '—' }}</td>
                        <td class="p-table-cell-padding text-right font-bold text-[#001e40]">₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}</td>
                        <td class="p-table-cell-padding">
                            @if ($folder->status === 'CU_STAMPED')
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    Stamped · {{ $folder->cu_stamped_at?->format('M d') }}
                                </span>
                            @else
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-blue-50 text-blue-800 border border-blue-200">
                                    Needs CU Stamp
                                </span>
                            @endif
                        </td>
                        <td class="p-table-cell-padding text-right">
                            <div class="flex justify-end gap-1">
                                <x-icon-button wire:click="openStampModal('{{ $folder->id }}')"
                                               icon="approval"
                                               :variant="$folder->status === 'CU_STAMPED' ? 'secondary' : 'primary'"
                                               size="sm"
                                               :tooltip="$folder->status === 'CU_STAMPED' ? 'Review / Update CU Stamp' : 'Check & Stamp PR'" />
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                <x-icon name="approval" class="text-[48px] text-[#c3c6d1]" />
                                <p class="font-bold text-[#001e40]">No PRs in CU Processing Queue</p>
                                <p class="text-xs max-w-sm">Receive an incoming transmittal from GSU first to check and stamp PRs.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
