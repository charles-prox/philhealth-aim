<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Procurement Categories')

    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h1 class="text-xl font-bold text-on-surface">Procurement Categories (Small Value Procurement)</h1>
            <p class="text-xs text-on-surface-variant mt-1">
                Official Small Value Procurement (Section 34) categories grouped per SVP checklist under PhilHealth Corporate Memorandum No. 2026-0001.
            </p>
        </div>
        <span class="px-3 py-1.5 rounded-full bg-[#d5e3ff] text-[#001b3c] text-[11px] font-bold">
            CM 2026-0001 · SVP1–SVP4
        </span>
    </div>

    {{-- Search & Action Controls --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3 flex-1">
            <input type="text"
                   wire:model.live.debounce.250ms="search"
                   placeholder="Search by SVP code (e.g. SVP1) or category name..."
                   class="w-full max-w-md text-xs p-2.5 bg-surface border border-outline-variant rounded-lg focus:outline-primary shadow-sm" />
            <div class="w-44">
                <x-form-select
                    size="sm"
                    icon="filter_list"
                    wire:model.live="statusFilter"
                    :options="[
                        'all' => 'All Categories',
                        'active' => 'Active Only',
                        'inactive' => 'Deactivated Only',
                    ]"
                />
            </div>
        </div>
        @if($isSystemAdmin)
            <x-primary-button wire:click="openCreateModal" icon="add">
                Add Category / SVP
            </x-primary-button>
        @endif
    </div>

    {{-- Grouped SVP Categories List --}}
    <x-skeleton variant="list" :rows="4" wire:loading wire:target="search, statusFilter" />
    <div wire:loading.remove wire:target="search, statusFilter" class="flex flex-col gap-5">
        @forelse($groupedCategories as $svpCode => $items)
            @php
                $representative = $items->first();
                $requiredCount = $representative->required_checklist_count;
                $optionalCount = $representative->optional_checklist_count;
                $totalChecklist = count($representative->checklist_items ?? []);
            @endphp
            <div class="bg-white border border-outline-variant rounded-xl overflow-hidden shadow-sm">
                {{-- SVP Group Header --}}
                <div class="px-5 py-3.5 bg-surface-container-high border-b border-outline-variant flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-md bg-[#001e40] text-white font-mono text-xs font-bold tracking-wider">
                            {{ $svpCode }}
                        </span>
                        <div>
                            <h2 class="text-xs font-bold text-[#001e40] uppercase tracking-wider">
                                {{ $representative->mode_of_procurement }}
                            </h2>
                            <p class="text-[11px] text-on-surface-variant mt-0.5">
                                {{ $items->count() }} {{ \Illuminate\Support\Str::plural('category', $items->count()) }} · {{ $totalChecklist }} checklist items ({{ $requiredCount }} required{{ $optionalCount > 0 ? ", {$optionalCount} if applicable" : '' }})
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                            {{ $requiredCount }} Required
                        </span>
                        @if($optionalCount > 0)
                            <span class="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                {{ $optionalCount }} If Applicable
                            </span>
                        @endif
                        <x-icon-button wire:click="openChecklistModal({{ $representative->id }})"
                                       icon="checklist"
                                       variant="tertiary"
                                       size="sm"
                                       tooltip="View {{ $svpCode }} Document Checklist" />
                        @if($isSystemAdmin)
                            <x-secondary-button size="sm" icon="add" wire:click="openCreateModal('{{ $svpCode }}')">
                                Add to {{ $svpCode }}
                            </x-secondary-button>
                        @endif
                    </div>
                </div>

                {{-- Individual Categories List --}}
                <ul class="divide-y divide-outline-variant">
                    @foreach($items as $index => $cat)
                        @php $prCount = $usageCounts[$cat->name] ?? 0; @endphp
                        <li class="px-5 py-3.5 flex items-center justify-between gap-4 hover:bg-surface-container-low transition-colors {{ !$cat->is_active ? 'opacity-65 bg-gray-50/70' : '' }}">
                            <div class="flex items-start gap-3 min-w-0 flex-1">
                                <span class="mt-0.5 w-5 h-5 rounded-full bg-[#d5e3ff] text-[#001b3c] font-mono text-[10px] font-bold flex items-center justify-center shrink-0">
                                    {{ $index + 1 }}
                                </span>
                                <div class="min-w-0">
                                    <span class="text-xs font-bold text-[#001e40] leading-snug break-words">
                                        {{ $cat->name }}
                                    </span>
                                    @if(!$cat->is_active)
                                        <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 border border-gray-300 text-[10px] font-bold uppercase">
                                            Deactivated
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                @php
                                    $docType = strtoupper((string) ($cat->order_document_type ?: 'PO')) === 'JO' ? 'JO' : 'PO';
                                @endphp
                                @if($isSystemAdmin)
                                    <button type="button"
                                            wire:click="toggleOrderDocumentType({{ $cat->id }})"
                                            title="Click to switch between Purchase Order (PO) and Job Order (JO)"
                                            class="aim-spring-btn inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition-colors {{ $docType === 'JO' ? 'bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100' : 'bg-[#d5e3ff] text-[#001b3c] border-[#9cb7e8] hover:bg-[#c3d7ff]' }}">
                                        <x-icon name="swap_horiz" class="text-[14px]" />
                                        <span>{{ $docType }}</span>
                                    </button>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $docType === 'JO' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-[#d5e3ff] text-[#001b3c] border-[#9cb7e8]' }}">
                                        {{ $docType }}
                                    </span>
                                @endif
                                <span class="px-2.5 py-0.5 rounded-full bg-surface-container-highest text-on-surface text-[11px] font-bold" title="Linked Purchase Requests">
                                    {{ $prCount }} {{ \Illuminate\Support\Str::plural('PR', $prCount) }}
                                </span>
                                <x-icon-button wire:click="openChecklistModal({{ $cat->id }})"
                                               icon="checklist"
                                               variant="tertiary"
                                               size="sm"
                                               tooltip="View {{ $svpCode }} Document Checklist" />
                                @if($isSystemAdmin)
                                    <x-icon-button wire:click="openEditModal({{ $cat->id }})"
                                                   icon="edit"
                                                   variant="tertiary"
                                                   size="sm"
                                                   tooltip="Edit Category & Checklist" />
                                    <x-icon-button wire:click="toggleActive({{ $cat->id }})"
                                                   :icon="$cat->is_active ? 'block' : 'check_circle'"
                                                   :variant="$cat->is_active ? 'danger' : 'primary'"
                                                   size="sm"
                                                   :tooltip="$cat->is_active ? 'Deactivate Category' : 'Activate Category'" />
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @empty
            <div class="bg-white border border-outline-variant rounded-xl p-8 text-center text-xs text-on-surface-variant shadow-sm">
                No matching Small Value Procurement categories found.
            </div>
        @endforelse
    </div>

    @include('livewire.admin.category-management.partials.category-modals')
</div>
