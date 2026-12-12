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
                <p class="text-xs text-[#43474f] mt-0.5">
                    Status: <strong class="text-[#001e40]">{{ $folder->status_label }}</strong> ·
                    Recorded Quotations:
                    <strong class="{{ $folder->quotations->count() >= 3 ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ $folder->quotations->count() }} {{ $folder->isFromLhio() ? '/ 3 minimum for LHIO' : 'recorded' }}
                    </strong>
                </p>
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

        <div class="flex flex-wrap border-b border-[#eeedf2] bg-[#f9f9fe] px-6 py-2 gap-2">
            @if ($canManageApr)
                <button type="button" wire:click="$set('activeTab', 'apr')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'apr' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                    <x-icon name="assignment" class="text-[16px]" />
                    <span>PS-DBM APR (Common-Use)</span>
                    @if ($folder->apr_created_at)
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] bg-red-600 text-white font-bold">KALIWAAN</span>
                    @endif
                </button>
            @endif
            <button type="button" wire:click="$set('activeTab', 'rfqs')"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'rfqs' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="receipt_long" class="text-[16px]" />
                <span>RFQ Bids &amp; Scanned Copies ({{ $folder->quotations->count() }})</span>
            </button>
            @if ($canFinalizeAoc)
                <button type="button" wire:click="$set('activeTab', 'aoc')"
                        class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'aoc' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                    <x-icon name="gavel" class="text-[16px]" />
                    <span>Abstract of Canvass (AOC) Builder</span>
                </button>
            @endif
        </div>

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

                    @if (!$folder->apr_created_at)
                        <div class="flex items-center justify-end">
                            <x-primary-button type="submit" icon="send">
                                Create Final APR (Kaliwaan / Urgent) &amp; Route to MSD Head → Budget → RVP
                            </x-primary-button>
                        </div>
                    @endif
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

                    @if ($folder->aoc_signed_at)
                        <x-alert type="info">
                            Abstract of Canvass ({{ $folder->aoc_number }}) is already signed. RFQ records are locked.
                        </x-alert>
                    @else
                        <form wire:submit.prevent="saveQuotation" class="space-y-4">
                            <div>
                                <x-form-select
                                    label="Supplier *"
                                    placeholder="Select Active Supplier..."
                                    icon="business"
                                    searchable
                                    wire:model="selectedSupplierId"
                                    :options="$supplierOptions"
                                    :error="$errors->first('selectedSupplierId')"
                                />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Delivery Period</label>
                                    <input type="text" wire:model="deliveryPeriod" placeholder="e.g. 7 working days"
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
                                    <label class="block text-[11px] font-bold text-[#001e40] uppercase mb-1">Terms of Payment</label>
                                    <input type="text" wire:model="termsOfPayment" placeholder="e.g. Charge / Check"
                                           class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none" />
                                </div>
                            </div>

                            <div class="space-y-2">
                                <label class="block text-[11px] font-bold text-[#001e40] uppercase">Quoted Unit Prices per Item <span class="text-[#ba1a1a]">*</span></label>
                                <div class="space-y-2 max-h-64 overflow-y-auto pr-1 custom-scrollbar">
                                    @foreach ($canvassItems as $item)
                                        <div class="p-2.5 bg-white border border-[#eeedf2] rounded-lg flex items-center justify-between gap-3">
                                            <div class="min-w-0 flex-1">
                                                <p class="text-xs font-bold text-[#001e40] truncate">{{ $item->item_desc }}</p>
                                                <p class="text-[10px] text-[#43474f]">{{ number_format($item->total_qty) }} {{ $item->unit }}</p>
                                            </div>
                                            <div class="w-32 shrink-0">
                                                <input type="number" step="0.01" min="0.01"
                                                       wire:model="bidUnitPrices.{{ $item->id }}"
                                                       placeholder="0.00"
                                                       class="w-full px-2.5 py-1.5 text-right font-mono text-xs font-bold bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                                                @error("bidUnitPrices.{$item->id}") <p class="text-[10px] text-[#ba1a1a] font-bold mt-0.5">{{ $message }}</p> @enderror
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            <div class="p-3 bg-white border border-[#c3c6d1] rounded-lg space-y-1.5">
                                <label class="block text-[11px] font-bold text-[#001e40] uppercase">Upload Scanned Signed RFQ (PDF / Image)</label>
                                <p class="text-[10px] text-[#43474f]">Saved directly into this PR's secure attachment folder ({{ $folder->tracking_number }}/rfqs/).</p>
                                <input type="file" wire:model="scannedRfqFile" accept=".pdf,.jpg,.jpeg,.png"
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
                    <h4 class="text-sm font-bold text-[#001e40]">Recorded Supplier Quotations</h4>

                    @forelse ($folder->quotations as $idx => $quotation)
                        <div class="border border-[#c3c6d1] rounded-xl overflow-hidden bg-white">
                            <div class="px-4 py-3 bg-[#f9f9fe] border-b border-[#eeedf2] flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded bg-[#001e40] text-white text-[10px] font-bold">RFQ #{{ $idx + 1 }}</span>
                                        <span class="font-bold text-sm text-[#001e40]">{{ $quotation->supplier?->name ?? 'Supplier' }}</span>
                                        @if ($quotation->is_winning_bid)
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">Awarded</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-[#43474f] mt-0.5">
                                        {{ $quotation->supplier?->address ?: 'No address recorded' }} ·
                                        Total Bid: <strong class="text-[#001e40]">₱{{ number_format($quotation->total_bid_amount, 2) }}</strong>
                                    </p>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    @if ($quotation->scannedRfqAttachment)
                                        <a href="{{ route('admin.file-stream', $quotation->scannedRfqAttachment->id) }}" target="_blank"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-bold hover:bg-emerald-100">
                                            <x-icon name="description" class="text-[14px]" />
                                            <span>View Scanned RFQ</span>
                                        </a>
                                    @endif
                                    @if (!$folder->aoc_signed_at)
                                        <x-icon-button wire:click="editQuotation('{{ $quotation->id }}')" icon="edit" variant="secondary" size="sm" tooltip="Edit RFQ Bid" />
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
                                        @foreach ($folder->prItems as $item)
                                            @php
                                                $qi = $quotation->items->firstWhere('pr_item_id', $item->id);
                                            @endphp
                                            <tr>
                                                <td class="py-1.5 pr-3 text-[#1a1c1f]">{{ $item->item_desc }}</td>
                                                <td class="py-1.5 text-right whitespace-nowrap">{{ number_format($item->total_qty) }} {{ $item->unit }}</td>
                                                <td class="py-1.5 text-right font-mono">{{ $qi ? '₱' . number_format($qi->unit_price, 2) : '—' }}</td>
                                                <td class="py-1.5 text-right font-mono font-bold">{{ $qi ? '₱' . number_format($qi->total_price, 2) : '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @empty
                        <div class="p-12 text-center border border-dashed border-[#c3c6d1] rounded-xl bg-[#f9f9fe] text-xs text-[#43474f]">
                            <x-icon name="receipt_long" class="text-[40px] text-[#c3c6d1] mx-auto mb-2" />
                            <p class="font-bold text-[#001e40]">No RFQ Quotations Recorded Yet</p>
                            <p class="mt-1">Add supplier bids on the left to compile pricing and upload scanned signed RFQ sheets.</p>
                        </div>
                    @endforelse
                </div>
            </div>
        @else
            {{-- Interactive AOC Builder Tab --}}
            <div class="p-6 space-y-6">
                @error('aocNumber') <x-alert type="error">{{ $message }}</x-alert> @enderror

                {{-- AOC Metadata Header --}}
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
                        <input type="text" wire:model="aocDeliveryPeriod" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Warranty</label>
                        <input type="text" wire:model="aocWarranty" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Price Validity</label>
                        <input type="text" wire:model="aocPriceValidity" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-[#001e40] uppercase mb-1">Terms of Payment</label>
                        <input type="text" wire:model="aocTermsOfPayment" @disabled(!is_null($folder->aoc_signed_at))
                               class="w-full px-2.5 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs" />
                    </div>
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
                                    <th rowspan="2" class="p-2.5 min-w-[240px] text-center">AWARDED TO &amp; JUSTIFICATION</th>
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
                                            ->filter(fn ($q) => $q->items->firstWhere('pr_item_id', $item->id) !== null)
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
                                            <td class="p-2.5 text-right font-mono border-r border-[#eeedf2] {{ $isLowestCell ? 'bg-emerald-50/70 font-bold text-emerald-800' : '' }}">
                                                {{ $qi ? number_format($qi->unit_price, 2) : '—' }}
                                            </td>
                                            <td class="p-2.5 text-right font-mono border-r border-[#c3c6d1] {{ $isLowestCell ? 'bg-emerald-50/70 font-bold text-emerald-800' : '' }}">
                                                {{ $qi ? number_format($qi->total_price, 2) : '—' }}
                                            </td>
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
                                                <div class="p-2 rounded-lg bg-amber-50 border border-amber-200 space-y-1">
                                                    <p class="text-[10px] font-bold text-amber-900 uppercase">
                                                        Override Explanation Required (Not Lowest Bid)
                                                    </p>
                                                    <textarea rows="2"
                                                              wire:model="overrideReasons.{{ $item->id }}"
                                                              @disabled(!is_null($folder->aoc_signed_at))
                                                              placeholder="Explain why lowest bidder ({{ $lowest['supplier_name'] }}) was not selected..."
                                                              class="w-full px-2 py-1 text-[11px] bg-white border border-amber-300 rounded outline-none focus:ring-2 focus:ring-amber-500"></textarea>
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
                        <div class="text-xs text-[#43474f]">
                            @if ($folder->aoc_signed_at)
                                Finalized &amp; Signed by <strong>{{ $folder->aocSignedBy?->fullname ?? 'Regional Canvasser' }}</strong> on {{ $folder->aoc_signed_at->format('M d, Y h:i A') }}.
                            @elseif (!$canFinalizeAoc)
                                Only the Regional Office Canvasser may finalize and digitally sign the Abstract of Canvass.
                            @else
                                Review winning bids above (lowest bid is auto-selected; overriding requires justification), then sign to generate the official AOC PDF.
                            @endif
                        </div>

                        @if (!$folder->aoc_signed_at)
                            <div class="flex items-center gap-2">
                                <x-secondary-button type="button" wire:click="saveAocDraft" wire:loading.attr="disabled">
                                    Save Draft Selections
                                </x-secondary-button>
                                @if ($canFinalizeAoc)
                                    <x-primary-button type="button" wire:click="finalizeAndSignAoc" wire:loading.attr="disabled" icon="verified_user">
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
</div>
