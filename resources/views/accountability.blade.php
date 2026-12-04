<x-app-layout>
    @section('header_title', 'Accountability')

    @push('header_actions')
        <x-primary-button icon="assignment_add">Issue New PAR/ICS</x-primary-button>
    @endpush

    @php
        $assets = \App\Models\PropertyAccountability::with(['endUser', 'subUser'])
            ->latest()
            ->limit(25)
            ->get();
        $hasData = $assets->isNotEmpty();
        $totalTracked = \App\Models\PropertyAccountability::count();
        $activeCustodians = \App\Models\PropertyAccountability::distinct('end_user_id')->count('end_user_id');
    @endphp

    <div class="p-container-padding bg-background flex flex-col gap-6">

        {{-- KPI Bento Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            @php $kpis = [
                ['label' => 'Total Assets Tracked', 'value' => $totalTracked > 0 ? number_format($totalTracked) : null, 'sub' => 'Recorded PAR / ICS', 'icon' => 'inventory_2', 'icon_bg' => 'bg-[#001e40]/8', 'icon_color' => 'text-[#001e40]', 'vcolor' => 'text-[#001e40]', 'accent' => ''],
                ['label' => 'Active Custodians', 'value' => $activeCustodians > 0 ? number_format($activeCustodians) : null, 'sub' => 'Assigned end-users', 'icon' => 'groups', 'icon_bg' => 'bg-[#d8e1ea]/60', 'icon_color' => 'text-[#3a5f94]', 'vcolor' => 'text-[#001e40]', 'accent' => ''],
                ['label' => 'Pending Audit', 'value' => null, 'sub' => 'Verification needed', 'icon' => 'verified_user', 'icon_bg' => 'bg-[#ffdbca]/50', 'icon_color' => 'text-[#592300]', 'vcolor' => 'text-[#592300]', 'accent' => ''],
                ['label' => 'For Disposal', 'value' => null, 'sub' => 'Awaiting committee', 'icon' => 'delete_sweep', 'icon_bg' => 'bg-[#ffdad6]/50', 'icon_color' => 'text-[#ba1a1a]', 'vcolor' => 'text-[#ba1a1a]', 'accent' => 'border-l-4 border-l-[#ba1a1a]'],
            ] @endphp

            @foreach($kpis as $kpi)
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm {{ $kpi['accent'] }} flex flex-col justify-between h-32">
                <div class="flex justify-between items-start">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">{{ $kpi['label'] }}</span>
                    <div class="w-9 h-9 {{ $kpi['icon_bg'] }} rounded-xl flex items-center justify-center">
                        <span class="material-symbols-outlined {{ $kpi['icon_color'] }} text-[20px]">{{ $kpi['icon'] }}</span>
                    </div>
                </div>
                @if($kpi['value'] !== null)
                    <p class="text-3xl font-bold {{ $kpi['vcolor'] }}">{{ $kpi['value'] }}</p>
                    <p class="text-[11px] text-[#43474f] font-bold uppercase tracking-wider">{{ $kpi['sub'] }}</p>
                @else
                    <p class="text-3xl font-bold text-[#c3c6d1]">—</p>
                    <p class="text-[11px] text-[#c3c6d1] font-bold uppercase tracking-wider">No data yet</p>
                @endif
            </div>
            @endforeach
        </div>

        {{-- Action Bar --}}
        <div class="flex flex-col md:flex-row justify-between items-center bg-white p-4 rounded-xl border border-[#c3c6d1] gap-4 shadow-sm">
            <div class="relative w-full md:w-96">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]">search</span>
                <input type="text" placeholder="Search by Asset ID, Custodian, or Section..." class="w-full pl-10 pr-4 py-2.5 bg-[#f9f9fe] rounded-lg border border-[#c3c6d1] focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] text-sm outline-none transition-all placeholder-[#43474f]/40"/>
            </div>
            <div class="flex gap-2 w-full md:w-auto">
                <x-primary-button variant="secondary" icon="sync">Bulk Audit Sync</x-primary-button>
                <x-primary-button variant="secondary" icon="description">Generate Report</x-primary-button>
                <x-icon-button icon="filter_list" variant="secondary" tooltip="Filter Accountabilities" />
            </div>
        </div>

        {{-- Assets Table --}}
        <div class="bg-white rounded-xl border border-[#c3c6d1] overflow-hidden shadow-sm">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full border-collapse text-left">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Document No.</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Type</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Custodian</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Section</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date Issued</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                            <th class="px-gutter py-3 text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                        @forelse($assets as $asset)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="px-gutter py-4 font-mono font-bold text-[#1a1c1f]">{{ $asset->doc_number ?? '—' }}</td>
                            <td class="px-gutter py-4 font-bold text-[#001e40]">{{ $asset->doc_type ?? '—' }}</td>
                            <td class="px-gutter py-4 text-[#1a1c1f]">{{ $asset->endUser?->fullname ?? '—' }}</td>
                            <td class="px-gutter py-4 text-[#1a1c1f]">{{ $asset->location ?? $asset->endUser?->office_division ?? '—' }}</td>
                            <td class="px-gutter py-4 text-[#43474f]">{{ $asset->created_at?->format('M d, Y') }}</td>
                            <td class="px-gutter py-4">
                                <span class="px-3 py-1 rounded-full text-[10px] font-bold uppercase bg-[#d5e3ff] text-[#001b3c]">Active</span>
                            </td>
                            <td class="px-gutter py-4 text-right">
                                <div class="flex justify-end gap-1">
                                    <x-icon-button icon="visibility" variant="tertiary" size="sm" tooltip="View Record" />
                                    <x-icon-button icon="edit" variant="tertiary" size="sm" tooltip="Edit Asset" />
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="px-6 py-20 text-center">
                                <div class="flex flex-col items-center gap-3">
                                    <span class="material-symbols-outlined text-[56px] text-[#c3c6d1]">assignment_ind</span>
                                    <p class="font-bold text-[#001e40] text-lg">No Assets Recorded</p>
                                    <p class="text-[13px] text-[#43474f] max-w-xs">No accountable items have been issued in the database yet. Issue a PAR or ICS to start tracking.</p>
                                </div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Contextual Insight Cards --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter">
            {{-- Recent Transfers --}}
            <div class="lg:col-span-2 bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm">
                <h3 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#001e40]">history</span>Recent Transfers
                </h3>
                <div class="py-12 text-center flex flex-col items-center gap-3">
                    <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">sync_alt</span>
                    <p class="font-bold text-[#001e40]">No Transfers Yet</p>
                    <p class="text-[13px] text-[#43474f]">Asset transfer history will appear here once property handovers are recorded.</p>
                </div>
            </div>

            {{-- Audit Progress Card --}}
            <div class="bg-[#003366] text-white p-gutter rounded-xl flex flex-col justify-between shadow-lg relative overflow-hidden">
                <div class="relative z-10">
                    <h3 class="text-xl font-bold text-white mb-1">Inventory Audit Sync</h3>
                    <p class="text-[11px] text-white/70 font-bold uppercase tracking-wider">Regional Inventory Status</p>
                </div>
                <div class="my-8 relative z-10">
                    <div class="flex flex-col items-center gap-2 py-4">
                        <span class="material-symbols-outlined text-[36px] text-white/30">hourglass_empty</span>
                        <p class="text-[12px] text-white/60 font-bold uppercase tracking-wider">No audit data yet</p>
                    </div>
                </div>
                <span class="material-symbols-outlined absolute -right-4 -top-4 text-[100px] text-white/5">verified_user</span>
            </div>
        </div>
    </div>
</x-app-layout>
