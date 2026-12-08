<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Account Codes')

    {{-- Header --}}
    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-xl font-bold text-on-surface">Account Codes Registry</h1>
            <p class="text-xs text-on-surface-variant mt-1">
                Manage official PhilHealth expense and asset account codes used by the Budget Officer and Comptrollership Unit per fiscal year.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button"
                    wire:click="openCarryOverModal"
                    class="px-3.5 py-2.5 bg-white border border-outline-variant text-on-surface hover:border-[#001e40] hover:text-[#001e40] rounded-lg text-xs font-bold shadow-2xs transition-colors flex items-center gap-1.5">
                <x-icon name="event_repeat" class="text-[17px]" />
                <span>Carry Over Year</span>
            </button>
            <button type="button"
                    wire:click="openCreateModal"
                    class="px-4 py-2.5 bg-[#001e40] text-white hover:bg-[#003366] rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-1.5">
                <x-icon name="add" class="text-[17px]" />
                <span>Add Account Code</span>
            </button>
        </div>
    </div>

    {{-- KPI Summary Cards --}}
    <div wire:loading.remove wire:target="filterYear" class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-outline-variant rounded-xl p-4 shadow-2xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-on-surface-variant">
                {{ $filterYear === 'ALL' ? 'Total Accounts (All Years)' : "Accounts in FY {$filterYear}" }}
            </p>
            <p class="text-2xl font-bold text-[#001e40] mt-1">{{ number_format($kpis['total']) }}</p>
        </div>
        <div class="bg-white border border-outline-variant rounded-xl p-4 shadow-2xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Active</p>
            <p class="text-2xl font-bold text-emerald-700 mt-1">{{ number_format($kpis['active']) }}</p>
        </div>
        <div class="bg-white border border-outline-variant rounded-xl p-4 shadow-2xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Deactivated</p>
            <p class="text-2xl font-bold text-amber-700 mt-1">{{ number_format($kpis['inactive']) }}</p>
        </div>
        <div class="bg-white border border-outline-variant rounded-xl p-4 shadow-2xs">
            <p class="text-[10px] font-bold uppercase tracking-wider text-on-surface-variant">Soft-Removed (Archived)</p>
            <p class="text-2xl font-bold text-[#43474f] mt-1">{{ number_format($kpis['archived']) }}</p>
        </div>
    </div>
    <x-skeleton variant="cards" :count="4" wire:loading wire:target="filterYear" />

    {{-- Filter Bar --}}
    <div class="bg-white border border-outline-variant rounded-xl p-4 shadow-2xs grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
        <div class="md:col-span-5 relative">
            <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-on-surface-variant text-[18px]" />
            <input type="text"
                   wire:model.live.debounce.250ms="search"
                   placeholder="Search by account code or account name..."
                   class="w-full pl-9 pr-3 py-2 text-xs bg-surface border border-outline-variant rounded-lg focus:outline-primary" />
        </div>
        <div class="md:col-span-2">
            <select wire:model.live="filterYear" class="w-full text-xs p-2 bg-surface border border-outline-variant rounded-lg focus:outline-primary font-semibold">
                <option value="ALL">All Years</option>
                @foreach($availableYears as $yr)
                    <option value="{{ $yr }}">FY {{ $yr }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-3">
            <select wire:model.live="filterGroup" class="w-full text-xs p-2 bg-surface border border-outline-variant rounded-lg focus:outline-primary font-semibold">
                <option value="ALL">All Account Groups</option>
                @foreach($groups as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <select wire:model.live="filterStatus" class="w-full text-xs p-2 bg-surface border border-outline-variant rounded-lg focus:outline-primary font-semibold">
                <option value="active">Active Only</option>
                <option value="inactive">Deactivated</option>
                <option value="archived">Archived (Removed)</option>
                <option value="all">All Statuses</option>
            </select>
        </div>
    </div>

    <x-skeleton variant="table" :rows="8" :cols="6" wire:loading wire:target="search,filterYear,filterGroup,filterStatus,gotoPage,nextPage,previousPage" />
    <div wire:loading.remove wire:target="search,filterYear,filterGroup,filterStatus,gotoPage,nextPage,previousPage">
        @include('livewire.admin.account-codes.partials.account-code-table')
    </div>
    @include('livewire.admin.account-codes.partials.account-code-modals')
</div>
