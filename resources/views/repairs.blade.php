<x-app-layout>
    @section('header_title', 'Repairs & Maintenance')

    @push('header_actions')
        <x-primary-button icon="add">New Repair Request</x-primary-button>
    @endpush

    @php
        $jobs = collect();
        $hasData = false;
    @endphp

    <div class="p-container-padding bg-background flex flex-col gap-6">

        {{-- KPI Bento Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            @php $kpis = [
                ['label' => 'Total Active',    'icon' => 'engineering',      'icon_bg' => 'bg-[#001e40]/8',  'icon_color' => 'text-[#001e40]', 'accent' => ''],
                ['label' => 'Urgent Requests', 'icon' => 'priority_high',    'icon_bg' => 'bg-[#ffdad6]/60', 'icon_color' => 'text-[#ba1a1a]', 'accent' => 'border-l-4 border-l-[#ba1a1a]'],
                ['label' => 'In Progress',     'icon' => 'settings_suggest', 'icon_bg' => 'bg-[#ffdbca]/50', 'icon_color' => 'text-[#d8885c]', 'accent' => ''],
                ['label' => 'Unrepairable',    'icon' => 'report',           'icon_bg' => 'bg-[#d8e1ea]/60', 'icon_color' => 'text-[#575f67]', 'accent' => ''],
            ] @endphp

            @foreach($kpis as $kpi)
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm {{ $kpi['accent'] }} flex flex-col justify-between h-32">
                <div class="flex justify-between items-start">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">{{ $kpi['label'] }}</span>
                    <div class="w-9 h-9 {{ $kpi['icon_bg'] }} rounded-xl flex items-center justify-center">
                        <span class="material-symbols-outlined {{ $kpi['icon_color'] }} text-[20px]">{{ $kpi['icon'] }}</span>
                    </div>
                </div>
                <p class="text-3xl font-bold text-[#c3c6d1]">—</p>
                <p class="text-[11px] text-[#c3c6d1] font-bold uppercase tracking-wider">No data yet</p>
            </div>
            @endforeach
        </div>

        {{-- Action Bar --}}
        <div class="flex flex-wrap items-end justify-between gap-4 bg-white p-4 rounded-xl border border-[#c3c6d1] shadow-sm">
            <div class="flex flex-wrap items-center gap-6 flex-1">
                <div class="w-64">
                    <x-form-input label="Job Order Number" placeholder="Search job order..." icon="tag" />
                </div>
                <div class="w-64">
                    <x-form-select label="Assigned Technician" icon="person" placeholder="All Technicians" :options="[]" />
                </div>
                <x-primary-button variant="secondary" icon="filter_list" class="mb-0.5">Clear Filters</x-primary-button>
            </div>
        </div>

        {{-- Job Orders Table --}}
        <div class="bg-white rounded-xl border border-[#c3c6d1] overflow-hidden shadow-sm">
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left table-auto border-collapse">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">JO Number</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Asset ID</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Issue Description</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Urgency</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                        <tr>
                            <td colspan="6" class="px-6 py-20 text-center">
                                <div class="flex flex-col items-center gap-3">
                                    <span class="material-symbols-outlined text-[56px] text-[#c3c6d1]">build_circle</span>
                                    <p class="font-bold text-[#001e40] text-lg">No Repair Requests Found</p>
                                    <p class="text-[13px] text-[#43474f] max-w-xs">No job orders have been filed in the database yet. Maintenance requests will appear here once logged.</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Maintenance Insights --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-gutter">
            <div class="bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm">
                <h4 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined">pie_chart</span>Repair Categories
                </h4>
                <div class="py-12 text-center flex flex-col items-center gap-3">
                    <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">pie_chart</span>
                    <p class="font-bold text-[#001e40]">No Category Data</p>
                    <p class="text-[13px] text-[#43474f]">Repair category breakdown will appear once job orders are filed.</p>
                </div>
            </div>

            <div class="bg-white p-gutter rounded-xl border border-[#c3c6d1] shadow-sm flex flex-col justify-center">
                <h4 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined">health_and_safety</span>System Health Overview
                </h4>
                <div class="py-12 text-center flex flex-col items-center gap-3">
                    <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">engineering</span>
                    <p class="font-bold text-[#001e40]">No Maintenance Metrics Yet</p>
                    <p class="text-[13px] text-[#43474f]">Regional equipment health statistics will calculate automatically once repair logs exist.</p>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
