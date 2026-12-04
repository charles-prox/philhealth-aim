<div class="p-container-padding bg-background flex flex-col gap-6"
     x-on:open-pdf.window="window.open($event.detail.url, '_blank')">
    @section('header_title', 'CU Processor Desk')

    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif
    @if (session('error'))
        <x-alert type="error">{{ session('error') }}</x-alert>
    @endif

    {{-- KPI Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter">
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-amber-50 rounded-xl flex items-center justify-center">
                <span class="material-symbols-outlined text-amber-700 text-[26px]" style="font-variation-settings: 'FILL' 1;">move_to_inbox</span>
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Incoming Transmittals</p>
                <p class="text-2xl font-bold text-[#001e40]">{{ $incomingTransmittals->count() }}</p>
            </div>
        </div>
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-blue-50 rounded-xl flex items-center justify-center">
                <span class="material-symbols-outlined text-blue-700 text-[26px]" style="font-variation-settings: 'FILL' 1;">approval</span>
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Pending CU Stamp</p>
                <p class="text-2xl font-bold text-[#001e40]">{{ $processingFolders->where('status', 'CU_PROCESSING')->count() }}</p>
            </div>
        </div>
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-emerald-50 rounded-xl flex items-center justify-center">
                <span class="material-symbols-outlined text-emerald-700 text-[26px]" style="font-variation-settings: 'FILL' 1;">send</span>
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Stamped · Ready for Budget</p>
                <p class="text-2xl font-bold text-emerald-700">{{ $stampedFolders->count() }}</p>
            </div>
        </div>
    </div>

    {{-- Tab Switcher --}}
    <div class="flex flex-wrap border-b border-[#c3c6d1] gap-6">
        <button type="button" wire:click="$set('activeTab', 'incoming')"
                class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'incoming' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
            <span class="material-symbols-outlined text-[18px]">move_to_inbox</span>
            Incoming Transmittals
            @if($incomingTransmittals->count() > 0)
                <span class="px-2 py-0.5 text-[10px] font-black bg-[#ba1a1a] text-white rounded-full">{{ $incomingTransmittals->count() }}</span>
            @endif
        </button>
        <button type="button" wire:click="$set('activeTab', 'stamping')"
                class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'stamping' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
            <span class="material-symbols-outlined text-[18px]">approval</span>
            Check & Stamp PRs
            @if($processingFolders->where('status', 'CU_PROCESSING')->count() > 0)
                <span class="px-2 py-0.5 text-[10px] font-black bg-blue-600 text-white rounded-full">{{ $processingFolders->where('status', 'CU_PROCESSING')->count() }}</span>
            @endif
        </button>
        <button type="button" wire:click="$set('activeTab', 'forward')"
                class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'forward' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
            <span class="material-symbols-outlined text-[18px]">send</span>
            Forward to Budget Officer
            @if($stampedFolders->count() > 0)
                <span class="px-2 py-0.5 text-[10px] font-black bg-emerald-700 text-white rounded-full">{{ $stampedFolders->count() }}</span>
            @endif
        </button>
    </div>

    @if ($activeTab === 'incoming')
        @include('livewire.procurement.partials.cu-incoming-transmittals')
    @elseif ($activeTab === 'stamping')
        @include('livewire.procurement.partials.cu-stamping-queue')
    @else
        @include('livewire.procurement.partials.cu-forward-budget')
    @endif

    @include('livewire.procurement.partials.cu-stamp-modal')
    @include('livewire.procurement.partials.transmittals-receive-modal')
</div>
