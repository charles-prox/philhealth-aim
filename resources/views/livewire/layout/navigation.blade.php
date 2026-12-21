<?php

use App\Livewire\Actions\Logout;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

new class extends Component
{
    #[On('sidebar-badges-updated')]
    public function refreshBadges(): void
    {
        // Re-renders navigation to refresh all sidebar badge indicators immediately
    }

    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

@php
    $name = auth()->user()->name;
    $initials = collect(explode(' ', $name))
        ->map(fn($segment) => mb_substr($segment, 0, 1))
        ->take(2)
        ->join('');
@endphp

<aside x-data="{ sidebarCollapsed: localStorage.getItem('sidebar_collapsed') === 'true' }"
       @aim-sidebar-toggle.window="sidebarCollapsed = $event.detail.collapsed"
       class="h-screen fixed left-0 top-0 bg-white border-r border-[#c3c6d1] hidden md:flex flex-col gap-1 pt-4 z-50 transition-all duration-300"
       :class="sidebarCollapsed ? 'w-20' : 'w-64'">
    
    <!-- Brand Header -->
    <div class="px-4 mb-4">
        <div class="flex items-center gap-3 overflow-hidden">
            <div class="w-10 h-10 bg-[#003366] flex-shrink-0 flex items-center justify-center rounded shadow-sm">
                <x-icon name="shield" class="text-white" />
            </div>
            <div x-show="!sidebarCollapsed" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-x-[-10px]" x-transition:enter-end="opacity-100 translate-x-0">
                <h2 class="text-xl font-bold text-[#001e40] leading-tight tracking-tight whitespace-nowrap">PhilHealth AIM</h2>
                <p class="text-[10px] text-[#43474f] font-bold uppercase tracking-widest whitespace-nowrap">Region X · Admin</p>
            </div>
        </div>
    </div>

    <!-- Navigation -->
    <nav id="aim-sidebar-nav"
         class="flex-1 space-y-1 overflow-y-auto custom-scrollbar pb-12"
         x-init="
            const savedScroll = sessionStorage.getItem('aim_sidebar_scroll');
            if (savedScroll !== null) {
                $el.scrollTop = parseInt(savedScroll, 10) || 0;
            }
            const syncSidebarActive = () => {
                const currentPath = window.location.pathname.replace(/\/+$/, '') || '/';
                $el.querySelectorAll('a[data-sidebar-link]').forEach((link) => {
                    try {
                        const linkPath = new URL(link.href, window.location.origin).pathname.replace(/\/+$/, '') || '/';
                        const isActive = linkPath === currentPath || (linkPath !== '/' && currentPath.startsWith(linkPath + '/'));
                        link.classList.toggle('bg-[#001e40]/10', isActive);
                        link.classList.toggle('text-[#001e40]', isActive);
                        link.classList.toggle('border-[#001e40]', isActive);
                        link.classList.toggle('font-bold', isActive);
                        link.classList.toggle('text-[#43474f]', !isActive);
                        link.classList.toggle('hover:bg-[#eeedf2]', !isActive);
                        link.classList.toggle('border-transparent', !isActive);
                    } catch (e) {}
                });
            };
            document.addEventListener('livewire:navigating', () => {
                sessionStorage.setItem('aim_sidebar_scroll', String($el.scrollTop));
            });
            document.addEventListener('livewire:navigated', () => {
                const pos = sessionStorage.getItem('aim_sidebar_scroll');
                if (pos !== null) {
                    $el.scrollTop = parseInt(pos, 10) || 0;
                }
                syncSidebarActive();
            });
         ">
        <x-sidebar-link :href="route('dashboard')" :active="request()->routeIs('dashboard')" icon="dashboard">
            Dashboard
        </x-sidebar-link>

        @auth
            @php
                $navTransmittalCounts = app(\App\Services\TransmittalService::class)->getUserActionCounts(auth()->user());
                $pendingTransmittalCount = $navTransmittalCounts['incoming'];
                $readyToForwardCount = $navTransmittalCounts['forward'];
            @endphp
            <x-sidebar-link :href="route('transmittals.index')" :active="request()->routeIs('transmittals.*')" icon="move_to_inbox">
                <span class="flex items-center justify-between w-full gap-1">
                    <span x-show="!sidebarCollapsed">Transmittals</span>
                    <span class="ml-auto flex items-center gap-1" x-show="!sidebarCollapsed">
                        @if($pendingTransmittalCount > 0)
                            <span title="{{ $pendingTransmittalCount }} incoming transmittal(s) to receive" class="bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $pendingTransmittalCount }}</span>
                        @endif
                        @if($readyToForwardCount > 0)
                            <span title="{{ $readyToForwardCount }} PR(s) ready to forward" class="bg-teal-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $readyToForwardCount }}</span>
                        @endif
                    </span>
                </span>
            </x-sidebar-link>
        @endauth

        @auth
            @if(auth()->user()->employee_id && \App\Models\SignatoryRegistry::isEmployeeSignatory(auth()->user()->employee_id))
                @php
                    $pendingCount = \App\Models\ApprovalTask::where('target_employee_id', auth()->user()->employee_id)
                        ->where('status', 'PENDING')
                        ->count();
                @endphp
                <x-sidebar-link :href="route('admin.unified-desk')" :active="request()->routeIs('admin.unified-desk')" icon="fact_check">
                    <span class="flex items-center justify-between w-full">
                        <span x-show="!sidebarCollapsed">Approval Desk</span>
                        @if($pendingCount > 0)
                            <span class="ml-auto bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none {{ $pendingCount > 9 ? 'px-1' : '' }}">{{ $pendingCount }}</span>
                        @endif
                    </span>
                </x-sidebar-link>
            @endif
        @endauth

        @hasanyrole('System Admin|Procurement Officer')
            <div class="pt-4 pb-1.5 px-4" x-show="!sidebarCollapsed">
                <p class="text-[10px] uppercase tracking-widest text-[#43474f] font-bold">Procurement</p>
            </div>
            @php
                $gsuInboxCount = \App\Models\ProcurementFolder::where('status', 'SUBMITTED_TO_GSU')->count();
                $gsuActionCount = \App\Models\ProcurementFolder::whereIn('status', ['APPROVED', 'AWAITING_RFQS', 'AWARDED', 'PENDING_CANCELLATION'])
                    ->where(function ($q) {
                        $q->whereNull('request_type')
                            ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
                    })
                    ->count();
            @endphp
            <x-sidebar-link :href="route('procurement.admin')" :active="request()->routeIs('procurement.admin')" icon="admin_panel_settings">
                <span class="flex items-center justify-between w-full gap-1.5">
                    <span x-show="!sidebarCollapsed">GSU Procurement Desk</span>
                    <span class="ml-auto flex items-center gap-1" x-show="!sidebarCollapsed">
                        @if($gsuInboxCount > 0)
                            <span title="{{ $gsuInboxCount }} PR(s) in GSU Inbox awaiting checklist & PR numbering" class="bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $gsuInboxCount }}</span>
                        @endif
                        @if($gsuActionCount > 0)
                            <span title="{{ $gsuActionCount }} post-approval / PO issuance / cancellation task(s)" class="bg-amber-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $gsuActionCount }}</span>
                        @endif
                    </span>
                </span>
            </x-sidebar-link>
            <x-sidebar-link :href="route('procurement.portal')" :active="request()->routeIs('procurement.portal')" icon="shopping_cart">
                Procurement Portal
            </x-sidebar-link>
        @else
            @hasanyrole('Admin Designate|Office Head|Canvasser|Regional Canvasser')
                <x-sidebar-link :href="route('procurement.portal')" :active="request()->routeIs('procurement.portal')" icon="shopping_cart">
                    Procurement Portal
                </x-sidebar-link>
            @endhasanyrole
        @endhasanyrole

        @role('CU Admin Officer')
            @php
                $cuPendingCount = \App\Models\ProcurementFolder::where('status', 'CU_PROCESSING')->count();
            @endphp
            <x-sidebar-link :href="route('procurement.cu-desk')" :active="request()->routeIs('procurement.cu-desk')" icon="approval">
                <span class="flex items-center justify-between w-full">
                    <span x-show="!sidebarCollapsed">CU Admin Officer Desk</span>
                    @if($cuPendingCount > 0)
                        <span class="ml-auto bg-teal-700 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $cuPendingCount }}</span>
                    @endif
                </span>
            </x-sidebar-link>
        @endrole

        @role('Procurement Officer')
            @php
                $philgepsPendingAwardCount = \App\Models\ProcurementFolder::whereNotNull('philgeps_reference_number')
                    ->where('philgeps_reference_number', '<>', '')
                    ->where(function ($q) {
                        $q->whereNull('philgeps_award_reference_number')
                            ->orWhere('philgeps_award_reference_number', '');
                    })
                    ->whereNotIn('status', ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])
                    ->count();
            @endphp
            <x-sidebar-link :href="route('procurement.philgeps')" :active="request()->routeIs('procurement.philgeps')" icon="public">
                <span class="flex items-center justify-between w-full">
                    <span x-show="!sidebarCollapsed">MPhilGEPS Monitor</span>
                    @if($philgepsPendingAwardCount > 0)
                        <span class="ml-auto bg-amber-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $philgepsPendingAwardCount }}</span>
                    @endif
                </span>
            </x-sidebar-link>
        @endrole

        @auth
            @php
                $navUser = auth()->user();
                $canSeeCanvassingDesk = $navUser->canBuildAoc();
            @endphp
            @if($canSeeCanvassingDesk)
                @php
                    $canvassingPendingCount = \App\Models\ProcurementFolder::whereNull('aoc_signed_at')
                        ->whereNotIn('status', [
                            'DRAFT',
                            'RETURNED_FOR_EDIT',
                            'RETURNED_FOR_COMPLIANCE',
                            'CANCELLED',
                            'CANCELLED_BY_USER',
                            'PO_CANCELLED',
                            'PENDING_CANCELLATION',
                            'FOR_PAYMENT_PROCESSING',
                            'PO_RELEASED',
                            'AWARDED',
                        ])
                        ->where(function ($q) {
                            $q->whereNull('request_type')
                                ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
                        })
                        ->count();
                @endphp
                <x-sidebar-link :href="route('procurement.canvassing')" :active="request()->routeIs('procurement.canvass*')" icon="gavel">
                    <span class="flex items-center justify-between w-full">
                        <span x-show="!sidebarCollapsed">{{ $navUser->canBuildAoc() ? 'Canvassing & AOC' : 'Canvassing' }}</span>
                        @if($canvassingPendingCount > 0)
                            <span class="ml-auto bg-[#001e40] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $canvassingPendingCount }}</span>
                        @endif
                    </span>
                </x-sidebar-link>
            @endif
        @endauth

        @auth
            @if(auth()->user()->canManageSuppliers())
                <x-sidebar-link :href="route('suppliers.index')" :active="request()->routeIs('suppliers.*')" icon="business">
                    Suppliers
                </x-sidebar-link>
            @endif

            @php
                $navUserForDelivery = auth()->user();
                $gsuHeadEmpId = \App\Services\SignatoryService::getGsuHeadSignatory();
                $canSeeDeliveryMonitor = $navUserForDelivery->hasAnyRole([
                    'System Admin',
                    'Procurement Officer',
                    'Canvasser',
                    'Regional Canvasser',
                    'Inventory Manager',
                    'Inspection Committee Chairman',
                    'Inspection Committee Member',
                ]) || ($gsuHeadEmpId && $navUserForDelivery->employee_id === $gsuHeadEmpId);
            @endphp
            @if($canSeeDeliveryMonitor)
                @php
                    $dueDeliveryCount = \App\Models\PurchaseOrder::where('status', 'ISSUED')
                        ->where('delivery_status', 'SERVED_TO_SUPPLIER')
                        ->whereNotNull('delivery_due_date')
                        ->whereDate('delivery_due_date', '<=', now('Asia/Manila')->addDays(3)->toDateString())
                        ->count();
                @endphp
                <x-sidebar-link :href="route('procurement.deliveries')" :active="request()->routeIs('procurement.deliveries')" icon="local_shipping">
                    <span class="flex items-center justify-between w-full">
                        <span x-show="!sidebarCollapsed">PO Deliveries &amp; IAR</span>
                        @if($dueDeliveryCount > 0)
                            <span title="{{ $dueDeliveryCount }} PO(s) due within 3 days or overdue" class="ml-auto bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $dueDeliveryCount }}</span>
                        @endif
                    </span>
                </x-sidebar-link>
            @endif
        @endauth

        @hasanyrole('System Admin|Procurement Officer|Inventory Manager')
            <x-sidebar-link :href="route('inventory')" :active="request()->routeIs('inventory')" icon="inventory_2">
                Inventory
            </x-sidebar-link>

            <x-sidebar-link :href="route('accountability')" :active="request()->routeIs('accountability')" icon="assignment_ind">
                Accountability
            </x-sidebar-link>

            <x-sidebar-link :href="route('repairs')" :active="request()->routeIs('repairs')" icon="build">
                Repairs
            </x-sidebar-link>
        @endhasanyrole

        <x-sidebar-link :href="route('events')" :active="request()->routeIs('events')" icon="calendar_month">
            Events
        </x-sidebar-link>

        <x-sidebar-link :href="route('reports')" :active="request()->routeIs('reports')" icon="assessment">
            Reports
        </x-sidebar-link>

        @role('System Admin')
            {{-- Budget Management Section --}}
            <div class="pt-4 pb-1.5 px-4" x-show="!sidebarCollapsed">
                <p class="text-[10px] uppercase tracking-widest text-[#43474f] font-bold">Budget Management</p>
            </div>
            <div class="pt-4 pb-1 flex justify-center" x-show="sidebarCollapsed">
                <div class="w-8 h-[1px] bg-[#c3c6d1]"></div>
            </div>

            @php
                $viewingVersion = request()->route('version');
                $isViewingRealignment = $viewingVersion && str_contains($viewingVersion->version_name ?? '', 'Realignment');
            @endphp

            <x-sidebar-link :href="route('cob.registry')"
                :active="request()->routeIs('cob.registry') || (request()->routeIs('cob.items') && !$isViewingRealignment)"
                icon="account_balance">
                Budget Registry (COB)
            </x-sidebar-link>

            <x-sidebar-link :href="route('cob.distribution')"
                :active="request()->routeIs('cob.distribution')"
                icon="grid_on">
                Distribution Matrix
            </x-sidebar-link>

            <x-sidebar-link :href="route('cob.realignment')"
                :active="request()->routeIs('cob.realignment') || (request()->routeIs('cob.items') && $isViewingRealignment)"
                icon="swap_horiz">
                Realignment
            </x-sidebar-link>

            {{-- Administration Section --}}
            <div class="pt-4 pb-1.5 px-4" x-show="!sidebarCollapsed">
                <p class="text-[10px] uppercase tracking-widest text-[#43474f] font-bold">Administration</p>
            </div>
            <div class="pt-4 pb-1 flex justify-center" x-show="sidebarCollapsed">
                <div class="w-8 h-[1px] bg-[#c3c6d1]"></div>
            </div>

            <x-sidebar-link :href="route('admin.users')" :active="request()->routeIs('admin.users')" icon="manage_accounts">
                User Management
            </x-sidebar-link>

            <x-sidebar-link :href="route('admin.employees')" :active="request()->routeIs('admin.employees')" icon="badge">
                Employee Directory
            </x-sidebar-link>

            @php
                $activeOicCount = \App\Models\SignatoryRegistry::where('active_holder', '!=', 'PRIMARY')->count();
            @endphp
            <x-sidebar-link :href="route('admin.signatory')" :active="request()->routeIs('admin.signatory')" icon="stylus_note">
                <span class="flex items-center justify-between w-full">
                    <span x-show="!sidebarCollapsed">Signatories &amp; Offices</span>
                    @if($activeOicCount > 0)
                        <span class="ml-auto bg-amber-500 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none" x-show="!sidebarCollapsed" title="{{ $activeOicCount }} active OIC assignment(s)">{{ $activeOicCount }} OIC</span>
                    @endif
                </span>
            </x-sidebar-link>

            <x-sidebar-link :href="route('admin.categories')" :active="request()->routeIs('admin.categories')" icon="category">
                Procurement Categories
            </x-sidebar-link>

            <x-sidebar-link :href="route('admin.account-codes')" :active="request()->routeIs('admin.account-codes')" icon="account_balance_wallet">
                Account Codes
            </x-sidebar-link>
        @endrole
    </nav>
</aside>
