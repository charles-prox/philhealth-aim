<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\SignatoryRegistry;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Computed;

new #[Layout('layouts.app')] class extends Component
{
    // ─── Active tab ───────────────────────────────────────────────────────────
    public string $activeTab = 'signatories'; // 'signatories' | 'addresses'

    // ─── Modal state (Signatory Slot) ─────────────────────────────────────────
    public bool $showEditModal     = false;
    public ?int $editingRegistryId = null;

    // ─── Modal state (Office Address) ─────────────────────────────────────────
    public bool $showAddressModal   = false;
    public ?int $editingOfficeId    = null;
    public string $editingOfficeName = '';
    public string $officeAddress     = '';
    public string $officeCityAddress = '';
    public string $officeProvince    = '';

    // ─── Edit form fields ─────────────────────────────────────────────────────
    public string $positionTitle       = '';
    public string $activeHolder        = 'PRIMARY';
    public ?int   $primaryEmployeeId   = null;
    public ?int   $oicPrimaryId        = null;
    public ?int   $oicSecondaryId      = null;

    // ─── Employee search within the modal ─────────────────────────────────────
    public string $primarySearch   = '';
    public string $oic1Search      = '';
    public string $oic2Search      = '';

    // ─── Success/error feedback ───────────────────────────────────────────────
    public ?string $successMessage = null;
    public ?string $errorMessage   = null;

    public function mount(): void
    {
        if (!auth()->user()->hasRole('System Admin')) {
            abort(403, 'Unauthorized: Signatory Switchboard is restricted to Administrators.');
        }
    }

    // ─── Modal: open ──────────────────────────────────────────────────────────

    public function openEdit(int $registryId): void
    {
        $this->resetErrorBag();
        $this->successMessage = null;
        $this->errorMessage   = null;

        $row = SignatoryRegistry::findOrFail($registryId);
        $this->editingRegistryId  = $row->id;
        $this->positionTitle      = $row->position_title;
        $this->activeHolder       = $row->active_holder;
        $this->primaryEmployeeId  = $row->primary_employee_id;
        $this->oicPrimaryId       = $row->oic_primary_employee_id;
        $this->oicSecondaryId     = $row->oic_secondary_employee_id;
        $this->primarySearch      = '';
        $this->oic1Search         = '';
        $this->oic2Search         = '';
        $this->showEditModal      = true;
    }

    public function closeEdit(): void
    {
        $this->showEditModal      = false;
        $this->editingRegistryId  = null;
        $this->primarySearch      = '';
        $this->oic1Search         = '';
        $this->oic2Search         = '';
    }

    // ─── Live employee search helpers ─────────────────────────────────────────

    #[Computed]
    public function primaryMatches(): \Illuminate\Support\Collection
    {
        if (strlen($this->primarySearch) < 2) return collect();
        return Employee::where(DB::raw('LOWER(fullname)'), 'like', '%' . strtolower($this->primarySearch) . '%')
            ->orderBy('fullname')->limit(8)->get(['id', 'fullname', 'designation', 'office_division']);
    }

    #[Computed]
    public function oic1Matches(): \Illuminate\Support\Collection
    {
        if (strlen($this->oic1Search) < 2) return collect();
        return Employee::where(DB::raw('LOWER(fullname)'), 'like', '%' . strtolower($this->oic1Search) . '%')
            ->orderBy('fullname')->limit(8)->get(['id', 'fullname', 'designation', 'office_division']);
    }

    #[Computed]
    public function oic2Matches(): \Illuminate\Support\Collection
    {
        if (strlen($this->oic2Search) < 2) return collect();
        return Employee::where(DB::raw('LOWER(fullname)'), 'like', '%' . strtolower($this->oic2Search) . '%')
            ->orderBy('fullname')->limit(8)->get(['id', 'fullname', 'designation', 'office_division']);
    }

    // ─── Selection actions (called from dropdown results) ────────────────────

    public function selectPrimary(int $empId): void
    {
        $this->primaryEmployeeId = $empId;
        $this->primarySearch     = Employee::find($empId)?->fullname ?? '';
    }

    public function selectOic1(int $empId): void
    {
        $this->oicPrimaryId = $empId;
        $this->oic1Search   = Employee::find($empId)?->fullname ?? '';
    }

    public function selectOic2(int $empId): void
    {
        $this->oicSecondaryId = $empId;
        $this->oic2Search     = Employee::find($empId)?->fullname ?? '';
    }

    public function clearPrimary(): void
    {
        $this->primaryEmployeeId = null;
        $this->primarySearch     = '';  // Reset so the search box appears empty and ready
    }
    public function clearOic1(): void { $this->oicPrimaryId = null; $this->oic1Search = ''; }
    public function clearOic2(): void { $this->oicSecondaryId = null; $this->oic2Search = ''; }

    // ─── Fast active-holder toggle (no modal needed) ─────────────────────────

    public function setActiveHolder(int $registryId, string $holder, \App\Services\SignatoryService $service): void
    {
        try {
            $service->updateActiveHolder($registryId, $holder);
            $row = SignatoryRegistry::findOrFail($registryId);
            $this->successMessage = "Active holder for \"{$row->position_title}\" updated to {$holder}.";
            $this->errorMessage   = null;
        } catch (\Exception $e) {
            $this->errorMessage = $e->getMessage();
            $this->successMessage = null;
        }
    }

    // ─── Save slot configuration ──────────────────────────────────────────────

    public function saveSlot(\App\Services\SignatoryService $service): void
    {
        if (!$this->editingRegistryId) {
            return;
        }

        $this->validate([
            'positionTitle'     => 'required|string|max:255',
            'primaryEmployeeId' => 'required|integer|exists:employees,id',
            'oicPrimaryId'      => 'nullable|integer|exists:employees,id',
            'oicSecondaryId'    => 'nullable|integer|exists:employees,id',
            'activeHolder'      => 'required|in:PRIMARY,OIC_1,OIC_2',
        ], [
            'primaryEmployeeId.required' => 'A Primary Holder must be assigned before saving this slot.',
        ]);

        try {
            $service->saveSlot($this->editingRegistryId, [
                'position_title' => $this->positionTitle,
                'primary_employee_id' => $this->primaryEmployeeId,
                'oic_primary_employee_id' => $this->oicPrimaryId,
                'oic_secondary_employee_id' => $this->oicSecondaryId,
                'active_holder' => $this->activeHolder,
            ]);

            $row = SignatoryRegistry::findOrFail($this->editingRegistryId);
            $this->successMessage = "Slot \"{$row->position_title}\" updated successfully.";
            $this->errorMessage   = null;
            $this->closeEdit();
        } catch (\Exception $e) {
            $this->addError('activeHolder', $e->getMessage());
        }
    }

    // ─── Office Address editor (Regional Office & LHIOs) ──────────────────────

    public function openAddressEdit(int $officeId): void
    {
        $this->resetErrorBag();
        $this->successMessage = null;
        $this->errorMessage   = null;

        $office = Office::findOrFail($officeId);
        $this->editingOfficeId   = $office->id;
        $this->editingOfficeName = $office->acronym === 'ORVP'
            ? 'PhilHealth Regional Office X (Regional Office)'
            : $office->name;
        $this->officeAddress     = (string) ($office->address ?? '');
        $this->officeCityAddress = (string) ($office->city_address ?? '');
        $this->officeProvince    = (string) ($office->province ?? '');
        $this->showAddressModal  = true;
    }

    public function closeAddressEdit(): void
    {
        $this->showAddressModal  = false;
        $this->editingOfficeId   = null;
        $this->editingOfficeName = '';
        $this->officeAddress     = '';
        $this->officeCityAddress = '';
        $this->officeProvince    = '';
    }

    public function saveOfficeAddress(): void
    {
        if (!$this->editingOfficeId) {
            return;
        }

        $this->validate([
            'officeAddress'     => 'required|string|max:255',
            'officeCityAddress' => 'required|string|max:150',
            'officeProvince'    => 'required|string|max:150',
        ], [
            'officeAddress.required'     => 'Street / Building address is required for RFQ documents.',
            'officeCityAddress.required' => 'City / Municipality is required.',
            'officeProvince.required'    => 'Province is required.',
        ]);

        $office = Office::findOrFail($this->editingOfficeId);
        $office->update([
            'address'      => trim($this->officeAddress),
            'city_address' => trim($this->officeCityAddress),
            'province'     => trim($this->officeProvince),
        ]);

        $label = $office->acronym === 'ORVP' ? 'PhilHealth Regional Office X' : $office->name;
        $this->successMessage = "Office address for \"{$label}\" updated successfully.";
        $this->errorMessage   = null;
        $this->closeAddressEdit();
    }

    // ─── Data ─────────────────────────────────────────────────────────────────

    public function with(): array
    {
        // Group by: regional authority (office_id null, non-canvasser), official canvassers (RO + LHIOs), and divisional slots
        $regional = SignatoryRegistry::with(['primaryEmployee', 'oicPrimary', 'oicSecondary', 'office'])
            ->whereNull('office_id')
            ->whereNotIn('position_code', SignatoryRegistry::NON_APPROVAL_DESK_CODES)
            ->orderByRaw("CASE position_code WHEN 'RVP' THEN 1 WHEN 'MSD_HEAD' THEN 2 WHEN 'HCDMD_CHIEF' THEN 3 WHEN 'FOD_CHIEF' THEN 4 WHEN 'BUDGET_OFFICER' THEN 5 ELSE 6 END")
            ->get();

        $canvassers = SignatoryRegistry::with(['primaryEmployee', 'oicPrimary', 'oicSecondary', 'office'])
            ->where('position_code', 'OFFICIAL_CANVASSER')
            ->orderByRaw('CASE WHEN office_id IS NULL THEN 0 ELSE 1 END ASC')
            ->orderBy('position_title', 'asc')
            ->get();

        $inspectionCommittee = SignatoryRegistry::with(['primaryEmployee', 'oicPrimary', 'oicSecondary', 'office'])
            ->whereIn('position_code', SignatoryRegistry::INSPECTION_IAR_CODES)
            ->orderByRaw("CASE position_code WHEN 'INSPECTION_CHAIRMAN' THEN 1 WHEN 'INSPECTION_MEMBER_1' THEN 2 WHEN 'INSPECTION_MEMBER_2' THEN 3 WHEN 'INSPECTION_MEMBER_3' THEN 4 WHEN 'SUPPLY_OFFICER' THEN 5 ELSE 6 END")
            ->get();

        $divisional = SignatoryRegistry::with(['primaryEmployee', 'oicPrimary', 'oicSecondary', 'office.parent'])
            ->whereNotNull('office_id')
            ->where('position_code', '!=', 'OFFICIAL_CANVASSER')
            ->get()
            ->groupBy(function ($row) {
                return $row->office?->division?->name ?? 'Other Local Slots';
            })
            ->sortBy(function ($group, $key) {
                $order = [
                    'Office of the Regional Vice President' => 1,
                    'Management Services Division' => 2,
                    'Health Care Delivery Management Division' => 3,
                    'Field Operations Division' => 4,
                ];
                return $order[$key] ?? 99;
            });

        $addressOffices = Office::query()
            ->where('acronym', 'ORVP')
            ->orWhere(function ($q) {
                $q->where(DB::raw("LOWER(COALESCE(acronym, ''))"), 'like', 'lhio%')
                    ->orWhere(DB::raw("LOWER(COALESCE(name, ''))"), 'like', '%local health insurance office%');
            })
            ->orderByRaw("CASE WHEN acronym = 'ORVP' THEN 0 ELSE 1 END ASC")
            ->orderBy('name', 'asc')
            ->get();

        $totalSlots          = SignatoryRegistry::count();
        $activeOics          = SignatoryRegistry::where('active_holder', '!=', 'PRIMARY')->count();
        $configuredAddresses = $addressOffices->filter(fn ($o) => filled($o->address))->count();

        return compact('regional', 'canvassers', 'inspectionCommittee', 'divisional', 'addressOffices', 'totalSlots', 'activeOics', 'configuredAddresses');
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Signatories & Offices')

    {{-- Flash Messages --}}
    @if($successMessage)
        <div class="flex items-center gap-3 p-4 bg-green-50 border border-green-200 text-green-800 rounded-xl text-sm font-bold shadow-sm animate-in fade-in duration-200">
            <x-icon name="check_circle" class="text-[20px]" />
            {{ $successMessage }}
            <button wire:click="$set('successMessage', null)" class="ml-auto text-green-600 hover:text-green-900"><x-icon name="close" class="text-[18px]" /></button>
        </div>
    @endif
    @if($errorMessage)
        <div class="flex items-center gap-3 p-4 bg-red-50 border border-red-200 text-red-800 rounded-xl text-sm font-bold shadow-sm animate-in fade-in duration-200">
            <x-icon name="error" class="text-[20px]" />
            {{ $errorMessage }}
            <button wire:click="$set('errorMessage', null)" class="ml-auto text-red-600 hover:text-red-900"><x-icon name="close" class="text-[18px]" /></button>
        </div>
    @endif

    {{-- Page Header --}}
    <div class="flex items-start justify-between gap-4">
        <div class="space-y-1">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 bg-gradient-to-br from-[#001e40] to-[#1f477b] rounded-xl flex items-center justify-center shadow-md">
                    <x-icon name="stylus_note" class="text-white text-[22px]" />
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-[#001e40] tracking-tight">Signatories &amp; Offices</h1>
                    <p class="text-xs text-[#43474f]">Manage authorized signatories, OIC replacements, official canvassers (RFQ), and office addresses</p>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2 text-xs text-[#43474f] font-bold bg-white border border-[#eeedf2] px-3 py-2 rounded-xl shadow-sm">
            <x-icon name="admin_panel_settings" class="text-[16px] text-[#001e40]" />
            Admin Only · Region X
        </div>
    </div>

    {{-- KPI Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-gutter">
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-[#001e40]/10 rounded-xl flex items-center justify-center">
                <x-icon name="stylus_note" class="text-[#001e40] text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Total Positions</p>
                <p class="text-2xl font-bold text-[#001e40]">{{ $totalSlots }}</p>
            </div>
        </div>
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-amber-50 rounded-xl flex items-center justify-center">
                <x-icon name="manage_accounts" class="text-amber-600 text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-amber-700 uppercase tracking-wider">Active OIC Assignments</p>
                <p class="text-2xl font-bold text-amber-700">{{ $activeOics }}</p>
            </div>
        </div>
        <div class="bg-white border border-[#c3c6d1] p-gutter rounded-xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 bg-green-50 rounded-xl flex items-center justify-center">
                <x-icon name="verified" class="text-green-700 text-[26px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Assigned to Primary Officer</p>
                <p class="text-2xl font-bold text-green-700">{{ $totalSlots - $activeOics }}</p>
            </div>
        </div>
    </div>

    {{-- Section Tabs: Authorized Signatories vs Office Addresses --}}
    <div class="flex border-b border-[#c3c6d1] gap-6">
        <button wire:click="$set('activeTab', 'signatories')"
                class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'signatories' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
            <x-icon name="stylus_note" class="text-[18px]" />
            <span>Signatories &amp; Official Canvassers</span>
            <span class="px-2 py-0.5 text-[10px] font-black rounded-full {{ $activeTab === 'signatories' ? 'bg-[#001e40] text-white' : 'bg-[#eeedf2] text-[#43474f]' }}">{{ $totalSlots }}</span>
        </button>
        <button wire:click="$set('activeTab', 'addresses')"
                class="pb-3 text-sm font-bold border-b-2 transition-all flex items-center gap-2 {{ $activeTab === 'addresses' ? 'border-[#001e40] text-[#001e40]' : 'border-transparent text-[#43474f] hover:text-[#001e40]' }}">
            <x-icon name="location_on" class="text-[18px]" />
            <span>Office Addresses (RO &amp; LHIOs)</span>
            <span class="px-2 py-0.5 text-[10px] font-black rounded-full {{ $activeTab === 'addresses' ? 'bg-[#001e40] text-white' : 'bg-[#eeedf2] text-[#43474f]' }}">{{ $configuredAddresses }}/{{ $addressOffices->count() }}</span>
        </button>
    </div>

    @if($activeTab === 'signatories')
    {{-- Legend --}}
    <div class="bg-[#f9f9fe] border border-[#eeedf2] rounded-xl px-5 py-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-[11px] font-bold text-[#43474f]">
        <span class="uppercase tracking-wider text-[10px] text-[#43474f]/60">Active Holder Legend:</span>
        <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-[#001e40]"></span> PRIMARY — Permanent post-holder</span>
        <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span> OIC 1 — First OIC designation override</span>
        <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-orange-500"></span> OIC 2 — Second OIC fallback override</span>
        <span class="ml-auto flex items-center gap-1 text-[#001e40]/60 italic font-normal"><x-icon name="info" class="text-[13px]" />Flip the toggle to rotate signing authority instantly</span>
    </div>

    {{-- Regional Slots Table --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] flex items-center gap-3">
            <x-icon name="public" class="text-white/80 text-[20px]" />
            <h2 class="font-bold text-white text-sm uppercase tracking-wider">Regional Authority Slots</h2>
            <span class="ml-auto text-xs text-white/60 font-semibold">{{ $regional->count() }} slots · Office-Independent</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Position</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Primary Holder</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 1</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 2</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Active Holder</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Configure</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                    @forelse($regional as $row)
                        @include('livewire.admin.partials.signatory-row', ['row' => $row])
                    @empty
                        <tr>
                            <td colspan="6" class="px-gutter py-12 text-center text-sm text-[#43474f]/60 italic">
                                No regional slots found. Run the SignatoryRegistrySeeder.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Official Canvassers (RFQ Signatories for Regional Office X & LHIOs) --}}
    <div x-data="{ open: true }" class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden transition-all duration-200">
        <div @click="open = !open" class="px-6 py-4 bg-gradient-to-r from-[#1f477b] to-[#2e5d99] flex items-center gap-3 cursor-pointer select-none">
            <x-icon name="chevron_right" class="text-white/80 text-[20px] transition-transform duration-200" x-bind:class="open ? 'rotate-90' : ''" />
            <x-icon name="badge" class="text-white/90 text-[20px]" />
            <div>
                <h2 class="font-bold text-white text-sm uppercase tracking-wider">Official Canvassers (RFQ) — Regional Office &amp; LHIOs</h2>
                <p class="text-[11px] text-white/75">Printed on the Request for Quotation (RFQ) generated with each Purchase Request</p>
            </div>
            <span class="ml-auto text-xs text-white/80 font-semibold">{{ $canvassers->count() }} {{ Str::plural('slot', $canvassers->count()) }}</span>
        </div>
        <div x-show="open" x-transition class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Office / Jurisdiction</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Primary Canvasser</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 1</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 2</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Active Holder</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Configure</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                    @forelse($canvassers as $row)
                        @include('livewire.admin.partials.signatory-row', ['row' => $row])
                    @empty
                        <tr>
                            <td colspan="6" class="px-gutter py-10 text-center text-sm text-[#43474f]/60 italic">
                                No Official Canvasser slots found. Run database migrations or SignatoryRegistrySeeder.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Inspection Committee & IAR Signatories --}}
    <div x-data="{ open: true }" class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden transition-all duration-200">
        <div @click="open = !open" class="px-6 py-4 bg-gradient-to-r from-emerald-800 to-teal-700 flex items-center gap-3 cursor-pointer select-none">
            <x-icon name="chevron_right" class="text-white/80 text-[20px] transition-transform duration-200" x-bind:class="open ? 'rotate-90' : ''" />
            <x-icon name="fact_check" class="text-white/90 text-[20px]" />
            <div>
                <h2 class="font-bold text-white text-sm uppercase tracking-wider">Inspection Committee &amp; Supply Officer (IAR)</h2>
                <p class="text-[11px] text-white/75">Printed on every generated Inspection and Acceptance Report (IAR) upon delivery</p>
            </div>
            <span class="ml-auto text-xs text-white/80 font-semibold">{{ $inspectionCommittee->count() }} {{ Str::plural('slot', $inspectionCommittee->count()) }}</span>
        </div>
        <div x-show="open" x-transition class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">IAR Role</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Primary Holder</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 1</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 2</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Active Holder</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Configure</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                    @forelse($inspectionCommittee as $row)
                        @include('livewire.admin.partials.signatory-row', ['row' => $row])
                    @empty
                        <tr>
                            <td colspan="6" class="px-gutter py-10 text-center text-sm text-[#43474f]/60 italic">
                                No Inspection Committee slots found. Run database migrations or SignatoryRegistrySeeder.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Divisional Slots (grouped by parent Division) --}}
    @forelse($divisional as $divisionName => $officeRows)
        <div x-data="{ open: true }" class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden transition-all duration-200">
            <div @click="open = !open" class="px-6 py-4 bg-[#f4f3f8] border-b border-[#c3c6d1] flex items-center gap-3 cursor-pointer select-none hover:bg-[#eeedf2] transition-colors">
                <x-icon name="chevron_right" class="text-[#001e40]/70 text-[20px] transition-transform duration-200" x-bind:class="open ? 'rotate-90' : ''" />
                <x-icon name="corporate_fare" class="text-[#001e40]/70 text-[20px]" />
                <h2 class="font-bold text-[#001e40] text-sm uppercase tracking-wider">{{ $divisionName }} Slots</h2>
                <span class="ml-auto text-xs text-[#43474f]/60 font-semibold">{{ $officeRows->count() }} {{ Str::plural('slot', $officeRows->count()) }}</span>
            </div>
            <div x-show="open" x-transition class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Position</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Primary Holder</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 1</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">OIC 2</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Active Holder</th>
                            <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Configure</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                        @foreach($officeRows->sortBy('position_title') as $row)
                            @include('livewire.admin.partials.signatory-row', ['row' => $row])
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="bg-[#f9f9fe] border border-dashed border-[#c3c6d1] rounded-2xl p-12 text-center">
            <x-icon name="corporate_fare" class="text-[48px] text-[#c3c6d1] block mb-2" />
            <p class="font-bold text-[#001e40]">No divisional slots found</p>
            <p class="text-xs text-[#43474f]/60 mt-1">Run the SignatoryRegistrySeeder to seed Section and Unit level signatory slots.</p>
        </div>
    @endforelse
    @else
    {{-- Office Addresses Panel (Regional Office X & LHIOs) --}}
    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="px-6 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] flex items-center gap-3">
            <x-icon name="location_on" class="text-white/90 text-[20px]" />
            <div>
                <h2 class="font-bold text-white text-sm uppercase tracking-wider">Office Addresses — PhilHealth Regional Office X &amp; LHIOs</h2>
                <p class="text-[11px] text-white/75">Used in the "TO:" mailing &amp; quotation return block on generated Request for Quotation (RFQ) documents</p>
            </div>
            <span class="ml-auto text-xs text-white/80 font-semibold">{{ $configuredAddresses }} of {{ $addressOffices->count() }} configured</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Office</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Street / Building Address</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">City / Municipality</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Province</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eeedf2] text-[13px]">
                    @forelse($addressOffices as $office)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40]">
                                    {{ $office->acronym === 'ORVP' ? 'PhilHealth Regional Office X' : $office->name }}
                                </div>
                                <span class="inline-flex items-center px-2 py-0.5 mt-1 rounded text-[10px] font-mono font-bold {{ $office->acronym === 'ORVP' ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-[#eeedf2] text-[#43474f]' }}">
                                    {{ $office->acronym === 'ORVP' ? 'REGIONAL OFFICE (RO X)' : ($office->acronym ?: 'LHIO') }}
                                </span>
                            </td>
                            <td class="p-table-cell-padding text-[#1a1c1f]">
                                @if(filled($office->address))
                                    {{ $office->address }}
                                @else
                                    <span class="text-xs italic text-amber-700 font-semibold">Not set (uses Regional Office fallback)</span>
                                @endif
                            </td>
                            <td class="p-table-cell-padding text-[#43474f]">{{ $office->city_address ?: '—' }}</td>
                            <td class="p-table-cell-padding text-[#43474f]">{{ $office->province ?: '—' }}</td>
                            <td class="p-table-cell-padding text-right">
                                <button wire:click="openAddressEdit({{ $office->id }})"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#001e40] hover:text-white hover:border-[#001e40] text-xs font-bold text-[#001e40] transition-all">
                                    <x-icon name="edit" class="text-[15px]" />
                                    <span>Edit Address</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-gutter py-12 text-center text-sm text-[#43474f]/60 italic">
                                No Regional Office or LHIO records found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @include('livewire.admin.partials.signatory-edit-modal')

    {{-- Office Address Edit Modal --}}
    @teleport('body')
    <div>
    @if($showAddressModal)
        <div class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/50 backdrop-blur-[2px] p-4"
             x-data
             x-on:keydown.escape.window="$wire.closeAddressEdit()">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden aim-scale-in">
                <div class="px-6 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] flex items-center justify-between">
                    <div class="flex items-center gap-2.5 text-white">
                        <x-icon name="location_on" class="text-[20px]" />
                        <div>
                            <h3 class="text-sm font-bold">Configure Office Address</h3>
                            <p class="text-[11px] text-white/75">{{ $editingOfficeName }}</p>
                        </div>
                    </div>
                    <button wire:click="closeAddressEdit" class="p-1 text-white/80 hover:text-white rounded-lg hover:bg-white/10 transition-colors">
                        <x-icon name="close" class="text-[20px]" />
                    </button>
                </div>

                <form wire:submit="saveOfficeAddress" class="p-6 space-y-4">
                    <div class="space-y-1.5">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f]">
                            Street / Building / Barangay Address <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <input type="text"
                               wire:model="officeAddress"
                               placeholder="e.g., 8F Gateway Tower 2, Limketkai Center, C.M. Recto Avenue"
                               class="w-full px-3.5 py-2.5 bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl text-sm text-[#001e40] focus:ring-2 focus:ring-[#001e40] outline-none"/>
                        @error('officeAddress') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="space-y-1.5">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f]">
                                City / Municipality <span class="text-[#ba1a1a]">*</span>
                            </label>
                            <input type="text"
                                   wire:model="officeCityAddress"
                                   placeholder="e.g., Cagayan de Oro City"
                                   class="w-full px-3.5 py-2.5 bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl text-sm text-[#001e40] focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('officeCityAddress') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
                        </div>
                        <div class="space-y-1.5">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-[#43474f]">
                                Province <span class="text-[#ba1a1a]">*</span>
                            </label>
                            <input type="text"
                                   wire:model="officeProvince"
                                   placeholder="e.g., Misamis Oriental"
                                   class="w-full px-3.5 py-2.5 bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl text-sm text-[#001e40] focus:ring-2 focus:ring-[#001e40] outline-none"/>
                            @error('officeProvince') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-[#eeedf2]">
                        <button type="button" wire:click="closeAddressEdit"
                                class="px-4 py-2 rounded-xl border border-[#c3c6d1] bg-white hover:bg-[#f4f3f8] text-xs font-bold text-[#43474f] transition-colors">
                            Cancel
                        </button>
                        <button type="submit"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-1.5 px-5 py-2 rounded-xl bg-[#001e40] hover:bg-[#003272] text-white text-xs font-bold shadow-sm transition-all">
                            <x-icon name="save" class="text-[16px]" />
                            <span>Save Address</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>
    @endteleport

</div>
