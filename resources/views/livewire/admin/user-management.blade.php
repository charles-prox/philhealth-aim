<?php

use App\Models\User;
use App\Models\Employee;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Computed;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

new #[Layout('layouts.app')] class extends Component
{
    public string $search = '';
    public string $statusFilter = 'all'; // 'all' | 'active' | 'deactivated'

    // Unified Create/Edit User Modal State
    public bool $showUserModal = false;
    public ?int $editingUserId = null; // null = creating, int = editing
    public string $userName = '';
    public string $userUsername = '';
    public string $userEmail = '';
    public string $userPassword = '';
    public string $userPassword_confirmation = '';
    public bool $useDefaultPassword = true;
    public array $userRoles = [];
    
    // Linking employee state
    public string $employeeSearch = '';
    public ?int $selectedEmpId = null;
    
    // Lineage Office state
    public ?int $userOfficeId = null;

    public function mount(): void
    {
        if (!auth()->user()->hasRole('System Admin')) {
            abort(403, 'Unauthorized access.');
        }
    }

    public function toggle2FA(int $userId, \App\Services\AdminService $service): void
    {
        $enabled = $service->toggle2FA($userId);
        $user = User::findOrFail($userId);
        $status = $enabled ? 'enabled' : 'disabled';
        session()->flash('status', "Two-factor authentication successfully {$status} for {$user->name}.");
    }

    public function toggleActiveStatus(int $userId, \App\Services\AdminService $service): void
    {
        try {
            $user = $service->toggleUserActiveStatus($userId, auth()->id());
            if ($user->is_active) {
                session()->flash('status', "Account for '{$user->name}' has been reactivated.");
            } else {
                session()->flash('status', "Account for '{$user->name}' has been deactivated and signed out.");
            }
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function openCreateModal(): void
    {
        $this->resetErrorBag();
        $this->editingUserId = null;
        $this->userName = '';
        $this->userUsername = '';
        $this->userEmail = '';
        $this->userPassword = '';
        $this->userPassword_confirmation = '';
        $this->useDefaultPassword = true;
        $this->userRoles = ['Procurement Officer'];
        $this->selectedEmpId = null;
        $this->employeeSearch = '';
        $this->userOfficeId = null;
        $this->showUserModal = true;
    }

    public function openEditModal(int $userId): void
    {
        $this->resetErrorBag();
        $user = User::with('employee')->findOrFail($userId);
        $this->editingUserId = $user->id;
        $this->userName = $user->name;
        $this->userUsername = $user->username;
        $this->userEmail = $user->email;
        $this->userPassword = '';
        $this->userPassword_confirmation = '';
        $this->useDefaultPassword = false;
        $this->userRoles = $user->getRoleNames()->values()->toArray();
        $this->selectedEmpId = $user->employee_id;
        $this->employeeSearch = $user->employee?->fullname ?? '';
        $this->userOfficeId = $user->office_id;
        $this->showUserModal = true;
    }

    public function saveUser(\App\Services\AdminService $service): void
    {
        $rules = [
            'userName' => ['required', 'string', 'max:255'],
            'userUsername' => [
                'required',
                'string',
                'size:8',
                'regex:/^[0-9]+$/',
                $this->editingUserId ? 'unique:users,username,' . $this->editingUserId : 'unique:users,username'
            ],
            'userEmail' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                $this->editingUserId ? 'unique:users,email,' . $this->editingUserId : 'unique:users,email'
            ],
            'userRoles' => ['required', 'array', 'min:1'],
            'userRoles.*' => ['required', 'string', 'exists:roles,name'],
            'userOfficeId' => ['required', 'integer', 'exists:offices,id'],
        ];

        $defaultPassword = (string) config('auth.default_user_password', 'PhilHealth@2026');
        $isUsingDefault = $this->useDefaultPassword && $this->userPassword === '';

        if (!$this->editingUserId) {
            $rules['userPassword'] = $isUsingDefault
                ? ['nullable', 'string']
                : ['required', 'string', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()];
        } else {
            $rules['userPassword'] = $this->useDefaultPassword
                ? ['nullable', 'string']
                : ['nullable', 'string', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()];
        }

        $this->validate($rules);

        $passwordToSave = $isUsingDefault
            ? $defaultPassword
            : $this->userPassword;

        try {
            $user = $service->saveUser([
                'name' => $this->userName,
                'username' => $this->userUsername,
                'email' => $this->userEmail,
                'password' => $passwordToSave,
                'must_change_password' => !$this->editingUserId || $this->useDefaultPassword || !empty($this->userPassword),
                'employee_id' => $this->selectedEmpId,
                'office_id' => $this->userOfficeId,
                'roles' => $this->userRoles,
            ], $this->editingUserId);

            if ($this->editingUserId) {
                $statusMsg = $this->useDefaultPassword
                    ? "User '{$user->name}' updated and password reset to default ({$defaultPassword}). They must change it on next login."
                    : "User '{$user->name}' updated successfully.";
            } else {
                $statusMsg = $isUsingDefault
                    ? "User '{$user->name}' created with default password ({$defaultPassword}). They will be required to change it on first login."
                    : "User '{$user->name}' created successfully. They will be required to change their password on first login.";
            }

            session()->flash('status', $statusMsg);
            $this->showUserModal = false;
        } catch (\Exception $e) {
            $this->addError('selectedEmpId', $e->getMessage());
        }
    }

    public function clearSelectedEmployee(): void
    {
        $this->selectedEmpId = null;
        $this->employeeSearch = '';
        $this->resetValidation(['selectedEmpId', 'userName', 'userUsername', 'userOfficeId']);
    }

    public function selectEmployee(int $empId): void
    {
        $this->selectedEmpId = $empId;
        $this->resetValidation(['selectedEmpId', 'userName', 'userUsername', 'userOfficeId']);
        $employee = Employee::find($empId);
        if ($employee) {
            $this->employeeSearch = $employee->fullname;

            // Always sync Full Name, HRIS ID, and Office from the selected HRIS employee profile (create & edit)
            $this->userName = $employee->fullname;

            if (!empty($employee->id_number)) {
                $this->userUsername = $employee->id_number;
            }

            $officeKey = strtolower(trim((string) $employee->office_division));
            if ($officeKey !== '') {
                $office = \App\Models\Office::whereRaw('LOWER(acronym) = ?', [$officeKey])
                    ->orWhereRaw('LOWER(name) = ?', [$officeKey])
                    ->first();
                if ($office) {
                    $this->userOfficeId = $office->id;
                }
            }

            if (!$this->editingUserId) {
                // Suggest professional email only when creating a new user if currently blank
                if (empty($this->userEmail)) {
                    $firstWord = explode(' ', $employee->fullname)[0] ?? '';
                    $cleanedName = strtolower(preg_replace('/[^a-zA-Z]/', '', $firstWord));
                    if ($cleanedName) {
                        $this->userEmail = $cleanedName . '@philhealth.gov.ph';
                    }
                }
            }
        }
    }

    #[Computed]
    public function matchingEmployees(): \Illuminate\Support\Collection
    {
        if (strlen($this->employeeSearch) < 2) {
            return collect();
        }
        return Employee::where(DB::raw('LOWER(fullname)'), 'like', '%' . strtolower($this->employeeSearch) . '%')
            ->orderBy('fullname')
            ->limit(10)
            ->get(['id', 'fullname', 'designation', 'office_division']);
    }

    #[Computed]
    public function systemRoles(): \Illuminate\Support\Collection
    {
        return \Spatie\Permission\Models\Role::orderBy('name')->pluck('name', 'name');
    }

    #[Computed]
    public function hierarchicalOffices(): array
    {
        return \App\Models\Office::orderBy('name')
            ->get()
            ->mapWithKeys(function ($office) {
                $label = $office->name . ($office->acronym ? " ({$office->acronym})" : "");
                return [$office->id => $label];
            })
            ->toArray();
    }

    public function with(): array
    {
        return [
            'users'            => User::with(['employee', 'office', 'roles'])
                ->when($this->statusFilter === 'active', fn($q) => $q->where('is_active', true))
                ->when($this->statusFilter === 'deactivated', fn($q) => $q->where('is_active', false))
                ->when($this->search, fn($q) => $q
                    ->where(fn($sub) => $sub
                        ->where(DB::raw('LOWER(name)'), 'like', '%' . strtolower($this->search) . '%')
                        ->orWhere('username', 'like', "%{$this->search}%")
                    )
                )
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(),
            'totalUsers'       => User::count(),
            'activeUsers'      => User::where('is_active', true)->count(),
            'deactivatedUsers' => User::where('is_active', false)->count(),
            'activeWith2FA'    => User::where('two_factor_enabled', true)->count(),
            'linkedCount'      => User::whereNotNull('employee_id')->count(),
        ];
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'User Management')

    <x-alert type="info">
        <strong>System Access Only:</strong> User accounts and roles manage login permissions and workflow queues. All signatory names, designations, and office addresses printed on generated documents (PR, ABC, RFQ, AOC, PO/JO, and APR) come from
        <a href="{{ route('admin.signatory') }}" wire:navigate class="underline font-bold text-[#001e40]">Signatories &amp; Offices</a>, not from System User accounts.
    </x-alert>

    {{-- Flash Status --}}
    @if (session('status'))
        <x-alert type="success">{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert type="error">{{ session('error') }}</x-alert>
    @endif

    @include('livewire.admin.partials.user-kpis')

    @include('livewire.admin.partials.user-table')

    @include('livewire.admin.partials.user-modals')

</div>
