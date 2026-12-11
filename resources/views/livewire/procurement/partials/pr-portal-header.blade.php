{{-- APP Warning Banner --}}
@if(!$appGateCleared)
    <div class="flex items-start gap-4 bg-amber-50 border border-amber-200 text-amber-900 px-5 py-3.5 rounded-xl shadow-xs">
        <x-icon name="warning" class="text-amber-600 text-[24px] mt-0.5 shrink-0" />
        <div class="flex-1">
            <h4 class="text-xs font-bold text-amber-950">Procurement Pipeline Suspended</h4>
            <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                No active Annual Procurement Plan (APP) has been approved for the current fiscal year ({{ $currentYear }}).
                Purchase Request compilation is locked until the APP is uploaded and activated by the Admin Head.
            </p>
        </div>
    </div>
@endif

{{-- Success & Error Banners --}}
@if($successMessage)
    <div class="flex items-center gap-3 bg-green-50 border border-green-200 text-green-800 px-5 py-3 rounded-xl shadow-xs" x-data="{ show: true }" x-show="show">
        <x-icon name="check_circle" class="text-green-600" />
        <p class="text-xs font-bold flex-1">{{ $successMessage }}</p>
        <button @click="show = false" wire:click="$set('successMessage', null)" class="p-1 hover:bg-green-100 rounded-lg">
            <x-icon name="close" class="text-[16px]" />
        </button>
    </div>
@endif

@if(session('error') || $errorMessage)
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-5 py-3 rounded-xl shadow-xs" x-data="{ show: true }" x-show="show">
        <x-icon name="error" class="text-red-600" />
        <p class="text-xs font-bold flex-1">{{ session('error') ?? $errorMessage }}</p>
        <button @click="show = false" @if($errorMessage) wire:click="$set('errorMessage', null)" @endif class="p-1 hover:bg-red-100 rounded-lg">
            <x-icon name="close" class="text-[16px]" />
        </button>
    </div>
@endif

{{-- Compact KPI Strip + New PR CTA in the Same Row --}}
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-stretch">
    <x-kpi-card
        label="Active Requests"
        :value="number_format($totalActive)"
        icon="description"
        sub="In procurement pipeline"
        color="navy"
    />

    <x-kpi-card
        label="Pending Drafts"
        :value="number_format($totalPending)"
        icon="edit_note"
        sub="Awaiting submission"
        color="amber"
    />

    <x-kpi-card
        label="Fiscal Gateway"
        :value="'FY ' . $currentYear"
        icon="verified_user"
        :sub="$appGateCleared ? 'APP Active' : 'APP Suspended'"
        :color="$appGateCleared ? 'emerald' : 'red'"
    />

    <div class="bg-white border border-[#c3c6d1] rounded-xl px-4 py-3 shadow-xs flex items-center justify-between gap-3">
        @if($appGateCleared && !$isReadOnly)
            <div class="min-w-0">
                <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider leading-tight">Quick Action</p>
                <p class="text-xs font-bold text-[#001e40] truncate mt-0.5">Compile Request</p>
            </div>
            <x-primary-button icon="add" x-on:click="$dispatch('open-new-pr')" class="shrink-0">
                New PR
            </x-primary-button>
        @elseif($isReadOnly)
            <div class="flex items-center gap-2 text-xs font-bold text-amber-800">
                <x-icon name="visibility" class="text-[18px]" />
                <span>Office Head · Read-Only</span>
            </div>
        @else
            <div class="flex items-center gap-2 text-xs font-bold text-[#43474f]">
                <x-icon name="lock" class="text-[18px]" />
                <span>APP Approval Required</span>
            </div>
        @endif
    </div>
</div>
