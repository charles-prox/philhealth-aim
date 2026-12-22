<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts, Icons & Images are loaded 100% locally from public/fonts/, public/icons/, and public/images/ -->
        @include('layouts.partials.local-fonts')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <script data-navigate-once>
            (function () {
                function syncSidebarClass() {
                    const collapsed = localStorage.getItem('sidebar_collapsed') === 'true';
                    document.documentElement.classList.toggle('sidebar-collapsed', collapsed);
                }
                // Run immediately on page load
                syncSidebarClass();
                // Re-sync on every wire:navigate SPA navigation
                if (!window.__aimSidebarSyncBound) {
                    window.__aimSidebarSyncBound = true;
                    document.addEventListener('livewire:navigated', syncSidebarClass);
                }
            })();
        </script>

        <style>
            /* Prevent Cumulative Layout Shift (CLS) before Alpine.js boots */
            aside {
                width: 16rem; /* w-64 default */
            }
            .sidebar-collapsed aside {
                width: 5rem !important; /* w-20 */
            }
            @media (min-width: 768px) {
                .main-workspace {
                    margin-left: 16rem; /* md:ml-64 */
                }
                .sidebar-collapsed .main-workspace {
                    margin-left: 5rem !important; /* md:ml-20 */
                }
            }
            html, body {
                height: 100vh;
                min-height: 100vh !important;
                overflow: hidden;
            }
        </style>
    </head>
    <body class="font-sans antialiased text-[#1a1c1f] bg-[#f1f3f6]">
        <div x-data="{ 
            sidebarCollapsed: localStorage.getItem('sidebar_collapsed') === 'true',
            searchOpen: false,
            toggleSidebar() {
                this.sidebarCollapsed = !this.sidebarCollapsed;
                localStorage.setItem('sidebar_collapsed', this.sidebarCollapsed);
                document.documentElement.classList.toggle('sidebar-collapsed', this.sidebarCollapsed);
                window.dispatchEvent(new CustomEvent('aim-sidebar-toggle', { detail: { collapsed: this.sidebarCollapsed } }));
            }
          }"
          x-init="document.documentElement.classList.toggle('sidebar-collapsed', sidebarCollapsed)"
          @keydown.window.prevent.ctrl.k="searchOpen = true" 
          @keydown.window.prevent.cmd.k="searchOpen = true"
          class="flex h-screen overflow-hidden w-full">
            <!-- Sidebar (Fixed & Persisted across wire:navigate so scroll never resets) -->
            @persist('aim-sidebar')
                <livewire:layout.navigation />
            @endpersist

            <!-- Main Workspace -->
            <!-- Margin is driven entirely by CSS: .sidebar-collapsed .main-workspace / .main-workspace rules in <head> -->
            <div class="main-workspace flex-1 flex flex-col min-w-0 overflow-hidden transition-all duration-300">
                <!-- Top App Bar -->
                <header class="flex justify-between items-center px-6 h-16 flex-shrink-0 w-full sticky top-0 z-10 bg-white border-b border-[#c3c6d1]">
                    <div class="flex items-center gap-4">
                        <button @click="toggleSidebar()" class="p-2 active:scale-95 transition-transform hover:bg-gray-100 rounded-lg">
                            <x-icon name="menu" class="text-[#001e40]" />
                        </button>
                        <h1 class="text-xl font-bold text-[#001e40] tracking-tight">
                            @yield('header_title', 'Dashboard')
                        </h1>
                    </div>
                    @php
                        $name = auth()->user()->name;
                        $initials = collect(explode(' ', $name))
                            ->map(fn($segment) => mb_substr($segment, 0, 1))
                            ->take(2)
                            ->join('');
                    @endphp
                    <div class="flex items-center gap-4">
                        @stack('header_actions')
                        <!-- Search Trigger Button -->
                        <button @click="searchOpen = true" class="hidden md:flex bg-[#eeedf2] px-3 py-1.5 rounded-lg items-center gap-3 border border-[#c3c6d1] hover:border-[#001e40] hover:bg-white transition-all group w-64 text-left">
                            <x-icon name="search" class="text-[#43474f] text-[20px] group-hover:text-[#001e40]" />
                            <span class="text-sm text-[#43474f]/60 flex-1">Search assets...</span>
                            <span class="text-[10px] font-bold text-[#43474f]/40 bg-white border border-[#c3c6d1] px-1.5 py-0.5 rounded shadow-sm">CTRL K</span>
                        </button>
                        
                        <!-- Notifications Bell with Dropdown -->
                        @php
                            $authUser = auth()->user();
                            $notifications = $authUser ? $authUser->unreadNotifications()->latest()->limit(15)->get() : collect();
                            $dbUnreadCount = $authUser ? $authUser->unreadNotifications()->count() : 0;
                            $transmittalActionCounts = $authUser
                                ? app(\App\Services\TransmittalService::class)->getUserActionCounts($authUser)
                                : ['incoming' => 0, 'forward' => 0];
                            $incomingPendingCount = (int) ($transmittalActionCounts['incoming'] ?? 0);
                            $forwardReadyCount = (int) ($transmittalActionCounts['forward'] ?? 0);
                            $liveActionAlerts = ($incomingPendingCount > 0 ? 1 : 0) + ($forwardReadyCount > 0 ? 1 : 0);
                        @endphp
                        <div class="relative" x-data="{ 
                            open: false,
                            unreadCount: {{ $dbUnreadCount }},
                            liveActionAlerts: {{ $liveActionAlerts }},
                            get totalBadgeCount() {
                                return this.unreadCount > 0 ? this.unreadCount : ({{ $incomingPendingCount }} + {{ $forwardReadyCount }});
                            },
                            get hasAnyItems() {
                                return this.unreadCount > 0 || this.liveActionAlerts > 0;
                            },
                            markAllAsRead() {
                                fetch('{{ route('notifications.read') }}', {
                                    method: 'POST',
                                    headers: {
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Content-Type': 'application/json'
                                    }
                                }).then(() => {
                                    this.unreadCount = 0;
                                });
                            },
                            openNotification(id, url) {
                                fetch('/notifications/' + id + '/read', {
                                    method: 'POST',
                                    headers: {
                                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        'Content-Type': 'application/json'
                                    }
                                }).finally(() => {
                                    if (this.unreadCount > 0) this.unreadCount--;
                                    if (url) {
                                        if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                                            window.Livewire.navigate(url);
                                        } else {
                                            window.location.href = url;
                                        }
                                    }
                                });
                            }
                        }">
                            <button @click="open = !open" title="Notifications & Action Alerts" class="relative p-1.5 hover:bg-gray-100 rounded-lg transition-all active:scale-95 flex items-center justify-center">
                                <x-icon name="notifications" class="text-[#001e40]" />
                                <span x-show="totalBadgeCount > 0"
                                      x-text="totalBadgeCount > 99 ? '99+' : totalBadgeCount"
                                      style="display: none;"
                                      class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 bg-[#ba1a1a] text-white text-[9px] font-extrabold rounded-full border-2 border-white flex items-center justify-center leading-none"></span>
                            </button>

                            <!-- Dropdown Menu -->
                            <div x-show="open" @click.away="open = false" 
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="transform opacity-0 scale-95"
                                 x-transition:enter-end="transform opacity-100 scale-100"
                                 class="absolute right-0 mt-2 w-96 max-w-[92vw] bg-white border border-[#c3c6d1] rounded-xl shadow-xl z-50 overflow-hidden"
                                 style="display: none;">
                                <div class="p-3 border-b border-[#eeedf2] bg-[#f9f9fe] flex justify-between items-center">
                                    <span class="text-xs font-bold text-[#001e40] uppercase tracking-wider">Notifications &amp; Action Alerts</span>
                                    <button x-show="unreadCount > 0" @click="markAllAsRead()" class="text-[10px] text-[#001e40] font-bold hover:underline">Mark all read</button>
                                </div>
                                <div class="max-h-96 overflow-y-auto divide-y divide-[#eeedf2] custom-scrollbar">
                                    {{-- Live Action Alerts for Incoming Transmittals & PRs Ready to Forward --}}
                                    @if($incomingPendingCount > 0)
                                        <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}" wire:navigate @click="open = false"
                                           class="p-3 bg-amber-50/70 hover:bg-amber-50 transition-colors flex gap-2.5 items-start">
                                            <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center shrink-0">
                                                <x-icon name="move_to_inbox" class="text-[18px]" />
                                            </div>
                                            <div class="flex-1 min-w-0 text-left">
                                                <div class="flex items-center justify-between gap-2">
                                                    <p class="text-[11px] font-bold text-amber-950">Incoming Transmittals to Receive</p>
                                                    <span class="px-1.5 py-0.5 rounded-full bg-amber-600 text-white text-[9px] font-bold leading-none">{{ $incomingPendingCount }}</span>
                                                </div>
                                                <p class="text-[10px] text-amber-900/90 leading-relaxed mt-0.5">
                                                    You have <strong>{{ $incomingPendingCount }}</strong> incoming {{ \Illuminate\Support\Str::plural('transmittal', $incomingPendingCount) }} awaiting your receipt checklist.
                                                </p>
                                            </div>
                                        </a>
                                    @endif

                                    @if($forwardReadyCount > 0)
                                        <a href="{{ route('transmittals.index', ['tab' => 'forward']) }}" wire:navigate @click="open = false"
                                           class="p-3 bg-teal-50/70 hover:bg-teal-50 transition-colors flex gap-2.5 items-start">
                                            <div class="w-8 h-8 rounded-lg bg-teal-100 text-teal-800 flex items-center justify-center shrink-0">
                                                <x-icon name="send" class="text-[18px]" />
                                            </div>
                                            <div class="flex-1 min-w-0 text-left">
                                                <div class="flex items-center justify-between gap-2">
                                                    <p class="text-[11px] font-bold text-teal-950">PRs Ready to Be Forwarded</p>
                                                    <span class="px-1.5 py-0.5 rounded-full bg-teal-700 text-white text-[9px] font-bold leading-none">{{ $forwardReadyCount }}</span>
                                                </div>
                                                <p class="text-[10px] text-teal-900/90 leading-relaxed mt-0.5">
                                                    You have <strong>{{ $forwardReadyCount }}</strong> signed/processed {{ \Illuminate\Support\Str::plural('PR', $forwardReadyCount) }} ready to forward via Transmittal.
                                                </p>
                                            </div>
                                        </a>
                                    @endif

                                    {{-- Database Notifications --}}
                                    <template x-if="unreadCount > 0">
                                        <div class="divide-y divide-[#eeedf2]">
                                            @foreach($notifications as $notification)
                                                @php
                                                    $data = $notification->data ?? [];
                                                    $nIcon = $data['icon'] ?? 'notifications';
                                                    $nTitle = $data['title'] ?? 'System Update';
                                                    $nMessage = $data['message']
                                                        ?? (!empty($data['new_signatory'])
                                                            ? 'PR ' . ($data['pr_number'] ?? '') . ' has been re-routed to ' . $data['new_signatory'] . '.'
                                                            : 'You have a new procurement update.');
                                                    $nUrl = $data['action_url'] ?? route('transmittals.index');
                                                    $nTone = match($data['tone'] ?? 'blue') {
                                                        'amber' => 'bg-amber-50 text-amber-800',
                                                        'teal' => 'bg-teal-50 text-teal-800',
                                                        'emerald' => 'bg-emerald-50 text-emerald-700',
                                                        'red' => 'bg-red-50 text-[#ba1a1a]',
                                                        default => 'bg-[#001e40]/10 text-[#001e40]',
                                                    };
                                                @endphp
                                                <button type="button"
                                                        @click="openNotification('{{ $notification->id }}', '{{ $nUrl }}')"
                                                        class="w-full p-3 hover:bg-[#f4f3f8] transition-colors flex gap-2.5 items-start text-left">
                                                    <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0 {{ $nTone }}">
                                                        <x-icon :name="$nIcon" class="text-[17px]" />
                                                    </div>
                                                    <div class="flex-1 min-w-0">
                                                        <p class="text-[11px] font-bold text-[#001e40] leading-snug">{{ $nTitle }}</p>
                                                        <p class="text-[10px] text-[#43474f] leading-relaxed mt-0.5 whitespace-normal">
                                                            {{ strip_tags($nMessage) }}
                                                        </p>
                                                        <span class="text-[9px] text-[#43474f]/60 mt-1 block">{{ $notification->created_at->diffForHumans() }}</span>
                                                    </div>
                                                </button>
                                            @endforeach
                                        </div>
                                    </template>

                                    <div x-show="!hasAnyItems" class="p-8 text-center text-[#43474f]/60 italic text-xs flex flex-col items-center gap-2">
                                        <x-icon name="notifications_off" class="text-[32px] text-[#c3c6d1]" />
                                        No new notifications
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- User Profile Dropdown -->
                        <div class="relative ml-2" x-data="{ open: false }">
                            <button @click="open = !open" class="flex items-center gap-2 p-1 rounded-lg hover:bg-gray-100 transition-all group">
                                <div class="w-8 h-8 rounded-full bg-[#001e40] flex items-center justify-center text-white font-bold text-xs shadow-sm group-hover:scale-105 transition-transform">
                                    {{ $initials }}
                                </div>
                                <x-icon name="expand_more" class="text-[#43474f] text-[18px]" />
                            </button>

                            <!-- Dropdown Menu -->
                            <div x-show="open" @click.away="open = false" 
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="transform opacity-0 scale-95"
                                 x-transition:enter-end="transform opacity-100 scale-100"
                                 class="absolute right-0 mt-2 w-48 bg-white border border-[#c3c6d1] rounded-xl shadow-xl z-50 overflow-hidden">
                                <div class="p-3 border-b border-[#eeedf2] bg-[#f9f9fe]">
                                    <p class="text-xs font-bold text-[#1a1c1f] truncate">{{ $name }}</p>
                                    <p class="text-[10px] text-[#43474f] truncate">{{ auth()->user()->username }}</p>
                                </div>
                                <a href="{{ route('profile') }}" class="flex items-center gap-3 px-4 py-2.5 text-sm text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] transition-colors" wire:navigate>
                                    <x-icon name="person" class="text-[20px]" />
                                    Profile Settings
                                </a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-[#ba1a1a] hover:bg-red-50 transition-colors">
                                        <x-icon name="logout" class="text-[20px]" />
                                        Sign Out
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </header>

                @php
                    $globalDeliveryAlerts = auth()->check()
                        ? app(\App\Services\DeliveryAndIarService::class)->getGlobalDueDeliveryAlertsForUser(auth()->user())
                        : collect();
                @endphp
                <main class="flex-1 relative overflow-y-auto focus:outline-none">
                    @if($globalDeliveryAlerts->isNotEmpty())
                        <div class="mx-6 mt-4 px-4 py-3 rounded-xl border border-red-300 bg-gradient-to-r from-red-50 to-amber-50 shadow-sm flex flex-wrap items-center justify-between gap-3"
                             x-data="{ dismissed: false }"
                             x-show="!dismissed">
                            <div class="flex items-start gap-3 flex-1 min-w-[260px]">
                                <div class="w-8 h-8 rounded-lg bg-[#ba1a1a] text-white flex items-center justify-center shrink-0 mt-0.5">
                                    <x-icon name="local_shipping" class="text-[18px]" />
                                </div>
                                <div class="text-xs text-[#1a1c1f] space-y-1">
                                    <p class="font-extrabold text-[#ba1a1a]">
                                        Delivery Deadline Auto-Alert ({{ $globalDeliveryAlerts->count() }} {{ \Illuminate\Support\Str::plural('PO/JO', $globalDeliveryAlerts->count()) }} due within 3 days or overdue) — Please call supplier to confirm delivery:
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach($globalDeliveryAlerts->take(3) as $alertPo)
                                            @php
                                                $daysLeft = $alertPo->delivery_days_remaining;
                                                $dayBadge = $daysLeft < 0
                                                    ? 'Overdue ' . abs($daysLeft) . 'd'
                                                    : ($daysLeft === 0 ? 'Due TODAY' : "{$daysLeft}d left");
                                            @endphp
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white border border-red-200 text-[11px] font-semibold text-[#001e40]">
                                                <strong class="font-mono">{{ $alertPo->po_number }}</strong>
                                                <span>· {{ $alertPo->supplier?->name ?? 'Supplier' }}</span>
                                                @if($alertPo->supplier?->contact_number)
                                                    <span class="text-[#43474f]">({{ $alertPo->supplier->contact_number }})</span>
                                                @endif
                                                <span class="px-1.5 py-0.5 rounded bg-[#ba1a1a] text-white text-[9px] font-bold">{{ $dayBadge }}</span>
                                            </span>
                                        @endforeach
                                        @if($globalDeliveryAlerts->count() > 3)
                                            <span class="text-[11px] font-bold text-[#ba1a1a] self-center">+{{ $globalDeliveryAlerts->count() - 3 }} more</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @php
                                $hasPoAlerts = $globalDeliveryAlerts->contains(fn ($p) => strtoupper((string) ($p->order_type ?: 'PO')) === 'PO');
                                $hasJoAlerts = $globalDeliveryAlerts->contains(fn ($p) => strtoupper((string) ($p->order_type ?: 'PO')) === 'JO');
                            @endphp
                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                @if($hasPoAlerts || !$hasJoAlerts)
                                    <a href="{{ route('procurement.purchase-orders', ['filter' => 'due_soon']) }}"
                                       wire:navigate
                                       class="px-3 py-1.5 rounded-lg bg-[#001e40] hover:bg-[#1f477b] text-white text-[11px] font-bold transition-colors">
                                        Open Purchase Orders
                                    </a>
                                @endif
                                @if($hasJoAlerts)
                                    <a href="{{ route('procurement.job-orders', ['filter' => 'due_soon']) }}"
                                       wire:navigate
                                       class="px-3 py-1.5 rounded-lg bg-teal-700 hover:bg-teal-800 text-white text-[11px] font-bold transition-colors">
                                        Open Job Orders
                                    </a>
                                @endif
                                <button type="button" @click="dismissed = true" class="p-1 text-[#43474f] hover:text-[#ba1a1a]" title="Dismiss temporarily">
                                    <x-icon name="close" class="text-[16px]" />
                                </button>
                            </div>
                        </div>
                    @endif
                    <div class="w-full aim-fade-up">
                        {{ $slot }}
                    </div>
                </main>

                <!-- Holy Trinity Modular Layout Integration -->
                @include('layouts.partials.footer')
        <!-- Search Modal (Pure Alpine - zero Livewire, zero page reload) -->
        <div x-show="searchOpen"
             x-data="{
                 searchQuery: '',
                 results: { folders: [], employees: [] },
                 loading: false,
                 searchDebounce: null,
                 doSearch() {
                     clearTimeout(this.searchDebounce);
                     if (this.searchQuery.length < 2) {
                         this.results = { folders: [], employees: [] };
                         return;
                     }
                     this.searchDebounce = setTimeout(async () => {
                         this.loading = true;
                         try {
                             const res = await fetch('/api/search?q=' + encodeURIComponent(this.searchQuery), {
                                 headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                             });
                             this.results = await res.json();
                         } catch(e) {
                             this.results = { folders: [], employees: [] };
                         } finally {
                             this.loading = false;
                         }
                     }, 300);
                 },
                 openResult(url) {
                     this.searchOpen = false;
                     this.searchQuery = '';
                     this.results = { folders: [], employees: [] };
                     if (window.Livewire && typeof window.Livewire.navigate === 'function') {
                         window.Livewire.navigate(url);
                     } else {
                         window.location.href = url;
                     }
                 },
                 close() {
                     this.searchOpen = false;
                     this.searchQuery = '';
                     this.results = { folders: [], employees: [] };
                 }
             }"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 z-[100] flex items-start justify-center pt-24 p-4 bg-[#001e40]/40 backdrop-blur-sm"
             @click.self="close()"
             @keydown.escape.window="close()"
             x-cloak>

            <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 scale-95 translate-y-[-20px]"
                 x-transition:enter-end="opacity-100 scale-100 translate-y-0">

                <!-- Input row -->
                <div class="p-4 border-b border-[#eeedf2] flex items-center gap-3">
                    <x-icon name="search" class="text-[#001e40] text-[24px]" />
                    <input type="text"
                           x-model="searchQuery"
                           @input="doSearch()"
                           class="flex-1 bg-transparent border-none focus:ring-0 text-lg placeholder-[#43474f]/40 outline-none text-[#1a1c1f]"
                           placeholder="Search PRs, Tracking IDs, Security Codes, Employees..."
                           x-ref="searchInput"
                           x-effect="if(searchOpen) { $nextTick(() => $refs.searchInput.focus()) }">
                    <div x-show="loading" class="shrink-0">
                        <div class="w-4 h-4 border-2 border-[#c3c6d1] border-t-[#001e40] rounded-full animate-spin"></div>
                    </div>
                    <button @click="close()" class="text-xs font-bold text-[#43474f] bg-[#f4f3f8] px-2 py-1 rounded border border-[#c3c6d1]">ESC</button>
                </div>

                <!-- Results -->
                <div class="p-6 max-h-[60vh] overflow-y-auto">
                    <template x-if="loading">
                        <x-skeleton variant="list" :rows="3" />
                    </template>

                    <template x-if="!loading && searchQuery.length < 2">
                        <div class="flex flex-col items-center justify-center py-12 text-[#43474f]/40">
                            <x-icon name="manage_search" class="text-6xl mb-4" />
                            <p class="text-sm font-medium">Start typing to search across AIM...</p>
                            <p class="text-[11px] mt-1 text-[#43474f]/50">Tip: You can search by Security Code (e.g. TRK-ADB605F30505)</p>
                        </div>
                    </template>

                    <template x-if="searchQuery.length >= 2 && !loading && results.folders.length === 0 && results.employees.length === 0">
                        <div class="flex flex-col items-center justify-center py-12 text-[#43474f]/40">
                            <x-icon name="search_off" class="text-6xl mb-4" />
                            <p class="text-sm font-medium">No results found for "<span x-text="searchQuery"></span>"</p>
                            <p class="text-xs mt-1">Check spelling or try another term.</p>
                        </div>
                    </template>

                    <!-- PR / Folder results -->
                    <template x-if="results.folders.length > 0">
                        <div class="mb-6">
                            <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider mb-2.5 flex items-center gap-1.5">
                                <x-icon name="folder_open" class="text-[16px]" />
                                <span>Purchase Requests</span>
                            </h4>
                            <div class="space-y-1">
                                <template x-for="folder in results.folders" :key="folder.id">
                                    <button @click="openResult(folder.url)"
                                            class="w-full flex justify-between items-center p-3 hover:bg-[#f4f3f8] rounded-xl transition-all border border-transparent hover:border-[#c3c6d1] group text-left">
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-bold text-[#1a1c1f] group-hover:text-[#001e40] font-mono" x-text="folder.label"></span>
                                                <div>
                                                    <span class="px-2 py-0.5 rounded text-[9px] font-bold uppercase tracking-wider"
                                                          :class="folder.status === 'APPROVED' ? 'bg-green-50 text-green-700 border border-green-200' : 'bg-amber-50 text-amber-700 border border-amber-200'"
                                                          x-text="folder.status_label"></span>
                                                    <template x-if="folder.status_subtext">
                                                        <div class="text-[10px] text-[#43474f] mt-0.5 leading-tight" x-text="folder.status_subtext"></div>
                                                    </template>
                                                </div>
                                            </div>
                                            <p class="text-xs text-[#43474f] truncate mt-0.5" x-text="folder.purpose"></p>
                                        </div>
                                        <div class="text-right ml-4 shrink-0">
                                            <span class="text-[10px] font-mono bg-[#eeedf2] px-2 py-1 rounded text-[#43474f] font-bold uppercase" x-text="folder.security_code"></span>
                                            <span class="text-[10px] block text-[#43474f]/60 mt-1" x-text="folder.unit"></span>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <!-- Employee results -->
                    <template x-if="results.employees.length > 0">
                        <div>
                            <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider mb-2.5 flex items-center gap-1.5">
                                <x-icon name="people" class="text-[16px]" />
                                <span>Employees & Signatories</span>
                            </h4>
                            <div class="space-y-1">
                                <template x-for="emp in results.employees" :key="emp.fullname">
                                    <div class="flex justify-between items-center p-3 rounded-xl border border-transparent bg-[#f9f9fe]">
                                        <div>
                                            <p class="text-sm font-bold text-[#1a1c1f]" x-text="emp.fullname"></p>
                                            <p class="text-xs text-[#43474f]/60" x-text="emp.designation + ' • ' + emp.office_division"></p>
                                        </div>
                                        <span class="text-xs text-[#001e40] font-medium" x-text="emp.status"></span>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Footer -->
                <div class="px-6 py-3 bg-[#f9f9fe] border-t border-[#eeedf2] flex justify-between items-center text-[10px] text-[#43474f] font-bold uppercase tracking-wider">
                    <span class="flex items-center gap-1"><b class="bg-white border border-[#c3c6d1] px-1 rounded shadow-sm">ESC</b> Close</span>
                    <p>PhilHealth Region X AIM</p>
                </div>
            </div>
        </div>
            </div>
        </div>

        <x-toast />
        <x-confirm-modal />
        @persist('aim-page-loader')
            <x-page-loader />
        @endpersist
    </body>
</html>
