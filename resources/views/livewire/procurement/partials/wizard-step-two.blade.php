<div class="bg-white border border-[#c3c6d1] rounded-2xl p-8 shadow-sm mt-8 mb-6 space-y-4"
     x-data="{
        basket: $wire.entangle('basket'),
        availableBudget: {{ $this->availableBudget }},
        formatPrice(val) {
            return new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(val || 0);
        },
        get totalValue() {
            return Object.values(this.basket || {}).reduce((sum, item) => {
                if (!item) return sum;
                return sum + (parseFloat(item.qty || 0) * parseFloat(item.unit_cost || 0));
            }, 0);
        }
     }">
    <div class="border-b border-[#eeedf2] pb-4">
        <h3 class="text-xl font-bold text-[#001e40]">Enter PR Metadata & Items Details</h3>
        <p class="text-xs text-[#43474f] mt-1">Configure item descriptions, quantities, and cost alongside references.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 items-stretch">
        {{-- Form inputs --}}
        <div class="lg:col-span-2 flex flex-col gap-6">
            
            {{-- Metadata Fields --}}
            <div class="bg-[#f9f9fe] border border-[#eeedf2] p-5 rounded-2xl space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-1">
                    <h4 class="text-sm font-bold text-[#001e40] uppercase tracking-wider flex items-center gap-1.5">
                        <x-icon name="info" class="text-[18px]" /> PR General Info
                    </h4>
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-[#eeedf2]/70 border border-[#c3c6d1] rounded-lg text-xs font-mono font-bold text-[#43474f]" title="System Tracking Number">
                        <x-icon name="lock" class="text-[14px] text-[#43474f]/70" />
                        <span>{{ $form->trackingNumber }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">Prepared By (Admin Designate) <span class="text-[#ba1a1a]">*</span></label>
                        <x-form-select
                            label=""
                            placeholder="Select Preparer (Admin Designate)..."
                            icon="badge"
                            searchable
                            wire:model.live="form.preparedById"
                            :options="$this->validRequesters->toArray()"
                            :disabled="$inputsDisabled"
                        />
                        <p class="text-[10px] text-[#43474f]/70 mt-1">Defaults to your office's Admin Designate.</p>
                        @error('form.preparedById') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">Requested By <span class="text-[#ba1a1a]">*</span></label>
                        <x-form-select
                            label=""
                            placeholder="Select Requesting Officer..."
                            icon="person"
                            searchable
                            wire:model.live="form.requestedById"
                            :options="$this->validRequesters->toArray()"
                            :disabledOptions="$this->disabledRequesterIds"
                            disabledHint="Already in Recommended/Approved By"
                            :disabled="$inputsDisabled"
                        />
                        <p class="text-[10px] text-[#43474f]/70 mt-1">Same-office staff; excludes Recommended/Approved By.</p>
                        @error('form.requestedById') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">Recommended By <span class="text-[#ba1a1a]">*</span></label>
                        <x-form-select label="" placeholder="Select Recommending Officer..." icon="recommend" searchable wire:model.live="form.recommendedById" :options="$this->validRecommenders->toArray()" :disabled="$inputsDisabled" />
                        @if($this->validRecommenders->isEmpty())
                            <p class="text-[10px] text-amber-600 mt-1 flex items-center gap-1"><x-icon name="warning" class="text-[13px]" /> No authorized recommenders configured in the Signatory Registry. Contact your system administrator.</p>
                        @endif
                        @error('form.recommendedById') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">Approved By <span class="text-[#ba1a1a]">*</span></label>
                        <x-form-select label="" placeholder="Select Approving Officer..." icon="person_check" searchable wire:model.live="form.approvedById" :options="$this->validApprovers->toArray()" :disabled="$inputsDisabled" />
                        @if($this->validApprovers->isEmpty())
                            <p class="text-[10px] text-amber-600 mt-1 flex items-center gap-1"><x-icon name="warning" class="text-[13px]" /> No authorized approving officers configured in the Signatory Registry. Contact your system administrator.</p>
                        @endif
                        @error('form.approvedById') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Event Scheduling Flag -->
                    <div>
                        <x-form-select 
                            label="Is this request tied to an event?" 
                            placeholder="Select Yes/No..." 
                            icon="event" 
                            required
                            wire:model.live="form.isTiedToEvent" 
                            :options="[
                                '1' => 'Yes, scheduled event',
                                '0' => 'No, regular purchase'
                            ]" 
                            :disabled="$inputsDisabled" 
                            :error="$errors->first('form.isTiedToEvent')"
                        />
                    </div>

                    <!-- Conditional Animated Date Field Input Element -->
                    <div wire:key="event-date-picker-{{ $form->isTiedToEvent ? 'enabled' : 'disabled' }}-{{ $inputsDisabled ? 'locked' : 'open' }}"
                         class="transition-opacity duration-200 {{ $form->isTiedToEvent ? 'opacity-100' : 'opacity-40 pointer-events-none' }}">
                        <x-event-date-picker
                            label="Date of Event"
                            placeholder="Select date, range, or multiple dates..."
                            :required="(bool) $form->isTiedToEvent"
                            wire:model.live="form.eventDates"
                            :disabled="!$form->isTiedToEvent || $inputsDisabled"
                            :error="$errors->first('form.eventDates') ?: $errors->first('form.eventDates.*') ?: $errors->first('form.eventDate')"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">Purpose / Justification <span class="text-[#ba1a1a]">*</span></label>
                    <textarea wire:model="form.purpose" placeholder="Provide the operational justification..." class="w-full px-4 py-3 bg-white border border-[#c3c6d1] rounded-xl text-sm focus:ring-2 focus:ring-[#001e40] outline-none transition-all resize-none min-h-[100px]" {{ $inputsDisabled ? 'disabled' : '' }}></textarea>
                    @error('form.purpose') <p class="text-[11px] text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            {{-- Item Specifications --}}
            <div class="space-y-4">
                <h4 class="text-sm font-bold text-[#001e40] uppercase tracking-wider flex items-center gap-1.5">
                    <x-icon name="receipt_long" class="text-[18px]" /> PR Line Items Configuration
                </h4>

                <div class="space-y-4">
                    @php
                        $isSvp3Or4 = in_array($this->selectedCategoryModel?->svp_code, ['SVP3', 'SVP4'], true);
                        $appLineItem = \App\Models\AppLineItem::find($selectedAppLineId);
                        $available = 0;
                        if ($appLineItem) {
                            $available = $appLineItem->approved_budget - $appLineItem->utilized_budget;
                            if ($this->folderId) {
                                $existingCost = \App\Models\PrItem::where('folder_id', $this->folderId)
                                    ->where('app_line_item_id', $selectedAppLineId)
                                    ->sum('estimated_total_cost');
                                $available += $existingCost;
                            }
                        }
                    @endphp
                    @if($appLineItem)
                        <div class="p-5 border border-[#c3c6d1] rounded-2xl bg-white space-y-4 shadow-2xs relative">
                            <div class="flex justify-between items-start border-b border-[#eeedf2] pb-3">
                                <div>
                                    <h5 class="font-bold text-sm text-[#001e40]">PR Items List</h5>
                                    <p class="text-[10px] text-[#43474f]/70 mt-0.5 uppercase tracking-wider font-semibold">
                                        Funded by APP Line remaining budget: <span class="font-bold text-green-700">₱{{ number_format($available, 2) }} available</span>
                                    </p>
                                </div>
                            </div>

                            <div class="space-y-4 divide-y divide-[#eeedf2] -mt-2">
                                @forelse($basket as $basketKey => $basketItem)
                                    <div class="pt-4 first:pt-2 space-y-3" x-init="if (!basket['{{ $basketKey }}']) basket['{{ $basketKey }}'] = { description: '', unit: 'pcs', qty: 1, unit_cost: 0.00 }">
                                        <div class="flex justify-between items-center border-b border-[#eeedf2]/60 pb-2">
                                            <span class="text-[10px] font-bold text-[#001e40] uppercase tracking-wider">Item #{{ $loop->iteration }} Details</span>
                                            @if(!$inputsDisabled)
                                                <button type="button" wire:click="removeItemRow('{{ $basketKey }}')" class="px-3 py-1 bg-[#ba1a1a]/10 hover:bg-[#ba1a1a]/20 text-[#ba1a1a] border border-[#ba1a1a]/20 rounded-lg text-[10px] font-bold transition-all flex items-center gap-1 active:scale-95">
                                                    <x-icon name="delete" class="text-[14px]" /> Remove Row
                                                </button>
                                            @endif
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                            <!-- Left Column: Particulars / Description (textarea) -->
                                            <div>
                                                <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Item Particulars <span class="text-[#ba1a1a]">*</span></label>
                                                <textarea wire:model.blur="basket.{{ $basketKey }}.description" x-model="basket['{{ $basketKey }}']['description']" placeholder="Enter detailed item particulars/description..." rows="3" class="w-full bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg px-3 py-2 text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none text-[#001e40] resize-y" {{ $inputsDisabled ? 'disabled' : '' }}></textarea>
                                                @if($isSvp3Or4)
                                                    <div class="mt-1.5 flex items-center gap-1.5 text-[10px]">
                                                        <span class="px-1.5 py-0.5 rounded font-bold uppercase tracking-wider text-[9px]"
                                                              :class="parseFloat(basket['{{ $basketKey }}']?.unit_cost || 0) >= 50000 ? 'bg-indigo-50 text-indigo-800 border border-indigo-200' : 'bg-sky-50 text-sky-800 border border-sky-200'"
                                                              x-text="parseFloat(basket['{{ $basketKey }}']?.unit_cost || 0) >= 50000 ? 'CapEx' : 'Semi-Ex'"></span>
                                                        <span class="text-[#43474f] font-medium"
                                                              x-text="parseFloat(basket['{{ $basketKey }}']?.unit_cost || 0) >= 50000 ? 'Capital Expenditure (Unit price ≥ ₱50,000)' : 'Semi-Expendable (Unit price below ₱50,000)'"></span>
                                                    </div>
                                                @endif
                                                @error("basket.{$basketKey}.description")
                                                    <p class="text-[10px] text-[#ba1a1a] mt-1">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <!-- Right Column: Unit, Qty, Cost -->
                                            <div class="space-y-3">
                                                <div class="grid grid-cols-3 gap-2.5">
                                                    <div>
                                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Unit <span class="text-[#ba1a1a]">*</span></label>
                                                        <input type="text" wire:model.blur="basket.{{ $basketKey }}.unit" x-model="basket['{{ $basketKey }}']['unit']" placeholder="pcs, box, ream" class="w-full bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg px-3 py-2 text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none text-[#001e40]" {{ $inputsDisabled ? 'disabled' : '' }}  />
                                                        @error("basket.{$basketKey}.unit")
                                                            <p class="text-[10px] text-[#ba1a1a] mt-1">{{ $message }}</p>
                                                        @enderror
                                                    </div>

                                                    <div>
                                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Quantity <span class="text-[#ba1a1a]">*</span></label>
                                                        <input type="number" min="1" wire:model.blur="basket.{{ $basketKey }}.qty" x-model.number="basket['{{ $basketKey }}']['qty']" placeholder="1" class="w-full bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg px-3 py-2 text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none text-[#001e40]" {{ $inputsDisabled ? 'disabled' : '' }} />
                                                        @error("basket.{$basketKey}.qty")
                                                            <p class="text-[10px] text-[#ba1a1a] mt-1">{{ $message }}</p>
                                                        @enderror
                                                    </div>

                                                    <div>
                                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Est. Unit Cost <span class="text-[#ba1a1a]">*</span></label>
                                                        <div class="relative">
                                                            <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-xs font-bold text-[#43474f]">₱</span>
                                                            <input type="number" step="0.01" min="0" wire:model.blur="basket.{{ $basketKey }}.unit_cost" x-model.number="basket['{{ $basketKey }}']['unit_cost']" placeholder="0.00" class="w-full pl-5 pr-2 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none text-[#001e40]" {{ $inputsDisabled ? 'disabled' : '' }} />
                                                        </div>
                                                        @error("basket.{$basketKey}.unit_cost")
                                                            <p class="text-[10px] text-[#ba1a1a] mt-1">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                </div>

                                                <div class="flex justify-between items-center text-[11px] font-bold text-[#43474f] pt-1">
                                                    <span>Subtotal</span>
                                                    <span class="text-[#001e40]" x-text="'₱' + formatPrice((basket['{{ $basketKey }}'] ? basket['{{ $basketKey }}']['qty'] : 0) * (basket['{{ $basketKey }}'] ? basket['{{ $basketKey }}']['unit_cost'] : 0))"></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-10 text-xs text-[#43474f]/50 italic">
                                        No line items configured yet. Click "+ Add Item Row" below to add your first item particulars.
                                    </div>
                                @endforelse
                            </div>

                            @error('basket')
                                <div class="p-3 bg-red-50 border border-red-200 text-red-700 text-xs rounded-xl font-bold flex items-center gap-1.5 shadow-2xs">
                                    <x-icon name="error" class="text-[16px] text-red-600" />
                                    {{ $message }}
                                </div>
                            @enderror

                            @if(!$inputsDisabled)
                                <div class="flex justify-start border-t border-[#eeedf2] pt-3">
                                    <button type="button" wire:click="addItemRowToAppLine({{ $selectedAppLineId }})" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#f9f9fe] hover:bg-[#eeedf2] text-[#001e40] border border-[#c3c6d1] hover:border-[#001e40] text-[11px] font-bold rounded-lg shadow-2xs transition-all">
                                        <x-icon name="add" class="text-[15px]" /> Add Item Row
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

        </div>

        {{-- Summary Side card --}}
        <div class="lg:col-span-1 sticky top-[176px] space-y-4">
            <!-- Step 2 PR Categorization & Events Card -->
            <div class="bg-[#f9f9fe] border border-[#eeedf2] rounded-2xl p-5 shadow-2xs space-y-4">
                <div class="flex items-center gap-2 border-b border-[#eeedf2] pb-3">
                    <div class="w-8 h-8 rounded-lg bg-[#001e40]/10 flex items-center justify-center text-[#001e40]">
                        <x-icon name="category" class="text-[18px]" />
                    </div>
                    <div>
                        <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider">PR Categorization</h4>
                    </div>
                </div>
                
                <div class="space-y-4">
                    <!-- Type of Request Dropdown -->
                    <div>
                        <x-form-select
                            label="Type of Request"
                            placeholder="Select Type of Request..."
                            icon="assignment"
                            required
                            wire:model.live="form.requestType"
                            :options="\App\Models\ProcurementFolder::requestTypeOptions()"
                            :disabled="$inputsDisabled"
                            :error="$errors->first('form.requestType')"
                        />
                        @php
                            $selectedReqMeta = \App\Models\ProcurementFolder::REQUEST_TYPES[$form->requestType] ?? null;
                        @endphp
                        @if($selectedReqMeta)
                            <div class="mt-2 p-3 rounded-xl text-[11px] leading-relaxed {{ $selectedReqMeta['badge'] }}">
                                <div class="font-bold flex items-center gap-1.5 mb-0.5">
                                    <x-icon :name="$form->requestType === 'KALIWAAN' ? 'bolt' : ($selectedReqMeta['requires_po'] ? 'local_shipping' : 'payments')" class="text-[15px]" />
                                    <span>{{ $selectedReqMeta['label'] }}</span>
                                </div>
                                <p>{{ $selectedReqMeta['description'] }}</p>
                            </div>
                        @endif
                    </div>

                    <!-- Procurement Category Dropdown Element (SVP1–SVP4) -->
                    <div class="space-y-2">
                        <x-form-select 
                            label="Procurement Category (Small Value Procurement)" 
                            placeholder="Select Category..." 
                            icon="category" 
                            required
                            searchable
                            wrap
                            wire:model.live="form.procurementCategory" 
                            :options="$this->categories" 
                            :disabled="$inputsDisabled" 
                            :error="$errors->first('form.procurementCategory')"
                        />
                        @if($this->selectedCategoryModel)
                            @php $svpCat = $this->selectedCategoryModel; @endphp
                            <div class="p-3 rounded-xl border border-[#c3c6d1] bg-[#f9f9fe] text-[11px] leading-relaxed text-[#001e40]">
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <span class="font-bold flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded bg-[#001e40] text-white font-mono text-[10px]">{{ $svpCat->svp_code }}</span>
                                        <span>Required Document Checklist</span>
                                    </span>
                                    <span class="text-[10px] font-bold text-[#43474f]">
                                        {{ $svpCat->required_checklist_count }} required · {{ $svpCat->optional_checklist_count }} if applicable
                                    </span>
                                </div>
                                <p class="text-[10px] text-[#43474f]">
                                    The Procurement Officer will verify your submitted attachments against the official <strong>{{ $svpCat->svp_code }}</strong> checklist under PhilHealth CM 2026-0001.
                                </p>
                                @if(in_array($svpCat->svp_code, ['SVP3', 'SVP4'], true))
                                    <p class="text-[10px] text-[#001e40] font-semibold mt-1.5 pt-1.5 border-t border-[#c3c6d1]/60">
                                        Auto Sub-Category: Items with unit price ≥ ₱50,000 are tagged <strong>CapEx</strong>; below ₱50,000 are tagged <strong>Semi-Ex</strong>.
                                    </p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- PR Summary Card -->
            <div class="bg-[#f9f9fe] border border-[#eeedf2] rounded-2xl p-6 flex flex-col justify-between">
                <div class="flex flex-col gap-6">
                    <div class="flex items-center gap-2 border-b border-[#eeedf2] pb-3">
                        <div class="w-8 h-8 rounded-lg bg-[#001e40]/10 flex items-center justify-center text-[#001e40]">
                            <x-icon name="receipt_long" class="text-[18px]" />
                        </div>
                        <div>
                            <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider">PR Summary</h4>
                        </div>
                    </div>

                    <div class="space-y-4">
                        @if($this->selectedAppLine)
                            <div class="bg-white border border-[#eeedf2] rounded-xl p-4 shadow-sm space-y-2">
                                <span class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider block">Funding APP Line Source</span>
                                <p class="text-xs font-bold text-[#001e40] leading-snug">{{ $this->selectedAppLine->description }}</p>
                                <p class="text-[10px] text-[#43474f]/70 truncate" title="{{ $this->selectedAppLine->project_title }}">{{ $this->selectedAppLine->project_title }}</p>
                                <div class="pt-2 border-t border-[#eeedf2] flex justify-between items-center text-[10px]">
                                    <span class="font-bold text-[#43474f]/60 uppercase">Available Budget:</span>
                                    <span class="font-bold text-green-700">₱{{ number_format($this->selectedAppLine->approved_budget - $this->selectedAppLine->utilized_budget, 2) }}</span>
                                </div>
                            </div>
                        @endif
                        <div class="bg-white border border-[#eeedf2] rounded-xl p-4 shadow-sm">
                            <span class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider block">PR Estimated Value</span>
                            <span class="text-2xl font-bold block mt-1 transition-colors duration-200"
                                  :class="totalValue > availableBudget ? 'text-red-600' : 'text-green-700'"
                                  x-text="'₱' + formatPrice(totalValue)"></span>
                        </div>

                        <template x-if="totalValue > availableBudget">
                            <div class="bg-red-50 border border-red-200 rounded-xl p-4 flex gap-3 text-red-800 transition-all">
                                <x-icon name="warning" class="text-[20px] text-red-600 shrink-0 mt-0.5" />
                                <div class="space-y-1">
                                    <h5 class="text-xs font-bold uppercase tracking-wider text-red-900">Budget Limit Exceeded</h5>
                                    <p class="text-[11px] leading-relaxed font-semibold">
                                        Combined items cost (<span x-text="'₱' + formatPrice(totalValue)"></span>) under {{ $this->selectedAppLine?->project_title ?? 'Selected APP Line' }} exceeds available budget of <span x-text="'₱' + formatPrice(availableBudget)"></span>.
                                    </p>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Buttons --}}
    <div class="border-t border-[#eeedf2] pt-6 flex flex-wrap justify-between items-center gap-3">
        <button type="button" wire:click="prevStep" class="px-5 py-2.5 text-sm font-bold text-[#43474f] hover:bg-[#eeedf2] rounded-xl transition-all flex items-center gap-2">
            <x-icon name="arrow_back" class="text-[18px]" /> Back to Catalog
        </button>
        <div class="flex flex-wrap items-center gap-3">
            @if($draftSavedAt)
                <span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg flex items-center gap-1">
                    <x-icon name="check_circle" class="text-[14px]" />
                    Saved at {{ $draftSavedAt }}
                </span>
            @endif
            @if(!$entirelyLocked)
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled" wire:target="saveDraft"
                        class="px-5 py-2.5 bg-white hover:bg-[#f4f3f8] text-[#001e40] border border-[#c3c6d1] hover:border-[#001e40] font-bold text-sm rounded-xl active:scale-95 transition-all flex items-center gap-2 shadow-2xs disabled:opacity-60">
                    <span wire:loading wire:target="saveDraft" class="w-4 h-4 border-2 border-[#001e40] border-t-transparent rounded-full animate-spin"></span>
                    <x-icon name="save" wire:loading.remove wire:target="saveDraft" class="text-[18px]" />
                    <span>Save as Draft</span>
                </button>
            @endif
            <button type="button" wire:click="nextStep" class="px-6 py-2.5 bg-[#001e40] text-white font-bold text-sm rounded-xl hover:bg-[#1f3f66] active:scale-95 transition-all flex items-center gap-2 shadow-md">
                Next: Review & Submit <x-icon name="arrow_forward" class="text-[18px]" />
            </button>
        </div>
    </div>
</div>
