{{-- New Mixed-Document Custom Transmittal Modal --}}
@teleport('body')
<div>
@if ($showCustomTransmittalModal)
    @php
        $lockedMeta = !empty($selectedCustomKeys)
            ? $customForwardableItems->firstWhere('key', $selectedCustomKeys[0])
            : null;
        $lockedRecipientKey = $lockedMeta['recipient_key'] ?? null;
        $lockedRecipientLabel = $lockedMeta['to_office'] ?? null;
        $selectedTotalAmount = $customForwardableItems
            ->whereIn('key', $selectedCustomKeys)
            ->sum('amount');
    @endphp
    <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
         wire:click.self="closeCustomTransmittalModal"
         @keydown.escape.window="$wire.closeCustomTransmittalModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-4xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh] aim-scale-in">
            {{-- Header --}}
            <div class="p-5 border-b border-[#c3c6d1] bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold flex items-center gap-2">
                        <x-icon name="send" class="text-[20px]" />
                        <span>Create New Transmittal</span>
                    </h3>
                    <p class="text-[11px] text-white/80 mt-0.5">
                        Select one or more documents you have received and that are pending forwarding by you (PR, AOC, PO, JO) going to the <strong>same recipient</strong>.
                    </p>
                </div>
                <button type="button" wire:click="closeCustomTransmittalModal" class="p-1.5 hover:bg-white/10 rounded-lg text-white/80 hover:text-white">
                    <x-icon name="close" class="text-[20px]" />
                </button>
            </div>

            {{-- Filters Bar --}}
            <div class="p-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center gap-2.5">
                <div class="relative flex-1 min-w-[200px]">
                    <x-icon name="search" class="text-[18px] text-[#43474f]/60 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input type="text"
                           wire:model.live.debounce.250ms="customSearch"
                           placeholder="Search PR / PO / JO / AOC no., purpose, supplier..."
                           class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]" />
                </div>

                <div class="w-40">
                    <x-form-select
                        wire:model.live="customTypeFilter"
                        size="sm"
                        :options="[
                            'all' => 'All Doc Types',
                            'PR' => 'Purchase Request (PR)',
                            'AOC' => 'Abstract of Canvass (AOC)',
                            'PO' => 'Purchase Order (PO)',
                            'JO' => 'Job Order (JO)',
                        ]"
                    />
                </div>

                <div class="w-64">
                    <x-form-select
                        wire:model.live="customRecipientFilter"
                        size="sm"
                        searchable
                        :options="$customRecipientOptions"
                    />
                </div>

                @if ($filteredCustomItems->isNotEmpty())
                    <button type="button"
                            wire:click="selectAllForCustomRecipient"
                            class="px-3 py-2 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] rounded-lg whitespace-nowrap">
                        Select Matching
                    </button>
                @endif
            </div>

            {{-- Active Recipient Lock Notice --}}
            @if ($lockedRecipientKey)
                <div class="px-5 py-2.5 bg-blue-50 border-b border-blue-200 flex flex-wrap items-center justify-between gap-2 text-xs text-[#001e40]">
                    <div class="flex items-center gap-2">
                        <x-icon name="lock" class="text-[16px] text-[#001e40]" />
                        <span>Recipient locked to: <strong>{{ $lockedRecipientLabel }}</strong> ({{ count($selectedCustomKeys) }} selected · <strong>₱{{ number_format((float) $selectedTotalAmount, 2) }}</strong>)</span>
                    </div>
                    <button type="button"
                            wire:click="$set('selectedCustomKeys', [])"
                            class="text-xs font-bold text-[#ba1a1a] hover:underline">
                        Clear Selection
                    </button>
                </div>
            @endif

            {{-- Document Checklist --}}
            <div class="p-5 overflow-y-auto custom-scrollbar space-y-2.5 flex-1">
                @forelse ($filteredCustomItems as $item)
                    @php
                        $isChecked = in_array($item['key'], $selectedCustomKeys, true);
                        $isLockedOut = $lockedRecipientKey && $lockedRecipientKey !== $item['recipient_key'];
                        $typeColors = match ($item['doc_type']) {
                            'PO' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                            'JO' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
                            'AOC' => 'bg-amber-50 text-amber-800 border-amber-200',
                            default => 'bg-blue-50 text-[#001e40] border-blue-200',
                        };
                    @endphp
                    <label class="flex items-start gap-3 p-3.5 rounded-xl border transition-all {{ $isChecked ? 'bg-blue-50/70 border-[#001e40] shadow-xs' : ($isLockedOut ? 'bg-[#f4f3f8]/60 border-[#eeedf2] opacity-55 cursor-not-allowed' : 'bg-white border-[#c3c6d1] hover:border-[#001e40] cursor-pointer') }}">
                        <input type="checkbox"
                               wire:model.live="selectedCustomKeys"
                               value="{{ $item['key'] }}"
                               @disabled($isLockedOut)
                               class="mt-1 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40] disabled:cursor-not-allowed" />
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="px-2 py-0.5 rounded border text-[10px] font-extrabold uppercase {{ $typeColors }}">
                                        {{ $item['doc_type'] }}
                                    </span>
                                    <span class="font-mono font-bold text-xs text-[#001e40]">{{ $item['reference'] }}</span>
                                    <span class="font-mono text-[11px] text-[#43474f]">{{ $item['secondary_ref'] }}</span>
                                    <span class="px-2 py-0.5 rounded bg-[#eeedf2] text-[#001e40] text-[10px] font-semibold">
                                        {{ $item['office'] }}
                                    </span>
                                </div>
                                <span class="font-mono font-bold text-xs text-[#001e40] whitespace-nowrap">
                                    ₱{{ number_format((float) $item['amount'], 2) }}
                                </span>
                            </div>

                            <p class="text-xs text-[#1a1c1f] mt-1 line-clamp-1">{{ $item['purpose'] }}</p>

                            <div class="flex items-center gap-1.5 text-[11px] font-bold text-teal-800 mt-1">
                                <span>→ Next Recipient: {{ $item['to_office'] }}</span>
                                @if ($isLockedOut)
                                    <span class="text-[#ba1a1a] font-normal">(Different recipient than currently selected items)</span>
                                @endif
                            </div>
                        </div>
                    </label>
                @empty
                    <div class="py-12 text-center text-xs text-[#43474f]">
                        <x-icon name="info" class="text-[40px] text-[#c3c6d1] mx-auto mb-2" />
                        <p class="font-bold text-[#001e40]">No Eligible Documents Pending Your Forwarding</p>
                        <p class="mt-1 max-w-md mx-auto">
                            Only documents you have personally received/signed/created and that are ready to advance to a recipient appear here.
                        </p>
                    </div>
                @endforelse
            </div>

            {{-- Footer --}}
            <div class="p-4 border-t border-[#c3c6d1] bg-[#f9f9fe] space-y-3 shrink-0">
                @error('selectedCustomKeys')
                    <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p>
                @enderror

                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    <input type="text"
                           wire:model="customRemarks"
                           placeholder="Optional transmittal remarks / instructions..."
                           class="flex-1 px-3.5 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />

                    <div class="flex items-center justify-end gap-2">
                        <x-secondary-button type="button" wire:click="closeCustomTransmittalModal">
                            Cancel
                        </x-secondary-button>
                        <button type="button"
                                wire:click="createCustomTransmittal"
                                wire:loading.attr="disabled"
                                @disabled(empty($selectedCustomKeys))
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                            <x-icon name="send" class="text-[18px]" />
                            <span>Create Transmittal &amp; Print ({{ count($selectedCustomKeys) }})</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endif
</div>
@endteleport
