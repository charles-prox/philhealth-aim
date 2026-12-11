<?php

namespace App\Livewire\Procurement;

use App\Models\AccountCode;
use App\Models\BudgetYear;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use App\Services\TransmittalService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
class CuProcessorDesk extends Component
{
    #[Url(as: 'tab')]
    public string $activeTab = 'incoming';

    public string $officeFilter = 'all';

    // Interactive Receive Checklist Modal state
    public bool $showReceiveModal = false;

    public ?string $receivingTransmittalId = null;

    public array $checkedReceiveFolders = [];

    public string $receiveRemarks = '';

    // Stamp modal state
    public bool $showStampModal = false;

    public ?string $stampingFolderId = null;

    public string $budgetCobYear = '';

    public string $budgetCode = '';

    public string $budgetPpaCode = '';

    public string $budgetRemarks = '';

    // Bulk forward to Budget Officer state
    public array $selectedForBudget = [];

    public string $forwardRemarks = '';

    public function mount(): void
    {
        if (!auth()->user()->hasAnyRole(['Admin', 'CU Admin Officer'])) {
            abort(403, 'Access Denied: Only Comptrollership Unit (CU) Admin Officers and Administrators may access this desk.');
        }
    }

    public function openReceiveModal(string $transmittalId): void
    {
        $this->resetErrorBag();
        $this->receivingTransmittalId = $transmittalId;
        $this->checkedReceiveFolders = [];
        $this->receiveRemarks = '';
        $this->showReceiveModal = true;
    }

    public function closeReceiveModal(): void
    {
        $this->showReceiveModal = false;
        $this->receivingTransmittalId = null;
        $this->checkedReceiveFolders = [];
        $this->receiveRemarks = '';
    }

    public function toggleSelectAllReceiveItems(): void
    {
        if (!$this->receivingTransmittalId) {
            return;
        }

        $pendingIds = Transmittal::find($this->receivingTransmittalId)
            ?->items()
            ->whereNull('received_at')
            ->pluck('procurement_folder_id')
            ->all() ?? [];

        if (!empty($pendingIds) && count($this->checkedReceiveFolders) === count($pendingIds)) {
            $this->checkedReceiveFolders = [];
        } else {
            $this->checkedReceiveFolders = $pendingIds;
        }
    }

    public function confirmReceiveSelected(TransmittalService $service): void
    {
        $this->validate([
            'checkedReceiveFolders' => 'required|array|min:1',
            'receiveRemarks' => 'nullable|string|max:500',
        ], [
            'checkedReceiveFolders.required' => 'Please check at least one document that you physically received.',
            'checkedReceiveFolders.min' => 'Please check at least one document that you physically received.',
        ]);

        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');

            return;
        }

