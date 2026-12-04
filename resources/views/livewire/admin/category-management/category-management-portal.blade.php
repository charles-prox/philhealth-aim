<div class="p-container-padding bg-background flex flex-col gap-6">
    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-xl font-bold text-on-surface">COA Category Management</h1>
            <p class="text-xs text-on-surface-variant mt-1">Register and manage active procurement categories, budget classes, and UACS object codes.</p>
        </div>
        <button wire:click="openCreateModal" class="px-4 py-2.5 bg-primary text-on-primary hover:bg-[#003366] rounded-lg text-xs font-bold shadow-sm transition-colors flex items-center gap-2">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
            Add New Category
        </button>
    </div>

    <!-- Search Controls -->
    <div class="flex gap-4">
        <input type="text" wire:model.live="search" placeholder="Search by category name or UACS code..." class="w-full max-w-sm text-xs p-2.5 bg-surface border border-outline-variant rounded-lg focus:outline-primary shadow-sm" />
    </div>

    <!-- Categories List Table -->
    <div class="bg-white border border-outline-variant rounded-xl overflow-hidden shadow-sm">
        <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full border-collapse text-left text-xs">
            <thead class="bg-surface-container-high border-b border-outline-variant font-bold text-on-surface-variant">
                <tr>
                    <th class="p-4">Category Name</th>
                    <th class="p-4">UACS Code</th>
                    <th class="p-4">Budget Classification</th>
                    <th class="p-4">Tracking Requirement</th>
                    <th class="p-4">Required Attachment</th>
                    <th class="p-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-outline-variant font-semibold text-on-surface">
                @forelse($categories as $cat)
                    <tr class="hover:bg-surface-container-low transition-colors">
                        <td class="p-4 font-bold">{{ $cat->name }}</td>
                        <td class="p-4 font-mono text-outline">{{ $cat->uacs_code }}</td>
                        <td class="p-4">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase {{ $cat->budget_class === 'MOOE' ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-100 text-amber-900' }}">
                                {{ $cat->budget_class === 'MOOE' ? 'MOOE' : 'Capital Outlay' }}
                            </span>
                        </td>
                        <td class="p-4">
                            <span class="px-2 py-0.5 rounded bg-surface-container-highest text-on-surface text-[10px] font-bold">
                                {{ $cat->tracking_type }}
                            </span>
                        </td>
                        <td class="p-4 text-on-surface-variant">{{ $cat->audit_requirement }}</td>
                        <td class="p-4 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <x-icon-button wire:click="openEditModal({{ $cat->id }})"
                                               icon="edit"
                                               variant="tertiary"
                                               size="sm"
                                               tooltip="Edit Category" />
                                <x-icon-button wire:click="openDeleteModal({{ $cat->id }})"
                                               icon="delete"
                                               variant="danger-ghost"
                                               size="sm"
                                               tooltip="Delete Category" />
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-8 text-center text-on-surface-variant">No matching categories found in the registry.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
        <x-pagination :paginator="$categories" label="categories" />
    </div>

    <!-- Compliant Partials Modal Inclusion -->
    @include('livewire.admin.category-management.partials.category-modals')
</div>
