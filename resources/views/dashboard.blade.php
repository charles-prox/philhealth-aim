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

        {{-- Role-Tailored Welcome Banner --}}
        <div class="bg-[#001e40] rounded-xl p-6 flex items-center justify-between overflow-hidden relative shadow-lg">
            <div class="relative z-10">
                @if ($dashboardMode === 'admin')
                    <p class="text-[#a7c8ff] font-bold text-[12px] uppercase tracking-widest mb-1">PhilHealth AIM · Region X Administration</p>
                    <h2 class="text-2xl font-bold text-white">{{ $greeting }}, {{ auth()->user()->name }}</h2>
                    <p class="text-white/60 text-sm mt-1">Regional overview of Region X records as of {{ now()->format('F d, Y') }}.</p>
                @elseif ($dashboardMode === 'officer')
                    <p class="text-[#a7c8ff] font-bold text-[12px] uppercase tracking-widest mb-1">{{ $userOfficeName }} · {{ $userRoleLabel }}</p>
                    <h2 class="text-2xl font-bold text-white">{{ $greeting }}, {{ auth()->user()->name }}</h2>
                    <p class="text-white/70 text-sm mt-1">Your personal review queue, incoming transmittals, and {{ $userOfficeName }} activity as of {{ now()->format('F d, Y') }}.</p>
                @else
                    <p class="text-[#a7c8ff] font-bold text-[12px] uppercase tracking-widest mb-1">{{ $userOfficeName }} · Admin Designate Workspace</p>
                    <h2 class="text-2xl font-bold text-white">{{ $greeting }}, {{ auth()->user()->name }}</h2>
                    <p class="text-white/70 text-sm mt-1">Personal PR drafts, transmittal readiness, and {{ $userOfficeName }} requests as of {{ now()->format('F d, Y') }}.</p>
                @endif
            </div>
            @php
                $isSignatoryOfficer = auth()->user()->employee_id && \App\Models\SignatoryRegistry::isEmployeeSignatory(auth()->user()->employee_id);
            @endphp
            <div class="hidden md:flex items-center gap-3 relative z-10">
                @if ($dashboardMode === 'officer')
                    @if ($isSignatoryOfficer)
                        <a href="{{ route('admin.unified-desk') }}" wire:navigate>
                            <x-primary-button variant="secondary" icon="fact_check" class="!bg-white !text-[#001e40] hover:!bg-[#eeedf2]">
                                Approval Desk
                            </x-primary-button>
                        </a>
                    @else
                        <a href="{{ route('procurement.portal', ['create' => 1]) }}" wire:navigate>
                            <x-primary-button variant="secondary" icon="add" class="!bg-white !text-[#001e40] hover:!bg-[#eeedf2]">
                                New PR
                            </x-primary-button>
                        </a>
                    @endif
                    <a href="{{ route('transmittals.index') }}" wire:navigate>
                        <x-primary-button icon="move_to_inbox" class="!bg-[#a7c8ff] !text-[#001b3c] hover:!opacity-90">
                            Transmittals
                        </x-primary-button>
                    </a>
                @elseif ($dashboardMode === 'designate')
                    <a href="{{ route('procurement.portal') }}" wire:navigate>
                        <x-primary-button variant="secondary" icon="shopping_cart" class="!bg-white !text-[#001e40] hover:!bg-[#eeedf2]">
                            Procurement Portal
                        </x-primary-button>
                    </a>
                    <a href="{{ route('transmittals.index') }}" wire:navigate>
                        <x-primary-button icon="move_to_inbox" class="!bg-[#a7c8ff] !text-[#001b3c] hover:!opacity-90">
                            Transmittals
                        </x-primary-button>
                    </a>
                @else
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
                @endif
            </div>
            {{-- Decorative --}}
            <div class="absolute -right-8 -top-8 w-48 h-48 rounded-full bg-white/5 pointer-events-none"></div>
            <div class="absolute -right-2 -bottom-10 w-36 h-36 rounded-full bg-white/5 pointer-events-none"></div>
        </div>

        @if ($dashboardMode === 'officer')
            @include('dashboard.partials.officer-dashboard')
        @elseif ($dashboardMode === 'designate')
            @include('dashboard.partials.designate-dashboard')
        @else
            @include('dashboard.partials.admin-dashboard')
        @endif

    </div>
</x-app-layout>
