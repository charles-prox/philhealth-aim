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

    {{-- Search Controls --}}
    <div class="flex gap-4">
        <input type="text"
               wire:model.live="search"
               placeholder="Search by SVP code (e.g. SVP1) or category name..."
               class="w-full max-w-md text-xs p-2.5 bg-surface border border-outline-variant rounded-lg focus:outline-primary shadow-sm" />
    </div>

    {{-- Grouped SVP Categories List --}}
    <x-skeleton variant="list" :rows="4" wire:loading wire:target="search" />
    <div wire:loading.remove wire:target="search" class="flex flex-col gap-5">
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
                    </div>
                </div>

                {{-- Individual Categories List --}}
                <ul class="divide-y divide-outline-variant">
                    @foreach($items as $index => $cat)
                        @php $prCount = $usageCounts[$cat->name] ?? 0; @endphp
                        <li class="px-5 py-3.5 flex items-center justify-between gap-4 hover:bg-surface-container-low transition-colors">
                            <div class="flex items-start gap-3 min-w-0 flex-1">
                                <span class="mt-0.5 w-5 h-5 rounded-full bg-[#d5e3ff] text-[#001b3c] font-mono text-[10px] font-bold flex items-center justify-center shrink-0">
                                    {{ $index + 1 }}
                                </span>
                                <span class="text-xs font-bold text-[#001e40] leading-snug break-words">
                                    {{ $cat->name }}
                                </span>
                            </div>
                            <div class="flex items-center gap-3 shrink-0">
                                <span class="px-2.5 py-0.5 rounded-full bg-surface-container-highest text-on-surface text-[11px] font-bold" title="Linked Purchase Requests">
                                    {{ $prCount }} {{ \Illuminate\Support\Str::plural('PR', $prCount) }}
                                </span>
                                <x-icon-button wire:click="openChecklistModal({{ $cat->id }})"
                                               icon="checklist"
                                               variant="tertiary"
                                               size="sm"
                                               tooltip="View {{ $svpCode }} Document Checklist" />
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
