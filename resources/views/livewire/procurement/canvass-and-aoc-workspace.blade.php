<div class="p-container-padding bg-background flex flex-col gap-6"
     x-on:open-pdf.window="window.open($event.detail.url, '_blank')">
    @section('header_title', 'RFQ Bids & Abstract of Canvass')

    {{-- Top Breadcrumb & Summary Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ auth()->user()->canBuildAoc() ? route('procurement.canvassing') : route('procurement.portal') }}"
           wire:navigate
           class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
            <x-icon name="arrow_back" class="text-sm" />
            Back
        </a>

        <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-xs font-bold bg-[#eeedf2] text-[#001e40] px-2.5 py-1 rounded-lg border border-[#c3c6d1]">
                {{ $folder->pr_number ?: $folder->tracking_number }}
            </span>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase {{ $folder->request_type_badge_class }}">
                {{ $folder->request_type_label }}
            </span>
            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-white border border-[#c3c6d1] text-[#001e40]">
                {{ $folder->origin_group_label }}
            </span>
            @if ($folder->canUserPrintRfq(auth()->user()))
                <a href="{{ route('procurement.rfq.pdf', $folder->id) }}" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] text-xs font-bold transition-colors">
                    <x-icon name="print" class="text-[16px]" />
                    <span>Print Blank RFQ</span>
                </a>
            @endif
            @if ($folder->aoc_signed_at)
                <a href="{{ route('procurement.aoc.pdf', $folder->id) }}" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-xs transition-colors">
                    <x-icon name="print" class="text-[16px]" />
                    <span>Print Signed AOC ({{ $folder->aoc_number }})</span>
                </a>
            @endif
            @foreach ($folder->purchaseOrders as $orderItem)
                <a href="{{ route('procurement.po-jo.pdf', ['folder' => $folder->id, 'po' => $orderItem->id]) }}" target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold shadow-xs transition-colors">
                    <x-icon name="print" class="text-[16px]" />
                    <span>Print {{ $orderItem->order_type ?: $folder->order_document_type }} ({{ $orderItem->po_number }})</span>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Tab Bar --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">{{ $folder->overall_purpose ?: ($folder->project_title ?: 'Purchase Request Canvass') }}</h3>
                <div class="flex flex-wrap items-center gap-2 text-xs text-[#43474f] mt-1">
                    <x-status-badges :folder="$folder" />
                    <span class="text-[#c3c6d1]">·</span>
                    <span>
                        Recorded Quotations:
                        <strong class="{{ $folder->quotations->count() >= 3 ? 'text-emerald-700' : 'text-amber-700' }}">
                            {{ $folder->quotations->count() }} {{ $folder->isFromLhio() ? '/ 3 minimum for LHIO' : 'recorded' }}
                        </strong>
                    </span>
                </div>
            </div>
            @if ($folder->isFromLhio() && !$folder->aoc_signed_at)
                <a href="{{ route('transmittals.index', ['tab' => 'forward']) }}"
                   wire:navigate
                   class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-xs font-bold text-[#001e40] transition-colors">
                    <x-icon name="send" class="text-[16px]" />
                    <span>Forward Physical RFQs via Transmittals</span>
                </a>
            @endif
        </div>

        {{-- Step-by-Step Canvassing Wizard Stepper --}}
        @php
            $wizardSteps = [];
            if ($canManageApr) {
                $wizardSteps[] = [
                    'key' => 'apr',
                    'label' => 'PS-DBM APR (Common-Use)',
                    'sub' => $folder->apr_created_at ? 'Final APR Created (Kaliwaan)' : 'Blank APR & PS-DBM prices',
                    'done' => (bool) $folder->apr_created_at,
                ];
            }
            $wizardSteps[] = [
                'key' => 'rfqs',
                'label' => 'Record RFQ Bids & Scans',
                'sub' => $folder->quotations->count() . ' quotation(s) recorded',
                'done' => $folder->quotations->count() >= ($folder->isFromLhio() ? 3 : 1),
            ];
            if ($canAccessAoc) {
                $wizardSteps[] = [
                    'key' => 'aoc',
                    'label' => 'Abstract of Canvass (AOC) Builder',
                    'sub' => $folder->aoc_signed_at ? 'Signed (' . $folder->aoc_number . ')' : 'Award winners & finalize AOC',
                    'done' => (bool) $folder->aoc_signed_at,
                ];
            }
        @endphp
        @if (count($wizardSteps) > 1)
            <div class="border-b border-[#eeedf2] bg-[#f9f9fe] px-6 py-3">
                <ol class="flex flex-wrap items-center gap-3">
                    @foreach ($wizardSteps as $stepIdx => $step)
                        @php
                            $isCurrent = $activeTab === $step['key'];
                        @endphp
                        <li class="flex items-center gap-2.5">
                            <button type="button"
                                    wire:click="$set('activeTab', '{{ $step['key'] }}')"
                                    class="flex items-center gap-2.5 px-3.5 py-2 rounded-xl border text-left transition-all {{ $isCurrent ? 'bg-[#001e40] text-white border-[#001e40] shadow-sm' : 'bg-white text-[#001e40] border-[#c3c6d1] hover:border-[#001e40]' }}">
                                <span class="w-6 h-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0 {{ $isCurrent ? 'bg-white text-[#001e40]' : ($step['done'] ? 'bg-emerald-100 text-emerald-800' : 'bg-[#eeedf2] text-[#43474f]') }}">
                                    @if ($step['done'] && !$isCurrent)
                                        <x-icon name="check" class="text-[14px]" />
                                    @else
                                        {{ $stepIdx + 1 }}
                                    @endif
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold leading-tight flex items-center gap-1.5">
                                        <span>Step {{ $stepIdx + 1 }}: {{ $step['label'] }}</span>
                                        @if ($step['key'] === 'apr' && $folder->apr_created_at)
                                            <span class="px-1.5 py-0.5 rounded-full text-[9px] bg-red-600 text-white font-bold">KALIWAAN</span>
                                        @endif
                                    </div>
                                    <div class="text-[10px] {{ $isCurrent ? 'text-white/75' : 'text-[#43474f]' }} mt-0.5">{{ $step['sub'] }}</div>
                                </div>
                            </button>
                            @if (!$loop->last)
                                <x-icon name="chevron_right" class="text-[#c3c6d1] text-[18px] hidden sm:inline-block" />
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        @endif

        @if ($activeTab === 'apr' && $canManageApr)
            <div class="p-6 space-y-6">
                <div class="p-4 bg-blue-50/70 border border-blue-200 rounded-xl flex flex-wrap items-center justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded bg-[#001e40] text-white text-[10px] font-bold uppercase">SVP4 · Common-Use Supplies</span>
                            @if ($folder->apr_created_at)
                                <span class="px-2 py-0.5 rounded bg-red-100 text-red-800 border border-red-300 text-[10px] font-bold uppercase">KALIWAAN · URGENT</span>
                            @endif
                        </div>
                        <p class="text-xs text-[#001e40] font-bold">
                            Step 1: Print Blank APR (no prices) and send to PS-DBM. Step 2: Enter PS-DBM quoted prices below — only quoted items are included in Final APR (automatically Kaliwaan / Urgent) and routed to MSD Head → Budget Officer → RVP. Remaining unquoted items stay in RFQ &amp; AOC.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('procurement.apr.blank.pdf', $folder->id) }}" target="_blank"
                           class="aim-spring-btn inline-flex items-center gap-1.5 px-3 py-2 rounded-xl border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] text-xs font-bold">
                            <x-icon name="print" class="text-[16px]" />
                            <span>Print Blank APR (for PS-DBM)</span>
                        </a>
                        @if ($folder->apr_created_at)
                            <a href="{{ route('procurement.apr.pdf', $folder->id) }}" target="_blank"
                               class="aim-spring-btn inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold shadow-xs">
                                <x-icon name="print" class="text-[16px]" />
                                <span>Print Final APR ({{ $folder->apr_number }})</span>
                            </a>
                        @endif
                    </div>
                </div>

                @if ($folder->apr_created_at)
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <div class="p-3.5 rounded-xl border {{ $folder->apr_msd_signed_at ? 'bg-emerald-50 border-emerald-200' : 'bg-amber-50 border-amber-200' }}">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">1. MSD Head (Stocks Certified)</p>
                            <p class="text-xs font-bold text-[#001e40] mt-1">
                                {{ $folder->apr_msd_signed_at ? 'Signed ' . $folder->apr_msd_signed_at->format('M d, Y h:i A') : 'Pending MSD Head Signature' }}
                            </p>
                        </div>
                        <div class="p-3.5 rounded-xl border {{ $folder->apr_budget_signed_at ? 'bg-emerald-50 border-emerald-200' : 'bg-white border-[#c3c6d1]' }}">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">2. Budget Officer (Funds Available)</p>
                            <p class="text-xs font-bold text-[#001e40] mt-1">
                                {{ $folder->apr_budget_signed_at ? 'Signed ' . $folder->apr_budget_signed_at->format('M d, Y h:i A') : 'Awaiting Budget Officer' }}
                            </p>
                        </div>
                        <div class="p-3.5 rounded-xl border {{ $folder->apr_rvp_signed_at ? 'bg-emerald-50 border-emerald-200' : 'bg-white border-[#c3c6d1]' }}">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">3. RVP (Final Approval)</p>
                            <p class="text-xs font-bold text-[#001e40] mt-1">
                                {{ $folder->apr_rvp_signed_at ? 'Approved ' . $folder->apr_rvp_signed_at->format('M d, Y h:i A') : 'Awaiting RVP' }}
                            </p>
                        </div>
                    </div>
                @endif

                <form wire:submit="createFinalApr" class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 bg-[#f9f9fe] p-4 rounded-xl border border-[#c3c6d1]">
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Agency Control No. *</label>
                            <input type="text" wire:model="aprControlNo" @disabled((bool) $folder->apr_created_at)
                                   class="w-full px-3 py-1.5 text-xs font-mono font-bold bg-white border border-[#c3c6d1] rounded-lg" />
                            @error('aprControlNo') <p class="text-[10px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">PS APR No.</label>
                            <input type="text" wire:model="aprPsNo" @disabled((bool) $folder->apr_created_at)
                                   placeholder="Optional"
                                   class="w-full px-3 py-1.5 text-xs bg-white border border-[#c3c6d1] rounded-lg" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Agency Acct. Code</label>
                            <input type="text" wire:model="aprAgencyAcctCode" @disabled((bool) $folder->apr_created_at)
                                   placeholder="Optional"
                                   class="w-full px-3 py-1.5 text-xs bg-white border border-[#c3c6d1] rounded-lg" />
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Date Prepared *</label>
                            <input type="date" wire:model="aprDate" @disabled((bool) $folder->apr_created_at)
                                   class="w-full px-3 py-1.5 text-xs bg-white border border-[#c3c6d1] rounded-lg" />
                        </div>
                    </div>

                    <div class="overflow-x-auto border border-[#c3c6d1] rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-[#001e40] uppercase text-[11px]">
                                    <th class="p-3 w-12 text-center">#</th>
                                    <th class="p-3">Item Description</th>
                                    <th class="p-3 w-24 text-center">Qty / Unit</th>
                                    <th class="p-3 w-48 text-right">PS-DBM Unit Price (leave blank if unquoted)</th>
                                    <th class="p-3 w-36 text-center">Routing Target</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#c3c6d1] bg-white">
                                @foreach ($folder->prItems as $idx => $item)
                                    @php
                                        $qty = (float) ($item->quantity ?: $item->total_qty ?: 1);
                                        $hasPrice = is_numeric($aprUnitPrices[(string) $item->id] ?? null) && (float) $aprUnitPrices[(string) $item->id] > 0;
                                    @endphp
                                    <tr>
                                        <td class="p-3 text-center font-mono font-bold text-[#001e40]">{{ $idx + 1 }}</td>
                                        <td class="p-3 font-medium text-[#001e40]">{{ $item->item_desc }}</td>
                                        <td class="p-3 text-center">{{ number_format($qty) }} {{ $item->unit }}</td>
                                        <td class="p-3">
                                            <input type="number" step="0.01" min="0"
                                                   wire:model.live="aprUnitPrices.{{ $item->id }}"
                                                   @disabled((bool) $folder->apr_created_at)
                                                   placeholder="Unquoted (for RFQ)"
                                                   class="w-full px-2.5 py-1.5 text-right font-mono text-xs font-bold bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg" />
                                        </td>
                                        <td class="p-3 text-center">
                                            @if ($hasPrice)
                                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                                    Included in Final APR
                                                </span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                                    Regular RFQ / AOC
                                                </span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[#eeedf2]">
                        <div></div>
                        <div class="flex items-center gap-2">
                            @if (!$folder->apr_created_at)
                                <x-primary-button type="submit" icon="send">
                                    Create Final APR (Kaliwaan / Urgent) &amp; Route to MSD Head → Budget → RVP
                                </x-primary-button>
                            @endif
                            <x-secondary-button type="button" wire:click="$set('activeTab', 'rfqs')" icon="arrow_forward">
                                Next: Record RFQ Bids
                            </x-secondary-button>
                        </div>
                    </div>
                </form>
            </div>
        @elseif ($activeTab === 'rfqs' || !$canFinalizeAoc)
            <div class="p-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                {{-- Left: Record / Edit Supplier Bid --}}
                <div class="lg:col-span-5 bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl p-5 space-y-4">
                    <div class="flex items-center justify-between gap-2 border-b border-[#eeedf2] pb-3">
                        <h4 class="text-sm font-bold text-[#001e40]">
                            {{ $editingQuotationId ? 'Edit Supplier RFQ Bid' : 'Record Supplier RFQ Bid' }}
                        </h4>
                        <a href="{{ route('suppliers.index') }}" target="_blank" class="text-[11px] font-bold text-[#1f477b] hover:underline">
                            + Manage Suppliers
                        </a>
                    </div>

                    @if ($folder->aoc_signed_at && !($clericalEditMode && $canEnterClericalEdit))
                        <div class="p-4 rounded-xl bg-blue-50/70 border border-blue-200 space-y-3 text-xs text-[#001e40]">
                            <div class="flex items-start gap-2">
                                <x-icon name="lock" class="text-[18px] shrink-0 mt-0.5" />
                                <div>
                                    <p class="font-bold">RFQs Locked ({{ $folder->aoc_number }})</p>
                                    <p class="text-[11px] text-[#43474f] mt-0.5">
                                        RFQ bids are locked while an Abstract of Canvass is signed. Use <strong>Clerical Edit Mode</strong> for minor spelling, amount, or terms adjustments (syncs to AOC &amp; PO), or <strong>Amend AOC</strong> to change awarded suppliers.
                                    </p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($canEnterClericalEdit)
                                    <x-primary-button type="button" size="sm" icon="edit" wire:click="enableClericalEditMode">
                                        Enable Clerical Edit Mode
                                    </x-primary-button>
                                @endif
                                @if ($canAmendAoc)
                                    <x-secondary-button type="button" size="sm" icon="edit_note" wire:click="openAmendAocModal">
                                        Major Revision (Amend AOC)
                                    </x-secondary-button>
                                @endif
                            </div>
                        </div>
                    @elseif ($folder->aoc_signed_at && $clericalEditMode && !$editingQuotationId)
                        <div class="p-4 rounded-xl bg-teal-50 border border-teal-300 space-y-3 text-xs text-teal-950">
                            <p class="font-bold flex items-center gap-1.5">
                                <x-icon name="edit_note" class="text-[18px]" />
                                <span>Clerical Edit Mode Active — Select a Saved RFQ to Edit</span>
                            </p>
                            <p class="text-[11px]">
                                Click the <strong>Edit</strong> button on any existing RFQ card on the right to fix clerical spelling, unit prices, or terms. Changes will automatically sync across the AOC and connected PO/JO.
                            </p>
                            <div class="flex flex-wrap items-center gap-2">
                                <x-secondary-button type="button" size="sm" wire:click="disableClericalEditMode">
                                    Exit Clerical Edit Mode
                                </x-secondary-button>
                                @if ($canAmendAoc)
                                    <x-secondary-button type="button" size="sm" icon="edit_note" wire:click="openAmendAocModal">
                                        Major Revision (Amend AOC)
                                    </x-secondary-button>
                                @endif
                            </div>
                        </div>
                    @else
                        @if ($folder->aoc_signed_at && $clericalEditMode)
                            <div class="p-3 rounded-xl bg-teal-50 border border-teal-300 text-[11px] text-teal-950 flex flex-wrap items-center justify-between gap-2">
                                <span><strong>Clerical Edit Mode:</strong> Syncs directly to AOC &amp; PO/JO. Supplier cannot be switched here.</span>
                                <button type="button" wire:click="disableClericalEditMode" class="font-bold text-[#001e40] underline">Exit Mode</button>
                            </div>
                        @endif
                        <form wire:submit.prevent="saveQuotation" class="space-y-4">
                            <div>
                                <x-form-select
                                    label="Supplier *"
                                    placeholder="Select Active Supplier..."
                                    icon="business"
                                    searchable
                                    wire:model="selectedSupplierId"
                                    :options="$supplierOptions"
                                    :disabledOptions="$disabledSupplierIds"
                                    disabledHint="Already quoted"
                                    :disabled="!is_null($folder->aoc_signed_at)"
                                    :error="$errors->first('selectedSupplierId')"
                                />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Delivery Period</label>
                                    <input type="text" wire:model="deliveryPeriod" placeholder="e.g. 15 days"
                                           class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Warranty</label>
                                    <input type="text" wire:model="warrantyTerms" placeholder="e.g. 1 year"
                                           class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Price Validity</label>
                                    <input type="text" wire:model="priceValidityText" placeholder="e.g. 30 calendar days"
                                           class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Terms of Payment (Check)</label>
                                    <input type="text" wire:model="termsOfPayment" placeholder="e.g. 30 days"
                                           class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                                </div>
                            </div>

                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase">Quoted Unit Prices per Item <span class="text-[#ba1a1a]">*</span></label>
                                    <span class="text-[10px] text-[#43474f]">Check <strong>N/A</strong> if supplier cannot quote an item</span>
                                </div>
                                <div class="space-y-2 max-h-64 overflow-y-auto pr-1 custom-scrollbar">
                                    @foreach ($canvassItems as $item)
                                        @php $isItemNa = !empty($bidNotAvailable[(string) $item->id]); @endphp
                                        <div class="p-2.5 bg-white border {{ $isItemNa ? 'border-slate-200 bg-slate-50/70' : 'border-[#eeedf2]' }} rounded-lg flex items-center justify-between gap-2.5">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold {{ $isItemNa ? 'text-slate-400 line-through' : 'text-[#001e40]' }} truncate">{{ $item->item_desc }}</p>
                                                <p class="text-[10px] text-[#43474f]">{{ number_format($item->total_qty) }} {{ $item->unit }}</p>
                                            </div>
                                            <label class="inline-flex items-center gap-1 px-2 py-1 rounded-md border {{ $isItemNa ? 'bg-slate-200/80 border-slate-300 text-slate-800' : 'bg-[#f4f3f8] border-[#c3c6d1] text-[#43474f]' }} text-[10px] font-bold cursor-pointer select-none shrink-0" title="Mark as Not Available / Cannot Quote">
                                                <input type="checkbox"
                                                       wire:model.live="bidNotAvailable.{{ $item->id }}"
                                                       class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40] w-3.5 h-3.5" />
                                                <span>N/A</span>
                                            </label>
                                            <div class="w-28 shrink-0">
                                                @if ($isItemNa)
                                                    <div class="w-full px-2 py-1.5 text-center text-[10px] font-bold uppercase tracking-wide bg-slate-100 text-slate-500 border border-dashed border-slate-300 rounded-lg">
                                                        Cannot Quote
                                                    </div>
                                                @else
                                                    <input type="number" step="0.01" min="0.01"
                                                           wire:model="bidUnitPrices.{{ $item->id }}"
                                                           placeholder="0.00"
                                                           class="w-full px-2.5 py-1.5 text-right font-mono text-xs font-bold bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                                                @endif
                                                @error("bidUnitPrices.{$item->id}") <p class="text-[10px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="p-3 bg-white border border-[#c3c6d1] rounded-lg space-y-1.5">
                                <label class="block text-[11px] font-bold text-[#001e40] uppercase">
                                    Upload Scanned Signed RFQ (PDF / Image)
                                    @if (!$editingQuotationHasScan)
                                        <span class="text-[#ba1a1a]">*</span>
                                    @endif
                                </label>
                                <p class="text-[10px] text-[#43474f]">
                                    @if ($editingQuotationHasScan)
                                        Existing scanned RFQ is already attached. Upload a new file only if you want to replace it.
                                    @else
                                        Required before saving. Saved directly into this PR's secure attachment folder ({{ $folder->tracking_number }}/rfqs/).
                                    @endif
                                </p>
                                <input type="file" wire:model="scannedRfqFile" accept=".pdf,.jpg,.jpeg,.png"
                                       @required(!$editingQuotationHasScan)
                                       class="block w-full text-[11px] text-[#43474f] file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-[#001e40] file:text-white" />
                                @error('scannedRfqFile') <p class="text-[11px] text-[#ba1a1a] font-bold">{{ $message }}</p> @enderror
                            </div>

                            <div class="flex items-center justify-end gap-2 pt-2">
                                @if ($editingQuotationId)
                                    <x-secondary-button type="button" wire:click="startNewQuotation">Cancel Edit</x-secondary-button>
                                @endif
                                <x-primary-button type="submit" wire:loading.attr="disabled" icon="save">
                                    {{ $editingQuotationId ? 'Update Bid' : 'Save Supplier Bid' }}
                                </x-primary-button>
                            </div>
                        </form>
                    @endif
                </div>

                {{-- Right: Recorded Bids List --}}
                <div class="lg:col-span-7 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h4 class="text-sm font-bold text-[#001e40]">Recorded Supplier Quotations</h4>
                        @if ($canAccessAoc)
                            <x-primary-button
                                type="button"
                                wire:click="$set('activeTab', 'aoc')"
                                :disabled="$folder->quotations->count() < 3"
                                title="{{ $folder->quotations->count() < 3 ? 'At least 3 RFQs are required before proceeding to AOC' : 'Proceed to Abstract of Canvass Builder' }}"
                                icon="arrow_forward">
                                Next
                            </x-primary-button>
                        @endif
                    </div>

                    @forelse ($folder->quotations as $idx => $quotation)
                        <div class="border border-[#c3c6d1] rounded-xl overflow-hidden bg-white">
                            <div class="px-4 py-3 bg-[#f9f9fe] border-b border-[#eeedf2] flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1 space-y-0.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="px-2 py-0.5 rounded bg-[#001e40] text-white text-[10px] font-bold shrink-0">RFQ #{{ $idx + 1 }}</span>
                                        <span class="font-bold text-sm text-[#001e40] break-words">{{ $quotation->supplier?->name ?? 'Supplier' }}</span>
                                        @if ($quotation->is_winning_bid)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">Awarded</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-[#43474f] leading-snug">
                                        {{ $quotation->supplier?->address ?: 'No address recorded' }}
                                    </p>
                                    <p class="text-xs text-[#43474f]">
                                        Total Bid: <strong class="font-mono text-[#001e40]">₱{{ number_format($quotation->total_bid_amount, 2) }}</strong>
                                    </p>
                                </div>
                                <div class="flex items-center justify-end gap-1.5 shrink-0 ml-auto">
                                    @if ($quotation->scannedRfqAttachment)
                                        <x-icon-button
                                            :href="route('admin.file-stream', $quotation->scannedRfqAttachment->id)"
                                            target="_blank"
                                            icon="description"
                                            variant="primary"
                                            size="sm"
                                            tooltip="View Scanned RFQ"
                                        />
                                    @endif
                                    @if (!$folder->aoc_signed_at || ($clericalEditMode && $canEnterClericalEdit))
                                        <x-icon-button wire:click="editQuotation('{{ $quotation->id }}')" icon="edit" variant="secondary" size="sm" tooltip="{{ $folder->aoc_signed_at ? 'Clerical Edit RFQ (Syncs AOC & PO)' : 'Edit RFQ Bid' }}" />
                                    @endif
                                    @if (!$folder->aoc_signed_at)
                                        <x-icon-button wire:click="deleteQuotation('{{ $quotation->id }}')" icon="delete" variant="danger" size="sm" tooltip="Remove Bid" />
                                    @endif
                                </div>
                            </div>

                            <div class="p-3 overflow-x-auto">
                                <table class="w-full text-xs border-collapse">
                                    <thead>
                                        <tr class="text-[10px] text-[#43474f] uppercase border-b border-[#eeedf2]">
                                            <th class="py-1.5 text-left">Item</th>
                                            <th class="py-1.5 text-right">Qty</th>
                                            <th class="py-1.5 text-right">Unit Price</th>
                                            <th class="py-1.5 text-right">Total Price</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#eeedf2]">
                                        @foreach ($folder->prItems->take(3) as $item)
                                            @php
                                                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                                            @endphp
                                            <tr>
                                                <td class="py-1.5 pr-3 text-[#1a1c1f]">{{ $item->item_desc }}</td>
                                                <td class="py-1.5 text-right whitespace-nowrap">{{ number_format($item->total_qty) }} {{ $item->unit }}</td>
                                                <td class="py-1.5 text-right font-mono">
                                                    @if ($qi && $qi->is_not_available)
                                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px] font-sans font-bold">N/A</span>
                                                    @else
                                                        {{ $qi && $qi->unit_price !== null ? '₱' . number_format($qi->unit_price, 2) : '—' }}
                                                    @endif
                                                </td>
                                                <td class="py-1.5 text-right font-mono font-bold">
                                                    @if ($qi && $qi->is_not_available)
                                                        <span class="text-slate-400 text-[10px] font-sans font-semibold italic">Cannot Quote</span>
                                                    @else
                                                        {{ $qi && $qi->total_price !== null ? '₱' . number_format($qi->total_price, 2) : '—' }}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                @if ($folder->prItems->count() > 3)
                                    <div class="mt-2 pt-2 border-t border-[#eeedf2] flex items-center justify-between gap-2 text-[11px]">
                                        <span class="text-[#43474f]">
                                            Showing 3 of <strong>{{ $folder->prItems->count() }}</strong> items (+{{ $folder->prItems->count() - 3 }} more)
                                        </span>
                                        <button type="button"
                                                wire:click="openRfqDetailsModal('{{ $quotation->id }}')"
                                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-[#f4f3f8] hover:bg-[#001e40] text-[#001e40] hover:text-white border border-[#c3c6d1] text-[11px] font-bold transition-colors">
                                            <x-icon name="visibility" class="text-[14px]" />
                                            <span>Show All ({{ $folder->prItems->count() }} Items)</span>
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-12 text-center border border-dashed border-[#c3c6d1] rounded-xl bg-[#f9f9fe] text-xs text-[#43474f]">
                            <x-icon name="receipt_long" class="text-[40px] text-[#c3c6d1] mx-auto mb-2" />
                            <p class="font-bold text-[#001e40]">No RFQ Quotations Recorded Yet</p>
                            <p class="mt-1">Add supplier bids on the left to compile pricing and upload scanned signed RFQ sheets.</p>
                        </div>
                    @endforelse

                    @if ($canManageApr)
                        <div class="pt-3 border-t border-[#eeedf2] flex items-center justify-start">
                            <x-secondary-button type="button" wire:click="$set('activeTab', 'apr')" icon="arrow_back">
                                Back: PS-DBM APR
                            </x-secondary-button>
                        </div>
                    @endif
                </div>
            </div>
        @else
            {{-- Interactive AOC Builder Step --}}
            <div class="p-6 space-y-6">
                @error('aocNumber') <x-alert type="error">{{ $message }}</x-alert> @enderror

                @if (!$isPrApproved && !$folder->aoc_signed_at)
                    <x-alert type="warning">
                        <strong>PR Approval Required:</strong> This Purchase Request is currently <strong>{{ $folder->status_label }}</strong>. Finalizing and creating the AOC is locked until the PR is approved and received by the Regional Canvasser.
                    </x-alert>
                @elseif (!$isReceivedByRegionalCanvasser && !$folder->aoc_signed_at)
                    <x-alert type="warning">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span>
                                <strong>Receive-First Required:</strong> The Regional Canvasser must receive the Approved Purchase Request via Transmittals before creating or finalizing the Abstract of Canvass.
                            </span>
                            <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}" wire:navigate class="inline-flex items-center gap-1 px-3 py-1 rounded-lg bg-[#001e40] text-white text-[11px] font-bold hover:bg-[#003366] transition-colors shrink-0">
                                <x-icon name="move_to_inbox" class="text-[14px]" />
                                <span>Go to Incoming Transmittals</span>
                            </a>
                        </div>
                    </x-alert>
                @endif

                {{-- Approved AOC Order Assignment & Amendment Controls --}}
                @if ($folder->aoc_signed_at)
                    <div class="p-4 rounded-xl border {{ $isAocApproved ? 'bg-emerald-50/70 border-emerald-300' : 'bg-blue-50/70 border-blue-200' }} space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#001e40] flex items-center gap-1.5">
                                    <x-icon name="verified_user" class="text-[16px] text-emerald-700" />
                                    <span>{{ $isAocApproved ? 'Approved AOC — Awarded Suppliers & Order Generation' : 'Signed AOC Summary (Pending Approval)' }}</span>
                                </h4>
                                <p class="text-[11px] text-[#43474f] mt-0.5">
                                    @if ($isAocApproved)
                                        PO / JO / APR orders generated from this PR are strictly locked to the AOC winning supplier(s) and pricing below. To change a supplier or price, amend the AOC first.
                                    @else
                                        Once GSU Head and ASS Head approve this AOC, PO or JO orders can be generated directly for the awarded supplier(s).
                                    @endif
                                </p>
                            </div>

                            <div class="flex items-center gap-2 flex-wrap">
                                @if ($canManageApr)
                                    <button type="button"
                                            wire:click="$set('activeTab', 'apr')"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-[#c3c6d1] hover:border-[#001e40] text-xs font-bold text-[#001e40]">
                                        <x-icon name="assignment" class="text-[15px]" />
                                        <span>PS-DBM APR</span>
                                    </button>
                                @endif
                                @if ($canEnterClericalEdit && !$clericalEditMode)
                                    <x-secondary-button type="button" size="sm" icon="edit" wire:click="enableClericalEditMode">
                                        Clerical Edit Mode
                                    </x-secondary-button>
                                @elseif ($clericalEditMode)
                                    <x-secondary-button type="button" size="sm" wire:click="disableClericalEditMode">
                                        Exit Clerical Edit
                                    </x-secondary-button>
                                @endif
                                @if ($canAmendAoc)
                                    <x-secondary-button type="button" size="sm" icon="edit_note" wire:click="openAmendAocModal">
                                        Major Revision (Amend AOC)
                                    </x-secondary-button>
                                @endif
                            </div>
                        </div>

                        @if ($winningAwards->isNotEmpty())
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                                @foreach ($winningAwards as $supId => $award)
                                    @php
                                        $existingOrder = $award['existing_order'];
                                        $recType = $folder->order_document_type;
                                    @endphp
                                    <div class="p-3 rounded-lg bg-white border border-[#c3c6d1] flex flex-wrap items-center justify-between gap-2.5">
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-[#001e40] truncate">{{ $award['supplier']->name }}</p>
                                            <p class="text-[11px] text-[#43474f]">
                                                {{ $award['items']->count() }} {{ \Illuminate\Support\Str::plural('item', $award['items']->count()) }}
                                                · Awarded: <strong class="font-mono text-[#001e40]">₱{{ number_format((float) $award['total'], 2) }}</strong>
                                            </p>
                                        </div>

                                        @if ($existingOrder)
                                            <a href="{{ route('procurement.po-jo.pdf', ['folder' => $folder->id, 'po' => $existingOrder->id]) }}"
                                               target="_blank"
                                               class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold hover:bg-emerald-100">
                                                <x-icon name="print" class="text-[14px]" />
                                                <span>{{ $existingOrder->order_type }} {{ $existingOrder->po_number }}</span>
                                            </a>
                                        @elseif ($isAocApproved && $isProcurementOfficer)
                                            <div class="flex items-center gap-1.5">
                                                <a href="{{ route('procurement.purchase-orders', ['create_folder' => $folder->id, 'create_supplier' => $supId]) }}"
                                                   wire:navigate
                                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-colors {{ $recType === 'PO' ? 'bg-[#001e40] text-white hover:bg-[#1f477b]' : 'bg-[#f4f3f8] text-[#001e40] border border-[#c3c6d1] hover:border-[#001e40]' }}">
                                                    <x-icon name="receipt_long" class="text-[14px]" />
                                                    <span>Generate PO</span>
                                                </a>
                                                <a href="{{ route('procurement.job-orders', ['create_folder' => $folder->id, 'create_supplier' => $supId]) }}"
                                                   wire:navigate
                                                   class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-colors {{ $recType === 'JO' ? 'bg-[#001e40] text-white hover:bg-[#1f477b]' : 'bg-[#f4f3f8] text-[#001e40] border border-[#c3c6d1] hover:border-[#001e40]' }}">
                                                    <x-icon name="assignment" class="text-[14px]" />
                                                    <span>Generate JO</span>
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- AOC Metadata Header --}}
                @php $canEditAocTerms = is_null($folder->aoc_signed_at) || ($clericalEditMode && $canEnterClericalEdit); @endphp
                <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4 p-4 rounded-xl bg-[#f9f9fe] border border-[#c3c6d1]">
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">AOC No. <span class="text-[#ba1a1a]">*</span></label>
                        <input type="text" wire:model="aocNumber" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs font-mono font-bold" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Canvass Date <span class="text-[#ba1a1a]">*</span></label>
                        <input type="date" wire:model="aocCanvassDate" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Delivery Period</label>
                        <input type="text" wire:model="aocDeliveryPeriod" @disabled(!$canEditAocTerms)
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Warranty</label>
                        <input type="text" wire:model="aocWarranty" @disabled(!$canEditAocTerms)
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Price Validity</label>
                        <input type="text" wire:model="aocPriceValidity" @disabled(!$canEditAocTerms)
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Terms of Payment (Check)</label>
                        <input type="text" wire:model="aocTermsOfPayment" @disabled(!$canEditAocTerms) placeholder="e.g. 30 days"
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    @if ($folder->aoc_signed_at && $clericalEditMode && $canEnterClericalEdit)
                        <div class="md:col-span-3 lg:col-span-6 flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                            <x-primary-button type="button" size="sm" icon="save" wire:click="saveAocClericalEdits">
                                Save Clerical AOC Terms &amp; Sync PO/JO
                            </x-primary-button>
                        </div>
                    @endif
                </div>

                @if ($folder->quotations->isEmpty())
                    <div class="p-12 text-center border border-dashed border-[#c3c6d1] rounded-xl text-xs text-[#43474f]">
                        <p class="font-bold text-[#001e40]">No Quotations to Compile</p>
                        <p class="mt-1">Switch to the <strong>RFQ Bids &amp; Scanned Copies</strong> tab first to record supplier bids.</p>
                    </div>
                @else
                    {{-- Side-by-Side Comparison Matrix --}}
                    <div class="overflow-x-auto border border-[#c3c6d1] rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-[#001e40] text-white">
                                    <th rowspan="2" class="p-2.5 border-r border-white/20 text-center w-14">QTY</th>
                                    <th rowspan="2" class="p-2.5 border-r border-white/20 text-center w-16">UNIT</th>
                                    <th rowspan="2" class="p-2.5 border-r border-white/20 min-w-[200px]">ITEM DESCRIPTION</th>
                                    @foreach ($folder->quotations as $q)
                                        <th colspan="2" class="p-2 border-r border-white/20 text-center">
                                            <div class="font-bold">{{ $q->supplier?->name }}</div>
                                            <div class="text-[10px] font-normal text-white/75">{{ $q->supplier?->address }}</div>
                                        </th>
                                    @endforeach
                                    <th rowspan="2" class="p-2.5 min-w-[240px] text-center">AWARDED TO</th>
                                </tr>
                                <tr class="bg-[#003366] text-white text-[10px]">
                                    @foreach ($folder->quotations as $q)
                                        <th class="p-1.5 border-r border-white/15 text-right">UNIT PRICE</th>
                                        <th class="p-1.5 border-r border-white/20 text-right">TOTAL PRICE</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#c3c6d1] bg-white">
                                @foreach ($canvassItems as $item)
                                    @php
                                        $lowest = $lowestMap[(string) $item->id] ?? null;
                                        $chosenId = (string) ($selectedWinners[(string) $item->id] ?? '');
                                        $isOverride = $lowest && $chosenId !== '' && $chosenId !== $lowest['quotation_id'];
                                        $supplierChoiceOptions = $folder->quotations
                                            ->filter(function ($q) use ($item) {
                                                $qi = $q->items->firstWhere('pr_item_id', $item->id);

                                                return $qi !== null && $qi->isQuoted();
                                            })
                                            ->mapWithKeys(function ($q) use ($item, $lowest) {
                                                $qi = $q->items->firstWhere('pr_item_id', $item->id);
                                                $suffix = ($lowest && (string) $q->id === $lowest['quotation_id']) ? ' (Lowest)' : '';

                                                return [(string) $q->id => ($q->supplier?->name ?? 'Supplier') . ' — ₱' . number_format($qi->total_price, 2) . $suffix];
                                            })
                                            ->all();
                                    @endphp
                                    <tr class="align-top hover:bg-[#f9f9fe]">
                                        <td class="p-2.5 text-center font-bold border-r border-[#eeedf2]">{{ number_format($item->total_qty) }}</td>
                                        <td class="p-2.5 text-center border-r border-[#eeedf2]">{{ $item->unit }}</td>
                                        <td class="p-2.5 border-r border-[#eeedf2] font-medium text-[#001e40]">{{ $item->item_desc }}</td>
                                        @foreach ($folder->quotations as $q)
                                            @php
                                                $qi = $q->items->firstWhere('pr_item_id', $item->id);
                                                $isLowestCell = $lowest && (string) $q->id === $lowest['quotation_id'];
                                            @endphp
                                            @if ($qi && $qi->is_not_available)
                                                <td class="p-2.5 text-center text-slate-400 italic border-r border-[#eeedf2]">N/A</td>
                                                <td class="p-2.5 text-center text-slate-400 italic border-r border-[#c3c6d1]">N/A</td>
                                            @else
                                                <td class="p-2.5 text-right font-mono border-r border-[#eeedf2] {{ $isLowestCell ? 'bg-emerald-50/70 font-bold text-emerald-800' : '' }}">
                                                    {{ $qi && $qi->unit_price !== null ? number_format($qi->unit_price, 2) : '—' }}
                                                </td>
                                                <td class="p-2.5 text-right font-mono border-r border-[#c3c6d1] {{ $isLowestCell ? 'bg-emerald-50/70 font-bold text-emerald-800' : '' }}">
                                                    {{ $qi && $qi->total_price !== null ? number_format($qi->total_price, 2) : '—' }}
                                                </td>
                                            @endif
                                        @endforeach
                                        <td class="p-2.5 space-y-2">
                                            <x-form-select
                                                size="sm"
                                                wire:model.live="selectedWinners.{{ $item->id }}"
                                                :options="$supplierChoiceOptions"
                                                :disabled="!is_null($folder->aoc_signed_at)"
                                            />
                                            @error("selectedWinners.{$item->id}") <p class="text-[10px] text-[#ba1a1a] font-bold">{{ $message }}</p> @enderror

                                            @if ($isOverride)
                                                <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 space-y-1.5">
                                                    <p class="text-[10px] font-bold text-amber-900 uppercase">
                                                        Justification Required (Not Lowest Bid)
                                                    </p>
                                                    <textarea rows="4"
                                                              wire:model="overrideReasons.{{ $item->id }}"
                                                              @disabled(!is_null($folder->aoc_signed_at))
                                                              placeholder="Provide detailed justification why the lowest bidder ({{ $lowest['supplier_name'] }}) was not awarded this item..."
                                                              class="w-full px-2.5 py-2 text-xs bg-white border border-amber-300 rounded-lg outline-none focus:ring-2 focus:ring-amber-500 leading-relaxed"></textarea>
                                                    @error("overrideReasons.{$item->id}") <p class="text-[10px] text-[#ba1a1a] font-bold">{{ $message }}</p> @enderror
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Footer Action Buttons --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[#eeedf2]">
                        <div class="flex items-center gap-3">
                            <x-secondary-button type="button" wire:click="$set('activeTab', 'rfqs')" icon="arrow_back">
                                Back: RFQ Bids
                            </x-secondary-button>
                            <div class="text-xs text-[#43474f]">
                                @if ($folder->aoc_signed_at)
                                    Finalized &amp; Signed by <strong>{{ $folder->aocSignedBy?->fullname ?? 'Regional Canvasser' }}</strong> on {{ $folder->aoc_signed_at->format('M d, Y h:i A') }}.
                                @elseif (!$isPrApproved)
                                    Waiting for Purchase Request approval before AOC can be created.
                                @elseif (!$isReceivedByRegionalCanvasser)
                                    Receive the Approved PR via Transmittals before creating or finalizing the AOC.
                                @elseif (!$canFinalizeAoc)
                                    Only the Regional Office Canvasser may finalize and digitally sign the Abstract of Canvass.
                                @else
                                    Review winning bids above (lowest bid is auto-selected; overriding requires justification), then sign to generate the official AOC PDF.
                                @endif
                            </div>
                        </div>

                        @if (!$folder->aoc_signed_at)
                            @php $canProceedAoc = $isPrApproved && $isReceivedByRegionalCanvasser; @endphp
                            <div class="flex items-center gap-2">
                                <x-secondary-button type="button" wire:click="saveAocDraft" wire:loading.attr="disabled" :disabled="!$canProceedAoc">
                                    Save Draft Selections
                                </x-secondary-button>
                                @if ($canFinalizeAoc)
                                    <x-primary-button type="button" wire:click="finalizeAndSignAoc" wire:loading.attr="disabled" :disabled="!$canProceedAoc" icon="verified_user">
                                        Sign &amp; Finalize AOC
                                    </x-primary-button>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>

    {{-- Modal: Show All RFQ Items & Full Quotation Details --}}
    @if ($viewingQuotation)
        @teleport('body')
            <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
                 wire:click.self="closeRfqDetailsModal"
                 @keydown.escape.window="$wire.closeRfqDetailsModal()">
                <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-3xl w-full shadow-2xl overflow-hidden max-h-[90vh] flex flex-col aim-scale-in">
                    <div class="p-5 border-b border-[#c3c6d1] bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between gap-4 shrink-0">
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold truncate">
                                RFQ Full Item Breakdown · {{ $viewingQuotation->supplier?->name ?? 'Supplier' }}
                            </h3>
                            <p class="text-[11px] text-white/80 truncate mt-0.5">
                                {{ $viewingQuotation->supplier?->address ?: 'No address recorded' }}
                                @if ($viewingQuotation->supplier?->contact_number)
                                    · {{ $viewingQuotation->supplier->contact_number }}
                                @endif
                            </p>
                        </div>
                        <button type="button" wire:click="closeRfqDetailsModal" class="p-1 rounded-lg text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>

                    <div class="p-5 overflow-y-auto custom-scrollbar space-y-4 text-xs">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 p-3.5 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                            <div>
                                <p class="text-[10px] font-bold uppercase text-[#43474f]">Delivery Period</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingQuotation->delivery_period ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase text-[#43474f]">Terms of Payment</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingQuotation->terms_of_payment ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase text-[#43474f]">Warranty</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingQuotation->warranty_terms ?: '—' }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold uppercase text-[#43474f]">Price Validity</p>
                                <p class="font-bold text-[#001e40] mt-0.5">{{ $viewingQuotation->price_validity_text ?: '—' }}</p>
                            </div>
                        </div>

                        @if ($viewingQuotation->remarks)
                            <div class="p-3 rounded-xl bg-[#f4f3f8] border border-[#eeedf2]">
                                <span class="font-bold text-[#001e40]">Remarks:</span> {{ $viewingQuotation->remarks }}
                            </div>
                        @endif

                        <div class="border border-[#c3c6d1] rounded-xl overflow-hidden">
                            <table class="w-full text-xs border-collapse">
                                <thead>
                                    <tr class="bg-[#f4f3f8] text-[10px] font-bold text-[#001e40] uppercase border-b border-[#c3c6d1]">
                                        <th class="p-2.5 text-center w-10">#</th>
                                        <th class="p-2.5 text-left">Item Description</th>
                                        <th class="p-2.5 text-right">Qty</th>
                                        <th class="p-2.5 text-right">Unit Price</th>
                                        <th class="p-2.5 text-right">Total Price</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#eeedf2]">
                                    @foreach ($folder->prItems as $itemIdx => $item)
                                        @php $qi = $viewingQuotation->items->firstWhere('pr_item_id', $item->id); @endphp
                                        <tr class="hover:bg-[#f9f9fe]">
                                            <td class="p-2.5 text-center font-mono text-[#43474f]">{{ $itemIdx + 1 }}</td>
                                            <td class="p-2.5 text-[#1a1c1f]">{{ $item->item_desc }}</td>
                                            <td class="p-2.5 text-right whitespace-nowrap">{{ number_format($item->total_qty) }} {{ $item->unit }}</td>
                                            <td class="p-2.5 text-right font-mono">
                                                @if ($qi && $qi->is_not_available)
                                                    <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px] font-sans font-bold">N/A</span>
                                                @else
                                                    {{ $qi && $qi->unit_price !== null ? '₱' . number_format($qi->unit_price, 2) : '—' }}
                                                @endif
                                            </td>
                                            <td class="p-2.5 text-right font-mono font-bold text-[#001e40]">
                                                @if ($qi && $qi->is_not_available)
                                                    <span class="text-slate-400 text-[10px] font-sans italic">Cannot Quote</span>
                                                @else
                                                    {{ $qi && $qi->total_price !== null ? '₱' . number_format($qi->total_price, 2) : '—' }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="bg-[#f9f9fe] border-t border-[#c3c6d1] font-bold text-[#001e40]">
                                        <td colspan="4" class="p-2.5 text-right uppercase text-[10px] tracking-wider">Total Quoted Bid</td>
                                        <td class="p-2.5 text-right font-mono text-sm">₱{{ number_format((float) $viewingQuotation->total_bid_amount, 2) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="p-4 border-t border-[#eeedf2] flex items-center justify-between gap-2 shrink-0">
                        <div>
                            @if ($viewingQuotation->scannedRfqAttachment)
                                <a href="{{ route('admin.file-stream', $viewingQuotation->scannedRfqAttachment->id) }}"
                                   target="_blank"
                                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#001e40] text-white text-xs font-bold hover:bg-[#1f477b]">
                                    <x-icon name="description" class="text-[15px]" />
                                    <span>View Scanned RFQ</span>
                                </a>
                            @endif
                        </div>
                        <x-secondary-button type="button" wire:click="closeRfqDetailsModal">Close</x-secondary-button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif

    {{-- Modal: Amend Signed/Approved AOC --}}
    @if ($showAmendAocModal)
        @teleport('body')
            <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
                 wire:click.self="closeAmendAocModal"
                 @keydown.escape.window="$wire.closeAmendAocModal()">
                <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in">
                    <div class="p-5 border-b border-[#c3c6d1] bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between gap-4">
                        <div>
                            <h3 class="text-sm font-bold flex items-center gap-2">
                                <x-icon name="edit_note" class="text-[20px]" />
                                <span>Amend Abstract of Canvass ({{ $folder->aoc_number ?: 'AOC' }})</span>
                            </h3>
                            <p class="text-[11px] text-white/80 mt-0.5">Reopen AOC to change winning supplier, item awards, or quotation pricing.</p>
                        </div>
                        <button type="button" wire:click="closeAmendAocModal" class="p-1 rounded-lg text-white/80 hover:text-white">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>
                    <form wire:submit.prevent="confirmAmendAoc" class="p-5 space-y-4">
                        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1">
                            <p class="font-bold flex items-center gap-1.5">
                                <x-icon name="warning" class="text-[16px]" />
                                <span>Important Amendment Effects</span>
                            </p>
                            <p class="text-[11px]">
                                Amending the AOC reopens it to <strong>For AOC</strong>, cancels any unapproved draft PO/JO generated from the old AOC, and requires the Regional Canvasser to re-sign and route the updated AOC through GSU Head → ASS Head before issuing a new PO/JO.
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-[#001e40] mb-1">Reason for Amending AOC <span class="text-[#ba1a1a]">*</span></label>
                            <textarea rows="3"
                                      wire:model="amendAocReason"
                                      placeholder="Explain why the winning supplier, awarded items, or quotation details need to be amended..."
                                      class="w-full px-3 py-2 text-xs border border-[#c3c6d1] rounded-lg focus:outline-none focus:border-[#001e40]"></textarea>
                            @error('amendAocReason') <p class="text-[11px] text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                            <x-secondary-button type="button" wire:click="closeAmendAocModal">Cancel</x-secondary-button>
                            <x-primary-button type="submit" icon="edit_note">Reopen AOC for Amendment</x-primary-button>
                        </div>
                    </form>
                </div>
            </div>
        @endteleport
    @endif
</div>
