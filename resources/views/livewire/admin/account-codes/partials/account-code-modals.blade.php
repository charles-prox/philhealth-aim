<div>
    {{-- 1. Create / Edit Account Code Modal --}}
    @if($showFormModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
             wire:click.self="closeFormModal"
             @keydown.escape.window="$wire.closeFormModal()">
            <div class="w-full max-w-lg bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-outline-variant flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#001e40]">
                        {{ $editingId ? 'Edit Account Code' : 'Add Account Code' }}
                    </h3>
                    <x-icon-button wire:click="closeFormModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>

                <form wire:submit.prevent="save" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Account Code <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="form.account_code" placeholder="e.g. 5020301001"
                                   class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg font-mono font-bold focus:bg-white focus:outline-primary" />
                            @error('form.account_code') <span class="text-[#ba1a1a] text-[10px] font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Account Group <span class="text-[#ba1a1a]">*</span></label>
                            <select wire:model="form.account_group" class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg focus:bg-white focus:outline-primary font-semibold">
                                @foreach($groups as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('form.account_group') <span class="text-[#ba1a1a] text-[10px] font-bold">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Account Name <span class="text-[#ba1a1a]">*</span></label>
                        <input type="text" wire:model="form.account_name" placeholder="e.g. Office Supplies Expenses - Regular Office Supplies"
                               class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg focus:bg-white focus:outline-primary" />
                        @error('form.account_name') <span class="text-[#ba1a1a] text-[10px] font-bold">{{ $message }}</span> @enderror
                    </div>

                    {{-- Multi-Year Assignment --}}
                    <div class="space-y-2">
                        <label class="block text-[11px] font-bold text-[#001e40]">Active Fiscal Years <span class="text-[#ba1a1a]">*</span></label>
                        <p class="text-[10px] text-on-surface-variant">Select one or more years when this account code is valid for Budget Officer use.</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach($formSelectableYears as $yr)
                                @php $checked = in_array((int) $yr, array_map('intval', $form->active_years), true); @endphp
                                <button type="button"
                                        wire:click="toggleFormYear({{ $yr }})"
                                        class="px-3 py-1.5 rounded-lg text-xs font-mono font-bold border transition-all {{ $checked ? 'bg-[#001e40] text-white border-[#001e40]' : 'bg-[#f9f9fe] text-[#43474f] border-outline-variant hover:border-[#001e40]' }}">
                                    {{ $yr }}
                                </button>
                            @endforeach
                        </div>
                        <div class="flex items-center gap-2 pt-1">
                            <input type="number" wire:model="form.customYear" placeholder="Add year (e.g. 2028)" min="2000" max="2100"
                                   class="w-40 text-xs p-2 bg-[#f9f9fe] border border-outline-variant rounded-lg font-mono focus:bg-white focus:outline-primary" />
                            <button type="button" wire:click="addCustomFormYear"
                                    class="px-3 py-2 bg-surface-container-highest hover:bg-surface-container-high text-[#001e40] rounded-lg text-xs font-bold">
                                + Add Year
                            </button>
                        </div>
                        @error('form.customYear') <span class="text-[#ba1a1a] text-[10px] font-bold block">{{ $message }}</span> @enderror
                        @error('form.active_years') <span class="text-[#ba1a1a] text-[10px] font-bold block">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Description / Notes (Optional)</label>
                        <textarea wire:model="form.description" rows="2" placeholder="Optional COA notes or applicability details..."
                                  class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg focus:bg-white focus:outline-primary"></textarea>
                    </div>

                    <label class="flex items-center gap-2.5 cursor-pointer pt-1">
                        <input type="checkbox" wire:model="form.is_active" class="rounded border-outline-variant text-[#001e40] focus:ring-[#001e40]" />
                        <span class="text-xs font-bold text-[#001e40]">Active (available for Budget Officer &amp; CU Processor selection)</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-3 border-t border-outline-variant">
                        <button type="button" wire:click="closeFormModal" class="px-4 py-2 bg-surface-container-highest text-on-surface rounded-lg text-xs font-bold">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-[#001e40] text-white hover:bg-[#003366] rounded-lg text-xs font-bold shadow-sm">
                            {{ $editingId ? 'Save Changes' : 'Add Account' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 2. Carry Over Active Accounts to Another Year Modal --}}
    @if($showCarryOverModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
             wire:click.self="$set('showCarryOverModal', false)">
            <div class="w-full max-w-md bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-outline-variant flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#001e40]">Carry Over Active Account Codes</h3>
                    <x-icon-button wire:click="$set('showCarryOverModal', false)" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>
                <form wire:submit.prevent="executeCarryOver" class="p-6 space-y-4">
                    <p class="text-xs text-on-surface-variant leading-relaxed">
                        Add the target fiscal year to all active account codes currently enabled in the source year. You can then edit or deactivate any discontinued accounts for the new year.
                    </p>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Source Year</label>
                            <input type="number" wire:model="carrySourceYear" min="2000" max="2100"
                                   class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg font-mono font-bold" />
                            @error('carrySourceYear') <span class="text-[#ba1a1a] text-[10px] font-bold">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold mb-1 text-[#001e40]">Target Year</label>
                            <input type="number" wire:model="carryTargetYear" min="2000" max="2100"
                                   class="w-full text-xs p-2.5 bg-[#f9f9fe] border border-outline-variant rounded-lg font-mono font-bold" />
                            @error('carryTargetYear') <span class="text-[#ba1a1a] text-[10px] font-bold">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 pt-3 border-t border-outline-variant">
                        <button type="button" wire:click="$set('showCarryOverModal', false)" class="px-4 py-2 bg-surface-container-highest text-on-surface rounded-lg text-xs font-bold">Cancel</button>
                        <button type="submit" class="px-4 py-2 bg-[#001e40] text-white hover:bg-[#003366] rounded-lg text-xs font-bold shadow-sm">Carry Over Accounts</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 3. Soft-Remove / Restore Confirmation Modal --}}
    @if($showConfirmModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-[#001e40]/50 backdrop-blur-sm"
             wire:click.self="cancelConfirmModal"
             @keydown.escape.window="$wire.cancelConfirmModal()">
            <div class="w-full max-w-md bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden">
                <div class="p-6 text-center space-y-3">
                    <div class="w-14 h-14 rounded-full mx-auto flex items-center justify-center {{ $confirmAction === 'restore' ? 'bg-blue-50 text-[#001e40]' : 'bg-red-50 text-[#ba1a1a]' }}">
                        <x-icon :name="$confirmAction === 'restore' ? 'restore_from_trash' : 'delete'" class="text-[28px]" />
                    </div>
                    <h3 class="text-base font-bold text-[#001e40]">
                        {{ $confirmAction === 'restore' ? 'Restore Account Code' : 'Soft-Remove Account Code' }}
                    </h3>
                    <p class="text-xs text-on-surface-variant leading-relaxed">
                        @if($confirmAction === 'restore')
                            Restore <strong class="text-[#001e40]">{{ $confirmAccountLabel }}</strong> back into the Account Codes registry?
                        @else
                            Soft-remove <strong class="text-[#001e40]">{{ $confirmAccountLabel }}</strong>? It will move to Archived and be hidden from Budget Officer selection while preserving historical PR records. You can restore it anytime.
                        @endif
                    </p>
                </div>
                <div class="px-6 py-4 bg-[#f9f9fe] border-t border-outline-variant flex gap-3">
                    <button type="button" wire:click="cancelConfirmModal"
                            class="flex-1 px-4 py-2 bg-white border border-outline-variant text-on-surface hover:bg-[#f4f3f8] rounded-xl text-xs font-bold">
                        Cancel
                    </button>
                    <button type="button" wire:click="executeConfirmedAction"
                            class="flex-1 px-4 py-2 text-white rounded-xl text-xs font-bold shadow-sm {{ $confirmAction === 'restore' ? 'bg-[#001e40] hover:bg-[#003366]' : 'bg-[#ba1a1a] hover:bg-[#93000a]' }}">
                        {{ $confirmAction === 'restore' ? 'Restore Account' : 'Soft-Remove Account' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
