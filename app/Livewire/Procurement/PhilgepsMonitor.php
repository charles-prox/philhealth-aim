<?php

namespace App\Livewire\Procurement;

use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class PhilgepsMonitor extends Component
{
    public string $statusFilter = 'all'; // all, pending_award, awarded

    public string $search = '';

    // Award Notice Modal state
    public bool $showAwardModal = false;

    public ?string $awardingFolderId = null;

    public string $awardReferenceNumber = '';

    public function mount(): void
    {
        $user = auth()->user();

        if (!$user || !$user->hasRole('Procurement Officer')) {
            abort(403, 'Access Denied: Only the Procurement Officer is allowed to access the MPhilGEPS Monitor.');
        }
    }

    public function openAwardModal(string $folderId): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasRole('Procurement Officer')) {
            abort(403);
        }

        $folder = ProcurementFolder::with(['quotations.supplier', 'quotations.items', 'prItems'])->findOrFail($folderId);

        if (!$folder->isPrApprovedForAoc() || $folder->winningSupplierAwards()->isEmpty()) {
            $this->dispatch('toast', type: 'error', message: 'This PR must first be awarded to a winning supplier in the Abstract of Canvass (AOC) before recording an MPhilGEPS Award Reference Number.');

            return;
        }

        $this->resetValidation();
        $this->awardingFolderId = $folder->id;
        $this->awardReferenceNumber = (string) ($folder->philgeps_award_reference_number ?? '');
        $this->showAwardModal = true;
    }

    public function closeAwardModal(): void
    {
        $this->showAwardModal = false;
        $this->awardingFolderId = null;
        $this->awardReferenceNumber = '';
        $this->resetValidation();
    }

    public function saveAwardNotice(): void
    {
        $user = auth()->user();
        if (!$user || !$user->hasRole('Procurement Officer')) {
            abort(403);
        }

        if (!$this->awardingFolderId) {
            return;
        }

        $this->validate([
            'awardReferenceNumber' => 'required|string|max:120',
        ], [
            'awardReferenceNumber.required' => 'MPhilGEPS Award Notice Reference Number is required.',
        ]);

        $folder = ProcurementFolder::with(['quotations.supplier', 'quotations.items', 'prItems'])->findOrFail($this->awardingFolderId);

        if ($folder->winningSupplierAwards()->isEmpty()) {
            $this->addError('awardReferenceNumber', 'A winning supplier must be awarded in the Abstract of Canvass (AOC) before recording an MPhilGEPS Award Reference Number.');

            return;
        }

        $refNo = trim($this->awardReferenceNumber);
        $actorEmpId = $user->employee_id;

        $folder->update([
            'philgeps_award_reference_number' => $refNo,
            'philgeps_awarded_at' => now(),
            'philgeps_awarded_by_id' => $actorEmpId,
        ]);

        $winnersText = $folder->winningSupplierAwards()
            ->map(fn ($award) => $award['supplier']?->name)
            ->filter()
            ->implode(', ');

        ProcurementLog::create([
            'procurement_folder_id' => $folder->id,
            'action' => 'PHILGEPS_AWARDED',
            'actor_id' => $actorEmpId,
            'remarks' => "Recorded MPhilGEPS Award Notice Ref. No.: {$refNo}" . ($winnersText !== '' ? " (Awarded to: {$winnersText})" : '') . '. Cleared for PO/JO/APR generation.',
        ]);

        $this->closeAwardModal();
        $this->dispatch('toast', type: 'success', message: "Saved MPhilGEPS Award Reference Number ({$refNo}).");
    }

    public function render()
    {
        $allPosted = ProcurementFolder::with([
            'office',
            'requestedBy',
            'creator.employee',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders',
            'transmittals',
            'philgepsAwardedBy',
        ])
            ->whereNotNull('philgeps_reference_number')
            ->where('philgeps_reference_number', '<>', '')
            ->whereNotIn('status', ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])
            ->orderByDesc('philgeps_posted_at')
            ->orderByDesc('created_at')
            ->get();

        $stats = [
            'total_posted' => $allPosted->count(),
            'pending_award' => $allPosted->filter(fn (ProcurementFolder $f) => !$f->hasPhilgepsAwardNotice())->count(),
            'awarded' => $allPosted->filter(fn (ProcurementFolder $f) => $f->hasPhilgepsAwardNotice())->count(),
        ];

        $filtered = $allPosted;

        if ($this->statusFilter === 'pending_award') {
            $filtered = $filtered->filter(fn (ProcurementFolder $f) => !$f->hasPhilgepsAwardNotice());
        } elseif ($this->statusFilter === 'awarded') {
            $filtered = $filtered->filter(fn (ProcurementFolder $f) => $f->hasPhilgepsAwardNotice());
        }

        if (trim($this->search) !== '') {
            $term = mb_strtolower(trim($this->search));
            $filtered = $filtered->filter(function (ProcurementFolder $f) use ($term) {
                return str_contains(mb_strtolower((string) $f->pr_number), $term)
                    || str_contains(mb_strtolower((string) $f->tracking_number), $term)
                    || str_contains(mb_strtolower((string) $f->philgeps_reference_number), $term)
                    || str_contains(mb_strtolower((string) $f->philgeps_award_reference_number), $term)
                    || str_contains(mb_strtolower((string) $f->overall_purpose), $term);
            });
        }

        $awardingFolder = $this->awardingFolderId
            ? ProcurementFolder::with(['quotations.supplier', 'quotations.items', 'prItems'])->find($this->awardingFolderId)
            : null;

        return view('livewire.procurement.philgeps-monitor', [
            'folders' => $filtered->values(),
            'stats' => $stats,
            'awardingFolder' => $awardingFolder,
        ]);
    }
}
