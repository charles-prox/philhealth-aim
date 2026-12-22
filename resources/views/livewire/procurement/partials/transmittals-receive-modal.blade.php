{{-- Interactive Receive Transmittal Checklist Modal --}}
@teleport('body')
<div>
@if ($showReceiveModal && $receivingTransmittal)
    @php
        $pendingItems = $receivingTransmittal->items->filter(fn ($item) => !$item->isReceived());
        $allPendingChecked = $pendingItems->isNotEmpty() && count($checkedReceiveFolders) === $pendingItems->count();
    @endphp
    <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
         wire:click.self="closeReceiveModal"
         @keydown.escape.window="$wire.closeReceiveModal()">
        <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-2xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[90vh] aim-scale-in">
            {{-- Header --}}
            <div class="p-5 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-[#001e40] flex items-center gap-2">
                        <x-icon name="fact_check" class="text-[22px]" />
                        <span>Receive Transmittal · {{ $receivingTransmittal->transmittal_number }}</span>
                    </h3>
                    <p class="text-xs text-[#43474f] mt-0.5">
                        From <strong>{{ $receivingTransmittal->from_office }}</strong> ({{ $receivingTransmittal->forwardedBy?->fullname ?? '—' }}) · {{ $receivingTransmittal->forwarded_at?->format('M d, Y h:i A') }}
                    </p>
                </div>
                <button type="button" wire:click="closeReceiveModal" class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f]">
                    <x-icon name="close" class="text-[20px]" />
                </button>
            </div>

            {{-- Body --}}
            <div class="p-5 overflow-y-auto custom-scrollbar space-y-4">
                <div class="p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-[#001e40] leading-relaxed">
                    Check <strong>only the documents</strong> whose physical copies you actually received. Unchecked documents will remain pending so you can receive them later when delivered. Sign both printed copies of the Transmittal Slip for the received items.
                </div>

                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#43474f]">
                        Documents Listed ({{ $receivingTransmittal->items->count() }})
                    </span>
                    @if ($pendingItems->isNotEmpty())
                        <button type="button" wire:click="toggleSelectAllReceiveItems"
                                class="text-xs font-bold text-[#001e40] hover:underline">
                            {{ $allPendingChecked ? 'Uncheck All' : 'Check All Pending (' . $pendingItems->count() . ')' }}
                        </button>
                    @endif
                </div>

                <div class="space-y-2">
                    @foreach ($receivingTransmittal->items as $item)
                        @php
                            $doc = $item->folder;
                            $docType = $item->resolved_document_type;
                            $docRef = $item->document_reference;
                            $docAmt = $item->document_amount;
                        @endphp
                        @if ($item->isReceived())
                            <div class="flex items-start gap-3 p-3 rounded-xl border border-emerald-200 bg-emerald-50/50 opacity-80">
                                <x-icon name="check_circle" class="text-emerald-700 text-[20px] mt-0.5" />
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="px-1.5 py-0.5 rounded bg-white border border-emerald-200 text-[9px] font-extrabold text-[#001e40]">{{ $docType }}</span>
                                            <span class="font-mono font-bold text-xs text-[#001e40]">{{ $docRef }}</span>
                                        </div>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-100 text-emerald-800">
                                            Received {{ $item->received_at?->format('M d, h:i A') }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-[#43474f] truncate mt-0.5">{{ $item->purchaseOrder?->supplier?->name ? "{$item->purchaseOrder->supplier->name} · " : '' }}{{ $doc?->overall_purpose ?: '—' }}</p>
                                </div>
                            </div>
                        @else
                            @php
                                $itemKey = (string) $item->id;
                                $isChecked = in_array($itemKey, $checkedReceiveFolders, true) || in_array((string) $item->procurement_folder_id, $checkedReceiveFolders, true);
                            @endphp
                            <label class="flex items-start gap-3 p-3 rounded-xl border cursor-pointer transition-all {{ $isChecked ? 'bg-blue-50/60 border-[#001e40]' : 'bg-white border-[#c3c6d1] hover:border-[#001e40]' }}">
                                <input type="checkbox" wire:model.live="checkedReceiveFolders" value="{{ $itemKey }}"
                                       class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="px-1.5 py-0.5 rounded bg-[#eeedf2] text-[9px] font-extrabold text-[#001e40]">{{ $docType }}</span>
                                            <span class="font-mono font-bold text-xs text-[#001e40]">{{ $docRef }}</span>
                                        </div>
                                        <span class="text-xs font-bold text-[#001e40] font-mono">₱{{ number_format($docAmt, 2) }}</span>
                                    </div>
                                    <p class="text-xs text-[#43474f] truncate mt-0.5">{{ $item->purchaseOrder?->supplier?->name ? "{$item->purchaseOrder->supplier->name} · " : '' }}{{ $doc?->overall_purpose ?: '—' }}</p>
                                    <p class="text-[11px] text-[#43474f]/80 mt-0.5">{{ $doc?->office?->acronym ?? $doc?->requesting_unit ?? '—' }}</p>
                                </div>
                            </label>
                        @endif
                    @endforeach
                </div>

                @error('checkedReceiveFolders')
                    <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p>
                @enderror

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Receiving Remarks (Optional)</label>
                    <input type="text" wire:model="receiveRemarks" placeholder="e.g., Received complete attachments, or note any missing document..."
                           class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"/>
                </div>
            </div>

            {{-- Footer --}}
            <div class="p-4 border-t border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-end gap-3">
                <button type="button" wire:click="closeReceiveModal"
                        class="px-4 py-2 text-xs font-bold text-[#43474f] hover:bg-[#eeedf2] rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="button" wire:click="confirmReceiveSelected" wire:loading.attr="disabled"
                        @disabled(empty($checkedReceiveFolders))
                        class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003272] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                    <x-icon name="mark_email_read" class="text-[18px]" />
                    <span>Confirm Receipt ({{ count($checkedReceiveFolders) }} of {{ $pendingItems->count() }})</span>
                </button>
            </div>
        </div>
    </div>
@endif
</div>
@endteleport
