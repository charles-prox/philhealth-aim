            {{-- Main Purchase Request Table Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm relative overflow-hidden">

                {{-- Table Workspace Header --}}
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <x-icon name="view_list" class="text-[#001e40] text-[24px]" />
                        <h3 class="font-bold text-[#001e40] text-lg">
                            {{ $isReadOnly ? 'Office Division PR Tracker' : 'Personal PR Tracker' }}
                        </h3>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if($canFilterOffices ?? false)
                            @php
                                $registryOfficeOptions = ['all' => 'All Offices'] + $offices->mapWithKeys(fn ($office) => [
                                    (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                                ])->all();
                            @endphp
                            <div class="w-56">
                                <x-form-select
                                    size="sm"
                                    icon="apartment"
                                    searchable
                                    placeholder="All Offices"
                                    wire:model.live="officeFilter"
                                    :options="$registryOfficeOptions"
                                />
                            </div>
                        @endif
                        <div class="relative">
                            <x-icon name="search" class="absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]" />
                            <input type="text" 
                                   wire:model.live.debounce.300ms="search" 
                                   placeholder="Search PR or purpose..." 
                                   class="pl-9 pr-4 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none transition-all w-56 placeholder-[#43474f]/40"/>
                        </div>
                        @if($appGateCleared && !$isReadOnly)
                            <x-primary-button icon="add" wire:click="openNewPr" class="shrink-0">
                                New PR
                            </x-primary-button>
                        @elseif($isReadOnly)
                            <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800 shrink-0">
                                <x-icon name="visibility" class="text-[16px]" />
                                <span>Read-Only</span>
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-[#eeedf2] border border-[#c3c6d1] text-xs font-bold text-[#43474f] shrink-0">
                                <x-icon name="lock" class="text-[16px]" />
                                <span>APP Required</span>
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Table Skeleton Loading State --}}
                <x-skeleton variant="table" :rows="6" :cols="($showEndUserColumn ?? false) ? 8 : 7" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="search, officeFilter, gotoPage, nextPage, previousPage" />

                {{-- Registry Table --}}
                <div wire:loading.remove wire:target="search, officeFilter, gotoPage, nextPage, previousPage" class="overflow-x-auto lg:overflow-visible custom-scrollbar">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR Number</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                                @if($showEndUserColumn ?? false)
                                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                                @endif
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date Requested</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Request Type / Category</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Total Amount</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                            @forelse($folders as $folder)
                                <tr class="{{ $folder->urgency_row_class }}">
                                    <td class="p-table-cell-padding font-bold text-[#001e40] whitespace-nowrap">{{ $folder->pr_number ?? '—' }}</td>
                                    @php
                                        $purposeLines = explode("\n", trim($folder->overall_purpose ?: 'No purpose specified'));
                                        $firstLine = trim($purposeLines[0] ?? '');
                                        $hasMultipleLines = count($purposeLines) > 1 || strlen($firstLine) > 40;
                                        $displayPurpose = Str::limit($firstLine, 40) . ($hasMultipleLines ? '...' : '');
                                    @endphp
                                    <td class="p-table-cell-padding text-[#1a1c1f] relative {{ $hasMultipleLines ? 'group' : '' }}">
                                        <div class="{{ $hasMultipleLines ? 'cursor-help font-medium hover:text-[#001e40] transition-colors' : 'font-medium text-[#43474f]' }}">
                                            {{ $displayPurpose }}
                                        </div>
                                        @if(!empty($folder->resolved_event_dates))
                                            <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] {{ $folder->needs_po_reservation ? 'font-bold text-[#ba1a1a]' : ($folder->event_urgency_level === 'soon' ? 'font-bold text-amber-800' : 'font-medium text-[#43474f]') }}">
                                                <x-icon name="event" class="text-[13px] shrink-0" />
                                                <span>Event: {{ $folder->formatted_event_dates }}</span>
                                                @if($folder->needs_po_reservation && auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer']))
                                                    <button type="button"
                                                            wire:click="openReserveOrderModal('{{ $folder->id }}')"
                                                            class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-[#ba1a1a] text-white hover:bg-red-800 text-[9px] font-bold uppercase tracking-wide transition-colors">
                                                        Reserve {{ $folder->order_document_type }}
                                                    </button>
                                                @endif
                                            </div>
                                        @endif
                                        @if($hasMultipleLines)
                                            <!-- Custom Hover Tooltip (Scrollable) -->
                                            <div class="absolute left-0 top-full mt-1 hidden group-hover:block w-80 max-h-32 overflow-y-auto bg-white text-[#43474f] text-[12px] leading-relaxed p-3 rounded-lg shadow-lg border border-[#c3c6d1] z-50 whitespace-pre-line custom-scrollbar">{{ trim($folder->overall_purpose) ?: 'No purpose specified' }}</div>
                                        @endif
                                    </td>
                                    @if($showEndUserColumn ?? false)
                                        <td class="p-table-cell-padding">
                                            <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                            <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                                        </td>
                                    @endif
                                    <td class="p-table-cell-padding text-[#1a1c1f] whitespace-nowrap">{{ $folder->created_at->format('M d, Y') }}</td>
                                    <td class="p-table-cell-padding">
                                        <div class="font-bold text-[#001e40] leading-snug">
                                            {{ $folder->request_type_label }}
                                        </div>
                                        <div class="text-[11px] text-[#43474f] mt-0.5 leading-snug max-w-xs truncate" title="{{ $folder->procurement_category ?: '—' }}">
                                            {{ $folder->procurement_category ?: '—' }}
                                        </div>
                                    </td>
                                    <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                        ₱{{ number_format($folder->total_amount, 2) }}
                                    </td>
                                    <td class="p-table-cell-padding">
                                        <x-status-badges :folder="$folder" />
                                    </td>
                                    <td class="p-table-cell-padding text-right">
                                        <div class="relative inline-block text-left"
                                             x-data="{
                                                 open: false,
                                                 top: 0,
                                                 left: 0,
                                                 place() {
                                                     const rect = this.$refs.trigger.getBoundingClientRect();
                                                     const menu = this.$refs.menu;
                                                     const menuW = menu ? (menu.offsetWidth || 240) : 240;
                                                     const menuH = menu ? (menu.offsetHeight || 260) : 260;
                                                     const pad = 12;
                                                     const gap = 6;
                                                     let top;
                                                     if (rect.bottom + gap + menuH <= window.innerHeight - pad) {
                                                         top = rect.bottom + gap;
                                                     } else if (rect.top - gap - menuH >= pad) {
                                                         top = rect.top - gap - menuH;
                                                     } else {
                                                         top = Math.max(pad, window.innerHeight - menuH - pad);
                                                     }
                                                     const left = Math.max(pad, Math.min(rect.right - menuW, window.innerWidth - menuW - pad));
                                                     this.top = top;
                                                     this.left = left;
                                                 },
                                                 toggle() {
                                                     this.open = !this.open;
                                                     if (this.open) {
                                                         this.place();
                                                         this.$nextTick(() => this.place());
                                                     }
                                                 }
                                             }"
                                             @resize.window="if (open) place()"
                                             @scroll.window="if (open) place()">
                                            <button type="button"
                                                    x-ref="trigger"
                                                    @click="toggle()"
                                                    class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-all flex items-center justify-center" 
                                                    title="Actions">
                                                <x-icon name="more_vert" class="text-[20px]" />
                                            </button>
                                            
                                            <template x-teleport="body">
                                                <div x-show="open"
                                                     x-ref="menu"
                                                     @click.outside="open = false"
                                                     @keydown.escape.window="open = false"
                                                     x-transition:enter="transition ease-out duration-150"
                                                     x-transition:enter-start="opacity-0 scale-95"
                                                     x-transition:enter-end="opacity-100 scale-100"
                                                     x-transition:leave="transition ease-in duration-75"
                                                     x-transition:leave-start="opacity-100 scale-100"
                                                     x-transition:leave-end="opacity-0 scale-95"
                                                     class="fixed z-[99999] w-60 max-h-[calc(100vh-24px)] overflow-y-auto custom-scrollbar rounded-xl shadow-xl bg-white border border-[#c3c6d1]"
                                                     style="display: none;"
                                                     :style="`top: ${top}px; left: ${left}px;`"
                                                     @click="open = false">
                                                    <div class="p-1.5 space-y-1 text-left">
                                                        {{-- View PR Details --}}
                                                        <button wire:click="viewDetails('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="info" class="text-[18px]" />
                                                            <span>View PR Details</span>
                                                        </button>

                                                        {{-- View PDF Form & Print RFQ --}}
                                                        @if(!in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER']))
                                                            <button wire:click="generateAndViewPdf('{{ $folder->id }}')" wire:loading.attr="disabled" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all relative whitespace-nowrap">
                                                                <x-icon name="visibility" class="text-[18px]" />
                                                                <span>View PDF Form</span>
                                                            </button>
                                                            @if($folder->canUserPrintRfq(auth()->user()))
                                                                <a href="{{ route('procurement.rfq.pdf', $folder->id) }}" target="_blank" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="print" class="text-[18px]" />
                                                                    <span>Print RFQ</span>
                                                                </a>
                                                            @endif
                                                            @if($folder->canUserManageCanvass(auth()->user()))
                                                                <a href="{{ route('procurement.canvass', $folder->id) }}" wire:navigate class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="gavel" class="text-[18px]" />
                                                                    <span>Record RFQ / Canvass</span>
                                                                </a>
                                                            @endif
                                                            @if(auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer']) && $folder->requiresPoJo() && !in_array($folder->status, ['PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true))
                                                                <button wire:click="openReserveOrderModal('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-indigo-800 hover:bg-indigo-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="lock_clock" class="text-[18px]" />
                                                                    <span>Reserve {{ $folder->order_document_type }} Number</span>
                                                                </button>
                                                            @endif
                                                        @endif

                                                        {{-- Audit Log History --}}
                                                        <button wire:click="viewHistory('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#43474f] hover:bg-[#f4f3f8] hover:text-[#001e40] rounded-lg transition-all whitespace-nowrap">
                                                            <x-icon name="history" class="text-[18px]" />
                                                            <span>View Audit Trail</span>
                                                        </button>

                                                        @if(!$isReadOnly && $folder->status === 'PENDING_CANCELLATION')
                                                            <button type="button"
                                                                    @click="window.aimConfirm({
                                                                        title: 'Withdraw Cancellation Request?',
                                                                        message: 'This will restore the Purchase Request back to its previous active status without cancelling it.',
                                                                        type: 'info',
                                                                        icon: 'restore_from_trash',
                                                                        confirmLabel: 'Withdraw Request',
                                                                        onConfirm: () => $wire.withdrawCancellation('{{ $folder->id }}')
                                                                    })"
                                                                    class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                <x-icon name="restore_from_trash" class="text-[18px]" />
                                                                <span>Withdraw Cancellation Request</span>
                                                            </button>
                                                        @elseif(!$isReadOnly && in_array($folder->status, ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED'], true))
                                                            <button type="button"
                                                                    @click="window.aimConfirm({
                                                                        title: 'Clone as New Draft PR?',
                                                                        message: 'Creates a brand-new Draft PR with the same items and purpose (re-checking live COB/APP budget) while keeping this cancelled PR archived for COA.',
                                                                        type: 'info',
                                                                        icon: 'content_copy',
                                                                        confirmLabel: 'Clone as New PR',
                                                                        onConfirm: () => $wire.cloneCancelledPr('{{ $folder->id }}')
                                                                    })"
                                                                    class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                <x-icon name="content_copy" class="text-[18px]" />
                                                                <span>Clone as New PR</span>
                                                            </button>
                                                        @elseif(!$isReadOnly && !in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'PENDING_CANCELLATION'], true))
                                                            @if(!empty($folder->resolved_event_dates))
                                                                <button wire:click="openPostponeModal('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="event_repeat" class="text-[18px]" />
                                                                    <span>Postpone / Reschedule Event</span>
                                                                </button>
                                                            @endif
                                                            <button wire:click="openCancelLifecycleModal('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#ba1a1a] hover:bg-red-50 rounded-lg transition-all whitespace-nowrap">
                                                                <x-icon name="cancel" class="text-[18px]" />
                                                                <span>Request Cancellation</span>
                                                            </button>
                                                        @endif

                                                        @if(!$isReadOnly)
                                                            @if($folder->status === 'CREATOR_SIGNED')
                                                                <div class="h-px bg-[#eeedf2] my-1"></div>
                                                                <a href="{{ route('transmittals.index', ['tab' => 'forward']) }}" wire:navigate class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="send" class="text-[18px]" />
                                                                    <span>Forward via Transmittal</span>
                                                                </a>
                                                                <button type="button"
                                                                        @click="window.aimConfirm({
                                                                            title: 'Recall PR Back to Draft?',
                                                                            message: 'This will unlock this PR back to Draft so you can edit it before forwarding to the Recommending Officer.',
                                                                            type: 'info',
                                                                            icon: 'edit_note',
                                                                            confirmLabel: 'Recall & Edit',
                                                                            onConfirm: () => $wire.recallForEdit('{{ $folder->id }}')
                                                                        })"
                                                                        class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-amber-800 hover:bg-amber-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="edit_note" class="text-[18px]" />
                                                                    <span>Recall for Edit</span>
                                                                </button>
                                                            @endif

                                                            @if(in_array($folder->status, ['RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'], true))
                                                                <div class="h-px bg-[#eeedf2] my-1"></div>
                                                                <button wire:click="editPr('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-amber-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="edit" class="text-[18px]" />
                                                                    <span>Edit &amp; Resubmit PR</span>
                                                                </button>
                                                                <a href="{{ route('procurement.review', $folder->id) }}" wire:navigate class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#1f477b] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="draw" class="text-[18px]" />
                                                                    <span>Review &amp; Resubmit</span>
                                                                </a>
                                                            @endif

                                                            @if($folder->status === 'DRAFT')
                                                                <div class="h-px bg-[#eeedf2] my-1"></div>
                                                                {{-- Route for Signature --}}
                                                                <a href="{{ route('procurement.review', $folder->id) }}" wire:navigate class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#1f477b] hover:bg-blue-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="draw" class="text-[18px]" />
                                                                    <span>Review &amp; Sign</span>
                                                                </a>

                                                                {{-- Edit Draft --}}
                                                                <button wire:click="editPr('{{ $folder->id }}')" class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#001e40] hover:bg-[#f4f3f8] hover:text-black rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="edit" class="text-[18px]" />
                                                                    <span>Edit Draft</span>
                                                                </button>

                                                                {{-- Delete Draft --}}
                                                                <button type="button"
                                                                        @click="window.aimConfirm({
                                                                            title: 'Delete Purchase Request Draft?',
                                                                            message: 'Are you sure you want to delete this Purchase Request draft? This action is irreversible, and all locked allocations will be released back to the COB Matrix.',
                                                                            type: 'danger',
                                                                            icon: 'delete',
                                                                            confirmLabel: 'Delete & Release',
                                                                            onConfirm: () => $wire.deletePr('{{ $folder->id }}')
                                                                        })"
                                                                        class="flex items-center gap-2.5 w-full px-3 py-2 text-xs font-bold text-[#ba1a1a] hover:bg-red-50 rounded-lg transition-all whitespace-nowrap">
                                                                    <x-icon name="delete" class="text-[18px]" />
                                                                    <span>Delete Draft</span>
                                                                </button>
                                                            @endif
                                                        @endif
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($showEndUserColumn ?? false) ? 8 : 7 }}" class="px-6 py-20 text-center">
                                        <div class="flex flex-col items-center gap-3 text-[#43474f]">
                                            <x-icon name="receipt_long" class="text-[56px] text-[#c3c6d1]" />
                                            @if($search)
                                                <p class="font-bold text-[#001e40] text-lg">No Results Found</p>
                                                <p class="text-[13px] text-[#43474f] max-w-xs">We couldn't find any procurement folders matching "{{ $search }}".</p>
                                            @else
                                                <p class="font-bold text-[#001e40] text-lg">No Purchase Requests Found</p>
                                                <p class="text-[13px] text-[#43474f] max-w-xs">There are no procurement requests yet. Create the first one to start tracking your purchasing pipeline.</p>
                                                @if($appGateCleared && !$isReadOnly)
                                                    <x-primary-button icon="add" class="mt-2" x-on:click="$dispatch('open-new-pr')">Create First PR</x-primary-button>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Standard Reusable Pagination --}}
                <x-pagination :paginator="$folders" label="PRs" />
            </div>
