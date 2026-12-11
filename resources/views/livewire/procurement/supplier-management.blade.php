<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Suppliers Registry')

    {{-- Metric Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter">
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-[#001e40]">
                <x-icon name="business" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Registered Suppliers</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ number_format($stats['total']) }}</h3>
            </div>
        </div>
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-700">
                <x-icon name="check_circle" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Active Suppliers</p>
                <h3 class="text-2xl font-bold text-emerald-700 mt-0.5">{{ number_format($stats['active']) }}</h3>
            </div>
        </div>
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-gray-100 flex items-center justify-center text-[#43474f]">
                <x-icon name="block" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Deactivated</p>
                <h3 class="text-2xl font-bold text-[#43474f] mt-0.5">{{ number_format($stats['inactive']) }}</h3>
            </div>
        </div>
    </div>

    {{-- Registry Table Card --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">Accredited &amp; Canvassed Suppliers</h3>
                <p class="text-xs text-[#43474f] mt-1">Maintain company profiles, registration numbers, and required compliance PDF documents with full change logging.</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative w-64">
                    <x-icon name="search" class="text-[18px] text-[#43474f]/60 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input type="text"
                           wire:model.live.debounce.300ms="search"
                           placeholder="Search supplier, contact, PhilGEPS..."
                           class="w-full pl-9 pr-3 py-2 text-xs bg-white border border-[#c3c6d1] rounded-xl focus:ring-2 focus:ring-[#001e40] outline-none" />
                </div>
                <div class="w-44">
                    <x-form-select
                        size="sm"
                        icon="filter_list"
                        wire:model.live="statusFilter"
                        :options="[
                            'active' => 'Active Suppliers',
                            'inactive' => 'Inactive Only',
                            'all' => 'All Suppliers',
                        ]"
                    />
                </div>
                <x-primary-button wire:click="openCreateModal" icon="add">
                    Add Supplier
                </x-primary-button>
            </div>
        </div>

        <x-skeleton variant="table" :rows="6" :cols="6" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="search, statusFilter, gotoPage, previousPage, nextPage" />
        <div wire:loading.remove wire:target="search, statusFilter, gotoPage, previousPage, nextPage" class="overflow-x-auto custom-scrollbar">
            <table class="w-full border-collapse text-left bg-white">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">Company Name &amp; Address</th>
                        <th class="p-table-cell-padding">Contact Details</th>
                        <th class="p-table-cell-padding">PhilGEPS / PhilHealth No.</th>
                        <th class="p-table-cell-padding">Compliance PDFs</th>
                        <th class="p-table-cell-padding text-center">Status</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($suppliers as $supplier)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40]">{{ $supplier->name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5 max-w-xs">{{ $supplier->address ?: '—' }}</div>
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="font-semibold text-[#1a1c1f]">{{ $supplier->contact_person ?: '—' }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $supplier->contact_number ?: '—' }}</div>
                                @if ($supplier->email)
                                    <div class="text-[11px] text-[#1f477b] mt-0.5">{{ $supplier->email }}</div>
                                @endif
                            </td>
                            <td class="p-table-cell-padding text-xs space-y-1">
                                <div>
                                    <span class="text-[#43474f]/70">PhilGEPS:</span>
                                    <span class="font-mono font-bold text-[#001e40]">{{ $supplier->philgeps_number ?: '—' }}</span>
                                </div>
                                <div>
                                    <span class="text-[#43474f]/70">PhilHealth ER:</span>
                                    <span class="font-mono font-bold text-[#001e40]">{{ $supplier->philhealth_employer_number ?: '—' }}</span>
                                </div>
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="flex flex-wrap gap-1">
                                    @foreach (\App\Models\Supplier::DOCUMENT_FIELDS as $column => $label)
                                        @php
                                            $shortLabel = match ($column) {
                                                'business_permit_path' => 'Permit',
                                                'omnibus_sworn_statement_path' => 'OSS',
                                                'itr_tax_clearance_path' => 'ITR',
                                                'philgeps_certificate_path' => 'PhilGEPS',
                                                'philhealth_contribution_cert_path' => 'PHIC Cert',
                                                default => $label,
                                            };
                                        @endphp
                                        @if (!empty($supplier->{$column}))
                                            <a href="{{ route('suppliers.document', ['supplier' => $supplier->id, 'field' => $column]) }}"
                                               target="_blank"
                                               title="View {{ $label }} (PDF)"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] font-bold hover:bg-emerald-100 transition-colors">
                                                <x-icon name="description" class="text-[12px]" />
                                                <span>{{ $shortLabel }}</span>
                                            </a>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-[#f4f3f8] text-[#43474f]/50 border border-[#eeedf2] text-[10px]" title="Missing {{ $label }}">
                                                {{ $shortLabel }}
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </td>
                            <td class="p-table-cell-padding text-center">
                                @if ($supplier->is_active)
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Active
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-red-50 text-red-700 border border-red-200">
                                        Inactive
                                    </span>
                                @endif
                            </td>
                            <td class="p-table-cell-padding text-right">
                                <div class="flex items-center justify-end gap-1">
                                    <x-icon-button wire:click="openEditModal('{{ $supplier->id }}')"
                                                   icon="edit"
                                                   variant="primary"
                                                   size="sm"
                                                   tooltip="Edit Supplier & Documents" />
                                    <x-icon-button wire:click="openLogsModal('{{ $supplier->id }}')"
                                                   icon="history"
                                                   variant="tertiary"
                                                   size="sm"
                                                   tooltip="View Change Logs" />
                                    <x-icon-button wire:click="toggleActive('{{ $supplier->id }}')"
                                                   :icon="$supplier->is_active ? 'block' : 'check_circle'"
                                                   :variant="$supplier->is_active ? 'danger' : 'secondary'"
                                                   size="sm"
                                                   :tooltip="$supplier->is_active ? 'Deactivate Supplier' : 'Activate Supplier'" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-16 text-center text-[#43474f]/60 italic">
                                <div class="flex flex-col items-center gap-3">
                                    <x-icon name="business" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">No Suppliers Found</p>
                                    <p class="text-xs">Click <strong>Add Supplier</strong> to register a supplier and upload compliance PDFs.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination :paginator="$suppliers" />
    </div>

    {{-- Add / Edit Supplier Modal --}}
    @if ($showFormModal)
        <div class="fixed inset-0 bg-[#001e40]/55 backdrop-blur-sm z-50 flex items-center justify-center p-4"
             wire:click.self="closeFormModal"
             @keydown.escape.window="$wire.closeFormModal()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] overflow-hidden flex flex-col">
                <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-[#001e40]">
                            {{ $editingSupplierId ? 'Edit Supplier Profile & Documents' : 'Register New Supplier' }}
                        </h3>
                        <p class="text-xs text-[#43474f] mt-0.5">All edits and compliance document uploads are logged for auditability.</p>
                    </div>
                    <x-icon-button wire:click="closeFormModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>

                <form wire:submit.prevent="saveSupplier" class="flex-1 overflow-y-auto p-6 space-y-5 custom-scrollbar">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Company Name <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="name" required
                                   placeholder="e.g. New People's Hardware"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-semibold focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('name') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Business Address <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="address" required
                                   placeholder="Street, Barangay, City/Municipality"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('address') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Contact Person <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="contactPerson" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('contactPerson') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Contact Number <span class="text-[#ba1a1a]">*</span></label>
                            <input type="text" wire:model="contactNumber" required
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('contactNumber') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">Email (Optional)</label>
                            <input type="email" wire:model="email"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('email') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">PhilGEPS Registration Number (Optional)</label>
                            <input type="text" wire:model="philgepsNumber"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-mono focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('philgepsNumber') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-[#001e40] uppercase tracking-wider mb-1">PhilHealth Employer Number (Optional)</label>
                            <input type="text" wire:model="philhealthEmployerNumber"
                                   class="w-full px-3 py-2 bg-[#f9f9fe] border border-[#c3c6d1] rounded-lg text-sm font-mono focus:bg-white focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @error('philhealthEmployerNumber') <p class="text-xs text-[#ba1a1a] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="pt-4 border-t border-[#eeedf2]">
                        <h4 class="text-xs font-bold text-[#001e40] uppercase tracking-wider mb-3 flex items-center gap-1.5">
                            <x-icon name="upload_file" class="text-[16px]" />
                            Supplier Eligibility &amp; Compliance Documents (PDF)
                        </h4>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            @php
                                $docInputs = [
                                    ['prop' => 'businessPermitPdf', 'col' => 'business_permit_path', 'label' => 'Business Permit (PDF)'],
                                    ['prop' => 'omnibusSwornStatementPdf', 'col' => 'omnibus_sworn_statement_path', 'label' => 'Omnibus Sworn Statement (PDF)'],
                                    ['prop' => 'itrTaxClearancePdf', 'col' => 'itr_tax_clearance_path', 'label' => 'Income Tax Return (ITR) or Tax Clearance (PDF)'],
                                    ['prop' => 'philgepsCertificatePdf', 'col' => 'philgeps_certificate_path', 'label' => 'PhilGEPS Certificate or Profile (PDF)'],
                                    ['prop' => 'philhealthContributionCertPdf', 'col' => 'philhealth_contribution_cert_path', 'label' => 'PhilHealth Contribution Certificate (PDF)'],
                                ];
                            @endphp

                            @foreach ($docInputs as $docInput)
                                <div class="p-3 rounded-xl border border-[#c3c6d1] bg-[#f9f9fe] space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label class="text-[11px] font-bold text-[#001e40]">{{ $docInput['label'] }}</label>
                                        @if ($editingSupplier && !empty($editingSupplier->{$docInput['col']}))
                                            <a href="{{ route('suppliers.document', ['supplier' => $editingSupplier->id, 'field' => $docInput['col']]) }}"
                                               target="_blank"
                                               class="text-[10px] font-bold text-emerald-700 hover:underline flex items-center gap-0.5 shrink-0">
                                                <x-icon name="visibility" class="text-[13px]" />
                                                <span>Current PDF</span>
                                            </a>
                                        @endif
                                    </div>
                                    <input type="file"
                                           wire:model="{{ $docInput['prop'] }}"
                                           accept="application/pdf"
                                           class="block w-full text-[11px] text-[#43474f] file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-bold file:bg-[#001e40] file:text-white hover:file:bg-[#003366]" />
                                    @error($docInput['prop']) <p class="text-[11px] text-[#ba1a1a] font-bold">{{ $message }}</p> @enderror
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="pt-4 border-t border-[#eeedf2] flex items-center justify-end gap-3">
                        <x-secondary-button type="button" wire:click="closeFormModal">
                            Cancel
                        </x-secondary-button>
                        <x-primary-button type="submit" wire:loading.attr="disabled" icon="save">
                            {{ $editingSupplierId ? 'Save Changes' : 'Register Supplier' }}
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Supplier Audit Log Modal --}}
    @if ($showLogsModal && $viewingLogsSupplier)
        <div class="fixed inset-0 bg-[#001e40]/55 backdrop-blur-sm z-50 flex items-center justify-center p-4"
             wire:click.self="closeLogsModal"
             @keydown.escape.window="$wire.closeLogsModal()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-2xl max-h-[85vh] overflow-hidden flex flex-col">
                <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-[#001e40]">Supplier Audit Trail — {{ $viewingLogsSupplier->name }}</h3>
                        <p class="text-xs text-[#43474f] mt-0.5">Complete history of profile updates, PDF uploads, and activation changes.</p>
                    </div>
                    <x-icon-button wire:click="closeLogsModal" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>

                <div class="flex-1 overflow-y-auto p-6 space-y-4 custom-scrollbar">
                    @forelse ($viewingLogsSupplier->logs as $log)
                        <div class="p-4 rounded-xl border border-[#eeedf2] bg-[#f9f9fe] space-y-1.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-[#001e40]">{{ $log->action_label }}</span>
                                <span class="text-[11px] text-[#43474f]">{{ $log->created_at?->format('M d, Y h:i A') }}</span>
                            </div>
                            <p class="text-[#43474f]">{{ $log->remarks }}</p>
                            <p class="text-[11px] text-[#43474f]/80">
                                By: <strong>{{ $log->actorEmployee?->fullname ?? $log->actorUser?->name ?? 'System' }}</strong>
                            </p>
                        </div>
                    @empty
                        <p class="text-center text-xs text-[#43474f]/60 py-8 italic">No change logs recorded for this supplier yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
