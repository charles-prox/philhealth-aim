<x-app-layout>
    @section('header_title', 'Reports & Analytics')

    <div class="p-container-padding bg-background flex flex-col gap-6">

        {{-- KPI Summary Bento Grid --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            @foreach([
                ['label' => 'Reports Generated', 'icon' => 'description',     'icon_color' => 'text-[#001e40]', 'accent' => ''],
                ['label' => 'Scheduled Reports', 'icon' => 'schedule',        'icon_color' => 'text-[#001e40]', 'accent' => ''],
                ['label' => 'Pending Review',    'icon' => 'pending_actions', 'icon_color' => 'text-[#592300]', 'accent' => ''],
                ['label' => 'Overdue Reports',   'icon' => 'warning',         'icon_color' => 'text-[#ba1a1a]', 'accent' => 'border-l-4 border-l-[#ba1a1a]'],
            ] as $kpi)
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between h-32 {{ $kpi['accent'] }}">
                <div class="flex justify-between items-start">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">{{ $kpi['label'] }}</span>
                    <span class="material-symbols-outlined {{ $kpi['icon_color'] }}">{{ $kpi['icon'] }}</span>
                </div>
                <div class="text-2xl font-bold text-[#c3c6d1]">—</div>
                <div class="text-[11px] text-[#c3c6d1] font-bold uppercase tracking-wider">No data yet</div>
            </div>
            @endforeach
        </div>

        {{-- Two-Column Layout: Quick Generate + Recent Reports --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter">

            {{-- Quick Report Generator --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter flex flex-col gap-5">
                <div>
                    <h3 class="font-h2 text-h2 text-[#001e40] flex items-center gap-2">
                        <span class="material-symbols-outlined text-[#001e40] bg-[#eeedf2] p-1.5 rounded-lg">bolt</span>
                        Quick Generate
                    </h3>
                    <p class="text-[12px] text-[#43474f] mt-1">Select a report type and date range to export.</p>
                </div>

                <div class="space-y-4">
                    <x-form-select label="Report Type" icon="description" placeholder="Select Report Type"
                        :options="[
                            'rsmi'      => 'Monthly RSMI Report',
                            'par'       => 'PAR Summary (Accountability)',
                            'jo'        => 'Job Order Summary (Repairs)',
                            'pr'        => 'Procurement Status Report',
                            'disposal'  => 'Asset Disposal Report',
                            'inventory' => 'Stock Valuation Report',
                        ]" />

                    <div class="flex flex-col gap-2">
                        <label class="text-[12px] text-[#43474f] font-bold uppercase tracking-wide">Reporting Period</label>
                        <div class="flex items-center gap-2">
                            <input type="date" value="{{ now()->startOfMonth()->toDateString() }}" class="flex-1 py-2.5 bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] transition-all text-sm px-4" />
                            <span class="text-[#43474f] font-bold text-xs uppercase">to</span>
                            <input type="date" value="{{ now()->endOfMonth()->toDateString() }}" class="flex-1 py-2.5 bg-white border border-[#c3c6d1] rounded-lg focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] transition-all text-sm px-4" />
                        </div>
                    </div>

                    <x-form-select label="Format" icon="file_download" placeholder="Select Format"
                        :options="[
                            'pdf'   => 'PDF Document',
                            'xlsx'  => 'Excel Spreadsheet (.xlsx)',
                            'csv'   => 'CSV Data Export',
                        ]" />
                </div>

                <x-primary-button icon="download" class="w-full justify-center">
                    Generate & Download
                </x-primary-button>
            </div>

            {{-- Recent Reports Table --}}
            <div class="lg:col-span-2 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden flex flex-col">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex justify-between items-center">
                    <h3 class="font-h2 text-h2 text-[#001e40]">Recent Reports</h3>
                    <div class="flex gap-2">
                        <div class="relative">
                            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]">search</span>
                            <input type="text" placeholder="Search reports..." class="pl-9 pr-4 py-2 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] outline-none transition-all w-48 placeholder-[#43474f]/40"/>
                        </div>
                        <x-icon-button icon="filter_list" variant="secondary" tooltip="Filter Reports" />
                    </div>
                </div>
                <div class="overflow-x-auto custom-scrollbar flex-1">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider">Report Name</th>
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider">Module</th>
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider">Generated By</th>
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider">Date</th>
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                                <th class="p-table-cell-padding text-[12px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                            <tr>
                                <td colspan="6" class="px-6 py-20 text-center">
                                    <div class="flex flex-col items-center gap-3">
                                        <span class="material-symbols-outlined text-[56px] text-[#c3c6d1]">assessment</span>
                                        <p class="font-bold text-[#001e40] text-lg">No Reports Generated Yet</p>
                                        <p class="text-[13px] text-[#43474f] max-w-xs">Generated PDF, Excel, and CSV reports will appear here once created from the database.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Scheduled Reports --}}
        <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter">
            <div class="flex justify-between items-center mb-4">
                <h3 class="font-h2 text-h2 text-[#001e40] flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#001e40] bg-[#eeedf2] p-1.5 rounded-lg">calendar_month</span>
                    Scheduled Reports
                </h3>
                <x-primary-button variant="secondary" icon="add">
                    Add Schedule
                </x-primary-button>
            </div>
            <div class="py-12 text-center flex flex-col items-center gap-2 text-[#43474f]">
                <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">event_busy</span>
                <p class="font-bold text-[#001e40]">No Scheduled Reports Configured</p>
                <p class="text-xs max-w-sm">Automated recurring reports will appear here once schedules are configured.</p>
            </div>
        </div>

    </div>
</x-app-layout>
