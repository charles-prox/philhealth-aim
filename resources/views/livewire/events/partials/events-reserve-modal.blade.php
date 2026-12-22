@teleport('body')
<div>
@if ($showReserveOrderModal ?? false)
    <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
         wire:click.self="closeReserveOrderModal"
         @keydown.escape.window="$wire.closeReserveOrderModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
            <div class="px-6 py-4 bg-indigo-50/70 border-b border-indigo-200 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-indigo-100 border border-indigo-200 flex items-center justify-center text-indigo-800">
                        <x-icon name="lock_clock" class="text-[20px]" />
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[#001e40]">Reserve {{ $reserveOrderType ?? 'PO' }} Number ({{ $reservePrReference }})</h3>
                        <p class="text-[11px] text-[#43474f]">Locks the next sequential number so later orders skip it. Cannot be printed until PR &amp; AOC are approved and issued.</p>
                    </div>
                </div>
                <x-icon-button wire:click="closeReserveOrderModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
            </div>

            <form wire:submit="submitReserveOrder" class="p-6 space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="p-3 bg-[#f9f9fe] border border-[#eeedf2] rounded-xl flex flex-col justify-between">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">Next Sequential {{ $reserveOrderType ?? 'PO' }} No.</span>
                        <span class="font-mono text-sm font-bold text-[#001e40] mt-1">{{ $reservePreviewNumber ?: '—' }}</span>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            {{ $reserveOrderType ?? 'PO' }} Date <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <input type="date" wire:model.live="reservePoDate"
                               class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none" />
                        @if (!empty($reserveEventDateHint))
                            <p class="text-[10px] text-amber-800 font-semibold mt-1">Event Date: {{ $reserveEventDateHint }} (PO Date must not exceed Event Date)</p>
                        @endif
                        @error('reservePoDate') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                        Reason for Reserving Number <span class="text-[#ba1a1a]">*</span>
                    </label>
                    <textarea wire:model="reserveReason" rows="3"
                              placeholder="e.g., Event is tomorrow or already past while PR is still in approval / canvassing..."
                              class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                    @error('reserveReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                    <x-secondary-button type="button" size="sm" wire:click="closeReserveOrderModal">Cancel</x-secondary-button>
                    <x-primary-button type="submit" size="sm" icon="lock_clock" wire:loading.attr="disabled">
                        Reserve {{ $reserveOrderType ?? 'PO' }} Number
                    </x-primary-button>
                </div>
            </form>
        </div>
    </div>
@endif
</div>
@endteleport
