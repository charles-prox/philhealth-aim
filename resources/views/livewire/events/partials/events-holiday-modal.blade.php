@teleport('body')
<div>
@if ($showHolidayModal && ($isSystemAdmin ?? false))
    <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
         wire:click.self="closeHolidayModal"
         @keydown.escape.window="$wire.closeHolidayModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-xl w-full shadow-2xl overflow-hidden aim-scale-in my-8">
            <div class="px-6 py-4 bg-[#f9f9fe] border-b border-[#eeedf2] flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-rose-50 border border-rose-200 flex items-center justify-center text-rose-700">
                        <x-icon name="flag" class="text-[20px]" />
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-[#001e40]">Manage Non-Working Holidays ({{ $year }})</h3>
                        <p class="text-[11px] text-[#43474f]">Dates added here are plotted on the calendar and automatically excluded from working-day document aging.</p>
                    </div>
                </div>
                <button type="button" wire:click="closeHolidayModal" class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-colors">
                    <x-icon name="close" class="text-[18px]" />
                </button>
            </div>

            <div class="p-6 space-y-5">
                <form wire:submit="saveHoliday" class="bg-[#f9f9fe] border border-[#eeedf2] rounded-xl p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">Holiday Date <span class="text-[#ba1a1a]">*</span></label>
                            <input type="date" wire:model="holidayDate"
                                   class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('holidayDate') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">Holiday Type</label>
                            <x-form-select
                                size="sm"
                                wire:model="holidayType"
                                :options="\App\Models\Holiday::TYPES"
                            />
                            @error('holidayType') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">Holiday Name <span class="text-[#ba1a1a]">*</span></label>
                        <input type="text" wire:model="holidayName" placeholder="e.g., Independence Day, Rizal Day, Local Charter Day..."
                               class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                        @error('holidayName') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex justify-end">
                        <x-primary-button type="submit" size="sm" icon="add" wire:loading.attr="disabled">
                            Add / Update Holiday
                        </x-primary-button>
                    </div>
                </form>

                <div class="space-y-2">
                    <h4 class="text-[11px] font-bold uppercase tracking-wider text-[#43474f]">
                        Configured Holidays in {{ $year }} ({{ ($yearHolidays ?? collect())->count() }})
                    </h4>
                    <div class="max-h-60 overflow-y-auto custom-scrollbar divide-y divide-[#eeedf2] border border-[#eeedf2] rounded-xl">
                        @forelse (($yearHolidays ?? collect()) as $holiday)
                            <div class="px-4 py-2.5 flex items-center justify-between gap-3 bg-white hover:bg-[#f9f9fe]">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono text-xs font-bold text-rose-700">{{ $holiday->date->format('M d, Y (D)') }}</span>
                                        <span class="px-2 py-0.5 rounded-full text-[9px] font-bold uppercase bg-rose-50 text-rose-800 border border-rose-200">{{ $holiday->type_label }}</span>
                                    </div>
                                    <p class="text-xs font-bold text-[#001e40] mt-0.5 truncate">{{ $holiday->name }}</p>
                                </div>
                                <x-icon-button type="button"
                                               wire:click="deleteHoliday({{ $holiday->id }})"
                                               icon="delete"
                                               variant="danger-ghost"
                                               size="sm"
                                               tooltip="Remove Holiday" />
                            </div>
                        @empty
                            <div class="p-6 text-center text-xs text-[#43474f]/70 italic">
                                No holidays configured for {{ $year }} yet.
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="px-6 py-3.5 bg-[#f9f9fe] border-t border-[#eeedf2] flex justify-end">
                <x-secondary-button type="button" size="sm" wire:click="closeHolidayModal">
                    Done
                </x-secondary-button>
            </div>
        </div>
    </div>
@endif
</div>
@endteleport