        try {
            $transmittal = Transmittal::with('items.folder')->findOrFail($this->receivingTransmittalId);
            $count = count($this->checkedReceiveFolders);
            $updated = $service->receiveTransmittalItems(
                $transmittal,
                $this->checkedReceiveFolders,
                $actor->id,
                auth()->id(),
                $this->receiveRemarks
            );
            $remaining = $updated->items()->whereNull('received_at')->count();
            $this->closeReceiveModal();

            session()->flash(
                'status',
                $remaining > 0
                    ? "Received {$count} PR(s) under {$updated->transmittal_number}. {$remaining} PR(s) remain pending."
                    : "Transmittal {$updated->transmittal_number} fully received. All included PRs are now in your Check & Stamp queue."
            );
            $this->activeTab = 'stamping';
            $this->dispatch('sidebar-badges-updated');
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function receiveTransmittal(string $transmittalId, TransmittalService $service): void
    {
        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');

            return;
        }

        try {
            $transmittal = Transmittal::with('folders')->findOrFail($transmittalId);
            $service->receiveTransmittal($transmittal, $actor->id);
            session()->flash('status', "Transmittal {$transmittal->transmittal_number} received. All included PRs are now in your Check & Stamp queue.");
            $this->activeTab = 'stamping';
            $this->dispatch('sidebar-badges-updated');
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openStampModal(string $folderId): void
    {
        $this->resetErrorBag();
        $folder = ProcurementFolder::with(['prItems.cobItem', 'attachments'])->findOrFail($folderId);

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
            session()->flash('status', "PR {$folder->pr_number} checked and stamped by CU Admin Officer. Ready for transmittal to Budget Officer.");
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function toggleSelectAllForBudget(): void
    {
        $ids = ProcurementFolder::where('status', 'CU_STAMPED')
            ->whereNotNull('pr_number')
            ->pluck('id')
            ->all();

        if (count($this->selectedForBudget) === count($ids) && !empty($ids)) {
            $this->selectedForBudget = [];
        } else {
            $this->selectedForBudget = $ids;
        }
    }

    public function forwardBulkToBudget(TransmittalService $service): void
    {
        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');

            return;
        }

        try {
            $transmittal = $service->createBulkTransmittal(
                $this->selectedForBudget,
                'CU_TO_BUDGET',
                $actor->id,
                $this->forwardRemarks
            );

            $count = $transmittal->folders->count();
            $this->selectedForBudget = [];
            $this->forwardRemarks = '';
            session()->flash('status', "Transmittal {$transmittal->transmittal_number} created and {$count} stamped PR(s) forwarded to the Budget Officer for budget checking & signature.");
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $incomingTransmittals = Transmittal::with(['forwardedBy', 'folders.office', 'folders.prItems'])
            ->where('stage', 'GSU_TO_CU')
            ->whereNull('received_at')
            ->orderByDesc('forwarded_at')
            ->get();

        $receivedTransmittals = Transmittal::with(['forwardedBy', 'receivedBy', 'folders'])
            ->where('stage', 'GSU_TO_CU')
            ->whereNotNull('received_at')
            ->orderByDesc('received_at')
            ->limit(20)
            ->get();

        $processingQuery = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems', 'cuReceivedBy', 'cuStampedBy'])
            ->whereIn('status', ['CU_PROCESSING', 'CU_STAMPED']);

        if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $processingQuery->where('office_id', (int) $this->officeFilter);
        }

        $processingFolders = $processingQuery
            ->orderByRaw("CASE WHEN status = 'CU_PROCESSING' THEN 0 ELSE 1 END")
            ->orderByDesc('cu_received_at')
            ->get();

        $stampedFolders = $processingFolders->where('status', 'CU_STAMPED')->values();

        $budgetTransmittals = Transmittal::with(['forwardedBy', 'folders.prItems'])
            ->where('stage', 'CU_TO_BUDGET')
            ->orderByDesc('forwarded_at')
            ->limit(25)
            ->get();

        $stampingFolder = $this->stampingFolderId
            ? ProcurementFolder::with(['attachments', 'office', 'requestedBy', 'prItems'])->find($this->stampingFolderId)
            : null;

        $receivingTransmittal = $this->receivingTransmittalId
            ? Transmittal::with(['forwardedBy', 'items.folder.office', 'items.folder.prItems', 'items.receivedBy'])->find($this->receivingTransmittalId)
            : null;

        $cobYearInt = is_numeric($this->budgetCobYear) ? (int) $this->budgetCobYear : null;
        $accountCodeOptions = $this->showStampModal
            ? AccountCode::groupedOptionsForYear($cobYearInt, $this->budgetCode)
            : [];

        return view('livewire.procurement.cu-processor-desk', [
            'incomingTransmittals' => $incomingTransmittals,
            'receivedTransmittals' => $receivedTransmittals,
            'processingFolders' => $processingFolders,
            'stampedFolders' => $stampedFolders,
            'budgetTransmittals' => $budgetTransmittals,
            'stampingFolder' => $stampingFolder,
            'receivingTransmittal' => $receivingTransmittal,
            'accountCodeOptions' => $accountCodeOptions,
            'offices' => Office::orderBy('name')->get(['id', 'name', 'acronym']),
        ]);
    }
}
