<?php

use Livewire\Volt\Component;
use App\Models\ApprovalTask;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;

new #[Layout('layouts.app')] class extends Component
{
    public string $activeTab = 'PENDING';
    public string $officeFilter = 'all';

    public function mount()
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId || !\App\Models\SignatoryRegistry::isEmployeeSignatory($employeeId)) {
            abort(403, "Access Denied: You are not registered in the Signatory Matrix.");
        }
    }

    #[Computed]
    public function offices()
    {
        return Office::orderBy('name')->get(['id', 'name', 'acronym']);
    }

    #[Computed]
    public function tasks()
    {
        $query = ApprovalTask::with(['transmittal.forwardedBy', 'receivedByEmployee'])
            ->where('target_employee_id', auth()->user()->employee_id);

        if ($this->activeTab === 'PENDING') {
            $tasks = $query->where('status', 'PENDING')->orderBy('created_at', 'asc')->orderBy('id', 'asc')->get();
        } else {
            $tasks = $query->whereIn('status', ['SIGNED', 'REJECTED'])->orderBy('created_at', 'desc')->orderBy('id', 'desc')->get();
        }

        // Batch-load ProcurementFolder & PurchaseOrder records to avoid N+1 queries
        $folderIds = $tasks
            ->where('document_type', ProcurementFolder::class)
            ->pluck('document_id')
            ->filter()
            ->unique()
            ->values();

        $folders = $folderIds->isNotEmpty()
            ? ProcurementFolder::with(['requestedBy', 'creator.employee', 'office', 'currentSignatory', 'purchaseOrders', 'transmittals', 'prItems'])
                ->withCount('quotations')
                ->whereIn('id', $folderIds)
                ->get()
                ->keyBy('id')
            : collect();

        $poIds = $tasks
            ->where('document_type', PurchaseOrder::class)
            ->pluck('document_id')
            ->filter()
            ->unique()
            ->values();

        $orders = $poIds->isNotEmpty()
            ? PurchaseOrder::with(['folder.requestedBy', 'folder.creator.employee', 'folder.office', 'supplier'])
                ->whereIn('id', $poIds)
                ->get()
                ->keyBy('id')
            : collect();

        $tasks->each(function (ApprovalTask $task) use ($folders, $orders) {
            if ($task->document_type === ProcurementFolder::class) {
                $task->setRelation('resolvedFolder', $folders->get($task->document_id));
                $task->setRelation('resolvedOrder', null);
            } elseif ($task->document_type === PurchaseOrder::class) {
                $order = $orders->get($task->document_id);
                $task->setRelation('resolvedOrder', $order);
                $task->setRelation('resolvedFolder', $order?->folder);
            } else {
                $task->setRelation('resolvedFolder', null);
                $task->setRelation('resolvedOrder', null);
            }
        });

        if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $filterId = (int) $this->officeFilter;
            $selectedOffice = Office::find($filterId);

            $tasks = $tasks->filter(function (ApprovalTask $task) use ($filterId, $selectedOffice) {
                $folder = $task->getRelation('resolvedFolder');
                if ($folder) {
                    return (int) $folder->office_id === $filterId;
                }

                if ($selectedOffice) {
                    $orig = strtolower(trim((string) $task->originating_office));

                    return $orig === strtolower((string) $selectedOffice->name)
                        || ($selectedOffice->acronym && $orig === strtolower((string) $selectedOffice->acronym));
                }

                return false;
            })->values();
        }

        return $tasks->sort(function (ApprovalTask $a, ApprovalTask $b) {
            $resolveDocNo = function (ApprovalTask $t): ?string {
                $order = $t->getRelation('resolvedOrder');
                if ($order instanceof PurchaseOrder) {
                    return $order->po_number ?: $t->tracking_number;
                }

                $folder = $t->getRelation('resolvedFolder');
                if ($folder instanceof ProcurementFolder) {
                    if ($t->document_label === 'Abstract of Canvass (AOC)' && $folder->aoc_number) {
                        return $folder->aoc_number;
                    }
                    if ($t->document_label === 'Agency Procurement Request (APR)' && $folder->apr_number) {
                        return $folder->apr_number;
                    }

                    return $folder->pr_number ?: $t->tracking_number;
                }

                return $t->tracking_number;
            };

            $ka = ProcurementFolder::documentNumberSortKey($resolveDocNo($a), $a->created_at);
            $kb = ProcurementFolder::documentNumberSortKey($resolveDocNo($b), $b->created_at);

            return $kb <=> $ka;
        })->values();
    }

    public function receiveTask(int $taskId, \App\Services\TransmittalService $transmittalService): void
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId) {
            $this->dispatch('toast', type: 'error', message: 'Your account is not linked to an Employee record.');
            return;
        }

        $task = ApprovalTask::where('id', $taskId)
            ->where('target_employee_id', $employeeId)
            ->where('status', 'PENDING')
            ->firstOrFail();

        $transmittalService->receiveApprovalTask($task, $employeeId, auth()->id());

        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('toast', type: 'success', message: "Document {$task->tracking_number} received and logged. You may now open and review it.");
    }

    #[Computed]
    public function stats()
    {
        $empId = auth()->user()->employee_id;
        return [
            'pending'  => ApprovalTask::where('target_employee_id', $empId)->where('status', 'PENDING')->count(),
            'signed'   => ApprovalTask::where('target_employee_id', $empId)->where('status', 'SIGNED')->count(),
            'rejected' => ApprovalTask::where('target_employee_id', $empId)->where('status', 'REJECTED')->count(),
        ];
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Approval Desk')

    {{-- Compact Standard KPI Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 aim-stagger">
        <x-kpi-card
            label="Pending Action"
            :value="number_format($this->stats['pending'])"
            icon="pending_actions"
            color="amber"
        />
        <x-kpi-card
            label="Signed / Approved"
            :value="number_format($this->stats['signed'])"
            icon="verified_user"
            color="emerald"
        />
        <x-kpi-card
            label="Returned / Rejected"
            :value="number_format($this->stats['rejected'])"
            icon="assignment_return"
            color="red"
        />
    </div>

    {{-- Main Document Table --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">Documents for Your Review &amp; Signature</h3>
                <p class="text-xs text-[#43474f] mt-1">Please receive and carefully review each document before signing.</p>
            </div>
            @php
                $approvalOfficeOptions = ['all' => 'All Offices'] + $this->offices->mapWithKeys(fn ($office) => [
                    (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                ])->all();
            @endphp
            <div class="w-full sm:w-60">
                <x-form-select
                    size="sm"
                    icon="apartment"
                    searchable
                    placeholder="All Offices"
                    wire:model.live="officeFilter"
                    :options="$approvalOfficeOptions"
                />
            </div>
        </div>

        <!-- Tabs Selector -->
        <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] px-6 py-2 gap-2 flex-shrink-0">
            <button wire:click="$set('activeTab', 'PENDING')" 
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'PENDING' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="pending_actions" class="text-[16px]" />
                <span>Pending Approvals</span>
                @if($this->stats['pending'] > 0)
                    <span class="bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $this->stats['pending'] }}</span>
                @endif
            </button>
            <button wire:click="$set('activeTab', 'HISTORY')" 
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'HISTORY' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="history" class="text-[16px]" />
                <span>Action History</span>
                @php
                    $historyCount = $this->stats['signed'] + $this->stats['rejected'];
                @endphp
                @if($historyCount > 0)
                    <span class="bg-[#c3c6d1] text-[#43474f] text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $historyCount }}</span>
                @endif
            </button>
        </div>

        <x-skeleton variant="table" :rows="5" :cols="8" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="activeTab, officeFilter" />
        <div wire:loading.remove wire:target="activeTab, officeFilter" class="overflow-x-auto custom-scrollbar">
            <table class="w-full border-collapse text-left bg-white">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">Document Type</th>
                        <th class="p-table-cell-padding">Document No.</th>
                        <th class="p-table-cell-padding">End-User / Office</th>
                        <th class="p-table-cell-padding text-right">Total Amount</th>
                        <th class="p-table-cell-padding">Transmittal &amp; Receipt</th>
                        <th class="p-table-cell-padding">Date Forwarded</th>
                        <th class="p-table-cell-padding">Status</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse($this->tasks as $task)
                        @php
                            $resolvedFolder = $task->getRelation('resolvedFolder');
                            $resolvedOrder = $task->getRelation('resolvedOrder');
                            $endUserText = $resolvedOrder?->supplier?->name ?? ($resolvedFolder?->end_user_name ?? '—');
                            $officeSubtext = $resolvedOrder
                                ? ('PR: ' . ($resolvedFolder?->pr_number ?: $resolvedFolder?->tracking_number) . ' · ' . ($resolvedFolder?->office_display_label ?? $task->originating_office ?? '—'))
                                : ($resolvedFolder?->office_display_label ?? $task->originating_office ?? '—');
                            $docAmount = $resolvedOrder
                                ? (float) $resolvedOrder->total_amount
                                : (float) ($resolvedFolder?->prItems?->sum('estimated_total_cost') ?? 0);
                            $docDisplayNo = $resolvedOrder?->po_number
                                ?: ($task->document_label === 'Abstract of Canvass (AOC)' && $resolvedFolder?->aoc_number
                                    ? $resolvedFolder->aoc_number
                                    : ($resolvedFolder?->pr_number ?: $task->tracking_number));
                        @endphp
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding font-bold text-[#001e40]">{{ $task->document_label }}</td>
                            <td class="p-table-cell-padding font-mono font-bold text-[#1a1c1f]">{{ $docDisplayNo }}</td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $endUserText }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $officeSubtext }}</div>
                            </td>
                            <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                {{ $docAmount > 0 ? '₱' . number_format($docAmount, 2) : '—' }}
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="flex flex-col gap-1">
                                    @if($task->transmittal)
                                        <span class="font-mono text-[11px] font-bold text-[#001e40]">{{ $task->transmittal->transmittal_number }}</span>
                                    @endif
                                    @if($task->isReceived())
                                        <span class="inline-flex items-center gap-1 w-fit px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                            Received {{ $task->received_at->format('M d, h:i A') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 w-fit px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                            Pending Receipt
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="p-table-cell-padding text-xs text-[#43474f]/70">{{ $task->created_at->format('M d, Y h:i A') }}</td>
                            <td class="p-table-cell-padding">
                                @if($resolvedOrder)
                                    <x-status-badges :badges="[$resolvedOrder->routing_status_badge]" />
                                @elseif($resolvedFolder)
                                    @if($activeTab === 'HISTORY')
                                        @php
                                            $taskBadges = $resolvedFolder->status_badges;
                                            if ($resolvedFolder->desk_aging) {
                                                $taskBadges[] = $resolvedFolder->desk_aging;
                                            }
                                            array_unshift($taskBadges, [
                                                'doc' => null,
                                                'label' => $task->status === 'SIGNED' ? 'Signed' : 'Rejected',
                                                'icon' => $task->status === 'SIGNED' ? 'check_circle' : 'cancel',
                                                'tone' => $task->status === 'SIGNED' ? 'emerald' : 'red',
                                                'tooltip_title' => $task->status === 'SIGNED' ? 'Action Taken: Signed / Approved' : 'Action Taken: Returned / Rejected',
                                                'tooltip_detail' => 'Your review task on this document was marked ' . $task->status . '.',
                                                'tooltip_meta' => $task->updated_at?->format('M d, Y h:i A'),
                                            ]);
                                        @endphp
                                        <x-status-badges :badges="$taskBadges" />
                                    @else
                                        <x-status-badges :folder="$resolvedFolder" />
                                    @endif
                                @else
                                    <x-status-badges :badges="[[
                                        'doc' => null,
                                        'label' => ucfirst(strtolower((string) $task->status)),
                                        'icon' => $task->status === 'SIGNED' ? 'check_circle' : ($task->status === 'REJECTED' ? 'cancel' : 'pending_actions'),
                                        'tone' => $task->status === 'SIGNED' ? 'emerald' : ($task->status === 'REJECTED' ? 'red' : 'amber'),
                                        'tooltip_title' => 'Task Status: ' . $task->status,
                                        'tooltip_detail' => $task->document_label,
                                        'tooltip_meta' => $task->tracking_number,
                                    ]]" />
                                @endif
                            </td>
                            <td class="p-table-cell-padding text-right">
                                <div class="flex items-center justify-end gap-1">
                                    @if($task->transmittal)
                                        <x-icon-button href="{{ route('procurement.transmittal.pdf', $task->transmittal->id) }}"
                                                       target="_blank"
                                                       icon="print"
                                                       variant="tertiary"
                                                       size="sm"
                                                       tooltip="Print Transmittal Slip" />
                                    @endif

                                    @if($activeTab === 'PENDING' && !$task->isReceived())
                                        <x-icon-button href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                                                       wire:navigate
                                                       icon="move_to_inbox"
                                                       variant="secondary"
                                                       size="sm"
                                                       tooltip="Receive on Transmittals Page First" />
                                    @else
                                        <x-icon-button href="{{ route('admin.document-workspace', $task->id) }}"
                                                       wire:navigate
                                                       :icon="$activeTab === 'PENDING' ? 'draw' : 'visibility'"
                                                       variant="primary"
                                                       size="sm"
                                                       :tooltip="$activeTab === 'PENDING' ? 'Review & Sign' : 'View Record'" />
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="p-16 text-center text-[#43474f]/60 italic">
                                <div class="flex flex-col items-center gap-3">
                                    <x-icon :name="$activeTab === 'PENDING' ? 'task_alt' : 'history'" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">
                                        {{ $activeTab === 'PENDING' ? 'No Pending Approvals' : 'No History Found' }}
                                    </p>
                                    <p class="text-xs">
                                        {{ $activeTab === 'PENDING' 
                                            ? 'All documents have been processed. Enjoy your empty inbox!' 
                                            : 'You have not processed any approval tasks in this cycle yet.' }}
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
