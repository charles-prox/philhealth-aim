@teleport('body')
<div>
@if ($showStampModal && $stampingFolder)
    @php
        $prAttachment = $stampingFolder->attachments->firstWhere('attachment_type', 'SYSTEM_PR');
    @endphp
    <div class="fixed inset-0 bg-[#001e40]/55 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
         wire:click.self="closeStampModal"
         @keydown.escape.window="$wire.closeStampModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-5xl max-h-[90vh] overflow-hidden flex flex-col aim-scale-in">
            {{-- Header --}}
            <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-[#001e40] font-mono">
                        Comptrollership Check & Stamp — {{ $stampingFolder->pr_number ?: $stampingFolder->tracking_number }}
                    </h3>
                    <p class="text-xs text-[#43474f] mt-0.5">
                        {{ $stampingFolder->office?->name ?? $stampingFolder->requesting_unit ?? '—' }} · Total: ₱{{ number_format($stampingFolder->prItems->sum('estimated_total_cost'), 2) }}
                    </p>
                </div>
                <x-icon-button wire:click="closeStampModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
            </div>

            {{-- Body --}}
            <div class="flex-1 overflow-y-auto grid grid-cols-1 lg:grid-cols-12">
                {{-- Left: PDF Preview --}}
                <div class="lg:col-span-7 border-b lg:border-b-0 lg:border-r border-[#c3c6d1] bg-[#f4f3f8] min-h-[380px] relative">
                    @if ($prAttachment)
                        <iframe src="{{ route('admin.file-stream', $prAttachment->id) }}" class="w-full h-full min-h-[460px] border-0"></iframe>
                    @else
                        <div class="h-full min-h-[360px] flex flex-col items-center justify-center text-xs text-[#43474f]/60 gap-2 p-6">
                            <x-icon name="description" class="text-[40px] text-[#c3c6d1]" />
                            <span>No PR PDF preview available.</span>
                        </div>
                    @endif
                </div>

                {{-- Right: CU Stamp Form --}}
                <form wire:submit.prevent="applyCuStamp" class="lg:col-span-5 p-6 flex flex-col gap-4 justify-between">
                    <div class="space-y-4">
                        <div class="p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-[#001b3c] leading-relaxed">
                            <p class="font-bold flex items-center gap-1.5 mb-1">
                                <x-icon name="approval" class="text-[16px]" />
                                Comptrollership Unit Stamp
                            </p>
                            Affixing this stamp imprints the Fund C.O.R, Expense/Account Code, and Charge To PPA onto the PR PDF before forwarding to the Budget Officer to verify budget availability and sign the stamp and ABC.
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Fund C.O.R / COB Year <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model.live.debounce.300ms="budgetCobYear" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('budgetCobYear') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Account / Expense Code <span class="text-[#ba1a1a]">*</span></label>
                            @if(!empty($accountCodeOptions))
                                <x-form-select
                                    label=""
                                    placeholder="Select Account Code for FY {{ $budgetCobYear ?: now()->year }}..."
                                    icon="account_balance_wallet"
                                    searchable
                                    wrap
                                    wire:model="budgetCode"
                                    :options="$accountCodeOptions"
                                    :error="$errors->first('budgetCode')"
                                />
                            @else
                                <input type="text" wire:model="budgetCode" required
                                       placeholder="e.g. 5020301001 - Office Supplies Expenses"
                                       class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                                @error('budgetCode') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                            @endif
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Charge To / PPA Code <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="budgetPpaCode" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('budgetPpaCode') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">CU Admin Officer Remarks</label>
                            <textarea wire:model="budgetRemarks" rows="3"
                                      placeholder="Optional checking notes for the Budget Officer..."
                                      class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-xs focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-end gap-3">
                        <button type="button" wire:click="closeStampModal"
                                class="px-4 py-2 text-xs font-bold text-[#43474f] hover:bg-[#eeedf2] rounded-lg transition-colors">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1.5 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-60">
                            <x-icon name="approval" class="text-[16px]" />
                            <span>Stamp PR</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

{{-- PO / JO Obligation Number Stamp Modal --}}
@if ($showPoStampModal && $stampingPo)
    <div class="fixed inset-0 bg-[#001e40]/55 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
         wire:click.self="closePoStampModal"
         @keydown.escape.window="$wire.closePoStampModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-5xl max-h-[90vh] overflow-hidden flex flex-col aim-scale-in">
            <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-[#001e40] font-mono">
                        CU Obligation Stamp — {{ $stampingPo->order_type }} {{ $stampingPo->po_number }}
                    </h3>
                    <p class="text-xs text-[#43474f] mt-0.5">
                        {{ $stampingPo->supplier?->name ?? 'Supplier' }} · PR {{ $stampingPo->folder?->pr_number ?: $stampingPo->folder?->tracking_number }} · Total: ₱{{ number_format((float) $stampingPo->total_amount, 2) }}
                    </p>
                </div>
                <x-icon-button wire:click="closePoStampModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
            </div>

            <div class="flex-1 overflow-y-auto grid grid-cols-1 lg:grid-cols-12">
                <div class="lg:col-span-7 border-b lg:border-b-0 lg:border-r border-[#c3c6d1] bg-[#f4f3f8] min-h-[380px] relative">
                    <iframe src="{{ route('procurement.po-jo.pdf', ['folder' => $stampingPo->folder_id, 'po' => $stampingPo->id]) }}" class="w-full h-full min-h-[460px] border-0"></iframe>
                </div>

                <form wire:submit.prevent="applyPoCuStamp" class="lg:col-span-5 p-6 flex flex-col gap-4 justify-between">
                    <div class="space-y-4">
                        <div class="p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-[#001b3c] leading-relaxed">
                            <p class="font-bold flex items-center gap-1.5 mb-1">
                                <x-icon name="approval" class="text-[16px]" />
                                Unique Obligation Number Required
                            </p>
                            Stamp the unique Obligation Number and verify expense/budget codes before forwarding this {{ $stampingPo->order_type }} to the Budget Officer.
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Obligation Number (Unique per PO/JO) <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="poObligationNumber" required placeholder="e.g. ORS-2026-12-0045"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-mono font-bold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('poObligationNumber') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Within the COB Year <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model.live.debounce.300ms="budgetCobYear" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('budgetCobYear') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Expense / Account Code <span class="text-[#ba1a1a]">*</span></label>
                            @if(!empty($accountCodeOptions))
                                <x-form-select
                                    label=""
                                    placeholder="Select Account Code for FY {{ $budgetCobYear ?: now()->year }}..."
                                    icon="account_balance_wallet"
                                    searchable
                                    wrap
                                    wire:model="budgetCode"
                                    :options="$accountCodeOptions"
                                    :error="$errors->first('budgetCode')"
                                />
                            @else
                                <input type="text" wire:model="budgetCode" required
                                       class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                                @error('budgetCode') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                            @endif
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Budget / PPA Code <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="budgetPpaCode" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('budgetPpaCode') <span class="text-xs text-[#ba1a1a] font-bold">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Remarks (Optional)</label>
                            <textarea wire:model="budgetRemarks" rows="2" class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-xs focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-end gap-3">
                        <x-secondary-button type="button" wire:click="closePoStampModal">Cancel</x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" icon="approval">
                            Stamp Obligation No.
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif
</div>
@endteleport
