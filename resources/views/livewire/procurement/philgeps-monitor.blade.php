<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'MPhilGEPS Posting & Award Monitor')

    {{-- Compact Standard KPI Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 aim-stagger">
        <x-kpi-card
            label="Total Posted (≥ ₱50,000)"
            :value="number_format($stats['total_posted'])"
            icon="public"
            color="navy"
        />
        <x-kpi-card
            label="Pending Award Notice"
            :value="number_format($stats['pending_award'])"
            icon="pending_actions"
            color="amber"
        />
        <x-kpi-card
            label="Awarded on MPhilGEPS"
            :value="number_format($stats['awarded'])"
            icon="verified"
            color="emerald"
        />
    </div>

    {{-- Main Monitor Table --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">MPhilGEPS Posted Purchase Requests</h3>
                <p class="text-xs text-[#43474f] mt-1">
                    Track PRs ₱50,000.00 and above posted on MPhilGEPS. Record the MPhilGEPS Award Reference Number once awarded to a winning supplier in the AOC before generating a PO, JO, or Final APR.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="w-48">
                    <x-form-select
                        size="sm"
                        icon="filter_list"
                        wire:model.live="statusFilter"
                        :options="[
                            'all' => 'All Posted PRs',
                            'pending_award' => 'Pending Award Notice',
                            'awarded' => 'Awarded on MPhilGEPS',
                        ]"
                    />
                </div>
                <div class="relative">
                    <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]" />
                    <input type="text"
                           wire:model.live.debounce.300ms="search"
                           placeholder="Search PR, Ref No., purpose..."
                           class="pl-9 pr-4 py-2 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none transition-all w-60 placeholder-[#43474f]/40" />
                </div>
            </div>
        </div>

        <x-skeleton variant="table" :rows="5" :cols="7" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="statusFilter, search" />
        <div wire:loading.remove wire:target="statusFilter, search" class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-[11px] font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">PR Number</th>
                        <th class="p-table-cell-padding">End-User / Office</th>
                        <th class="p-table-cell-padding">Purpose &amp; Amount</th>
                        <th class="p-table-cell-padding">MPhilGEPS Post Ref.</th>
                        <th class="p-table-cell-padding">AOC Winning Supplier(s)</th>
                        <th class="p-table-cell-padding">Status / Award Ref.</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($folders as $folder)
                        @php
                            $awards = $folder->winningSupplierAwards();
                            $hasWinners = $awards->isNotEmpty();
                            $isAwardedOnGeps = $folder->hasPhilgepsAwardNotice();
                        @endphp
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding whitespace-nowrap">
                                <div class="font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</div>
                                <div class="text-[10px] text-[#43474f] mt-0.5">{{ $folder->request_type_short }}</div>
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="text-[#1a1c1f] font-medium max-w-xs truncate" title="{{ $folder->overall_purpose }}">{{ $folder->overall_purpose ?: '—' }}</div>
                                <div class="font-mono text-xs font-bold text-[#001e40] mt-0.5">₱{{ number_format($folder->total_amount, 2) }}</div>
                            </td>
                            <td class="p-table-cell-padding whitespace-nowrap">
                                <div class="font-mono font-bold text-[#001e40] text-xs">{{ $folder->philgeps_reference_number }}</div>
                                <div class="text-[10px] text-[#43474f] mt-0.5">
                                    Posted {{ ($folder->philgeps_posted_at ?? $folder->gsu_accepted_at)?->format('M d, Y') ?? '—' }}
                                </div>
                            </td>
                            <td class="p-table-cell-padding">
                                @if ($hasWinners)
                                    <div class="space-y-0.5">
                                        @foreach ($awards as $award)
                                            <div class="text-xs font-bold text-[#001e40] leading-snug">
                                                {{ $award['supplier']?->name ?? 'Supplier' }}
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <span class="text-xs italic text-[#43474f]/60">Awaiting AOC Award</span>
                                @endif
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="flex flex-col gap-1.5">
                                    <x-status-badges :folder="$folder" size="xs" />
                                    @if ($isAwardedOnGeps)
                                        <span class="inline-flex items-center gap-1 w-fit px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 font-mono">
                                            <x-icon name="verified" class="text-[12px]" />
                                            <span>Award Ref: {{ $folder->philgeps_award_reference_number }}</span>
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 w-fit px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">
                                            <x-icon name="pending_actions" class="text-[12px]" />
                                            <span>Not Yet Awarded on MPhilGEPS</span>
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="p-table-cell-padding text-right whitespace-nowrap">
                                @if ($hasWinners)
                                    <x-primary-button type="button"
                                                      size="sm"
                                                      :variant="$isAwardedOnGeps ? 'secondary' : 'primary'"
                                                      :icon="$isAwardedOnGeps ? 'edit' : 'verified'"
                                                      wire:click="openAwardModal('{{ $folder->id }}')">
                                        {{ $isAwardedOnGeps ? 'Edit Award Ref.' : 'Record Award' }}
                                    </x-primary-button>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-[#eeedf2] text-[11px] font-bold text-[#43474f]/70"
                                          title="Winning supplier must be awarded in AOC first">
                                        <x-icon name="lock" class="text-[14px]" />
                                        <span>Needs AOC</span>
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-16 text-center text-[#43474f]/70">
                                <div class="flex flex-col items-center gap-2">
                                    <x-icon name="public" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">No MPhilGEPS Posted PRs Found</p>
                                    <p class="text-xs max-w-sm">Purchase Requests ₱50,000.00 and above with an MPhilGEPS Posting Reference Number will appear here.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Record MPhilGEPS Award Notice Modal --}}
    @teleport('body')
    <div>
    @if ($showAwardModal && $awardingFolder)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeAwardModal"
             @keydown.escape.window="$wire.closeAwardModal()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-[#eeedf2] flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-center text-emerald-700">
                            <x-icon name="verified" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#001e40]">Record MPhilGEPS Award Notice</h3>
                            <p class="text-[11px] text-[#43474f] font-mono">
                                {{ $awardingFolder->pr_number ?: $awardingFolder->tracking_number }} · Post Ref: {{ $awardingFolder->philgeps_reference_number }}
                            </p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeAwardModal" class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="saveAwardNotice" class="p-6 space-y-4">
                    <div class="bg-[#f9f9fe] border border-[#eeedf2] rounded-xl p-3.5 space-y-1.5">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]/70">Winning Supplier(s) from AOC</div>
                        @foreach ($awardingFolder->winningSupplierAwards() as $award)
                            <div class="flex items-center justify-between text-xs font-bold text-[#001e40]">
                                <span>{{ $award['supplier']?->name ?? 'Supplier' }}</span>
                                <span class="font-mono text-emerald-700">₱{{ number_format((float) ($award['total_amount'] ?? 0), 2) }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            MPhilGEPS Award Notice Reference Number <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <input type="text"
                               wire:model="awardReferenceNumber"
                               placeholder="e.g., AWARD-2026-001234"
                               class="w-full px-3.5 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm font-mono font-bold focus:ring-2 focus:ring-[#001e40] outline-none" />
                        @error('awardReferenceNumber')
                            <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p>
                        @enderror
                        <p class="text-[11px] text-[#43474f] mt-1">
                            Required before generating the Purchase Order (PO), Job Order (JO), or Final APR for this request.
                        </p>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeAwardModal">
                            Cancel
                        </x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="verified" wire:loading.attr="disabled">
                            Save Award Reference
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>
    @endteleport
</div>
