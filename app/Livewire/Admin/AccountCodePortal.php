<?php

namespace App\Livewire\Admin;

use App\Livewire\Forms\AccountCodeForm;
use App\Models\AccountCode;
use App\Models\BudgetYear;
use App\Services\AccountCodeService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AccountCodePortal extends Component
{
    use WithPagination;

    public AccountCodeForm $form;

    // Filters
    public string $search = '';

    public string $filterYear = 'ALL';

    public string $filterGroup = 'ALL';

    public string $filterStatus = 'active';

    // Form Modal
    public bool $showFormModal = false;

    public ?int $editingId = null;

    // Carry Over Year Modal
    public bool $showCarryOverModal = false;

    public int $carrySourceYear;

    public int $carryTargetYear;

    // Confirmation Modal (Soft Remove / Restore)
    public bool $showConfirmModal = false;

    public string $confirmAction = '';

    public ?int $confirmAccountId = null;

    public string $confirmAccountLabel = '';

    public function mount(): void
    {
        if (!auth()->user()->hasRole('System Admin')) {
            abort(403, 'Access Denied: Only Administrators may manage Account Codes.');
        }

        $openYear = (int) (BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year);
        $this->filterYear = (string) $openYear;
        $this->carrySourceYear = $openYear;
        $this->carryTargetYear = $openYear + 1;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterYear(): void
    {
        $this->resetPage();
    }

    public function updatedFilterGroup(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetErrorBag();
        $this->form->reset();
        $this->editingId = null;
        $defaultYear = is_numeric($this->filterYear)
            ? (int) $this->filterYear
            : (int) (BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year);
        $this->form->active_years = [$defaultYear];
        $this->form->is_active = true;
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->resetErrorBag();
        $account = AccountCode::withTrashed()->findOrFail($id);
        $this->editingId = $account->id;
        $this->form->loadFromModel($account);
        $this->showFormModal = true;
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->editingId = null;
        $this->resetErrorBag();
    }

    public function toggleFormYear(int $year): void
    {
        $this->form->toggleYear($year);
    }

    public function addCustomFormYear(): void
    {
        $this->form->addCustomYear();
    }

    public function save(AccountCodeService $service): void
    {
        $this->form->validate();
        $payload = $this->form->payload();

        if ($this->editingId) {
            $account = AccountCode::withTrashed()->findOrFail($this->editingId);
            $service->update($account, $payload);
            $msg = "Account code {$payload['account_code']} updated.";
        } else {
            $service->create($payload);
            $msg = "Account code {$payload['account_code']} added to registry.";
        }

        $this->closeFormModal();
        $this->dispatch('toast', type: 'success', message: $msg);
    }

    public function toggleStatus(int $id, AccountCodeService $service): void
    {
        $account = AccountCode::findOrFail($id);
        $updated = $service->toggleActive($account);
        $label = $updated->is_active ? 'activated' : 'deactivated';

        $this->dispatch('toast', type: 'success', message: "Account {$updated->account_code} has been {$label}.");
    }

    public function promptSoftDelete(int $id): void
    {
        $account = AccountCode::findOrFail($id);
        $this->confirmAction = 'soft_delete';
        $this->confirmAccountId = $account->id;
        $this->confirmAccountLabel = "{$account->account_code} — {$account->account_name}";
        $this->showConfirmModal = true;
    }

    public function promptRestore(int $id): void
    {
        $account = AccountCode::onlyTrashed()->findOrFail($id);
        $this->confirmAction = 'restore';
        $this->confirmAccountId = $account->id;
        $this->confirmAccountLabel = "{$account->account_code} — {$account->account_name}";
        $this->showConfirmModal = true;
    }

    public function cancelConfirmModal(): void
    {
        $this->reset(['showConfirmModal', 'confirmAction', 'confirmAccountId', 'confirmAccountLabel']);
    }

    public function executeConfirmedAction(AccountCodeService $service): void
    {
        if (!$this->confirmAccountId) {
            return;
        }

        if ($this->confirmAction === 'soft_delete') {
            $account = AccountCode::findOrFail($this->confirmAccountId);
            $code = $account->account_code;
            $service->softDelete($account);
            $this->dispatch('toast', type: 'success', message: "Account {$code} removed (archived). You can restore it anytime from Archived.");
        } elseif ($this->confirmAction === 'restore') {
            $restored = $service->restore($this->confirmAccountId);
            $this->dispatch('toast', type: 'success', message: "Account {$restored->account_code} restored.");
        }

        $this->cancelConfirmModal();
    }

    public function openCarryOverModal(): void
    {
        $this->resetErrorBag();
        $this->showCarryOverModal = true;
    }

    public function executeCarryOver(AccountCodeService $service): void
    {
        $this->validate([
            'carrySourceYear' => 'required|integer|min:2000|max:2100',
            'carryTargetYear' => 'required|integer|min:2000|max:2100|different:carrySourceYear',
        ], [
            'carryTargetYear.different' => 'Target year must be different from the source year.',
        ]);

        $count = $service->carryOverYear($this->carrySourceYear, $this->carryTargetYear);
        $this->showCarryOverModal = false;
        $this->filterYear = (string) $this->carryTargetYear;
        $this->resetPage();

        $this->dispatch(
            'toast',
            type: 'success',
            message: $count > 0
                ? "Assigned year {$this->carryTargetYear} to {$count} active account(s) carried over from {$this->carrySourceYear}."
                : "All active accounts from {$this->carrySourceYear} are already assigned to {$this->carryTargetYear}."
        );
    }

    public function render(AccountCodeService $service)
    {
        $selectedYear = is_numeric($this->filterYear) ? (int) $this->filterYear : null;
        $availableYears = $service->getAvailableYears();
        $formSelectableYears = collect(array_merge($availableYears, $this->form->active_years))
            ->map(fn ($y) => (int) $y)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return view('livewire.admin.account-codes.account-code-portal', [
            'accounts' => $service->listAccounts([
                'search' => $this->search,
                'year' => $this->filterYear,
                'group' => $this->filterGroup,
                'status' => $this->filterStatus,
            ], 15),
            'kpis' => $service->getKpiSnapshot($selectedYear),
            'availableYears' => $availableYears,
            'formSelectableYears' => $formSelectableYears,
            'groups' => AccountCode::ACCOUNT_GROUPS,
        ]);
    }
}
