<?php

namespace App\Livewire\Admin;

use App\Models\ProcurementCategory;
use App\Services\CategoryManagementService;
use Livewire\Component;

class CategoryManagementPortal extends Component
{
    public string $search = '';

    public ?int $selectedCategoryId = null;

    public bool $showChecklistModal = false;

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

    public function render(CategoryManagementService $service)
    {
        return view('livewire.admin.category-management.category-management-portal', [
            'groupedCategories' => $service->listGroupedSvpCategories($this->search),
            'usageCounts' => $service->getUsageCounts(),
        ])->layout('layouts.app');
    }
}
