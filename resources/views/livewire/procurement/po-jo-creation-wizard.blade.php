<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', ($existingIssuedPoId ? 'Edit ' : 'Create ') . ($orderType === 'JO' ? 'Job Order (JO)' : 'Purchase Order (PO)'))

    {{-- Top Bar & Step Indicator --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#001e40] to-[#1f477b] text-white flex items-center justify-center shadow-sm">
                <x-icon name="receipt_long" class="text-[22px]" />
            </div>
            <div>
                <h2 class="text-base font-bold text-[#001e40]">
                    {{ $existingIssuedPoId ? 'Edit' : 'Create' }} {{ $orderType === 'JO' ? 'Job Order (JO)' : 'Purchase Order (PO)' }}
                </h2>
                <p class="text-xs text-[#43474f]">
                    PR: <strong class="font-mono text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</strong>
                    · {{ $folder->office_display_label }}
                    @if ($folder->event_start_date)
                        · <span class="text-amber-800 font-bold">Event: {{ $folder->event_start_date->format('M d, Y') }}</span>
                    @endif
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2">
            @foreach ([1 => '1. Order Info & Terms', 2 => '2. PO / JO Items', 3 => '3. Checklist & Generate'] as $idx => $label)
                <button type="button"
                        wire:click="goToStep({{ $idx }})"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all {{ $step === $idx ? 'bg-[#001e40] text-white shadow-sm' : ($step > $idx ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-[#f4f3f8] text-[#43474f]') }}">
                    {{ $label }}
                </button>
            @endforeach
            <x-secondary-button type="button" size="sm" icon="arrow_back" wire:click="cancelWizard">Back</x-secondary-button>
        </div>
    </div>

    @error('poNumber')
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-xs font-bold text-[#ba1a1a] flex items-start gap-2">
            <x-icon name="warning" class="text-[18px] shrink-0" />
            <span>{{ $message }}</span>
        </div>
    @enderror

    {{-- STEP 1: Order Info, Supplier, Terms & PhilGEPS Award --}}
    @if ($step === 1)
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm p-6 space-y-5 aim-fade-up">
            {{-- AOC Source Lock Notice --}}
            <div class="p-3.5 rounded-xl bg-blue-50/70 border border-blue-200 flex flex-wrap items-center justify-between gap-3 text-xs text-[#001e40]">
                <div class="flex items-start gap-2.5">
                    <x-icon name="lock" class="text-[18px] text-[#001e40] shrink-0 mt-0.5" />
                    <div>
                        <p class="font-bold">
                            Bound to Approved AOC {{ $folder->aoc_number ?: '' }}
                        </p>
                        <p class="text-[11px] text-[#43474f]">
                            Awarded supplier, items, and unit prices are strictly locked to the approved Abstract of Canvass. To change the awarded supplier or pricing, amend the AOC first.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'rfqs', 'clerical_edit' => 1]) }}"
                       wire:navigate
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold transition-colors">
                        <x-icon name="edit" class="text-[15px]" />
                        <span>Clerical Edit RFQ (Syncs AOC &amp; PO)</span>
                    </a>
                    <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'aoc']) }}"
                       wire:navigate
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-[#c3c6d1] hover:border-[#001e40] text-xs font-bold text-[#001e40] transition-colors">
                        <x-icon name="edit_note" class="text-[15px]" />
                        <span>Major Revision (Amend AOC)</span>
                    </a>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                        {{ $orderType === 'JO' ? 'Job Order No.' : 'Purchase Order No.' }} <span class="text-[#ba1a1a]">*</span>
                    </label>
                    <input type="text" wire:model="poNumber" class="w-full px-3 py-2 text-xs font-mono font-bold border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                    @if ($existingReservedPoId)
                        <p class="text-[10px] text-indigo-700 font-bold mt-1">Using locked Reserved Number from this PR.</p>
                    @endif
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                        {{ $orderType }} Date <span class="text-[#ba1a1a]">*</span>
                    </label>
                    <input type="date" wire:model.live="poDate" class="w-full px-3 py-2 text-xs font-semibold border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                    @error('poDate') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    @if ($isSingleAocWinner && $selectedSupplierMeta)
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            AOC Winning Supplier (Locked)
                        </label>
                        <div class="px-3 py-2 rounded-lg bg-[#f4f3f8] border border-[#c3c6d1] flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-[#001e40] truncate">{{ $selectedSupplierMeta['name'] }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 text-[9px] font-extrabold uppercase shrink-0">AOC Winner</span>
                        </div>
                        @error('selectedSupplierId') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                    @else
                        <x-form-select
                            label="AOC Winning Supplier (Split Award) *"
                            size="sm"
                            icon="business"
                            wire:model.live="selectedSupplierId"
                            :options="$supplierSelectOptions"
                            :error="$errors->first('selectedSupplierId')"
                        />
                    @endif
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                        Delivery Period (from Winning Supplier RFQ) <span class="text-[#ba1a1a]">*</span>
                    </label>
                    <input type="text" wire:model="deliveryPeriod" placeholder="e.g. 15 days" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                    @error('deliveryPeriod') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                        Term of Payment (from Winning Supplier RFQ) <span class="text-[#ba1a1a]">*</span>
                    </label>
                    <input type="text" wire:model="termOfPayment" placeholder="e.g. 30 days" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
                    @error('termOfPayment') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                    Purpose (defaults to PR Purpose) <span class="text-[#ba1a1a]">*</span>
                </label>
                <textarea wire:model="purpose" rows="2" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                @error('purpose') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
            </div>

            @if ($requiresPhilgepsAward)
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                    <div class="flex items-center gap-2 text-xs font-bold text-amber-900">
                        <x-icon name="public" class="text-[18px]" />
                        <span>MPhilGEPS Bid Award Notice Required (PO Amount ≥ ₱50,000.00)</span>
                    </div>
                    <input type="text" wire:model="philgepsAwardRef" placeholder="Enter MPhilGEPS Bid Award Notice Reference Number..."
                           class="w-full px-3 py-2 text-xs font-mono font-bold bg-white border border-amber-300 rounded-lg focus:ring-2 focus:ring-amber-600 outline-none" />
                    @error('philgepsAwardRef') <p class="text-[11px] text-[#ba1a1a] font-bold">{{ $message }}</p> @enderror
                </div>
            @endif

            <div>
                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Remarks (Optional)</label>
                <input type="text" wire:model="remarks" placeholder="Optional PO/JO remarks" class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] outline-none" />
            </div>

            <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-between">
                <div class="text-xs text-[#43474f]">
                    Estimated Total: <strong class="font-mono text-[#001e40] text-sm">₱{{ number_format($computedTotal, 2) }}</strong>
                </div>
                <x-primary-button type="button" wire:click="goToStep(2)" icon="arrow_forward">
                    Next: Review PO Items
                </x-primary-button>
            </div>
        </div>
    @elseif ($step === 2)
        {{-- STEP 2: PO / JO Items (Strictly Locked to Approved AOC) --}}
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm p-6 space-y-5 aim-fade-up">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-bold text-[#001e40]">Awarded {{ $orderType }} Line Items (Locked to Approved AOC)</h3>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[10px] font-bold uppercase">
                            <x-icon name="lock" class="text-[12px]" />
                            AOC Locked
                        </span>
                    </div>
                    <p class="text-xs text-[#43474f] mt-0.5">Items, quantities, and unit prices reflect the signed Abstract of Canvass. To modify items or pricing, amend the AOC first.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'rfqs', 'clerical_edit' => 1]) }}"
                       wire:navigate
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-teal-700 hover:bg-teal-800 text-white text-xs font-bold transition-colors">
                        <x-icon name="edit" class="text-[15px]" />
                        <span>Clerical Edit RFQ</span>
                    </a>
                    <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'aoc']) }}"
                       wire:navigate
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#f4f3f8] border border-[#c3c6d1] hover:border-[#001e40] text-xs font-bold text-[#001e40]">
                        <x-icon name="edit_note" class="text-[15px]" />
                        <span>Major Revision (Amend AOC)</span>
                    </a>
                </div>
            </div>

            @error('poItems') <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror

            <div class="overflow-x-auto border border-[#c3c6d1] rounded-xl">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-[10px] font-bold uppercase tracking-wider text-[#001e40]">
                            <th class="p-2.5 text-center w-12">#</th>
                            <th class="p-2.5">Awarded Item Description</th>
                            <th class="p-2.5 w-24 text-center">Unit</th>
                            <th class="p-2.5 w-24 text-right">Qty</th>
                            <th class="p-2.5 w-32 text-right">AOC Unit Price</th>
                            <th class="p-2.5 w-32 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eeedf2]">
                        @foreach ($poItems as $idx => $item)
                            <tr class="bg-white">
                                <td class="p-2.5 text-center font-mono text-[#43474f]">{{ $idx + 1 }}</td>
                                <td class="p-2.5 font-medium text-[#001e40]">{{ $item['description'] ?? '—' }}</td>
                                <td class="p-2.5 text-center text-[#43474f]">{{ $item['unit'] ?? 'pc' }}</td>
                                <td class="p-2.5 text-right font-mono">{{ number_format((float) ($item['qty'] ?? 0), 2) }}</td>
                                <td class="p-2.5 text-right font-mono font-bold">₱{{ number_format((float) ($item['unit_price'] ?? 0), 2) }}</td>
                                <td class="p-2.5 text-right font-mono font-bold text-[#001e40]">
                                    ₱{{ number_format((float) ($item['total_price'] ?? (((float) ($item['qty'] ?? 0)) * ((float) ($item['unit_price'] ?? 0)))), 2) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-[#f9f9fe] border-t border-[#c3c6d1]">
                            <td colspan="5" class="p-3 text-right font-bold uppercase text-[11px] text-[#001e40]">{{ $orderType }} Total Amount (per Approved AOC)</td>
                            <td class="p-3 text-right font-mono font-bold text-sm text-[#001e40]">₱{{ number_format($computedTotal, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-between">
                <x-secondary-button type="button" wire:click="goToStep(1)" icon="arrow_back">Back: Order Info</x-secondary-button>
                <x-primary-button type="button" wire:click="goToStep(3)" icon="arrow_forward">Next: Pre-Finalization Checklist</x-primary-button>
            </div>
        </div>
    @else
        {{-- STEP 3: Pre-Finalization Checklist & Summary --}}
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm p-6 space-y-5 aim-fade-up">
            <h3 class="text-sm font-bold text-[#001e40]">Review Summary &amp; Required Checklist</h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 p-4 bg-[#f9f9fe] border border-[#eeedf2] rounded-xl text-xs">
                <div>
                    <p class="text-[10px] uppercase font-bold text-[#43474f]">{{ $orderType }} Number &amp; Date</p>
                    <p class="font-mono font-bold text-[#001e40] mt-0.5">{{ $poNumber }} · {{ \Carbon\Carbon::parse($poDate)->format('M d, Y') }}</p>
                </div>
                <div>
                    <p class="text-[10px] uppercase font-bold text-[#43474f]">Supplier</p>
                    <p class="font-bold text-[#001e40] mt-0.5">{{ $selectedSupplierMeta['name'] ?? 'Selected Supplier' }}</p>
                </div>
                <div>
                    <p class="text-[10px] uppercase font-bold text-[#43474f]">Total Amount</p>
                    <p class="font-mono font-bold text-sm text-emerald-700 mt-0.5">₱{{ number_format($computedTotal, 2) }}</p>
                </div>
            </div>

            <div class="space-y-3 border border-[#c3c6d1] rounded-xl p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-[#001e40]">Mandatory Attachment Checklist</p>

                <label class="flex items-start gap-3 p-3 rounded-lg border border-[#eeedf2] hover:bg-[#f9f9fe] cursor-pointer">
                    <input type="checkbox" wire:model="checkAbcApproved" class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40]" />
                    <div class="text-xs">
                        <p class="font-bold text-[#001e40]">Approved Budget for the Contract (ABC) — Approved <span class="text-[#ba1a1a]">*</span></p>
                        @error('checkAbcApproved') <p class="text-[11px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                    </div>
                </label>

                <label class="flex items-start gap-3 p-3 rounded-lg border border-[#eeedf2] hover:bg-[#f9f9fe] cursor-pointer">
                    <input type="checkbox" wire:model="checkApprovedPr" class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40]" />
                    <div class="text-xs">
                        <p class="font-bold text-[#001e40]">Approved Purchase Request (PR) <span class="text-[#ba1a1a]">*</span></p>
                        @error('checkApprovedPr') <p class="text-[11px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                    </div>
                </label>

                @if ($requiresPhilgepsAward)
                    <label class="flex items-start gap-3 p-3 rounded-lg border border-amber-200 bg-amber-50/60 hover:bg-amber-50 cursor-pointer">
                        <input type="checkbox" wire:model="checkPhilgepsAwardPrinted" class="mt-0.5 rounded border-amber-400 text-[#001e40]" />
                        <div class="text-xs">
                            <p class="font-bold text-amber-950">PhilGEPS Bid Award Notice (Printed) <span class="text-[#ba1a1a]">*</span></p>
                            <p class="text-[11px] text-amber-800">Required because this {{ $orderType }} total is ₱50,000.00 or above (Ref: {{ $philgepsAwardRef }}).</p>
                            @error('checkPhilgepsAwardPrinted') <p class="text-[11px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                        </div>
                    </label>
                @endif
            </div>

            <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-between">
                <x-secondary-button type="button" wire:click="goToStep(2)" icon="arrow_back">Back: PO Items</x-secondary-button>
                <x-primary-button type="button" wire:click="finalizeOrder" wire:loading.attr="disabled" icon="receipt_long">
                    Finalize &amp; Generate {{ $orderType }}
                </x-primary-button>
            </div>
        </div>
    @endif
</div>
