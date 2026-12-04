{{-- Forward Documents: Next-Step Workflow PRs OR General Document Transmittal --}}
<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-wrap items-center gap-3">
            <div class="inline-flex p-1 bg-[#eeedf2] border border-[#c3c6d1] rounded-lg gap-1">
                <button type="button" wire:click="$set('forwardMode', 'workflow')"
                        class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $forwardMode === 'workflow' ? 'bg-[#001e40] text-white shadow-sm' : 'text-[#43474f]' }}">
                    Signed PRs · Next Step ({{ $workflowForwardable->count() }})
                </button>
                <button type="button" wire:click="$set('forwardMode', 'general')"
                        class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $forwardMode === 'general' ? 'bg-[#001e40] text-white shadow-sm' : 'text-[#43474f]' }}">
                    General Transmittal
                </button>
            </div>
        </div>
        <div class="flex items-center gap-2">
            <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]">search</span>
                <input type="text" wire:model.live.debounce.300ms="docSearch" placeholder="Search PR or tracking no..."
                       class="pl-9 pr-4 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none w-56"/>
            </div>
            @if ($forwardMode === 'workflow' && $workflowForwardable->isNotEmpty())
                <button type="button" wire:click="toggleSelectAllWorkflow"
                        class="px-3 py-2 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] rounded-lg">
                    {{ count($selectedWorkflowFolders) === $workflowForwardable->count() ? 'Clear All' : 'Select All' }}
                </button>
            @elseif ($forwardMode === 'general' && $eligibleDocuments->isNotEmpty())
                <button type="button" wire:click="toggleSelectAllDocuments"
                        class="px-3 py-2 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] rounded-lg">
                    {{ count($selectedDocuments) === $eligibleDocuments->count() ? 'Clear All' : 'Select All' }}
                </button>
            @endif
        </div>
    </div>

    {{-- Print 2 Copies Reminder Strip --}}
    <div class="px-6 py-3 bg-blue-50/70 border-b border-blue-200 flex items-center gap-2 text-xs text-[#001e40]">
        <span class="material-symbols-outlined text-[18px] text-[#001e40]">info</span>
        <span>After creating a transmittal, print <strong>2 copies</strong> so the receiving officer can sign both — <strong>1 copy for the receiving officer</strong> and <strong>1 copy for the forwarding officer</strong>.</span>
    </div>

    @if ($forwardMode === 'workflow')
        @include('livewire.procurement.partials.transmittals-forward-workflow')
    @else
        @include('livewire.procurement.partials.transmittals-forward-general')
    @endif
</div>
