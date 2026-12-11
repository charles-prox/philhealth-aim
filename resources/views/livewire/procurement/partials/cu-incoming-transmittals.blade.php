<div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">
    {{-- Pending Incoming Transmittals --}}
    <div class="xl:col-span-8 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
            <h3 class="font-bold text-[#001e40] text-lg">Incoming Transmittals from GSU</h3>
            <p class="text-xs text-[#43474f] mt-0.5">Verify the transmittal slip and receive incoming Purchase Requests into Comptrollership Unit processing.</p>
        </div>

        <div class="divide-y divide-[#c3c6d1]">
            @forelse ($incomingTransmittals as $trm)
                <div class="p-6 flex flex-col gap-4 hover:bg-[#f9f9fe] transition-colors">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2.5">
                                <span class="font-mono font-bold text-base text-[#001e40]">{{ $trm->transmittal_number }}</span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">
                                    {{ $trm->folders->count() }} {{ Str::plural('PR', $trm->folders->count()) }}
                                </span>
                            </div>
                            <p class="text-xs text-[#43474f] mt-1">
                                Forwarded by <strong>{{ $trm->forwardedBy?->fullname ?? 'GSU' }}</strong> on {{ $trm->forwarded_at?->format('M d, Y h:i A') }}
                                @if ($trm->remarks)
                                    · <em>"{{ $trm->remarks }}"</em>
                                @endif
                            </p>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <x-icon-button href="{{ route('procurement.transmittal.pdf', $trm->id) }}"
                                           target="_blank"
                                           icon="print"
                                           variant="secondary"
                                           size="sm"
                                           tooltip="View / Print Transmittal" />
                            <x-icon-button wire:click="openReceiveModal('{{ $trm->id }}')"
                                           icon="fact_check"
                                           variant="success"
                                           size="sm"
                                           tooltip="Verify Checklist & Receive" />
                        </div>
                    </div>

                    <div class="border border-[#eeedf2] rounded-xl overflow-hidden bg-white">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="bg-[#eeedf2] text-[#001e40] font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="px-4 py-2">PR Number</th>
                                    <th class="px-4 py-2">Office</th>
                                    <th class="px-4 py-2">Purpose</th>
                                    <th class="px-4 py-2 text-right">Amount</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eeedf2]">
                                @foreach ($trm->folders as $f)
                                    <tr>
                                        <td class="px-4 py-2 font-mono font-bold text-[#001e40]">{{ $f->pr_number ?: $f->tracking_number }}</td>
                                        <td class="px-4 py-2 font-semibold text-[#1a1c1f]">{{ $f->office?->acronym ?? $f->requesting_unit ?? '—' }}</td>
                                        <td class="px-4 py-2 text-[#43474f] max-w-md truncate">{{ $f->overall_purpose ?: '—' }}</td>
                                        <td class="px-4 py-2 text-right font-bold text-[#001e40]">₱{{ number_format($f->prItems->sum('estimated_total_cost'), 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="px-6 py-16 text-center flex flex-col items-center gap-2 text-[#43474f]">
                    <x-icon name="inbox" class="text-[48px] text-[#c3c6d1]" />
                    <p class="font-bold text-[#001e40]">No Incoming Transmittals</p>
                    <p class="text-xs max-w-sm">All transmittals forwarded from GSU Procurement have been received.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- Recently Received Transmittals (Right-Side List) --}}
    <div class="xl:col-span-4 bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
            <div>
                <h3 class="font-bold text-[#001e40] text-base">Received Transmittals Log</h3>
                <p class="text-[11px] text-[#43474f] mt-0.5">Recently received GSU transmittals</p>
            </div>
            @if ($receivedTransmittals->isNotEmpty())
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
                    {{ $receivedTransmittals->count() }}
                </span>
            @endif
        </div>
        <div class="divide-y divide-[#eeedf2] max-h-[540px] overflow-y-auto custom-scrollbar">
            @forelse ($receivedTransmittals as $trm)
                <div class="p-4 hover:bg-[#f4f3f8] transition-colors flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono font-bold text-xs text-[#001e40]">{{ $trm->transmittal_number }}</span>
                            <span class="px-2 py-0.5 rounded-full bg-[#eeedf2] text-[#001e40] text-[10px] font-bold">
                                {{ $trm->folders->count() }} {{ Str::plural('PR', $trm->folders->count()) }}
                            </span>
                        </div>
                        <p class="text-xs font-semibold text-[#1a1c1f] truncate">
                            Received by {{ $trm->receivedBy?->fullname ?? '—' }}
                        </p>
                        <p class="text-[11px] text-[#43474f]">
                            {{ $trm->received_at?->format('M d, Y h:i A') ?? '—' }}
                        </p>
                    </div>
                    <x-icon-button href="{{ route('procurement.transmittal.pdf', $trm->id) }}"
                                   target="_blank"
                                   icon="print"
                                   variant="tertiary"
                                   size="sm"
                                   tooltip="View / Print Transmittal" />
                </div>
            @empty
                <div class="px-6 py-12 text-center flex flex-col items-center gap-2 text-[#43474f]/70">
                    <x-icon name="history" class="text-[36px] text-[#c3c6d1]" />
                    <p class="text-xs font-bold text-[#001e40]">No Received Transmittals Yet</p>
                    <p class="text-[11px]">Received transmittals will appear in this log with reprint access.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
