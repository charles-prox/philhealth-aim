@props(['label' => '', 'icon' => null, 'placeholder' => 'Select an option', 'options' => [], 'disabledOptions' => [], 'disabledHint' => 'Already assigned as signatory', 'error' => null, 'multiple' => false, 'searchable' => false, 'placement' => 'bottom', 'wrap' => false, 'size' => 'md', 'name' => null, 'value' => null, 'autoSubmit' => false])

<div class="flex flex-col {{ $label ? 'gap-2' : '' }}" 
     :class="open ? 'relative z-[9999]' : ''"
     data-options="{{ json_encode($options) }}"
     data-disabled-options="{{ json_encode(array_values(array_map('strval', $disabledOptions))) }}"
     x-data="{ 
        open: false, 
        multiple: {{ $multiple ? 'true' : 'false' }},
        selected: @if($attributes->wire('model')->value() && isset($__livewire)) @entangle($attributes->wire('model')) @else @js($value) @endif,
        searchTerm: '',
        options: {{ json_encode($options) }},
        disabledOptions: {{ json_encode(array_values(array_map('strval', $disabledOptions))) }},
        
        getDropdownStyles() {
            if (!this.open || !this.$refs.button) return {};
            const rect = this.$refs.button.getBoundingClientRect();
            const placement = '{{ $placement }}';
            const spaceBelow = window.innerHeight - rect.bottom;
            const spaceAbove = rect.top;
            const useTop = (placement === 'top' || (spaceBelow < 250 && spaceAbove > spaceBelow));
            const menuWidth = rect.width < 120 ? Math.max(rect.width, 96) : Math.max(rect.width, 220);
            const clampedLeft = Math.max(8, Math.min(rect.left, window.innerWidth - menuWidth - 8));
            
            if (useTop) {
                return {
                    position: 'fixed',
                    bottom: (window.innerHeight - rect.top + 4) + 'px',
                    left: clampedLeft + 'px',
                    width: menuWidth + 'px',
                };
            } else {
                return {
                    position: 'fixed',
                    top: (rect.bottom + 4) + 'px',
                    left: clampedLeft + 'px',
                    width: menuWidth + 'px',
                };
            }
        },
        
        init() {
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((mutation) => {
                    if (mutation.type === 'attributes' && mutation.attributeName === 'data-options') {
                        this.options = JSON.parse(this.$el.getAttribute('data-options') || '{}');
                    }
                    if (mutation.type === 'attributes' && mutation.attributeName === 'data-disabled-options') {
                        this.disabledOptions = JSON.parse(this.$el.getAttribute('data-disabled-options') || '[]');
                    }
                });
            });
            observer.observe(this.$el, { attributes: true });
        },

        isOptionDisabled(val) {
            return Array.isArray(this.disabledOptions) && this.disabledOptions.includes(String(val));
        },
        
        get filteredOptions() {
            let result = [];
            for (const [key, value] of Object.entries(this.options)) {
                if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
                    // It's a group
                    let groupItems = Object.entries(value);
                    if (this.searchTerm) {
                        const term = this.searchTerm.toLowerCase();
                        const groupMatches = String(key).toLowerCase().includes(term);
                        if (!groupMatches) {
                            groupItems = groupItems.filter(([k, v]) => String(v).toLowerCase().includes(term));
                        }
                    }
                    if (groupItems.length > 0) {
                        result.push({ isGroup: true, label: key, items: groupItems });
                    }
                } else {
                    // It's a regular option
                    if (!this.searchTerm || String(value).toLowerCase().includes(this.searchTerm.toLowerCase())) {
                        result.push({ isGroup: false, value: key, label: value });
                    }
                }
            }
            return result;
        },

        get displayLabel() {
            let isSelectedSet = this.selected !== null && this.selected !== undefined && this.selected !== '';
            let selectedArray = Array.isArray(this.selected) ? this.selected : (isSelectedSet ? [this.selected] : []);
            
            const findLabel = (val) => {
                for (const [key, value] of Object.entries(this.options)) {
                    if (typeof value === 'object' && value !== null && !Array.isArray(value)) {
                        if (value[val] !== undefined) return String(value[val]).replace(' (Division Proper)', '');
                    } else {
                        if (key == val) return String(value).replace(' (Division Proper)', '');
                    }
                }
                return val;
            };
            
            if (this.multiple) {
                if (selectedArray.length === 0) return '{{ $placeholder }}';
                if (selectedArray.length === 1) return findLabel(selectedArray[0]);
                return selectedArray.length + ' selected';
            }
            return isSelectedSet ? findLabel(this.selected) : '{{ $placeholder }}';
        },

        select(val) {
            if (this.isOptionDisabled(val)) {
                return;
            }
            if (this.multiple) {
                // Ensure selected is an array
                if (!Array.isArray(this.selected)) this.selected = [];
                
                if (this.selected.includes(val)) {
                    this.selected = this.selected.filter(i => i !== val);
                } else {
                    this.selected.push(val);
                }
            } else {
                this.selected = val;
                this.open = false;
                @if($autoSubmit)
                this.$nextTick(() => {
                    const form = this.$el.closest('form');
                    if (form) form.submit();
                });
                @endif
            }
        },

        isSelected(val) {
            if (this.multiple) {
                return Array.isArray(this.selected) && this.selected.includes(val);
            }
            return this.selected == val;
        }
     }">
    @if($label)
        <div class="flex justify-between items-center">
            <label class="text-[12px] text-[#43474f] font-bold uppercase tracking-wide">
                {{ $label }}
                @if($attributes->has('required'))
                    <span class="text-red-500 ml-0.5">*</span>
                @endif
            </label>
        </div>
    @endif

    @if($name)
        <input type="hidden" name="{{ $name }}" :value="selected ?? ''">
    @endif

    <div class="relative" :class="open ? 'z-[9999]' : ''" @click.window="if (open && !$refs.button?.contains($event.target) && !$refs.menu?.contains($event.target)) open = false" @scroll.window.capture="if ($refs.menu && !$refs.menu.contains($event.target)) open = false" @resize.window="open = false">
        <!-- Trigger Button -->
        <button type="button" 
                x-ref="button"
                @click="open = !open" 
                {{ $attributes->except(['label', 'icon', 'error', 'options', 'placeholder', 'size', 'name', 'value', 'autoSubmit', 'disabledOptions', 'disabledHint'])->class([
                    'w-full bg-white border rounded-lg focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] transition-all flex items-center justify-between hover:border-[#001e40] group',
                    'py-2.5 text-sm' => $size === 'md',
                    'py-1.5 text-xs font-semibold' => $size === 'sm',
                    'border-red-500' => $error,
                    'border-[#c3c6d1]' => !$error,
                    'pl-10' => $icon && $size === 'md',
                    'pl-8' => $icon && $size === 'sm',
                    'px-4' => !$icon && $size === 'md',
                    'px-3' => !$icon && $size === 'sm',
                    'pr-3' => $size === 'sm',
                    'pr-4' => $size === 'md',
                ]) }}>
            <div class="flex items-center min-w-0 flex-1">
                @if($icon)
                    <x-icon :name="$icon" class="absolute {{ $size === 'sm' ? 'left-2.5 text-[16px]' : 'left-3 text-[20px]' }} top-1/2 -translate-y-1/2 text-[#43474f] group-hover:text-[#001e40] transition-colors" />
                @endif
                <span class="text-[#1a1c1f] text-left pr-2 {{ $wrap ? 'whitespace-normal break-words leading-snug' : 'whitespace-nowrap truncate' }}" x-text="displayLabel"></span>
            </div>
            <x-icon name="expand_more" class="inline-block text-[#43474f] {{ $size === 'sm' ? 'text-[17px]' : 'text-[20px]' }} transition-transform duration-200 flex-shrink-0" x-bind:class="open ? 'rotate-180' : 'rotate-0'" />
        </button>

        <!-- Dropdown Menu (teleported to body so parent transforms/overflow never offset fixed coordinates) -->
        <template x-teleport="body">
            <div x-show="open" 
                 x-ref="menu"
                 x-transition:enter="transition ease-out duration-100"
                 x-transition:enter-start="transform opacity-0 scale-95"
                 x-transition:enter-end="transform opacity-100 scale-100"
                 class="fixed z-[99999] bg-white border border-[#c3c6d1] rounded-xl shadow-xl overflow-hidden flex flex-col"
                 :style="getDropdownStyles()"
                 style="display: none;">
            
            @if($searchable)
                <div class="p-2 border-b border-[#eeedf2] bg-[#f9f9fe]">
                    <div class="relative">
                        <x-icon name="search" class="absolute left-2 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]" />
                        <input type="text" x-model="searchTerm" placeholder="Search..." 
                               class="w-full pl-8 pr-3 py-1.5 bg-white border border-[#c3c6d1] rounded-md text-xs focus:ring-1 focus:ring-[#001e40] focus:border-[#001e40]">
                    </div>
                </div>
            @endif

            <div class="max-h-72 overflow-y-auto custom-scrollbar p-1">
                <template x-for="(item, index) in filteredOptions" :key="index">
                    <div>
                        <template x-if="item.isGroup">
                            <div class="mb-1">
                                <div class="px-3 py-2 mt-1 text-[11px] font-bold text-[#43474f] uppercase tracking-wider bg-[#f4f3f8] rounded-md" x-text="item.label"></div>
                                <div class="mt-1 flex flex-col gap-0.5">
                                    <template x-for="[val, lab] in item.items" :key="val">
                                        <button type="button" 
                                                @click="select(val)"
                                                :disabled="isOptionDisabled(val)"
                                                class="w-full text-left px-3 pl-4 py-2 text-sm transition-colors flex items-center justify-between rounded-lg group"
                                                :class="isOptionDisabled(val) ? 'opacity-45 cursor-not-allowed bg-[#f4f3f8]/60 text-[#43474f]' : 'text-[#43474f] hover:bg-[#eeedf2] hover:text-[#001e40]'">
                                            <div class="flex-1 min-w-0 pr-2">
                                                <template x-if="lab.includes(' — ')">
                                                    <div class="flex flex-col py-0.5">
                                                        <span class="font-bold text-sm" :class="isSelected(val) ? 'text-[#001e40]' : 'text-[#1a1c1f]'" x-text="lab.split(' — ')[0]"></span>
                                                        <span class="text-xs text-[#43474f]/70 group-hover:text-[#001e40]/70" x-text="lab.split(' — ')[1]"></span>
                                                    </div>
                                                </template>
                                                <template x-if="!lab.includes(' — ')">
                                                    <span class="whitespace-normal break-words leading-snug block" :class="isSelected(val) ? 'font-bold text-[#001e40]' : ''" x-text="lab"></span>
                                                </template>
                                            </div>
                                            <span x-show="isOptionDisabled(val)" class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#eeedf2] text-[#43474f] shrink-0">{{ $disabledHint }}</span>
                                            <x-icon name="check" x-show="!isOptionDisabled(val) && isSelected(val)" class="text-[18px] text-[#001e40] flex-shrink-0" />
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="!item.isGroup">
                            <button type="button" 
                                    @click="select(item.value)"
                                    :disabled="isOptionDisabled(item.value)"
                                    class="w-full text-left px-3 py-2 text-sm transition-colors flex items-center justify-between rounded-lg group"
                                    :class="isOptionDisabled(item.value) ? 'opacity-45 cursor-not-allowed bg-[#f4f3f8]/60 text-[#43474f]' : 'text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40]'">
                                <div class="flex-1 min-w-0 pr-2">
                                    <template x-if="item.label.includes(' — ')">
                                        <div class="flex flex-col py-0.5">
                                            <span class="font-bold text-sm" :class="isSelected(item.value) ? 'text-[#001e40]' : 'text-[#1a1c1f]'" x-text="item.label.split(' — ')[0]"></span>
                                            <span class="text-xs text-[#43474f]/70 group-hover:text-[#001e40]/70" x-text="item.label.split(' — ')[1]"></span>
                                        </div>
                                    </template>
                                    <template x-if="!item.label.includes(' — ')">
                                        <span class="whitespace-normal break-words leading-snug block" :class="isSelected(item.value) ? 'font-bold text-[#001e40]' : ''" x-text="item.label"></span>
                                    </template>
                                </div>
                                <span x-show="isOptionDisabled(item.value)" class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-[#eeedf2] text-[#43474f] shrink-0">{{ $disabledHint }}</span>
                                <x-icon name="check" x-show="!isOptionDisabled(item.value) && isSelected(item.value)" class="text-[18px] text-[#001e40] flex-shrink-0" />
                            </button>
                        </template>
                    </div>
                </template>
                <div x-show="filteredOptions.length === 0" class="p-4 text-center text-xs text-[#43474f] italic">
                    No results found
                </div>
            </div>
            </div>
        </template>
    </div>
</div>

@if($error)
    <p class="text-xs text-red-600 mt-1">{{ $error }}</p>
@endif
