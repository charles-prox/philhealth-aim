<div class="p-container-padding bg-background flex flex-col gap-6"
     x-on:open-pdf.window="window.open($event.detail.url, '_blank')"
     x-on:open-new-pr.window="$wire.openNewPr()">
    @section('header_title', 'Document Transmittals & Movement Log')

    @push('header_actions')
        @if ($canCreatePr && $appGateCleared)
            <x-primary-button icon="add" x-on:click="$dispatch('open-new-pr')">New PR</x-primary-button>
        @endif
    @endpush

    @if (session('status'))
        <x-alert type="success" dismissible>{{ session('status') }}</x-alert>
    @endif

    {{-- Persistent Print 2 Copies Reminder Banner after Creating a Transmittal --}}
    @if ($lastCreatedTransmittalId)
        <div class="p-4 bg-blue-50 border border-blue-300 rounded-xl flex flex-wrap items-center justify-between gap-4 shadow-sm">
            <div class="flex items-start gap-3">
                <x-icon name="print" class="text-[#001e40] text-[24px] mt-0.5" />
                <div class="text-xs text-[#001e40] leading-relaxed">
                    <p class="font-bold text-sm">Transmittal {{ $lastCreatedTransmittalNumber }} Ready — Please Print Two (2) Copies</p>
                    <p class="text-[#43474f] mt-0.5">
                        Print <strong>2 copies</strong> of this Transmittal Slip and attach them to the physical documents for <strong>{{ $lastCreatedTransmittalTo }}</strong>. Have the receiving officer sign both copies — <strong>1 copy for the receiving officer</strong> and <strong>1 copy for the forwarding officer</strong>.
                    </p>
                </div>
            </div>
            <a href="{{ route('procurement.transmittal.pdf', $lastCreatedTransmittalId) }}" target="_blank"
               class="inline-flex items-center gap-2 px-4 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all">
                <x-icon name="print" class="text-[18px]" />
                <span>Print Transmittal (2 Copies)</span>
            </a>
        </div>
    @endif

    {{-- KPI Summary Row --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-gutter">
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-50 flex items-center justify-center text-amber-700">
                <x-icon name="move_to_inbox" class="text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Pending Receipt</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $pendingIncomingCount }}</h3>
            </div>
        </div>

        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-teal-50 flex items-center justify-center text-teal-700">
                <x-icon name="send" class="text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Signed &amp; Ready to Forward</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $workflowForwardable->count() }}</h3>
            </div>
        </div>

        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-[#001e40]">
                <x-icon name="outbox" class="text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Sent Transmittals</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $outgoingTransmittals->count() }}</h3>
            </div>
        </div>

        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-700">
                <x-icon name="history_edu" class="text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Movement Log Entries</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $totalLogsCount }}</h3>
            </div>
        </div>
    </div>

    {{-- Tab Bar --}}
    <div class="flex flex-wrap items-center gap-2 border-b border-[#c3c6d1] pb-3">
        <button type="button" wire:click="$set('activeTab', 'incoming')"
                class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'incoming' ? 'bg-[#001e40] text-white shadow-sm' : 'bg-white text-[#43474f] border border-[#c3c6d1] hover:text-[#001e40]' }}">
            <x-icon name="move_to_inbox" class="text-[16px]" />
            <span>Incoming to Receive</span>
            @if ($pendingIncomingCount > 0)
                <span class="bg-[#ba1a1a] text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $pendingIncomingCount }}</span>
            @endif
        </button>

        <button type="button" wire:click="$set('activeTab', 'forward')"
                class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'forward' ? 'bg-[#001e40] text-white shadow-sm' : 'bg-white text-[#43474f] border border-[#c3c6d1] hover:text-[#001e40]' }}">
            <x-icon name="send" class="text-[16px]" />
            <span>Forward Documents</span>
            @if ($workflowForwardable->count() > 0)
                <span class="bg-teal-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $workflowForwardable->count() }}</span>
            @endif
        </button>

        <button type="button" wire:click="$set('activeTab', 'outgoing')"
                class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'outgoing' ? 'bg-[#001e40] text-white shadow-sm' : 'bg-white text-[#43474f] border border-[#c3c6d1] hover:text-[#001e40]' }}">
            <x-icon name="outbox" class="text-[16px]" />
            <span>Sent Transmittals</span>
        </button>

        <button type="button" wire:click="$set('activeTab', 'logs')"
                class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 {{ $activeTab === 'logs' ? 'bg-[#001e40] text-white shadow-sm' : 'bg-white text-[#43474f] border border-[#c3c6d1] hover:text-[#001e40]' }}">
            <x-icon name="history" class="text-[16px]" />
            <span>Forwarding &amp; Receiving Log</span>
        </button>
    </div>

    {{-- Active Tab Panel --}}
    <x-skeleton variant="table" :rows="6" :cols="6" wire:loading wire:target="activeTab,search,stageFilter,gotoPage,nextPage,previousPage" />
    <div wire:loading.remove wire:target="activeTab,search,stageFilter,gotoPage,nextPage,previousPage">
        @if ($activeTab === 'incoming')
            @include('livewire.procurement.partials.transmittals-incoming')
        @elseif ($activeTab === 'forward')
            @include('livewire.procurement.partials.transmittals-forward')
        @elseif ($activeTab === 'outgoing')
            @include('livewire.procurement.partials.transmittals-outgoing')
        @else
            @include('livewire.procurement.partials.transmittals-log')
        @endif
    </div>

    @include('livewire.procurement.partials.transmittals-receive-modal')
    @include('livewire.procurement.partials.pr-compiler-modal')
</div>
