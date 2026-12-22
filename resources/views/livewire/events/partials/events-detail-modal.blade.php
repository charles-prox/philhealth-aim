@teleport('body')
<div>
@if ($activeEvent)
    <div class="fixed inset-0 bg-[#001e40]/55 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
         wire:click.self="closeEventDetail"
         @keydown.escape.window="$wire.closeEventDetail()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col max-h-[85vh] aim-scale-in">
            {{-- Modal Header --}}
            <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="w-3 h-3 rounded-full flex-shrink-0 {{ $activeEvent['dot_class'] }}"></span>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base font-bold text-[#001e40] font-mono">{{ $activeEvent['reference'] }}</h3>
                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $activeEvent['badge_class'] }}">
                                {{ $activeEvent['status_group_label'] }}
                            </span>
                            <div>
                                <span class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider bg-[#eeedf2] px-2 py-0.5 rounded-full">
                                    {{ $activeEvent['status_label'] }}
                                </span>
                                @if (!empty($activeEvent['status_subtext']))
                                    <div class="text-[10px] text-[#43474f] mt-0.5 leading-tight">{{ $activeEvent['status_subtext'] }}</div>
                                @endif
                            </div>
                        </div>
                        <p class="text-xs text-[#43474f] mt-0.5 truncate">{{ $activeEvent['category'] }}</p>
                    </div>
                </div>
                <x-icon-button wire:click="closeEventDetail" icon="close" variant="tertiary" size="sm" tooltip="Close" />
            </div>

            {{-- Modal Body --}}
            <div class="p-6 overflow-y-auto custom-scrollbar space-y-5">
                @if (!empty($activeEvent['needs_po_reservation']))
                    <div class="p-3.5 rounded-xl bg-red-50 border border-red-300 border-l-4 border-l-[#ba1a1a] flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2 text-[#ba1a1a]">
                            <x-icon name="warning" class="text-[20px] shrink-0" />
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider">{{ $activeEvent['imminent_warning_label'] ?? 'Needs PO/JO Reservation' }}</p>
                                <p class="text-[11px] text-red-900">No sequential {{ $activeEvent['order_document_type'] }} number has been reserved or issued for this event yet.</p>
                            </div>
                        </div>
                    </div>
                @elseif (!empty($activeEvent['reserved_po_number']))
                    <div class="p-3.5 rounded-xl bg-indigo-50 border border-indigo-200 flex items-center gap-2 text-indigo-900">
                        <x-icon name="lock_clock" class="text-[20px] shrink-0 text-indigo-700" />
                        <span class="text-xs font-bold">
                            {{ $activeEvent['order_document_type'] }} Number Reserved: <span class="font-mono">{{ $activeEvent['reserved_po_number'] }}</span>
                        </span>
                    </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="p-4 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                        <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider">Event Schedule</p>
                        <p class="text-sm font-bold text-[#001e40] mt-1 flex items-center gap-1.5">
                            <x-icon name="event" class="text-[18px] shrink-0" />
                            <span>{{ $activeEvent['date_range_label'] }}</span>
                        </p>
                        @if (!empty($activeEvent['event_dates']) && count($activeEvent['event_dates']) > 1)
                            <div class="mt-2 flex flex-wrap gap-1">
                                @foreach ($activeEvent['event_dates'] as $d)
                                    <span class="px-1.5 py-0.5 rounded bg-white border border-[#c3c6d1] text-[10px] font-semibold text-[#001e40]">
                                        {{ \Carbon\Carbon::parse($d)->format('M d, Y') }}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="p-4 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                        <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider">Estimated Total Value</p>
                        <p class="text-sm font-extrabold text-[#001e40] mt-1">₱{{ number_format($activeEvent['total_cost'], 2) }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                        <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider">Requesting Office</p>
                        <p class="text-sm font-bold text-[#001e40] mt-1">{{ $activeEvent['office_full'] }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                        <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider">PR Creator</p>
                        <p class="text-sm font-bold text-[#001e40] mt-1">{{ $activeEvent['creator'] }}</p>
                    </div>
                </div>

                <div>
                    <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider mb-1.5">Purpose</p>
                    <p class="text-sm text-[#1a1c1f] bg-[#f9f9fe] border border-[#eeedf2] rounded-xl p-4 leading-relaxed whitespace-pre-line">{{ $activeEvent['purpose'] }}</p>
                </div>

                @if (!empty($activeEvent['items']))
                    <div>
                        <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider mb-2">Line Items ({{ count($activeEvent['items']) }})</p>
                        <div class="border border-[#c3c6d1] rounded-xl overflow-hidden">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-[#eeedf2] border-b border-[#c3c6d1] text-[#001e40] font-bold uppercase text-[10px]">
                                    <tr>
                                        <th class="px-4 py-2.5">Description</th>
                                        <th class="px-4 py-2.5 text-center">Qty</th>
                                        <th class="px-4 py-2.5 text-right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#eeedf2]">
                                    @foreach ($activeEvent['items'] as $item)
                                        <tr>
                                            <td class="px-4 py-2.5 font-medium text-[#1a1c1f]">{{ $item['description'] }}</td>
                                            <td class="px-4 py-2.5 text-center text-[#43474f]">{{ $item['qty'] }} {{ $item['unit'] }}</td>
                                            <td class="px-4 py-2.5 text-right font-bold text-[#001e40]">₱{{ number_format($item['total_cost'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Modal Footer --}}
            <div class="px-6 py-4 border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-end gap-3">
                <button type="button"
                        wire:click="closeEventDetail"
                        class="px-4 py-2 text-xs font-bold text-[#43474f] hover:bg-[#eeedf2] rounded-lg transition-colors">
                    Close
                </button>
                @if (($canReservePo ?? false) && !empty($activeEvent['can_reserve_order']))
                    <x-primary-button type="button"
                                      size="sm"
                                      icon="lock_clock"
                                      wire:click="openReserveOrderModal('{{ $activeEvent['id'] }}')">
                        Reserve {{ $activeEvent['order_document_type'] }}
                    </x-primary-button>
                @endif
                @if ($activeEvent['can_sign_draft'])
                    <a href="{{ route('procurement.review', $activeEvent['id']) }}" wire:navigate
                       class="inline-flex items-center gap-1.5 px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold rounded-lg shadow-sm transition-colors">
                        <x-icon name="rate_review" class="text-[16px]" />
                        Sign & Submit
                    </a>
                @endif
                <a href="{{ route('procurement.review', $activeEvent['id']) }}" wire:navigate
                   class="inline-flex items-center gap-1.5 px-4 py-2 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-colors">
                    <x-icon name="visibility" class="text-[16px]" />
                    View / Review PR
                </a>
                <a href="{{ route($registryRoute, ['search' => $activeEvent['reference']]) }}" wire:navigate
                   class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-[#c3c6d1] hover:border-[#001e40] text-[#001e40] text-xs font-bold rounded-lg transition-colors">
                    <x-icon name="open_in_new" class="text-[16px]" />
                    Open in Registry
                </a>
            </div>
        </div>
    </div>
@endif
</div>
@endteleport
