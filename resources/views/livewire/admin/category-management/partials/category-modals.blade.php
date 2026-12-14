<div>
@teleport('body')
<div>
    @if($showChecklistModal && $this->selectedCategory)
        @php
            $cat = $this->selectedCategory;
            $items = $cat->checklist_items ?? [];
        @endphp
        <div class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
            <div class="w-full max-w-3xl bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[85vh] aim-scale-in">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-outline-variant flex items-start justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded bg-[#001e40] text-white font-mono text-[11px] font-bold">
                                {{ $cat->svp_code }}
                            </span>
                            <span class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">
                                {{ $cat->mode_of_procurement }}
                            </span>
                        </div>
                        <h3 class="text-sm font-bold text-[#001e40] leading-snug">{{ $cat->name }}</h3>
                    </div>
                    <button type="button"
                            wire:click="closeChecklistModal"
                            class="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container-highest transition-colors"
                            title="Close">
                        <x-icon name="close" class="text-[20px]" />
                    </button>
                </div>

                <div class="p-6 overflow-y-auto custom-scrollbar">
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-surface-container-high border-b border-outline-variant text-on-surface-variant">
                                <th class="p-3 w-12 text-center font-bold">#</th>
                                <th class="p-3 font-bold">Document / Requirement</th>
                                <th class="p-3 w-44 font-bold">Presentation</th>
                                <th class="p-3 w-28 text-center font-bold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant">
                            @foreach($items as $item)
                                @php $isRequired = (bool) ($item['required'] ?? true); @endphp
                                <tr class="hover:bg-surface-container-low">
                                    <td class="p-3 text-center font-mono font-bold text-[#001e40] align-top">
                                        {{ $item['number'] }}
                                    </td>
                                    <td class="p-3 text-on-surface font-medium leading-relaxed align-top">
                                        {{ $item['label'] }}
                                    </td>
                                    <td class="p-3 align-top">
                                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold {{ $isRequired ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                            {{ $item['presentation'] ?? 'original' }}
                                        </span>
                                    </td>
                                    <td class="p-3 text-center align-top">
                                        @if($isRequired)
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                                Required
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                                If Applicable
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-3 bg-[#f9f9fe] border-t border-outline-variant flex items-center justify-between">
                    <span class="text-[11px] text-on-surface-variant font-medium">
                        Source: PhilHealth Corporate Memorandum No. 2026-0001 (Annex A)
                    </span>
                    <button type="button"
                            wire:click="closeChecklistModal"
                            class="px-4 py-1.5 bg-[#001e40] text-white hover:bg-[#003272] rounded-lg text-xs font-bold transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Create / Edit Category & SVP Checklist Modal (System Admin) --}}
    @if($showFormModal)
        <div class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
             wire:click.self="closeFormModal"
             @keydown.escape.window="$wire.closeFormModal()">
            <div class="w-full max-w-4xl bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[90vh] aim-scale-in">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-outline-variant flex items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-[#001e40]">
                            {{ $editingCategoryId ? 'Edit Procurement Category & Checklist' : 'Add Procurement Category / SVP Group' }}
                        </h3>
                        <p class="text-xs text-[#43474f] mt-0.5">
                            Add a category under an existing SVP group or define a new SVP code with its required document checklist.
                        </p>
                    </div>
                    <x-icon-button wire:click="closeFormModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>

                <form wire:submit="saveCategory" class="p-6 space-y-5 overflow-y-auto custom-scrollbar">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">SVP Group Target *</label>
                            <div class="flex items-center gap-2 mb-2">
                                <button type="button"
                                        wire:click="$set('svpMode', 'existing')"
                                        class="px-3 py-1.5 text-xs font-bold rounded-lg border {{ $svpMode === 'existing' ? 'bg-[#001e40] text-white border-[#001e40]' : 'bg-white text-[#43474f] border-[#c3c6d1]' }}">
                                    Existing SVP Group
                                </button>
                                <button type="button"
                                        wire:click="$set('svpMode', 'new')"
                                        class="px-3 py-1.5 text-xs font-bold rounded-lg border {{ $svpMode === 'new' ? 'bg-[#001e40] text-white border-[#001e40]' : 'bg-white text-[#43474f] border-[#c3c6d1]' }}">
                                    New SVP Code
                                </button>
                            </div>
                            @if($svpMode === 'existing')
                                @php
                                    $svpOpts = collect($existingSvpCodes)->mapWithKeys(fn ($c) => [$c => $c])->all();
                                @endphp
                                <x-form-select wire:model.live="svpCode" :options="$svpOpts" size="sm" />
                            @else
                                <input type="text"
                                       wire:model="newSvpCode"
                                       placeholder="e.g. SVP4 or SVP5"
                                       class="w-full px-3 py-2 text-xs font-mono uppercase border border-[#c3c6d1] rounded-xl focus:ring-2 focus:ring-[#001e40] outline-none" />
                                @error('newSvpCode') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                            @endif
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Item Tracking Type *</label>
                            <x-form-select
                                wire:model="trackingType"
                                size="sm"
                                :options="[
                                    'SERVICE' => 'SERVICE (Catering, Training, Repairs)',
                                    'CONSUMABLE' => 'CONSUMABLE (Supplies & Equipment)',
                                ]"
                            />
                            @error('trackingType') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Category Name *</label>
                            <input type="text"
                                   wire:model="categoryName"
                                   placeholder="e.g. Catering Services"
                                   class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-xl focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('categoryName') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Mode of Procurement *</label>
                            <input type="text"
                                   wire:model="modeOfProcurement"
                                   class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-xl focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('modeOfProcurement') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Generated Order Type *</label>
                            <x-form-select
                                wire:model="orderDocumentType"
                                size="sm"
                                :options="[
                                    'PO' => 'PO — Purchase Order',
                                    'JO' => 'JO — Job Order',
                                ]"
                            />
                            @error('orderDocumentType') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    {{-- Checklist Builder --}}
                    <div class="space-y-2.5 pt-2 border-t border-[#eeedf2]">
                        <div class="flex items-center justify-between">
                            <div>
                                <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider">Required Document Checklist</h4>
                                <p class="text-[11px] text-[#43474f]">Used on PR Review &amp; Submit and GSU Verification for PRs under this category.</p>
                            </div>
                            <x-secondary-button type="button" size="sm" icon="add" wire:click="addChecklistRow">
                                Add Document Row
                            </x-secondary-button>
                        </div>

                        <div class="space-y-2">
                            @foreach($checklistRows as $idx => $row)
                                <div class="grid grid-cols-12 gap-2 items-center bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl p-2.5">
                                    <div class="col-span-1 text-center font-mono text-xs font-bold text-[#001e40]">
                                        #{{ $idx + 1 }}
                                    </div>
                                    <div class="col-span-6">
                                        <input type="text"
                                               wire:model="checklistRows.{{ $idx }}.label"
                                               placeholder="Document requirement description..."
                                               class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                                        @error("checklistRows.{$idx}.label") <p class="text-[10px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                                    </div>
                                    <div class="col-span-2">
                                        <input type="text"
                                               wire:model="checklistRows.{{ $idx }}.presentation"
                                               placeholder="original / copy"
                                               class="w-full px-2.5 py-1.5 text-xs bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                                    </div>
                                    <div class="col-span-2 flex items-center justify-center">
                                        <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-[#001e40] cursor-pointer">
                                            <input type="checkbox" wire:model="checklistRows.{{ $idx }}.required" class="rounded border-[#c3c6d1] text-[#001e40]" />
                                            <span>Required</span>
                                        </label>
                                    </div>
                                    <div class="col-span-1 flex justify-end">
                                        <x-icon-button type="button"
                                                       wire:click="removeChecklistRow({{ $idx }})"
                                                       icon="delete"
                                                       variant="danger"
                                                       size="sm"
                                                       tooltip="Remove row" />
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-end gap-3">
                        <x-secondary-button type="button" wire:click="closeFormModal">Cancel</x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" icon="save">
                            {{ $editingCategoryId ? 'Save Changes' : 'Create Category' }}
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endteleport
</div>
