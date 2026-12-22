<?php

namespace App\Livewire\Procurement;

use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Services\PoRoutingService;
use App\Services\SignatoryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PoReviewWorkspace extends Component
{
    public PurchaseOrder $po;

    public int $activeTab = 0;

    public int $pdfRefreshKey = 0;

    // Review Checklist & Metadata before Finalizing
    public string $poDate = '';

    public string $philgepsAwardRef = '';

    public string $remarks = '';

    public bool $checkAbcApproved = false;

    public bool $checkPhilgepsAwardNotice = false;

    public bool $checkApprovedPr = false;

    // Major Revision (Amend AOC) & Cancellation Modals
    public bool $showAmendAocModal = false;

    public string $amendReason = '';

    public bool $showCancelOrderModal = false;

    public string $cancelReason = '';

    public function mount(string $poId, PoRoutingService $routing): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        $this->po = PurchaseOrder::with([
            'folder.office.parent',
            'folder.prItems',
            'folder.quotations.supplier',
            'folder.quotations.items',
            'folder.attachments',
            'folder.logs.actor',
            'folder.revisions.actor',
            'supplier',
            'generatedBy',
        ])->findOrFail($poId);

        if (!$this->canUserViewOrder($this->po)) {
            abort(403, 'Unauthorized access to this Purchase / Job Order review workspace.');
        }

        $folder = $this->po->folder;
        $orderType = strtoupper((string) ($this->po->order_type ?: 'PO'));
        $targetName = "{$orderType}_{$this->po->po_number}.pdf";
        $disk = Storage::disk('secure_procurement');

        if (
            $this->po->isIssued()
            && (
                !$this->po->pdf_path
                || !$disk->exists($this->po->pdf_path)
                || !$folder->attachments->contains(fn ($a) => $a->original_name === $targetName)
            )
        ) {
            $routing->regeneratePoPdf($this->po);
            $this->po->refresh();
            $this->po->load('folder.attachments');
        }

        $this->poDate = $this->po->po_date?->toDateString() ?: now('Asia/Manila')->toDateString();
        $this->philgepsAwardRef = (string) ($this->po->philgeps_award_reference_number ?: ($folder->philgeps_award_reference_number ?? ''));
        $this->remarks = (string) ($this->po->remarks ?? '');

        $checklist = is_array($this->po->pre_checklist) ? $this->po->pre_checklist : [];
        $this->checkAbcApproved = !empty($checklist['abc_approved']);
        $this->checkPhilgepsAwardNotice = !empty($checklist['philgeps_award_notice']);
        $this->checkApprovedPr = !empty($checklist['approved_pr']);

        // Auto-select this PO/JO's PDF tab by default
        $preferredType = $orderType === 'JO' ? 'SYSTEM_JO' : 'SYSTEM_PO';
        foreach ($this->reviewAttachments as $idx => $attach) {
            if ($attach->attachment_type === $preferredType && $attach->original_name === $targetName) {
                $this->activeTab = $idx;
                break;
            }
        }
    }

    public function canUserViewOrder(PurchaseOrder $po): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }

        $gsuHeadId = SignatoryService::getGsuHeadSignatory();
        $hasRegionalSlot = $user->employee_id && SignatoryRegistry::whereNull('office_id')
            ->get()
            ->contains(fn ($reg) => (int) $reg->getActiveSignatoryId() === (int) $user->employee_id);

        if ($user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Regional Canvasser',
            'CU Admin Officer',
            'Budget Officer',
            'MSD Head',
            'Regional Vice President',
            'Admin Head',
            'Auditor',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
        ]) || ($gsuHeadId && (int) $user->employee_id === (int) $gsuHeadId) || $hasRegionalSlot) {
            return true;
        }

        $folder = $po->folder;
        if (!$folder) {
            return false;
        }

        $userOfficeId = $user->office_id ?: $user->employee?->office_id;
        if ($userOfficeId && (int) $folder->office_id === (int) $userOfficeId) {
            return true;
        }

        return (int) $folder->created_by_id === (int) $user->id;
    }

    public function canManageOrder(): bool
    {
        return (bool) auth()->user()?->hasRole('Procurement Officer');
    }

    #[Computed]
    public function requiresPhilgepsAward(): bool
    {
        return round((float) $this->po->total_amount, 2) >= 50000.0;
    }

    #[Computed]
    public function reviewAttachments()
    {
        $folder = $this->po->folder;
        if (!$folder) {
            return collect();
        }

        $orderType = strtoupper((string) ($this->po->order_type ?: 'PO'));
        $targetName = "{$orderType}_{$this->po->po_number}.pdf";

        return $folder->attachments
            ->reject(function ($attach) use ($targetName) {
                if ($attach->attachment_type === 'SYSTEM_RFQ') {
                    return true;
                }
                if (in_array($attach->attachment_type, ['SYSTEM_PO', 'SYSTEM_JO'], true) && $attach->original_name !== $targetName) {
                    return true;
                }

                return false;
            })
            ->sortBy(fn ($attach) => match ($attach->attachment_type) {
                'SYSTEM_PO', 'SYSTEM_JO' => 0,
                'SYSTEM_AOC' => 1,
                'SYSTEM_PR' => 2,
                'SYSTEM_ABC' => 3,
                'RFQ_SCAN' => 4,
                default => 5,
            })
            ->values();
    }

    public function finalizeOrder(PoRoutingService $routing): void
    {
        if (!$this->canManageOrder()) {
            abort(403, 'Only the Procurement Officer or System Admin may finalize a PO/JO.');
        }

        if (!$this->po->isPendingFinalization()) {
            session()->flash('error', 'This order is already finalized or not eligible for finalization.');

            return;
        }

        $rules = [
            'poDate' => 'required|date',
            'checkAbcApproved' => 'accepted',
            'checkApprovedPr' => 'accepted',
        ];

        if ($this->requiresPhilgepsAward) {
            $rules['philgepsAwardRef'] = 'required|string|max:100';
            $rules['checkPhilgepsAwardNotice'] = 'accepted';
        }

        $this->validate($rules, [
            'poDate.required' => 'Order Date is required.',
            'checkAbcApproved.accepted' => 'You must verify the Approved ABC on the checklist.',
            'checkApprovedPr.accepted' => 'You must verify the Approved Purchase Request (PR).',
            'philgepsAwardRef.required' => 'MPhilGEPS Bid Award Notice Reference No. is required for orders ₱50,000.00 and above.',
            'checkPhilgepsAwardNotice.accepted' => 'You must verify the printed MPhilGEPS Bid Award Notice for orders ≥ ₱50,000.00.',
        ]);

        $folder = $this->po->folder;
        if ($folder && $folder->event_start_date) {
            $parsedPoDate = Carbon::parse($this->poDate, 'Asia/Manila')->startOfDay();
            $eventDate = $folder->event_start_date->copy()->timezone('Asia/Manila')->startOfDay();
            if ($parsedPoDate->gt($eventDate)) {
                $this->addError('poDate', "Order Date ({$parsedPoDate->format('M d, Y')}) cannot be past the PR's event date ({$eventDate->format('M d, Y')}).");

                return;
            }
        }

        $actorEmpId = auth()->user()->employee_id ?: $this->po->generated_by_id;
        $orderType = strtoupper((string) ($this->po->order_type ?: 'PO'));

        $updatedPo = DB::transaction(function () use ($actorEmpId, $orderType) {
            $lockedPo = PurchaseOrder::lockForUpdate()->with('folder.purchaseOrders')->findOrFail($this->po->id);
            $lockedFolder = $lockedPo->folder;

            if ($this->requiresPhilgepsAward && trim($this->philgepsAwardRef) !== '' && $lockedFolder) {
                $folderUpdates = ['philgeps_award_reference_number' => trim($this->philgepsAwardRef)];
                if (is_null($lockedFolder->philgeps_awarded_at)) {
                    $folderUpdates['philgeps_awarded_at'] = now();
                }
                $lockedFolder->update($folderUpdates);
            }

            $lockedPo->update([
                'po_date' => $this->poDate,
                'philgeps_award_reference_number' => $this->requiresPhilgepsAward ? trim($this->philgepsAwardRef) : null,
                'remarks' => trim($this->remarks) !== '' ? trim($this->remarks) : null,
                'pre_checklist' => [
                    'abc_approved' => (bool) $this->checkAbcApproved,
                    'approved_pr' => (bool) $this->checkApprovedPr,
                    'philgeps_award_notice' => (bool) ($this->requiresPhilgepsAward && $this->checkPhilgepsAwardNotice),
                    'checked_at' => now()->toIso8601String(),
                    'checked_by_id' => $actorEmpId,
                ],
                'routing_status' => 'PO_CREATED',
                'generated_by_id' => $actorEmpId ?: $lockedPo->generated_by_id,
            ]);

            if ($lockedFolder) {
                $awards = $lockedFolder->winningSupplierAwards();
                $issuedOrders = $lockedFolder->purchaseOrders()->where('status', 'ISSUED')->get();
                $allFinalized = $awards->keys()->every(function ($supId) use ($issuedOrders) {
                    $match = $issuedOrders->first(fn ($o) => (string) $o->supplier_id === (string) $supId);

                    return $match && !$match->isPendingFinalization();
                });

                if ($allFinalized) {
                    $lockedFolder->update(['status' => 'PO_RELEASED']);
                }

                ProcurementLog::create([
                    'procurement_folder_id' => $lockedFolder->id,
                    'action' => ($orderType === 'JO' ? 'JO' : 'PO') . '_FINALIZED',
                    'actor_id' => $actorEmpId,
                    'remarks' => ($orderType === 'JO' ? 'Job Order' : 'Purchase Order')
                        . " ({$lockedPo->po_number}) verified against checklist and finalized for {$lockedPo->supplier?->name}. Ready to forward to CU Admin Officer via Transmittals.",
                    'created_at' => now(),
                ]);
            }

            return $lockedPo->fresh();
        });

        $routing->regeneratePoPdf($updatedPo);
        $this->po = $updatedPo->fresh([
            'folder.office.parent',
            'folder.prItems',
            'folder.quotations.supplier',
            'folder.quotations.items',
            'folder.attachments',
            'folder.logs.actor',
            'folder.revisions.actor',
            'supplier',
            'generatedBy',
        ]);
        $this->pdfRefreshKey++;
        unset($this->reviewAttachments);
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('toast', type: 'success', message: "{$orderType} {$this->po->po_number} finalized! Ready to forward to CU Admin Officer via Transmittals.");
    }

    public function openAmendAocModal(): void
    {
        if (!$this->canManageOrder() || $this->po->isPoApprovedForDelivery()) {
            return;
        }

        $this->resetValidation();
        $this->amendReason = '';
        $this->showAmendAocModal = true;
    }

    public function confirmAmendAoc()
    {
        if (!$this->canManageOrder()) {
            abort(403);
        }

        if ($this->po->isPoApprovedForDelivery()) {
            $this->addError('amendReason', 'Orders already approved by the RVP cannot trigger an AOC amendment.');

            return;
        }

        $this->validate([
            'amendReason' => 'required|string|min:5|max:500',
        ], [
            'amendReason.required' => 'Please enter a brief explanation for returning to AOC & RFQ revision.',
        ]);

        $folder = $this->po->folder;
        $actorEmpId = auth()->user()->employee_id;

        DB::transaction(function () use ($folder, $actorEmpId): void {
            $lockedFolder = ProcurementFolder::lockForUpdate()->with('purchaseOrders')->findOrFail($folder->id);
            $prevAoc = $lockedFolder->aoc_number ?: 'AOC';

            foreach ($lockedFolder->purchaseOrders as $poItem) {
                if ($poItem->isIssued() && !$poItem->isPoApprovedForDelivery()) {
                    $poItem->update([
                        'status' => 'CANCELLED',
                        'routing_status' => 'CANCELLED',
                        'cancelled_at' => now(),
                        'cancelled_by_id' => $actorEmpId,
                        'cancellation_reason' => 'Major Revision (AOC Amendment requested from PO Review): ' . trim($this->amendReason),
                    ]);
                }
            }

            $lockedFolder->update([
                'aoc_signed_at' => null,
                'aoc_signed_by_id' => null,
                'aoc_gsu_signed_at' => null,
                'aoc_gsu_signed_by_id' => null,
                'aoc_ass_signed_at' => null,
                'aoc_ass_signed_by_id' => null,
                'aoc_returned_to_procurement_at' => null,
                'current_signatory_id' => null,
                'status' => 'FOR_AOC',
                'rfq_status' => 'RETURNED_FOR_RFQ_REVISION',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $lockedFolder->id,
                'action' => 'AOC_AMENDED',
                'actor_id' => $actorEmpId,
                'remarks' => "Major Revision initiated from {$this->po->order_type} {$this->po->po_number}: AOC ({$prevAoc}) unlocked — " . trim($this->amendReason) . '. Re-signing and GSU Head → ASS Head re-approval required.',
                'created_at' => now(),
            ]);
        });

        session()->flash('status', 'AOC unlocked for Major Revision. Update supplier RFQs / awards and re-submit the AOC.');

        return $this->redirectRoute('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'rfqs'], navigate: true);
    }

    public function openCancelOrderModal(): void
    {
        if (!$this->canManageOrder() || $this->po->isCancelled() || $this->po->isPoApprovedForDelivery()) {
            return;
        }

        $this->resetValidation();
        $this->cancelReason = '';
        $this->showCancelOrderModal = true;
    }

    public function confirmCancelOrder(PoRoutingService $routing): void
    {
        if (!$this->canManageOrder()) {
            abort(403);
        }

        $this->validate([
            'cancelReason' => 'required|string|min:5|max:500',
        ], [
            'cancelReason.required' => 'Please state the reason for cancelling this order.',
        ]);

        $actorEmpId = auth()->user()->employee_id ?: ($this->po->generated_by_id ?? 0);
        $routing->returnForMajorRevision($this->po, (int) $actorEmpId, trim($this->cancelReason), 'PERMANENT');

        $this->showCancelOrderModal = false;
        $this->cancelReason = '';
        $this->po = $this->po->fresh([
            'folder.office.parent',
            'folder.prItems',
            'folder.quotations.supplier',
            'folder.quotations.items',
            'folder.attachments',
            'folder.logs.actor',
            'folder.revisions.actor',
            'supplier',
            'generatedBy',
        ]);
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('toast', type: 'warning', message: "{$this->po->order_type} {$this->po->po_number} permanently cancelled.");
    }

    public function render()
    {
        $orderType = strtoupper((string) ($this->po->order_type ?: 'PO'));

        return view('livewire.procurement.po-review-workspace', [
            'folder' => $this->po->folder,
            'orderType' => $orderType,
            'docLabel' => $orderType === 'JO' ? 'Job Order' : 'Purchase Order',
            'canManage' => $this->canManageOrder(),
            'canFinalize' => $this->canManageOrder() && $this->po->isPendingFinalization(),
            'canReviseOrCancel' => $this->canManageOrder() && !$this->po->isCancelled() && !$this->po->isPoApprovedForDelivery(),
            'backRoute' => $orderType === 'JO' ? route('procurement.job-orders') : route('procurement.purchase-orders'),
        ]);
    }
}
