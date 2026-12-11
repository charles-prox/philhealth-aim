<?php

namespace App\Livewire\Procurement;

use App\Models\Supplier;
use App\Models\SupplierLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class SupplierManagement extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $statusFilter = 'active';

    // Modal state
    public bool $showFormModal = false;

    public ?string $editingSupplierId = null;

    // Supplier fields
    public string $name = '';

    public string $address = '';

    public string $contactNumber = '';

    public string $contactPerson = '';

    public string $email = '';

    public string $philgepsNumber = '';

    public string $philhealthEmployerNumber = '';

    // 5 PDF document uploads
    public $businessPermitPdf;

    public $omnibusSwornStatementPdf;

    public $itrTaxClearancePdf;

    public $philgepsCertificatePdf;

    public $philhealthContributionCertPdf;

    // Audit Log Modal
    public bool $showLogsModal = false;

    public ?string $viewingLogsSupplierId = null;

    public function mount(): void
    {
        if (!auth()->user()?->canManageSuppliers()) {
            abort(403, 'Unauthorized: You do not have permission to manage the Suppliers Registry.');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreateModal(): void
    {
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function openEditModal(string $supplierId): void
    {
        $this->resetForm();
        $supplier = Supplier::findOrFail($supplierId);

        $this->editingSupplierId = $supplier->id;
        $this->name = (string) $supplier->name;
        $this->address = (string) ($supplier->address ?? '');
        $this->contactNumber = (string) ($supplier->contact_number ?? '');
        $this->contactPerson = (string) ($supplier->contact_person ?? '');
        $this->email = (string) ($supplier->email ?? '');
        $this->philgepsNumber = (string) ($supplier->philgeps_number ?? '');
        $this->philhealthEmployerNumber = (string) ($supplier->philhealth_employer_number ?? '');
        $this->showFormModal = true;
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    public function saveSupplier(): void
    {
        if (!auth()->user()?->canManageSuppliers()) {
            abort(403, 'Unauthorized.');
        }

        $this->validate([
            'name' => 'required|string|max:255',
            'address' => 'required|string|max:500',
            'contactNumber' => 'required|string|max:100',
            'contactPerson' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'philgepsNumber' => 'nullable|string|max:120',
            'philhealthEmployerNumber' => 'nullable|string|max:120',
            'businessPermitPdf' => 'nullable|file|mimes:pdf|max:10240',
            'omnibusSwornStatementPdf' => 'nullable|file|mimes:pdf|max:10240',
            'itrTaxClearancePdf' => 'nullable|file|mimes:pdf|max:10240',
            'philgepsCertificatePdf' => 'nullable|file|mimes:pdf|max:10240',
            'philhealthContributionCertPdf' => 'nullable|file|mimes:pdf|max:10240',
        ], [
            'name.required' => 'Company Name is required.',
            'address.required' => 'Business Address is required.',
            'contactNumber.required' => 'Contact Number is required.',
            'contactPerson.required' => 'Contact Person is required.',
        ]);

        $user = auth()->user();
        $isEdit = !is_null($this->editingSupplierId);

        $attributes = [
            'name' => trim($this->name),
            'address' => trim($this->address),
            'contact_number' => trim($this->contactNumber),
            'contact_person' => trim($this->contactPerson),
            'email' => trim($this->email) !== '' ? trim($this->email) : null,
            'philgeps_number' => trim($this->philgepsNumber) !== '' ? trim($this->philgepsNumber) : null,
            'philhealth_employer_number' => trim($this->philhealthEmployerNumber) !== '' ? trim($this->philhealthEmployerNumber) : null,
            'updated_by_id' => $user->id,
        ];

        $uploadMap = [
            'businessPermitPdf' => 'business_permit_path',
            'omnibusSwornStatementPdf' => 'omnibus_sworn_statement_path',
            'itrTaxClearancePdf' => 'itr_tax_clearance_path',
            'philgepsCertificatePdf' => 'philgeps_certificate_path',
            'philhealthContributionCertPdf' => 'philhealth_contribution_cert_path',
        ];

        $savedSupplier = DB::transaction(function () use ($isEdit, $attributes, $uploadMap, $user): Supplier {
            $changes = [];

            if ($isEdit) {
                $supplier = Supplier::findOrFail($this->editingSupplierId);
                foreach ($attributes as $key => $val) {
                    if ($key === 'updated_by_id') {
                        continue;
                    }
                    $old = $supplier->{$key};
                    if ((string) $old !== (string) $val) {
                        $changes[$key] = ['old' => $old, 'new' => $val];
                    }
                }
                $supplier->update($attributes);
            } else {
                $attributes['created_by_id'] = $user->id;
                $attributes['is_active'] = true;
                $supplier = Supplier::create($attributes);
                $changes['name'] = ['old' => null, 'new' => $supplier->name];
            }

            $disk = Storage::disk('secure_procurement');
            $docUpdates = [];
            $uploadedLabels = [];

            foreach ($uploadMap as $prop => $column) {
                $file = $this->{$prop};
                if ($file) {
                    $filename = str_replace('_path', '', $column) . '_' . time() . '.pdf';
                    $storedPath = $file->storeAs("suppliers/{$supplier->id}", $filename, 'secure_procurement');

                    $oldPath = $supplier->{$column};
                    if ($oldPath && $oldPath !== $storedPath && $disk->exists($oldPath)) {
                        $disk->delete($oldPath);
                    }

                    $docUpdates[$column] = $storedPath;
                    $label = Supplier::DOCUMENT_FIELDS[$column] ?? $column;
                    $uploadedLabels[] = $label;
                    $changes[$column] = ['old' => $oldPath ? 'Previous PDF' : null, 'new' => $file->getClientOriginalName()];
                }
            }

            if (!empty($docUpdates)) {
                $supplier->update($docUpdates);
            }

            $action = $isEdit ? 'UPDATED' : 'CREATED';
            if ($isEdit && empty(array_diff_key($changes, array_flip(array_keys(Supplier::DOCUMENT_FIELDS))))) {
                $action = 'DOCUMENT_UPLOADED';
            }

            $remarkParts = [];
            $remarkParts[] = $isEdit ? "Updated supplier record ({$supplier->name})." : "Added new supplier ({$supplier->name}).";
            if (!empty($uploadedLabels)) {
                $remarkParts[] = 'Uploaded PDFs: ' . implode(', ', $uploadedLabels) . '.';
            }

            SupplierLog::create([
                'supplier_id' => $supplier->id,
                'actor_user_id' => $user->id,
                'actor_employee_id' => $user->employee_id,
                'action' => $action,
                'changes' => $changes,
                'remarks' => implode(' ', $remarkParts),
                'created_at' => now(),
            ]);

            return $supplier;
        });

        $this->closeFormModal();
        $this->dispatch('toast', type: 'success', message: ($isEdit ? 'Updated supplier ' : 'Added supplier ') . $savedSupplier->name . ' and recorded audit log.');
    }

    public function toggleActive(string $supplierId): void
    {
        if (!auth()->user()?->canManageSuppliers()) {
            abort(403, 'Unauthorized.');
        }

        $supplier = Supplier::findOrFail($supplierId);
        $user = auth()->user();
        $nextActive = !$supplier->is_active;

        DB::transaction(function () use ($supplier, $nextActive, $user): void {
            $supplier->update([
                'is_active' => $nextActive,
                'updated_by_id' => $user->id,
            ]);

            SupplierLog::create([
                'supplier_id' => $supplier->id,
                'actor_user_id' => $user->id,
                'actor_employee_id' => $user->employee_id,
                'action' => $nextActive ? 'ACTIVATED' : 'DEACTIVATED',
                'changes' => ['is_active' => ['old' => !$nextActive, 'new' => $nextActive]],
                'remarks' => $nextActive
                    ? "Supplier {$supplier->name} marked Active."
                    : "Supplier {$supplier->name} deactivated.",
                'created_at' => now(),
            ]);
        });

        $this->dispatch('toast', type: 'success', message: "Supplier {$supplier->name} " . ($nextActive ? 'activated' : 'deactivated') . '.');
    }

    public function openLogsModal(string $supplierId): void
    {
        $this->viewingLogsSupplierId = $supplierId;
        $this->showLogsModal = true;
    }

    public function closeLogsModal(): void
    {
        $this->showLogsModal = false;
        $this->viewingLogsSupplierId = null;
    }

    protected function resetForm(): void
    {
        $this->resetErrorBag();
        $this->editingSupplierId = null;
        $this->name = '';
        $this->address = '';
        $this->contactNumber = '';
        $this->contactPerson = '';
        $this->email = '';
        $this->philgepsNumber = '';
        $this->philhealthEmployerNumber = '';
        $this->businessPermitPdf = null;
        $this->omnibusSwornStatementPdf = null;
        $this->itrTaxClearancePdf = null;
        $this->philgepsCertificatePdf = null;
        $this->philhealthContributionCertPdf = null;
    }

    public function render()
    {
        $query = Supplier::query()->with(['creator', 'updater']);

        if ($this->statusFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($this->statusFilter === 'inactive') {
            $query->where('is_active', false);
        }

        if (trim($this->search) !== '') {
            $term = '%' . mb_strtolower(trim($this->search)) . '%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw("LOWER(COALESCE(address, '')) LIKE ?", [$term])
                    ->orWhereRaw("LOWER(COALESCE(contact_person, '')) LIKE ?", [$term])
                    ->orWhereRaw("LOWER(COALESCE(philgeps_number, '')) LIKE ?", [$term])
                    ->orWhereRaw("LOWER(COALESCE(philhealth_employer_number, '')) LIKE ?", [$term]);
            });
        }

        $suppliers = $query->orderBy('name')->paginate(12);

        $editingSupplier = $this->editingSupplierId
            ? Supplier::find($this->editingSupplierId)
            : null;

        $viewingLogsSupplier = $this->viewingLogsSupplierId
            ? Supplier::with(['logs.actorUser', 'logs.actorEmployee'])->find($this->viewingLogsSupplierId)
            : null;

        $stats = [
            'total' => Supplier::count(),
            'active' => Supplier::where('is_active', true)->count(),
            'inactive' => Supplier::where('is_active', false)->count(),
        ];

        return view('livewire.procurement.supplier-management', [
            'suppliers' => $suppliers,
            'editingSupplier' => $editingSupplier,
            'viewingLogsSupplier' => $viewingLogsSupplier,
            'stats' => $stats,
        ]);
    }
}
