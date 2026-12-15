<?php

namespace App\Livewire\Procurement;

use App\Models\AccountCode;
use App\Models\BudgetYear;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Services\TransmittalService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class CuProcessorDesk extends Component
{
    #[Url(as: 'tab')]
    public string $activeTab = 'PENDING';

    public string $officeFilter = 'all';

    // Stamp modal state
    public bool $showStampModal = false;

    public ?string $stampingFolderId = null;

    public string $budgetCobYear = '';

    public string $budgetCode = '';

    public string $budgetPpaCode = '';

    public string $budgetRemarks = '';

    public function mount(): void
    {
        if (!auth()->user()->hasRole('CU Admin Officer')) {
            abort(403, 'Access Denied: Only Comptrollership Unit (CU) Admin Officers may access this desk.');
        }

        if (!in_array($this->activeTab, ['PENDING', 'HISTORY'], true)) {
            $this->activeTab = 'PENDING';
        }
    }

    public function openStampModal(string $folderId): void
    {
        $this->resetErrorBag();
        $folder = ProcurementFolder::with(['prItems.cobItem', 'attachments'])->findOrFail($folderId);

        if (!in_array($folder->status, ['CU_PROCESSING', 'CU_STAMPED'], true)) {
            session()->flash('error', 'Receive-First Policy: Receive this document via Transmittals before stamping it.');

            return;
        }

        $this->stampingFolderId = $folder->id;
        $this->budgetCobYear = (string) ($folder->budget_cob_year ?: (BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year));
        $this->budgetCode = (string) ($folder->budget_code ?: ($folder->prItems->first()?->cobItem?->account ?? $folder->prItems->first()?->cobItem?->exp_desc ?? ''));
        $this->budgetPpaCode = (string) ($folder->budget_ppa_code ?: ($folder->prItems->first()?->cobItem?->sub_ppa_code ?? $folder->prItems->first()?->cobItem?->ppa_code ?? ''));
        $this->budgetRemarks = (string) ($folder->budget_remarks ?? '');
        $this->showStampModal = true;
    }

    public function closeStampModal(): void
    {
        $this->showStampModal = false;
        $this->stampingFolderId = null;
    }

    public function applyCuStamp(TransmittalService $service): void
    {
        $this->validate([
            'budgetCobYear' => 'required|string|max:50',
            'budgetCode' => 'required|string|max:255',
            'budgetPpaCode' => 'required|string|max:100',
            'budgetRemarks' => 'nullable|string|max:1000',
        ], [
            'budgetCobYear.required' => 'Please enter the Fund C.O.R / COB Year.',
            'budgetCode.required' => 'Please select or enter the Account / Expense Code.',
            'budgetPpaCode.required' => 'Please enter the Charge To / PPA Code.',
        ]);

        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');

            return;
        }

        try {
            $folder = ProcurementFolder::findOrFail($this->stampingFolderId);
            $service->stampPrByCuProcessor($folder, [
                'budget_cob_year' => $this->budgetCobYear,
                'budget_code' => $this->budgetCode,
                'budget_ppa_code' => $this->budgetPpaCode,
                'budget_remarks' => $this->budgetRemarks,
            ], $actor->id);

            $this->closeStampModal();
            $this->dispatch('sidebar-badges-updated');
            session()->flash('status', "PR {$folder->pr_number} checked and stamped by CU Admin Officer. Go to Transmittals to forward it to the Budget Officer.");
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $tab = $this->activeTab === 'HISTORY' ? 'HISTORY' : 'PENDING';
        $officeIdFilter = ($this->officeFilter !== 'all' && $this->officeFilter !== '') ? (int) $this->officeFilter : null;

        if ($tab === 'PENDING') {
            $folders = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems', 'cuReceivedBy', 'purchaseOrders', 'transmittals'])
                ->withCount('quotations')
                ->whereIn('status', ['FOR_CU_RECEIVING', 'CU_PROCESSING'])
                ->when($officeIdFilter, fn ($q) => $q->where('office_id', $officeIdFilter))
                ->orderByRaw("CASE WHEN status = 'CU_PROCESSING' THEN 0 ELSE 1 END")
                ->orderBy('cu_received_at', 'asc')
                ->orderBy('created_at', 'asc')
                ->get();
        } else {
            $folders = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems', 'cuStampedBy', 'currentSignatory', 'purchaseOrders', 'transmittals'])
                ->withCount('quotations')
                ->whereNotNull('cu_stamped_at')
                ->when($officeIdFilter, fn ($q) => $q->where('office_id', $officeIdFilter))
                ->orderByDesc('cu_stamped_at')
                ->get();
        }

        $stats = [
            'pending' => ProcurementFolder::whereIn('status', ['FOR_CU_RECEIVING', 'CU_PROCESSING'])->count(),
            'stamped' => ProcurementFolder::whereNotNull('cu_stamped_at')->count(),
            'ready_to_forward' => ProcurementFolder::where('status', 'CU_STAMPED')->count(),
        ];

        $stampingFolder = $this->stampingFolderId
            ? ProcurementFolder::with(['attachments', 'office', 'requestedBy', 'prItems'])->find($this->stampingFolderId)
            : null;

        $cobYearInt = is_numeric($this->budgetCobYear) ? (int) $this->budgetCobYear : null;
        $accountCodeOptions = $this->showStampModal
            ? AccountCode::groupedOptionsForYear($cobYearInt, $this->budgetCode)
            : [];

        return view('livewire.procurement.cu-processor-desk', [
            'folders' => $folders,
            'stats' => $stats,
            'stampingFolder' => $stampingFolder,
            'accountCodeOptions' => $accountCodeOptions,
            'offices' => Office::orderBy('name')->get(['id', 'name', 'acronym']),
        ]);
    }
}
