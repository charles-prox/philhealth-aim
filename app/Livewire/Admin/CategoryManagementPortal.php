<?php

namespace App\Livewire\Admin;

use App\Models\ProcurementCategory;
use App\Services\CategoryManagementService;
use Livewire\Component;

class CategoryManagementPortal extends Component
{
    public string $search = '';

    public string $statusFilter = 'all';

    public ?int $selectedCategoryId = null;

    public bool $showChecklistModal = false;

    // Create / Edit Category & Checklist Modal
    public bool $showFormModal = false;

    public ?int $editingCategoryId = null;

    public string $svpMode = 'existing';

    public string $svpCode = 'SVP1';

    public string $newSvpCode = '';

    public string $categoryName = '';

    public string $modeOfProcurement = ProcurementCategory::MODE_SVP;

    public string $trackingType = 'SERVICE';

    public string $orderDocumentType = 'PO';

    public array $checklistRows = [];

    public function getSelectedCategoryProperty(): ?ProcurementCategory
    {
        return $this->selectedCategoryId
            ? ProcurementCategory::svpOnly()->find($this->selectedCategoryId)
            : null;
    }

    public function openChecklistModal(int $id): void
    {
        $this->selectedCategoryId = $id;
        $this->showChecklistModal = true;
    }

    public function closeChecklistModal(): void
    {
        $this->reset(['showChecklistModal', 'selectedCategoryId']);
    }

    public function openCreateModal(?string $presetSvpCode = null): void
    {
        $this->ensureSystemAdmin();
        $this->resetErrorBag();
        $this->editingCategoryId = null;

        $existingCodes = $this->existingSvpCodes();
        $code = $presetSvpCode && in_array($presetSvpCode, $existingCodes, true)
            ? $presetSvpCode
            : ($existingCodes[0] ?? 'SVP1');

        $this->svpMode = empty($existingCodes) ? 'new' : 'existing';
        $this->svpCode = $code;
        $this->newSvpCode = '';
        $this->categoryName = '';
        $this->modeOfProcurement = ProcurementCategory::MODE_SVP;
        $this->trackingType = 'SERVICE';
        $this->orderDocumentType = strtoupper($code) === 'SVP2' ? 'JO' : 'PO';
        $this->checklistRows = $this->loadTemplateChecklistFor($code);
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $this->ensureSystemAdmin();
        $this->resetErrorBag();

        $cat = ProcurementCategory::svpOnly()->findOrFail($id);
        $this->editingCategoryId = $cat->id;
        $this->svpMode = 'existing';
        $this->svpCode = $cat->svp_code;
        $this->newSvpCode = '';
        $this->categoryName = $cat->name;
        $this->modeOfProcurement = $cat->mode_of_procurement ?: ProcurementCategory::MODE_SVP;
        $this->trackingType = $cat->tracking_type ?: 'SERVICE';
        $this->orderDocumentType = strtoupper((string) ($cat->order_document_type ?: 'PO')) === 'JO' ? 'JO' : 'PO';
        $this->checklistRows = collect($cat->checklist_items ?? [])
            ->map(fn ($item, $idx) => [
                'number' => (int) ($item['number'] ?? ($idx + 1)),
                'label' => (string) ($item['label'] ?? ''),
                'presentation' => (string) ($item['presentation'] ?? 'original'),
                'required' => (bool) ($item['required'] ?? true),
            ])
            ->values()
            ->all();

        if (empty($this->checklistRows)) {
            $this->checklistRows = $this->defaultStarterChecklist();
        }

        $this->showFormModal = true;
    }

    public function closeFormModal(): void
    {
        $this->showFormModal = false;
        $this->editingCategoryId = null;
        $this->resetErrorBag();
    }

    public function updatedSvpCode(string $value): void
    {
        if (!$this->editingCategoryId && $this->svpMode === 'existing') {
            $this->checklistRows = $this->loadTemplateChecklistFor($value);
        }
    }

    public function updatedSvpMode(string $value): void
    {
        if (!$this->editingCategoryId) {
            $this->checklistRows = $value === 'existing'
                ? $this->loadTemplateChecklistFor($this->svpCode)
                : $this->defaultStarterChecklist();
        }
    }

    public function addChecklistRow(): void
    {
        $this->ensureSystemAdmin();
        $this->checklistRows[] = [
            'number' => count($this->checklistRows) + 1,
            'label' => '',
            'presentation' => 'original',
            'required' => true,
        ];
    }

    public function removeChecklistRow(int $index): void
    {
        $this->ensureSystemAdmin();
        if (count($this->checklistRows) <= 1) {
            return;
        }

        unset($this->checklistRows[$index]);
        $this->checklistRows = array_values($this->checklistRows);
    }

