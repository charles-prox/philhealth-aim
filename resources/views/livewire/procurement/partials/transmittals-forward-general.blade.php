{{-- General Document Transmittal Table & Recipient Controls --}}
<div class="overflow-x-auto custom-scrollbar max-h-[340px] overflow-y-auto">
    <table class="w-full text-left border-collapse">
        <thead class="sticky top-0 z-10">
            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                <th class="p-table-cell-padding w-10 text-center">
                    <input type="checkbox" wire:click="toggleSelectAllDocuments"
                           @checked($eligibleDocuments->isNotEmpty() && count($selectedDocuments) === $eligibleDocuments->count())
                           class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                </th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR / Tracking No.</th>
                @if ($showEndUserColumn ?? false)
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                @endif
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
            @forelse ($eligibleDocuments as $doc)
                <tr class="hover:bg-[#f4f3f8] transition-colors">
                    <td class="p-table-cell-padding text-center">
                        <input type="checkbox" wire:model.live="selectedDocuments" value="{{ $doc->id }}"
                               class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                    </td>
                    <td class="p-table-cell-padding">
                        <div class="font-mono font-bold text-[#001e40]">{{ $doc->pr_number ?: $doc->tracking_number }}</div>
                        @if ($doc->pr_number)
                            <div class="font-mono text-[11px] text-[#43474f]">{{ $doc->tracking_number }}</div>
                        @endif
                    </td>
                    @if ($showEndUserColumn ?? false)
                        <td class="p-table-cell-padding">
                            <div class="font-bold text-[#001e40] leading-snug">{{ $doc->end_user_name }}</div>
                            <div class="text-[11px] text-[#43474f] mt-0.5">{{ $doc->office_display_label }}</div>
                        </td>
                    @endif
                    <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $doc->overall_purpose ?: '—' }}</td>
                    <td class="p-table-cell-padding">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#eeedf2] text-[#001e40]">{{ $doc->status_label }}</span>
                        @if ($doc->status_subtext)
                            <div class="text-[10px] text-[#43474f] mt-1 leading-tight">{{ $doc->status_subtext }}</div>
                        @endif
                    </td>
                    <td class="p-table-cell-padding text-right font-bold text-[#001e40]">₱{{ number_format($doc->prItems->sum('estimated_total_cost'), 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ ($showEndUserColumn ?? false) ? 6 : 5 }}" class="px-6 py-12 text-center text-xs text-[#43474f]">No eligible documents found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

<div class="p-gutter border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col gap-4">
    @error('selectedDocuments') <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Forward To</label>
            <div class="inline-flex p-1 bg-[#eeedf2] border border-[#c3c6d1] rounded-lg w-full">
                <button type="button" wire:click="$set('recipientMode', 'employee')"
                        class="flex-1 py-1.5 text-xs font-bold rounded-md {{ $recipientMode === 'employee' ? 'bg-[#001e40] text-white' : 'text-[#43474f]' }}">
                    Officer / Employee
                </button>
                <button type="button" wire:click="$set('recipientMode', 'office')"
                        class="flex-1 py-1.5 text-xs font-bold rounded-md {{ $recipientMode === 'office' ? 'bg-[#001e40] text-white' : 'text-[#43474f]' }}">
                    Office / Unit
                </button>
            </div>
        </div>
        <div>
            @if ($recipientMode === 'employee')
                @php
                    $receivingEmpOptions = $employees->mapWithKeys(fn ($emp) => [
                        (string) $emp->id => $emp->office_division ? "{$emp->fullname} — {$emp->office_division}" : $emp->fullname,
                    ])->all();
                @endphp
                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Receiving Officer <span class="text-[#ba1a1a]">*</span></label>
                <x-form-select
                    size="sm"
                    icon="person"
                    searchable
                    placeholder="Select receiving officer..."
                    wire:model="toEmployeeId"
                    :options="$receivingEmpOptions"
                    :error="$errors->first('toEmployeeId')"
                />
            @else
                @php
                    $receivingOfficeOptions = $offices->mapWithKeys(fn ($office) => [
                        (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                    ])->all();
                @endphp
                <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Receiving Office <span class="text-[#ba1a1a]">*</span></label>
                <x-form-select
                    size="sm"
                    icon="apartment"
                    searchable
                    placeholder="Select receiving office..."
                    wire:model="toOfficeId"
                    :options="$receivingOfficeOptions"
                    :error="$errors->first('toOfficeId')"
                />
            @endif
        </div>
        <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Remarks</label>
            <input type="text" wire:model="forwardRemarks" placeholder="Optional forwarding note..."
                   class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"/>
        </div>
    </div>
    <div class="flex justify-end">
        <button type="button"
                @disabled(empty($selectedDocuments))
                @click="$dispatch('confirm', {
                    title: 'Create Transmittal & Forward?',
                    message: 'Generate an official Transmittal Slip for ' + {{ count($selectedDocuments) }} + ' selected document(s)? Please print 2 copies so the receiving officer can sign both (1 copy for the receiving officer and 1 copy for the forwarding officer).',
                    type: 'info',
                    icon: 'send',
                    confirmLabel: 'Create & Forward',
                    onConfirm: () => $wire.forwardSelected()
                })"
                class="inline-flex items-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
            <x-icon name="send" class="text-[18px]" />
            <span>Create Transmittal &amp; Forward ({{ count($selectedDocuments) }})</span>
        </button>
    </div>
</div>
