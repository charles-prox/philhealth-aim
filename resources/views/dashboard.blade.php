<x-app-layout>
    @section('header_title', 'Dashboard')

    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $formatCompactPeso = function (float $amount): string {
            if ($amount >= 1000000) {
                return '₱' . number_format($amount / 1000000, 2) . 'M';
            }
            if ($amount >= 1000) {
                return '₱' . number_format($amount / 1000, 1) . 'K';
            }
            return '₱' . number_format($amount, 2);
        };
    @endphp

    <div class="p-container-padding bg-background flex flex-col gap-6">

        {{-- Welcome Banner --}}
        <div class="bg-[#001e40] rounded-xl p-6 flex items-center justify-between overflow-hidden relative shadow-lg">
            <div class="relative z-10">
                <p class="text-[#a7c8ff] font-bold text-[12px] uppercase tracking-widest mb-1">PhilHealth AIM · Region X</p>
                <h2 class="text-2xl font-bold text-white">{{ $greeting }}, {{ auth()->user()->name }}</h2>
                <p class="text-white/60 text-sm mt-1">Overview of Region X records as of {{ now()->format('F d, Y') }}.</p>
            </div>
            <div class="hidden md:flex items-center gap-3 relative z-10">
                <a href="{{ route('procurement') }}" wire:navigate>
                    <x-primary-button variant="secondary" icon="shopping_cart" class="!bg-white !text-[#001e40] hover:!bg-[#eeedf2]">
                        Procurement
                    </x-primary-button>
                </a>
                <a href="{{ route('events') }}" wire:navigate>
                    <x-primary-button icon="calendar_month" class="!bg-[#a7c8ff] !text-[#001b3c] hover:!opacity-90">
                        Events Calendar
                    </x-primary-button>
                </a>
            </div>
            {{-- Decorative --}}
            <div class="absolute -right-8 -top-8 w-48 h-48 rounded-full bg-white/5 pointer-events-none"></div>
            <div class="absolute -right-2 -bottom-10 w-36 h-36 rounded-full bg-white/5 pointer-events-none"></div>
        </div>

        {{-- KPI Bento Grid (Live DB Data Only) --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-gutter">
            {{-- Active PRs --}}
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Active PRs</span>
                    <div class="w-9 h-9 bg-[#001e40]/8 rounded-xl flex items-center justify-center">
                        <span class="material-symbols-outlined text-[#001e40] text-[20px]" style="font-variation-settings: 'FILL' 1;">description</span>
                    </div>
                </div>
                @if($activePrCount > 0)
                    <p class="text-3xl font-bold text-[#001e40]">{{ number_format($activePrCount) }}</p>
                    <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">
                        {{ $todayPrCount > 0 ? "+{$todayPrCount} created today" : 'In-Procurement Queue' }}
                    </p>
                @else
                    <p class="text-3xl font-bold text-[#c3c6d1]">—</p>
                    <p class="text-[11px] text-[#c3c6d1] mt-2 uppercase tracking-wider font-bold">No active PRs</p>
                @endif
            </div>

            {{-- Purchase Orders / Deliveries --}}
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Purchase Orders</span>
                    <div class="w-9 h-9 bg-[#ffdbca]/40 rounded-xl flex items-center justify-center">
                        <span class="material-symbols-outlined text-[#723610] text-[20px]" style="font-variation-settings: 'FILL' 1;">local_shipping</span>
                    </div>
                </div>
                @if($poCount > 0)
                    <p class="text-3xl font-bold text-[#001e40]">{{ number_format($poCount) }}</p>
                    <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">Recorded POs</p>
                @else
                    <p class="text-3xl font-bold text-[#c3c6d1]">—</p>
                    <p class="text-[11px] text-[#c3c6d1] mt-2 uppercase tracking-wider font-bold">No POs yet</p>
                @endif
            </div>

            {{-- Tracked Assets --}}
            <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#43474f] uppercase tracking-wider">Tracked Assets</span>
                    <div class="w-9 h-9 bg-[#d8e1ea]/60 rounded-xl flex items-center justify-center">
                        <span class="material-symbols-outlined text-[#3a5f94] text-[20px]" style="font-variation-settings: 'FILL' 1;">qr_code_2</span>
                    </div>
                </div>
                @if($trackedAssetsCount > 0)
                    <p class="text-3xl font-bold text-[#001e40]">{{ number_format($trackedAssetsCount) }}</p>
                    <p class="text-[11px] text-[#43474f] mt-2 uppercase tracking-wider font-bold">Serialized Units</p>
                @else
                    <p class="text-3xl font-bold text-[#c3c6d1]">—</p>
                    <p class="text-[11px] text-[#c3c6d1] mt-2 uppercase tracking-wider font-bold">No assets yet</p>
                @endif
            </div>

            {{-- Active COB Balance --}}
            <div class="bg-[#001e40] border border-[#003366] p-gutter rounded-xl shadow-lg flex flex-col justify-between">
                <div class="flex justify-between items-start mb-3">
                    <span class="text-[12px] font-bold text-[#a7c8ff] uppercase tracking-wider">COB Balance</span>
                    <span class="material-symbols-outlined text-[#a7c8ff] text-[20px]" style="font-variation-settings: 'FILL' 1;">account_balance_wallet</span>
                </div>
                @if($cobTotal > 0)
                    <p class="text-3xl font-bold text-[#a7c8ff]">{{ $formatCompactPeso($cobBalance) }}</p>
                    <div class="mt-3 w-full bg-[#003366] h-2 rounded-full overflow-hidden">
                        <div class="bg-[#a7c8ff] h-full rounded-full" style="width: {{ min(100, max(0, $cobRemainingPct)) }}%"></div>
                    </div>
                    <p class="text-[10px] text-[#a7c8ff]/70 mt-2 uppercase tracking-wider font-bold">
                        {{ $cobRemainingPct }}% Remaining · {{ $activeCobName ?? 'Active COB' }}
                    </p>
                @else
                    <p class="text-3xl font-bold text-white/30">—</p>
                    <p class="text-[11px] text-white/50 mt-2 uppercase tracking-wider font-bold">No active COB loaded</p>
                @endif
            </div>
        </div>

        {{-- Middle Row: Workflow + Alerts --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter">

            {{-- Asset Lifecycle Workflow --}}
            <div class="lg:col-span-2 bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-6">
                <div class="flex justify-between items-center mb-8">
                    <div>
                        <h3 class="font-bold text-xl text-[#001e40]">Asset Lifecycle Pipeline</h3>
                        <p class="text-[13px] text-[#43474f] mt-0.5">Live record counts across the resource acquisition pipeline</p>
                    </div>
                    <a href="{{ route('procurement') }}" wire:navigate>
                        <x-primary-button variant="secondary" icon="open_in_new">
                            Open Pipeline
                        </x-primary-button>
                    </a>
                </div>
                <div class="relative">
                    <div class="absolute top-8 left-[12.5%] right-[12.5%] h-0.5 bg-[#c3c6d1] hidden md:block"></div>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                        @foreach([
                            ['icon' => 'payments',     'label' => 'PRs',       'sub' => 'Purchase Requests',       'count' => $activePrCount],
                            ['icon' => 'receipt_long', 'label' => 'PO',        'sub' => 'Purchase Orders',         'count' => $poCount],
                            ['icon' => 'inventory_2',  'label' => 'Warehouse', 'sub' => 'Serialized Assets',       'count' => $trackedAssetsCount],
                            ['icon' => 'person_pin',   'label' => 'ICS / PAR', 'sub' => 'Accountability Records',  'count' => $accountabilityCount],
                        ] as $step)
                        <div class="flex flex-col items-center text-center">
                            <div class="w-16 h-16 rounded-full flex items-center justify-center shadow-md mb-4 ring-4 ring-white relative z-10 {{ $step['count'] > 0 ? 'bg-[#001e40] text-[#a7c8ff]' : 'bg-[#eeedf2] text-[#43474f] border-2 border-[#c3c6d1]' }}">
                                <span class="material-symbols-outlined text-[28px]">{{ $step['icon'] }}</span>
                            </div>
                            <h4 class="font-bold text-sm text-[#001e40]">{{ $step['label'] }}</h4>
                            <p class="text-[12px] text-[#43474f] mt-0.5">{{ $step['sub'] }}</p>
                            <span class="mt-3 px-3 py-1 text-[10px] font-bold rounded-full uppercase {{ $step['count'] > 0 ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-[#eeedf2] text-[#43474f]' }}">
                                {{ $step['count'] > 0 ? number_format($step['count']) . ' Active' : 'No data yet' }}
                            </span>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Live Notifications / Alerts --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter flex flex-col">
                <h3 class="font-bold text-[#001e40] text-lg mb-4 flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#001e40] text-[22px]" style="font-variation-settings: 'FILL' 1;">notifications</span>
                    System Alerts
                    @if($unreadNotifications->count() > 0)
                        <span class="ml-auto px-2 py-0.5 bg-[#ffdad6] text-[#ba1a1a] text-[10px] font-bold rounded-full uppercase">{{ $unreadNotifications->count() }} Unread</span>
                    @endif
                </h3>

                @if($unreadNotifications->isNotEmpty())
                    <div class="space-y-3 flex-1">
                        @foreach($unreadNotifications as $notif)
                            <div class="p-3 border border-[#c3c6d1] bg-[#f9f9fe] rounded-xl flex gap-3">
                                <span class="material-symbols-outlined text-[#001e40] flex-shrink-0 mt-0.5">info</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-[#001e40] truncate">{{ $notif->data['title'] ?? 'Notification' }}</p>
                                    <p class="text-[12px] text-[#43474f] mt-0.5 leading-relaxed">{{ $notif->data['message'] ?? '' }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="flex-1 py-10 text-center flex flex-col items-center justify-center gap-2 text-[#43474f]/60">
                        <span class="material-symbols-outlined text-[44px] text-[#c3c6d1]">notifications_off</span>
                        <p class="font-bold text-sm text-[#001e40]">No Active Alerts</p>
                        <p class="text-xs max-w-[220px]">You have no unread system alerts or action notices right now.</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Bottom Row: Recent Procurement Activity + Quick Navigate --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter">

            {{-- Recent Procurement Activity (Real DB Rows) --}}
            <div class="lg:col-span-2 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex justify-between items-center">
                    <h3 class="font-bold text-[#001e40] text-lg">Recent Procurement Activity</h3>
                    <a href="{{ route('procurement') }}" wire:navigate class="text-[12px] font-bold text-[#001e40] hover:underline flex items-center gap-1">
                        View All <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
                    </a>
                </div>
                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Ref No.</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Office</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                            @forelse($recentFolders as $folder)
                                <tr class="hover:bg-[#f4f3f8] transition-colors">
                                    <td class="p-table-cell-padding font-mono font-bold text-[#001e40] whitespace-nowrap">
                                        {{ $folder->pr_number ?: $folder->tracking_number }}
                                    </td>
                                    <td class="p-table-cell-padding text-[#1a1c1f] max-w-xs truncate">
                                        {{ $folder->overall_purpose ?: ($folder->project_title ?: '—') }}
                                    </td>
                                    <td class="p-table-cell-padding text-[#43474f] whitespace-nowrap">
                                        {{ $folder->office?->acronym ?? $folder->requesting_unit ?? '—' }}
                                    </td>
                                    <td class="p-table-cell-padding text-right font-bold text-[#1a1c1f] whitespace-nowrap">
                                        ₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}
                                    </td>
                                    <td class="p-table-cell-padding text-center whitespace-nowrap">
                                        <span class="px-2.5 py-0.5 bg-[#eeedf2] text-[#001e40] text-[10px] font-bold rounded-full uppercase">
                                            {{ $folder->status_label }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-16 text-center">
                                        <div class="flex flex-col items-center gap-2 text-[#43474f]/70">
                                            <span class="material-symbols-outlined text-[44px] text-[#c3c6d1]">receipt_long</span>
                                            <p class="font-bold text-[#001e40]">No Procurement Activity Yet</p>
                                            <p class="text-xs max-w-xs">Recent Purchase Requests from the database will appear here once created.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Module Quick Links --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm p-gutter flex flex-col gap-3">
                <h3 class="font-bold text-[#001e40] text-lg mb-1">Quick Navigate</h3>
                @foreach([
                    ['icon' => 'shopping_cart',  'label' => 'Procurement',    'sub' => $activePrCount > 0 ? number_format($activePrCount) . ' Active Requests' : 'No active requests yet',    'route' => 'procurement',    'color' => 'bg-[#d5e3ff] text-[#001b3c]'],
                    ['icon' => 'calendar_month', 'label' => 'Events',         'sub' => $eventPrCount > 0 ? number_format($eventPrCount) . ' Upcoming PR Events' : 'No upcoming PR events',     'route' => 'events',         'color' => 'bg-amber-50 text-amber-800'],
                    ['icon' => 'inventory_2',    'label' => 'Inventory',      'sub' => $trackedAssetsCount > 0 ? number_format($trackedAssetsCount) . ' Tracked Units' : 'Warehouse ledger',   'route' => 'inventory',      'color' => 'bg-[#d8e1ea] text-[#5b646b]'],
                    ['icon' => 'assignment_ind', 'label' => 'Accountability', 'sub' => $accountabilityCount > 0 ? number_format($accountabilityCount) . ' Records' : 'ICS & PAR records',      'route' => 'accountability', 'color' => 'bg-[#eeedf2] text-[#43474f]'],
                    ['icon' => 'build',          'label' => 'Repairs',        'sub' => 'Maintenance job orders',                                                                               'route' => 'repairs',        'color' => 'bg-[#ffdad6] text-[#93000a]'],
                    ['icon' => 'assessment',     'label' => 'Reports',        'sub' => 'Analytics & document exports',                                                                         'route' => 'reports',        'color' => 'bg-[#ffdbca] text-[#723610]'],
                ] as $module)
                <a href="{{ route($module['route']) }}" wire:navigate
                   class="flex items-center gap-4 p-3 rounded-xl border border-transparent hover:border-[#c3c6d1] hover:bg-[#f9f9fe] transition-all group">
                    <div class="w-10 h-10 {{ $module['color'] }} rounded-xl flex items-center justify-center flex-shrink-0">
                        <span class="material-symbols-outlined text-[20px]">{{ $module['icon'] }}</span>
                    </div>
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-[#001e40]">{{ $module['label'] }}</p>
                        <p class="text-[11px] text-[#43474f] font-medium">{{ $module['sub'] }}</p>
                    </div>
                    <span class="material-symbols-outlined text-[18px] text-[#c3c6d1] group-hover:text-[#001e40] transition-colors">arrow_forward_ios</span>
                </a>
                @endforeach
            </div>
        </div>

    </div>
</x-app-layout>