    public function saveCategory(): void
    {
        $this->ensureSystemAdmin();

        $resolvedCode = $this->svpMode === 'new'
            ? strtoupper(preg_replace('/\s+/', '', trim($this->newSvpCode)))
            : strtoupper(trim($this->svpCode));

        if ($this->svpMode === 'new') {
            if ($resolvedCode === '' || !preg_match('/^SVP[A-Z0-9_-]*$/', $resolvedCode)) {
                $this->addError('newSvpCode', 'New SVP code must start with SVP (e.g. SVP4, SVP5).');

                return;
            }
        }

        $this->validate([
            'categoryName' => [
                'required',
                'string',
                'max:255',
                $this->editingCategoryId
                    ? 'unique:procurement_categories,name,' . $this->editingCategoryId
                    : 'unique:procurement_categories,name',
            ],
            'modeOfProcurement' => 'required|string|max:255',
            'trackingType' => 'required|in:SERVICE,CONSUMABLE',
            'orderDocumentType' => 'required|in:PO,JO',
            'checklistRows' => 'required|array|min:1',
            'checklistRows.*.label' => 'required|string|max:500',
            'checklistRows.*.presentation' => 'required|string|max:100',
        ], [
            'categoryName.required' => 'Category name is required.',
            'categoryName.unique' => 'A procurement category with this name already exists.',
            'checklistRows.*.label.required' => 'Each checklist item must have a document description.',
        ]);

        $normalizedChecklist = collect($this->checklistRows)
            ->values()
            ->map(function (array $row, int $idx) use ($resolvedCode): array {
                $num = $idx + 1;

                return [
                    'key' => strtolower($resolvedCode) . '_' . $num,
                    'number' => $num,
                    'label' => trim((string) $row['label']),
                    'presentation' => trim((string) ($row['presentation'] ?: 'original')),
                    'required' => (bool) ($row['required'] ?? true),
                ];
            })
            ->all();

        $payload = [
            'svp_code' => $resolvedCode,
            'name' => trim($this->categoryName),
            'mode_of_procurement' => trim($this->modeOfProcurement),
            'budget_class' => 'MOOE',
            'tracking_type' => $this->trackingType,
            'order_document_type' => $this->orderDocumentType,
            'audit_requirement' => "Custom / CM 2026-0001 — {$resolvedCode} Checklist (" . count($normalizedChecklist) . ' documents)',
            'checklist_items' => $normalizedChecklist,
        ];

        if ($this->editingCategoryId) {
            $category = ProcurementCategory::svpOnly()->findOrFail($this->editingCategoryId);
            $category->update($payload);
            $msg = "Category \"{$category->name}\" updated.";
        } else {
            $payload['is_active'] = true;
            $category = ProcurementCategory::create($payload);
            $msg = "Category \"{$category->name}\" added under {$resolvedCode}.";
        }

        $this->closeFormModal();
        $this->dispatch('toast', type: 'success', message: $msg);
    }

    public function toggleActive(int $id): void
    {
        $this->ensureSystemAdmin();

        $category = ProcurementCategory::svpOnly()->findOrFail($id);
        $nextActive = !$category->is_active;
        $category->update(['is_active' => $nextActive]);

        $this->dispatch(
            'toast',
            type: 'success',
            message: "Category \"{$category->name}\" " . ($nextActive ? 'activated.' : 'deactivated.')
        );
    }

    public function toggleOrderDocumentType(int $id): void
    {
        $this->ensureSystemAdmin();

        $category = ProcurementCategory::svpOnly()->findOrFail($id);
        $nextType = strtoupper((string) ($category->order_document_type ?: 'PO')) === 'JO' ? 'PO' : 'JO';
        $category->update(['order_document_type' => $nextType]);

        $this->dispatch(
            'toast',
            type: 'success',
            message: "Category \"{$category->name}\" switched to {$nextType} (" . ($nextType === 'JO' ? 'Job Order' : 'Purchase Order') . ').'
        );
    }

    protected function ensureSystemAdmin(): void
    {
        if (!auth()->user()?->hasRole('System Admin')) {
            abort(403, 'Unauthorized: Only System Admin may manage procurement categories.');
        }
    }

    protected function existingSvpCodes(): array
    {
        return ProcurementCategory::svpOnly()
            ->pluck('svp_code')
            ->unique()
            ->values()
            ->all();
    }

    protected function loadTemplateChecklistFor(string $svpCode): array
    {
        $existing = ProcurementCategory::svpOnly()
            ->where('svp_code', $svpCode)
            ->first();

        $items = $existing?->checklist_items
            ?? (ProcurementCategory::svpChecklists()[$svpCode] ?? null);

        if (!empty($items)) {
            return collect($items)->map(fn ($item, $idx) => [
                'number' => (int) ($item['number'] ?? ($idx + 1)),
                'label' => (string) ($item['label'] ?? ''),
                'presentation' => (string) ($item['presentation'] ?? 'original'),
                'required' => (bool) ($item['required'] ?? true),
            ])->values()->all();
        }

        return $this->defaultStarterChecklist();
    }

    protected function defaultStarterChecklist(): array
    {
        return [
            [
                'number' => 1,
                'label' => 'Endorsement / Memo from the originating office',
                'presentation' => 'original',
                'required' => true,
            ],
            [
                'number' => 2,
                'label' => 'Purchase Request (PR)',
                'presentation' => '3 original copies',
                'required' => true,
            ],
            [
                'number' => 3,
                'label' => 'Approved Budget for the Contract (ABC) with attached ABC Computation approved by the Head of Office',
                'presentation' => '2 original copies',
                'required' => true,
            ],
        ];
    }

    public function render(CategoryManagementService $service)
    {
        $existingCodes = $this->existingSvpCodes();

        return view('livewire.admin.category-management.category-management-portal', [
            'groupedCategories' => $service->listGroupedSvpCategories($this->search, $this->statusFilter),
            'usageCounts' => $service->getUsageCounts(),
            'existingSvpCodes' => $existingCodes,
            'isSystemAdmin' => auth()->user()?->hasRole('System Admin') ?? false,
        ])->layout('layouts.app');
    }
}
