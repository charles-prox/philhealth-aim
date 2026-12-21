{{-- Audit Timeline Log --}}
@php
    $docForAging = $task->document instanceof \App\Models\ProcurementFolder
        ? $task->document
        : ($task->document instanceof \App\Models\PurchaseOrder ? $task->document->folder : null);
    $timelineAging = $docForAging
        ? \App\Services\DocumentAgingService::buildAuditTrailAging($docForAging)
        : ['total_working_days' => 0, 'longest_stage' => null, 'log_deltas' => []];
@endphp
<div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-4">
    <div class="flex items-center justify-between gap-2 border-b border-[#eeedf2] pb-2">
        <h3 class="font-bold text-sm text-[#001e40]">Document Audit Timeline</h3>
        @if($docForAging)
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#eeedf2] text-[#001e40]">
                <x-icon name="schedule" class="text-[12px]" />
                <span>Total {{ $timelineAging['total_working_days'] }}d</span>
            </span>
        @endif
    </div>
    <div class="space-y-4">
        @forelse($task->document->logs as $log)
            @php
                $delta = $timelineAging['log_deltas'][$log->id] ?? null;
                $deltaClass = match ($delta['tone'] ?? 'slate') {
                    'red' => 'bg-red-50 text-red-700 border-red-200',
                    'amber' => 'bg-amber-50 text-amber-800 border-amber-200',
                    default => 'bg-[#eeedf2] text-[#43474f] border-[#c3c6d1]',
                };
            @endphp
            <div class="flex items-start gap-3 text-xs">
                <div class="mt-0.5">
                    <x-icon name="history" class="text-[16px] text-[#43474f]" />
                </div>
                <div class="flex-1">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <p class="font-bold text-[#1a1c1f]">
                            {{ $log->action_label }}
                            <span class="font-medium text-[#43474f]">by {{ $log->actor?->fullname ?? 'System' }}</span>
                        </p>
                        @if($delta)
                            <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded-full text-[9px] font-bold border {{ $deltaClass }}">
                                <x-icon name="timer" class="text-[10px]" />
                                <span>+{{ $delta['duration'] }}</span>
                            </span>
                        @endif
                    </div>
                    @if($log->remarks)
                        <p class="text-[#43474f] italic mt-0.5">"{{ $log->remarks }}"</p>
                    @endif
                    <span class="text-[9px] text-[#43474f]/60">{{ $log->created_at?->format('M d, Y h:i A') }}</span>
                </div>
            </div>
        @empty
            <p class="text-xs text-[#43474f]/60 italic">No historical timeline records found.</p>
        @endforelse
    </div>
</div>
