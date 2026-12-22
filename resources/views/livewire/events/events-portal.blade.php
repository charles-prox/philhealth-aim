<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Events')

    @include('livewire.events.partials.events-header')

    @if(in_array($statusFilter, ['all', 'needs_po'], true) && isset($prsNeedingPoReservation) && $prsNeedingPoReservation->isNotEmpty())
        <div class="bg-white border border-red-300 border-l-4 border-l-[#ba1a1a] rounded-xl shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-red-50/85 border-b border-red-200 flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 text-[#ba1a1a]">
                    <x-icon name="warning" class="text-[20px] shrink-0" />
                    <div>
                        <h3 class="text-xs font-bold uppercase tracking-wider">
                            PRs Needing PO/JO Reservation ({{ $prsNeedingPoReservation->count() }})
                        </h3>
                        <p class="text-[11px] text-red-900">
                            Submitted PRs with an event tomorrow or already past that still have no reserved or issued PO/JO number.
                        </p>
                    </div>
                </div>
                @if($statusFilter !== 'needs_po')
                    <button type="button"
                            wire:click="setStatusFilter('needs_po')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-red-300 text-[#ba1a1a] hover:bg-red-100 text-[11px] font-bold transition-colors">
                        <x-icon name="lock_clock" class="text-[15px]" />
                        <span>Focus on Urgent Only</span>
                    </button>
                @endif
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-[10px] font-bold text-[#001e40] uppercase tracking-wider">
                            <th class="px-4 py-2.5">PR Number</th>
                            <th class="px-4 py-2.5">Event Date</th>
                            <th class="px-4 py-2.5">Purpose &amp; Category</th>
                            <th class="px-4 py-2.5">Office</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-red-200/70 text-xs">
                        @foreach($prsNeedingPoReservation as $urgentEv)
                            @php
                                $isPastEvent = ($urgentEv['event_urgency_level'] ?? null) === 'past';
                            @endphp
                            <tr class="{{ $isPastEvent ? 'bg-red-100/80 hover:bg-red-100' : 'bg-red-50/70 hover:bg-red-100/60' }} transition-colors">
                                <td class="px-4 py-2.5 font-mono font-bold text-[#001e40] whitespace-nowrap">
                                    {{ $urgentEv['reference'] }}
                                </td>
                                <td class="px-4 py-2.5 font-bold text-[#ba1a1a] whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <x-icon name="event" class="text-[15px] shrink-0" />
                                        <span>{{ $urgentEv['date_range_label'] }}</span>
                                    </div>
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="font-semibold text-[#1a1c1f] max-w-md truncate" title="{{ $urgentEv['purpose'] }}">{{ $urgentEv['purpose'] }}</div>
                                    <div class="text-[11px] text-[#43474f] truncate max-w-md">{{ $urgentEv['category'] }}</div>
                                </td>
                                <td class="px-4 py-2.5 font-bold text-[#001e40] whitespace-nowrap">
                                    {{ $urgentEv['office'] }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $urgentEv['badge_class'] }}">
                                            {{ $urgentEv['status_label'] }}
                                        </span>
                                        @if(!empty($urgentEv['imminent_warning_label']))
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#ffdad6] text-[#ba1a1a] border border-red-300">
                                                <x-icon name="warning" class="text-[12px]" />
                                                {{ $urgentEv['imminent_warning_label'] }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <x-icon-button wire:click="openEventDetail('{{ $urgentEv['id'] }}')"
                                                       icon="info"
                                                       variant="tertiary"
                                                       size="sm"
                                                       tooltip="View PR Details" />
                                        @if($canReservePo)
                                            <x-primary-button type="button"
                                                              size="sm"
                                                              icon="lock_clock"
                                                              wire:click="openReserveOrderModal('{{ $urgentEv['id'] }}')">
                                                Reserve {{ $urgentEv['order_document_type'] }}
                                            </x-primary-button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif($statusFilter === 'needs_po')
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl px-5 py-4 flex items-center gap-3 text-emerald-900">
            <x-icon name="check_circle" class="text-emerald-600 text-[22px] shrink-0" />
            <div>
                <p class="text-xs font-bold">No PRs Currently Need PO/JO Reservation</p>
                <p class="text-[11px] text-emerald-800">All active PRs with past or tomorrow event dates within the selected scope already have reserved or issued orders.</p>
            </div>
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
        <div class="xl:col-span-9">
            <x-skeleton variant="calendar" wire:loading wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search" />
            <div wire:loading.remove wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search">
                @include('livewire.events.partials.events-calendar-grid')
            </div>
        </div>

        <div class="xl:col-span-3">
            <x-skeleton variant="list" :rows="4" wire:loading wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search,selectDate" />
            <div wire:loading.remove wire:target="previousMonth,nextMonth,goToToday,statusFilter,officeFilter,search,selectDate">
                @include('livewire.events.partials.events-agenda-sidebar')
            </div>
        </div>
    </div>

    @include('livewire.events.partials.events-detail-modal')
    @include('livewire.events.partials.events-holiday-modal')
    @include('livewire.events.partials.events-reserve-modal')
</div>
