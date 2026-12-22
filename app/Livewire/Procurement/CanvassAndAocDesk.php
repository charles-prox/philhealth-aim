<?php

namespace App\Livewire\Procurement;

use App\Models\Office;
use App\Models\ProcurementFolder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class CanvassAndAocDesk extends Component
{
    #[Url(as: 'tab')]
    public string $activeTab = 'PENDING';

    public string $officeFilter = 'all';

    public ?string $viewingRfqFolderId = null;

    public function openRfqSummaryModal(string $folderId): void
    {
        $this->viewingRfqFolderId = $folderId;
    }

    public function closeRfqSummaryModal(): void
    {
        $this->viewingRfqFolderId = null;
    }

    public function generateOrdersFromAoc(string $folderId, \App\Services\PoRoutingService $routing)
    {
        if (!auth()->user()?->hasAnyRole(['Procurement Officer', 'System Admin'])) {
            abort(403);
        }

        $folder = ProcurementFolder::findOrFail($folderId);
        $orders = $routing->autoGenerateOrdersFromApprovedAoc($folder, auth()->user()?->employee_id);
        $first = $orders->first();

        if ($first) {
            return $this->redirectRoute('procurement.po.review', ['poId' => $first->id], navigate: true);
        }
    }

    public function mount(): void
    {
        $user = auth()->user();

        if (!$user || !$user->canBuildAoc()) {
            abort(403, 'Access Denied: Only the Regional Canvasser or System Admin may access the Canvassing & AOC Desk.');
        }

        if (!in_array($this->activeTab, ['PENDING', 'FINALIZED'], true)) {
            $this->activeTab = 'PENDING';
        }
    }

    public function render()
    {
        $tab = $this->activeTab === 'FINALIZED' ? 'FINALIZED' : 'PENDING';
        $officeId = ($this->officeFilter !== 'all' && $this->officeFilter !== '') ? (int) $this->officeFilter : null;

        $excludedPendingStatuses = [
            'DRAFT',
            'RETURNED_FOR_EDIT',
            'RETURNED_FOR_COMPLIANCE',
            'CANCELLED',
            'CANCELLED_BY_USER',
            'PO_CANCELLED',
            'PENDING_CANCELLATION',
            'FOR_PAYMENT_PROCESSING',
            'PO_RELEASED',
            'AWARDED',
        ];

        $pendingBaseQuery = ProcurementFolder::whereNull('aoc_signed_at')
            ->whereNotIn('status', $excludedPendingStatuses)
            ->where(function ($q) {
                $q->whereNull('request_type')
                    ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
            });

        $finalizedBaseQuery = ProcurementFolder::whereNotNull('aoc_signed_at')
            ->whereNotIn('status', ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED']);

        $query = ($tab === 'PENDING' ? clone $pendingBaseQuery : clone $finalizedBaseQuery)
            ->with(['office.parent', 'requestedBy', 'creator.employee', 'prItems', 'quotations.supplier', 'aocSignedBy', 'currentSignatory', 'purchaseOrders', 'transmittals'])
            ->when($officeId, fn ($q) => $q->where('office_id', $officeId));

        if ($tab === 'FINALIZED') {
            $query->orderByLatestAocNumber();
        } else {
            $query->orderByLatestPrNumber();
        }

        $folders = $query->get();

        $pendingAll = (clone $pendingBaseQuery)->withCount('quotations')->get();
        $forAocCount = $pendingAll->filter(fn (ProcurementFolder $f) => $f->status === 'FOR_AOC' || ($f->isPrApprovedForAoc() && $f->quotations_count >= 3))->count();
        $forCanvassCount = max(0, $pendingAll->count() - $forAocCount);

        $stats = [
            'for_canvassing' => $forCanvassCount,
            'for_aoc' => $forAocCount,
            'awarded' => (clone $finalizedBaseQuery)->count(),
        ];

        $viewingRfqFolder = $this->viewingRfqFolderId
            ? ProcurementFolder::with([
                'office',
                'prItems',
                'quotations.supplier',
                'quotations.items',
                'quotations.scannedRfqAttachment',
                'quotations.recordedByEmployee',
            ])->find($this->viewingRfqFolderId)
            : null;

        return view('livewire.procurement.canvass-and-aoc-desk', [
            'folders' => $folders,
            'stats' => $stats,
            'offices' => Office::orderBy('name')->get(['id', 'name', 'acronym']),
            'viewingRfqFolder' => $viewingRfqFolder,
        ]);
    }
}
