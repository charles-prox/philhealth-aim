{{-- Shared Teleported Modals for Event Postponement, PR/PO Cancellation, and Supplier PO Refusal --}}
@teleport('body')
<div>
    {{-- 1. Postpone / Reschedule Event Modal --}}
    @if ($showPostponeModal ?? false)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeLifecycleModals"
             @keydown.escape.window="$wire.closeLifecycleModals()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-[#f9f9fe] border-b border-[#eeedf2] flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-blue-50 border border-blue-200 flex items-center justify-center text-[#001e40]">
                            <x-icon name="event_repeat" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#001e40]">Postpone / Reschedule Event</h3>
                            <p class="text-[11px] text-[#43474f]">Generates an official Notice of Postponement (for End-User &amp; Head of Office signatures) and updates the Events Calendar.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeLifecycleModals" class="p-1.5 hover:bg-[#eeedf2] rounded-lg text-[#43474f] hover:text-[#001e40] transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="submitPostponement" class="p-6 space-y-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            New Event Date(s) <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <x-event-date-picker
                            wire:model="postponeEventDates"
                            placeholder="Select new event date(s)..."
                            :error="$errors->first('postponeEventDates')"
                        />
                        @error('postponeEventDates') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Reason for Postponement / Reschedule <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="lifecycleReason" rows="3"
                                  placeholder="Explain why the event is being rescheduled..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('lifecycleReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Supporting Memo / Supplier Conforme (Optional PDF / Image)
                        </label>
                        <input type="file" wire:model="lifecycleFile" accept=".pdf,.jpg,.jpeg,.png"
                               class="block w-full text-xs text-[#43474f] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#001e40] file:text-white" />
                        @error('lifecycleFile') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeLifecycleModals">Cancel</x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="event_repeat" wire:loading.attr="disabled">
                            Reschedule &amp; Generate Notice
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 2. Stage-Gated Cancel PR / PO Modal --}}
    @if ($showCancelLifecycleModal ?? false)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeLifecycleModals"
             @keydown.escape.window="$wire.closeLifecycleModals()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-red-50/70 border-b border-red-200 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-red-100 border border-red-200 flex items-center justify-center text-red-700">
                            <x-icon name="cancel" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-red-900">Request Procurement Cancellation</h3>
                            <p class="text-[11px] text-red-800/80">Sets status to Pending Cancellation and generates the official Request for Cancellation PDF for signatures. Budget remains reserved until confirmed by GSU / Procurement Officer.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeLifecycleModals" class="p-1.5 hover:bg-red-100 rounded-lg text-red-700 transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="submitCancellation" class="p-6 space-y-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Justification / Reason for Cancellation <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="lifecycleReason" rows="3"
                                  placeholder="e.g., Activity / event formally cancelled per office memorandum..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('lifecycleReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Supporting Cancellation Memo (Optional PDF / Image)
                        </label>
                        <input type="file" wire:model="lifecycleFile" accept=".pdf,.jpg,.jpeg,.png"
                               class="block w-full text-xs text-[#43474f] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#001e40] file:text-white" />
                        @error('lifecycleFile') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeLifecycleModals">Back</x-secondary-button>
                        <x-danger-button type="submit" size="sm" icon="cancel" wire:loading.attr="disabled">
                            Submit Request &amp; Generate Notice
                        </x-danger-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 3. Record Supplier PO/JO Refusal & 2nd-Lowest Fallback Modal (GSU Desk) --}}
    @if ($showSupplierRefusalModal ?? false)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeLifecycleModals"
             @keydown.escape.window="$wire.closeLifecycleModals()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-amber-50/70 border-b border-amber-200 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 border border-amber-200 flex items-center justify-center text-amber-800">
                            <x-icon name="assignment_return" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#001e40]">Supplier Refusal / Non-Acknowledgement of PO</h3>
                            <p class="text-[11px] text-[#43474f]">Cancels the unacknowledged PO (preserving COA number history), logs a supplier incident, and promotes the 2nd lowest bidder or re-canvasses.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeLifecycleModals" class="p-1.5 hover:bg-amber-100 rounded-lg text-amber-800 transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="submitSupplierRefusal" class="p-6 space-y-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Unacknowledged PO / JO <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <x-form-select
                            size="sm"
                            wire:model="refusalPoId"
                            placeholder="Select active PO/JO..."
                            :options="$refusalPoOptions ?? []"
                            :error="$errors->first('refusalPoId')"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Next Procurement Action <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <x-form-select
                            size="sm"
                            wire:model="refusalNextAction"
                            :options="[
                                'AWARD_SECOND_LOWEST' => 'Award to 2nd Lowest Responsive Bidder (Amended AOC)',
                                'RECANVASS' => 'Return to Canvassing (Record New RFQs)',
                            ]"
                        />
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Supplier Refusal / Inability Reason <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="lifecycleReason" rows="3"
                                  placeholder="e.g., Supplier sent letter of regret stating items are out of stock / cannot deliver on schedule..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('lifecycleReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Upload Supplier Letter of Regret / Refusal (PDF / Image)
                        </label>
                        <input type="file" wire:model="lifecycleFile" accept=".pdf,.jpg,.jpeg,.png"
                               class="block w-full text-xs text-[#43474f] file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-[#001e40] file:text-white" />
                        @error('lifecycleFile') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeLifecycleModals">Cancel</x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="gavel" wire:loading.attr="disabled">
                            Cancel PO &amp; Process Fallback
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 4. Return Approved / Canvassing PR for Revision Modal (GSU Desk) --}}
    @if ($showReturnRevisionModal ?? false)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeLifecycleModals"
             @keydown.escape.window="$wire.closeLifecycleModals()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-amber-50/70 border-b border-amber-200 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-amber-100 border border-amber-200 flex items-center justify-center text-amber-800">
                            <x-icon name="edit_note" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#001e40]">Return PR for Revision</h3>
                            <p class="text-[11px] text-[#43474f]">Archives the current PR PDF as a revision snapshot, clears prior signatures, and unlocks the PR for the creator to edit and re-route.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeLifecycleModals" class="p-1.5 hover:bg-amber-100 rounded-lg text-amber-800 transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="submitReturnForRevision" class="p-6 space-y-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Revision Reason / Required Changes <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="lifecycleReason" rows="3"
                                  placeholder="e.g., Unit price / quantity adjustment requested by end-user prior to canvassing..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('lifecycleReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeLifecycleModals">Cancel</x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="edit_note" wire:loading.attr="disabled">
                            Archive &amp; Return for Revision
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- 5. Reserve Sequential PO / JO Number Modal (GSU Desk — Imminent Events) --}}
    @if ($showReserveOrderModal ?? false)
        <div class="fixed inset-0 bg-[#001e40]/45 backdrop-blur-sm z-[9999] flex items-center justify-center p-4 overflow-y-auto"
             wire:click.self="closeLifecycleModals"
             @keydown.escape.window="$wire.closeLifecycleModals()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in my-8">
                <div class="px-6 py-4 bg-indigo-50/70 border-b border-indigo-200 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-indigo-100 border border-indigo-200 flex items-center justify-center text-indigo-800">
                            <x-icon name="lock_clock" class="text-[20px]" />
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-[#001e40]">Reserve {{ $reserveOrderType ?? 'PO' }} Number</h3>
                            <p class="text-[11px] text-[#43474f]">Locks the next sequential number so later orders skip it. Cannot be printed until PR &amp; AOC are approved and issued.</p>
                        </div>
                    </div>
                    <button type="button" wire:click="closeLifecycleModals" class="p-1.5 hover:bg-indigo-100 rounded-lg text-indigo-800 transition-colors">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>

                <form wire:submit="submitReserveOrder" class="p-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="p-3 bg-[#f9f9fe] border border-[#eeedf2] rounded-xl flex flex-col justify-between">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">Next Sequential {{ $reserveOrderType ?? 'PO' }} No.</span>
                            <span class="font-mono text-sm font-bold text-[#001e40] mt-1">{{ $reservePreviewNumber ?? '—' }}</span>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                                {{ $reserveOrderType ?? 'PO' }} Date <span class="text-[#ba1a1a]">*</span>
                            </label>
                            <input type="date" wire:model.live="reservePoDate"
                                   class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @if (!empty($reserveEventDateHint))
                                <p class="text-[10px] text-amber-800 font-semibold mt-1">Event Date: {{ $reserveEventDateHint }} (PO Date must not exceed Event Date)</p>
                            @endif
                            @error('reservePoDate') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Reason for Reserving Number <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="lifecycleReason" rows="3"
                                  placeholder="e.g., Event is tomorrow while PR is still in final approval / canvassing..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('lifecycleReason') <p class="text-xs font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="closeLifecycleModals">Cancel</x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="lock_clock" wire:loading.attr="disabled">
                            Reserve {{ $reserveOrderType ?? 'PO' }} Number
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endteleport
