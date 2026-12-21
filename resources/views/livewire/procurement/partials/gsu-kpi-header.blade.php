        {{-- Compact Standard KPI Strip --}}
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <x-kpi-card
                label="Active Requests"
                :value="$totalActive > 0 ? number_format($totalActive) : '0'"
                icon="description"
                sub="Ongoing tracking"
                color="navy"
            />
            <x-kpi-card
                label="Total PO Value"
                :value="$totalValue > 0 ? '₱' . number_format($totalValue / 1000000, 2) . 'M' : '—'"
                icon="account_balance_wallet"
                sub="Awarded &amp; Released"
                color="blue"
            />
            <x-kpi-card
                label="Pending Action"
                :value="$totalPending > 0 ? number_format($totalPending) : '0'"
                icon="pending_actions"
                sub="Draft / Unawarded"
                color="red"
            />
            <x-kpi-card
                label="Avg Turnaround"
                :value="$avgTurnaround > 0 ? $avgTurnaround . 'd' : '—'"
                icon="timer"
                sub="Delivery time"
                color="emerald"
            />
        </div>

        {{-- Tab Switching + New PR Button --}}
        <div class="flex flex-wrap items-center justify-between border-b border-[#c3c6d1] gap-4">
            <div class="flex flex-wrap gap-6">
                <button wire:click="$set('activeTab', 'registry')" class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'registry' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
                    <x-icon name="format_list_bulleted" class="text-[18px]" />
                    Procurement Registry
                </button>
                <button wire:click="$set('activeTab', 'triage')" class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 relative {{ $activeTab === 'triage' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
                    <x-icon name="move_to_inbox" class="text-[18px]" />
                    GSU Inbox
                    @if($triageCount > 0)
                        <span class="px-2 py-0.5 text-[10px] font-black bg-[#ba1a1a] text-white rounded-full animate-pulse">{{ $triageCount }}</span>
                    @endif
                </button>
                <button wire:click="$set('activeTab', 'canvassing')" class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 relative {{ $activeTab === 'canvassing' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
                    <x-icon name="gavel" class="text-[18px]" />
                    Approved PRs &amp; Canvassing
                    @if(($approvedCanvassCount ?? 0) > 0)
                        <span class="px-2 py-0.5 text-[10px] font-black bg-[#001e40] text-white rounded-full">{{ $approvedCanvassCount }}</span>
                    @endif
                </button>
            </div>

            @if(auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer', 'Admin Designate', 'Office Head']) && ($appGateCleared ?? false))
                <div class="pb-2">
                    <x-primary-button icon="add" size="sm" x-on:click="$dispatch('open-new-pr')">New PR</x-primary-button>
                </div>
            @endif
        </div>
