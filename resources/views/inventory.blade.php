<x-app-layout>
    @section('header_title', 'Inventory')

    @php
        $entries = \App\Models\InventoryLedger::with(['stock.item', 'recipient'])
            ->latest('transaction_date')
            ->limit(25)
            ->get();
        $hasData = $entries->isNotEmpty();
        $stockOptions = \App\Models\InventoryItem::orderBy('description')
            ->pluck('description', 'id')
            ->toArray();
        $categoryOptions = \App\Models\ProcurementCategory::orderBy('name')
            ->pluck('name', 'name')
            ->toArray();
    @endphp

    <div class="p-container-padding bg-background flex flex-col gap-6">

        {{-- KPI Bento Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            @php
                $totalIn = $hasData ? $entries->where('type', 'IN')->sum('qty') : null;
                $totalOut = $hasData ? $entries->where('type', 'OUT')->sum('qty') : null;
                $currentBalance = $hasData ? ($totalIn - $totalOut) : null;
                $kpis = [
                    ['label' => 'Current Balance', 'value' => $currentBalance !== null ? number_format($currentBalance) . ' Units' : null, 'sub' => 'Latest ledger balance', 'icon' => 'inventory_2', 'icon_bg' => 'bg-[#001e40]/8', 'icon_color' => 'text-[#001e40]'],
                    ['label' => 'Total In', 'value' => $totalIn !== null ? number_format($totalIn) : null, 'sub' => 'Recorded receipts', 'icon' => 'arrow_downward', 'icon_bg' => 'bg-green-50', 'icon_color' => 'text-green-700'],
                    ['label' => 'Total Out', 'value' => $totalOut !== null ? number_format($totalOut) : null, 'sub' => 'Recorded issuances', 'icon' => 'arrow_upward', 'icon_bg' => 'bg-[#d5e3ff]/60', 'icon_color' => 'text-[#001e40]'],
                    ['label' => 'Reorder Alerts', 'value' => null, 'sub' => 'Low-stock items', 'icon' => 'warning_amber', 'icon_bg' => 'bg-[#ffdad6]/60', 'icon_color' => 'text-[#ba1a1a]'],
                ];
            @endphp

            @foreach($kpis as $i => $kpi)
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm {{ $i === 3 ? 'border-l-4 border-l-[#ba1a1a]' : '' }} flex flex-col justify-between h-32">
                <div class="flex justify-between items-start">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider {{ $i === 3 ? 'text-[#ba1a1a]' : '' }}">{{ $kpi['label'] }}</span>
                    <div class="w-8 h-8 {{ $kpi['icon_bg'] }} rounded-lg flex items-center justify-center">
                        <span class="material-symbols-outlined {{ $kpi['icon_color'] }} text-[18px]">{{ $kpi['icon'] }}</span>
                    </div>
                </div>
                @if($kpi['value'] !== null)
                    <p class="text-2xl font-bold text-[#001e40]">{{ $kpi['value'] }}</p>
                    <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">{{ $kpi['sub'] }}</p>
                @else
                    <p class="text-2xl font-bold text-[#c3c6d1]">—</p>
                    <p class="text-[11px] text-[#c3c6d1] font-bold uppercase tracking-wider">No data yet</p>
                @endif
            </div>
            @endforeach
        </div>

        {{-- Filters --}}
        <div class="grid grid-cols-12 gap-form-gap items-end bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm">
            <div class="col-span-12 md:col-span-2">
                <x-form-select label="Item Category" icon="category" placeholder="All Categories" :options="$categoryOptions" searchable />
            </div>
            <div class="col-span-12 md:col-span-2">
                <x-form-select label="Stock No." icon="inventory_2" placeholder="All Items" :options="$stockOptions" searchable />
            </div>
            <div class="col-span-12 md:col-span-4">
                <div class="flex flex-col gap-2">
                    <label class="text-[12px] text-[#43474f] font-bold uppercase tracking-wide">Date Range (For RSMI)</label>
                    <div class="flex items-center gap-2">
                        <input type="date" value="{{ now()->startOfMonth()->toDateString() }}" class="flex-1 py-2.5 bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] transition-all text-sm px-4"/>
                        <span class="text-[#43474f] font-bold text-xs uppercase">to</span>
                        <input type="date" value="{{ now()->endOfMonth()->toDateString() }}" class="flex-1 py-2.5 bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] transition-all text-sm px-4"/>
                    </div>
                </div>
            </div>
            <div class="col-span-12 md:col-span-4 flex justify-end gap-3">
                <x-primary-button variant="secondary" icon="search">Filter</x-primary-button>
                <x-primary-button icon="description">Generate RSMI</x-primary-button>
                <x-icon-button icon="print" variant="secondary" tooltip="Print Stock Card" />
            </div>
        </div>

        {{-- Ledger Table --}}
        <div class="bg-white rounded-xl border border-[#c3c6d1] flex flex-col overflow-hidden shadow-sm">
            <div class="p-gutter border-b border-[#c3c6d1] flex justify-between items-center bg-[#f9f9fe]">
                <h4 class="font-bold text-[#001e40] text-lg">Digital Stock Card
                    <span class="font-normal text-[#43474f] text-sm ml-2 italic">{{ $hasData ? $entries->count() . ' entries' : 'No item selected' }}</span>
                </h4>
                <div class="flex gap-3">
                    <x-primary-button variant="secondary" icon="download">Export RSMI</x-primary-button>
                    <x-primary-button icon="add">New Entry</x-primary-button>
                </div>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse table-fixed">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider w-28">Date</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Reference / Particulars</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center w-24 bg-[#d5e3ff]/30">In</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center w-24 bg-[#ffdad6]/30">Out</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center w-24 bg-green-50/30">Balance</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider w-36">Recipient</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right w-20">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                        @forelse($entries as $row)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding text-[#1a1c1f]">{{ $row->transaction_date ? \Carbon\Carbon::parse($row->transaction_date)->format('M d, Y') : $row->created_at?->format('M d, Y') }}</td>
                            <td class="p-table-cell-padding">
                                <span class="font-semibold text-[#001e40]">{{ $row->reference_no ?? '—' }}</span>
                            </td>
                            <td class="p-table-cell-padding text-center font-bold text-[#001e40]">{{ $row->type === 'IN' ? $row->qty : '—' }}</td>
                            <td class="p-table-cell-padding text-center font-bold text-[#ba1a1a]">{{ $row->type === 'OUT' ? $row->qty : '—' }}</td>
                            <td class="p-table-cell-padding text-center font-bold text-[#001e40]">—</td>
                            <td class="p-table-cell-padding text-[#43474f] truncate">{{ $row->recipient?->fullname ?? '—' }}</td>
                            <td class="p-table-cell-padding text-right">
                                <x-icon-button icon="visibility" variant="tertiary" size="sm" tooltip="View Entry" />
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-6 py-20 text-center">
                                <div class="flex flex-col items-center gap-3">
                                    <span class="material-symbols-outlined text-[56px] text-[#c3c6d1]">inventory_2</span>
                                    <p class="font-bold text-[#001e40] text-lg">No Ledger Entries</p>
                                    <p class="text-[13px] text-[#43474f] max-w-xs">No stock movements have been recorded in the warehouse database yet.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Bottom Cards --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter">
            <div class="bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm">
                <h5 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined bg-[#eeedf2] p-1.5 rounded-lg">analytics</span>
                    Inventory Valuation
                </h5>
                <div class="py-10 text-center flex flex-col items-center gap-2">
                    <span class="material-symbols-outlined text-[40px] text-[#c3c6d1]">bar_chart</span>
                    <p class="font-bold text-sm text-[#001e40]">No Valuation Data Yet</p>
                    <p class="text-xs text-[#43474f] max-w-xs">Weighted average unit cost and ending inventory valuation will populate once warehouse stock entries are recorded.</p>
                </div>
            </div>

            <div class="bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm flex flex-col justify-center">
                <h5 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined bg-[#eeedf2] p-1.5 rounded-lg">verified</span>
                    Monthly RSMI Readiness
                </h5>
                <div class="py-10 text-center flex flex-col items-center gap-2">
                    <span class="material-symbols-outlined text-[40px] text-[#c3c6d1]">fact_check</span>
                    <p class="font-bold text-sm text-[#001e40]">No RSMI Issuances Logged</p>
                    <p class="text-xs text-[#43474f] max-w-xs">Monthly RSMI readiness status will appear here once supply issuances are linked to RIS records.</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
