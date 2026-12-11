<?php

namespace App\Livewire\Procurement;

use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\SignatoryRegistry;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class CanvassAndAocDesk extends Component
{
    #[Url(as: 'tab')]
    public string $activeTab = 'PENDING';

    public string $officeFilter = 'all';

    public function mount(): void
    {
        $user = auth()->user();
        $isCanvasserEmployee = $user?->employee_id
            && SignatoryRegistry::where('position_code', 'OFFICIAL_CANVASSER')
                ->get()
                ->contains(fn ($slot) => (int) $slot->getActiveSignatoryId() === (int) $user->employee_id);

        if (!$user || (!$user->hasAnyRole(['Admin', 'Procurement Officer', 'Canvasser']) && !$isCanvasserEmployee)) {
            abort(403, 'Access Denied: Only authorized Canvassers and Procurement Officers may access the Canvassing & AOC Desk.');
        }

        if (!in_array($this->activeTab, ['PENDING', 'FINALIZED'], true)) {
            $this->activeTab = 'PENDING';
        }
    }

    public function render()
    {
        $tab = $this->activeTab === 'FINALIZED' ? 'FINALIZED' : 'PENDING';
        $officeId = ($this->officeFilter !== 'all' && $this->officeFilter !== '') ? (int) $this->officeFilter : null;

        $statuses = $tab === 'PENDING'
            ? ['FOR_CANVASSING', 'FOR_AOC']
            : ['AWARDED', 'PO_RELEASED'];

        $folders = ProcurementFolder::with(['office.parent', 'requestedBy', 'creator.employee', 'prItems', 'quotations.supplier', 'aocSignedBy'])
            ->whereIn('status', $statuses)
            ->when($officeId, fn ($q) => $q->where('office_id', $officeId))
            ->orderByDesc('updated_at')
            ->get();

        $stats = [
            'for_canvassing' => ProcurementFolder::where('status', 'FOR_CANVASSING')->count(),
            'for_aoc' => ProcurementFolder::where('status', 'FOR_AOC')->count(),
            'awarded' => ProcurementFolder::whereIn('status', ['AWARDED', 'PO_RELEASED'])->whereNotNull('aoc_signed_at')->count(),
        ];

        return view('livewire.procurement.canvass-and-aoc-desk', [
            'folders' => $folders,
            'stats' => $stats,
            'offices' => Office::orderBy('name')->get(['id', 'name', 'acronym']),
        ]);
    }
}
