<div>
    @if($showChecklistModal && $this->selectedCategory)
        @php
            $cat = $this->selectedCategory;
            $items = $cat->checklist_items ?? [];
        @endphp
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
            <div class="w-full max-w-3xl bg-white border border-outline-variant rounded-2xl shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-outline-variant flex items-start justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded bg-[#001e40] text-white font-mono text-[11px] font-bold">
                                {{ $cat->svp_code }}
                            </span>
                            <span class="text-[11px] font-bold text-on-surface-variant uppercase tracking-wider">
                                {{ $cat->mode_of_procurement }}
                            </span>
                        </div>
                        <h3 class="text-sm font-bold text-[#001e40] leading-snug">{{ $cat->name }}</h3>
                    </div>
                    <button type="button"
                            wire:click="closeChecklistModal"
                            class="p-1.5 rounded-lg text-on-surface-variant hover:bg-surface-container-highest transition-colors"
                            title="Close">
                        <span class="material-symbols-outlined text-[20px]">close</span>
                    </button>
                </div>

                <div class="p-6 overflow-y-auto custom-scrollbar">
                    <table class="w-full border-collapse text-left text-xs">
                        <thead>
                            <tr class="bg-surface-container-high border-b border-outline-variant text-on-surface-variant">
                                <th class="p-3 w-12 text-center font-bold">#</th>
                                <th class="p-3 font-bold">Document / Requirement</th>
                                <th class="p-3 w-44 font-bold">Presentation</th>
                                <th class="p-3 w-28 text-center font-bold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant">
                            @foreach($items as $item)
                                @php $isRequired = (bool) ($item['required'] ?? true); @endphp
                                <tr class="hover:bg-surface-container-low">
                                    <td class="p-3 text-center font-mono font-bold text-[#001e40] align-top">
                                        {{ $item['number'] }}
                                    </td>
                                    <td class="p-3 text-on-surface font-medium leading-relaxed align-top">
                                        {{ $item['label'] }}
                                    </td>
                                    <td class="p-3 align-top">
                                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold {{ $isRequired ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                            {{ $item['presentation'] ?? 'original' }}
                                        </span>
                                    </td>
                                    <td class="p-3 text-center align-top">
                                        @if($isRequired)
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold">
                                                Required
                                            </span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                                If Applicable
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-3 bg-[#f9f9fe] border-t border-outline-variant flex items-center justify-between">
                    <span class="text-[11px] text-on-surface-variant font-medium">
                        Source: PhilHealth Corporate Memorandum No. 2026-0001 (Annex A)
                    </span>
                    <button type="button"
                            wire:click="closeChecklistModal"
                            class="px-4 py-1.5 bg-[#001e40] text-white hover:bg-[#003272] rounded-lg text-xs font-bold transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
