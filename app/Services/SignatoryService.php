<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Office;
use App\Models\SignatoryRegistry;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SignatoryService
{
    public const THRESHOLD_AMOUNT = 200000.00;

    /**
     * Resolve the active employee ID from a SignatoryRegistry row based on active_holder.
     */
    public static function resolveActiveEmployeeId(?SignatoryRegistry $registry): ?int
    {
        if (!$registry || !$registry->primary_employee_id) {
            return null;
        }

        return match ($registry->active_holder) {
            'OIC_1' => $registry->oic_primary_employee_id ?? $registry->primary_employee_id,
            'OIC_2' => $registry->oic_secondary_employee_id ?? $registry->primary_employee_id,
            default => $registry->primary_employee_id,
        };
    }

    /**
     * Resolves the GSU (General Services Unit) Head active signatory from Authorized Signatories.
     */
    public static function getGsuHeadSignatory(): ?int
    {
        $gsuOffice = Office::where('acronym', 'GSU')->first();
        if (!$gsuOffice) {
            return null;
        }

        return SignatoryRegistry::getActiveSignatoryFor('UNIT_HEAD', $gsuOffice->id)
            ?? self::resolveActiveEmployeeId(
                SignatoryRegistry::where('office_id', $gsuOffice->id)
                    ->where('position_code', '!=', 'OFFICIAL_CANVASSER')
                    ->first()
            );
    }

    /**
     * Resolves the Office Head signatory for the creator's office from Authorized Signatories.
     * Checks the creator's own office slot first, then walks up to parent Section / Division if unassigned.
     */
    public static function getOfficeHeadForOffice(?Office $office): ?int
    {
        if (!$office) {
            return null;
        }

        // 1. Direct office-bound slot in Authorized Signatories (UNIT_HEAD, SECTION_HEAD, DIVISION_CHIEF)
        $directSlot = SignatoryRegistry::where('office_id', $office->id)
            ->where('position_code', '!=', 'OFFICIAL_CANVASSER')
            ->first();
        if ($directEmployeeId = self::resolveActiveEmployeeId($directSlot)) {
            return $directEmployeeId;
        }

        // 2. Global Division Chief slots mapped by Division acronym
        $divisionCodeMap = [
            'ORVP' => 'RVP',
            'MSD' => 'MSD_HEAD',
            'HCDMD' => 'HCDMD_CHIEF',
            'FOD' => 'FOD_CHIEF',
        ];

        $acronym = strtoupper(trim((string) $office->acronym));
        if (isset($divisionCodeMap[$acronym])) {
            if ($divHead = SignatoryRegistry::getActiveSignatoryFor($divisionCodeMap[$acronym])) {
                return $divHead;
            }
        }

        // 3. Fallback to parent Section Head (e.g. PBC unit under an LHIO, or sub-unit under a Section)
        $section = $office->section;
        if ($section && $section->id !== $office->id) {
            $sectionSigner = SignatoryRegistry::getActiveSignatoryFor('SECTION_HEAD', $section->id)
                ?? self::resolveActiveEmployeeId(
                    SignatoryRegistry::where('office_id', $section->id)
                        ->where('position_code', '!=', 'OFFICIAL_CANVASSER')
                        ->first()
                );
            if ($sectionSigner) {
                return $sectionSigner;
            }
        }

        // 4. Fallback to governing Division Chief
        $division = $office->division;
        if ($division) {
            $divAcronym = strtoupper(trim((string) $division->acronym));
            if (isset($divisionCodeMap[$divAcronym])) {
                if ($divHead = SignatoryRegistry::getActiveSignatoryFor($divisionCodeMap[$divAcronym])) {
                    return $divHead;
                }
            }

            if ($divSlotSigner = SignatoryRegistry::getActiveSignatoryFor('DIVISION_CHIEF', $division->id)) {
                return $divSlotSigner;
            }
        }

        return null;
    }

    /**
     * Resolves the section head signatory for a specific office (backward-compatible alias).
     */
    public static function getSectionHeadForOffice(?Office $office): ?int
    {
        return self::getOfficeHeadForOffice($office);
    }

    /**
     * Resolves the Recommended By signatory based on PR total cost and creator's office:
     * - ₱200,000.00 and below: GSU (General Services Unit) Head
     * - Above ₱200,000.00: Office Head (office of the creator)
     */
    public static function getRecommendedSignatory(float $totalCost, ?Office $office): ?int
    {
        if ($totalCost > self::THRESHOLD_AMOUNT) {
            return self::getOfficeHeadForOffice($office);
        }

        return self::getGsuHeadSignatory();
    }

    /**
     * Resolves the default Approved By signatory based on PR total cost:
     * - ₱200,000.00 and below: MSD (Management Support Division) Head
     * - Above ₱200,000.00: RVP (Regional Vice President)
     */
    public static function getApprovedSignatory(float $totalCost): ?int
    {
        if ($totalCost > self::THRESHOLD_AMOUNT) {
            return SignatoryRegistry::getActiveSignatoryFor('RVP');
        }

        return SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
    }

    /**
     * Returns an array of valid recommender employee IDs for the given cost and office.
     * - ₱200,000.00 and below: GSU Head
     * - Above ₱200,000.00: Creator's Office Head
     */
    public static function getValidRecommenderIds(float $totalCost, ?Office $office): array
    {
        $ids = [];
        $recommended = self::getRecommendedSignatory($totalCost, $office);
        if ($recommended) {
            $ids[] = $recommended;
        }

        return array_values(array_filter(array_unique($ids)));
    }

    /**
     * Returns all active Approving Officer employee IDs from Authorized Signatories:
     * RVP (Regional Vice President), MSD Head (Management Support Division Head),
     * and all LHIO (Local Health Insurance Office) Chiefs / Heads.
     */
    public static function getValidApproverIds(float $totalCost = 0.0): array
    {
        $ids = [];

        foreach (['RVP', 'MSD_HEAD'] as $code) {
            $empId = SignatoryRegistry::getActiveSignatoryFor($code);
            if ($empId) {
                $ids[] = $empId;
            }
        }

        $lhioSlots = SignatoryRegistry::with('office')
            ->where('position_code', '!=', 'OFFICIAL_CANVASSER')
            ->where(function ($q) {
                $q->whereHas('office', function ($oq) {
                    $oq->where(DB::raw('LOWER(COALESCE(acronym, \'\'))'), 'like', 'lhio%')
                        ->orWhere(DB::raw('LOWER(COALESCE(name, \'\'))'), 'like', '%local health insurance office%');
                })->orWhere(DB::raw('LOWER(COALESCE(position_title, \'\'))'), 'like', '%local health insurance office%')
                    ->orWhere(DB::raw('LOWER(COALESCE(position_title, \'\'))'), 'like', '%lhio%');
            })
            ->get();

        foreach ($lhioSlots as $slot) {
            $empId = self::resolveActiveEmployeeId($slot);
            if ($empId) {
                $ids[] = $empId;
            }
        }

        return array_values(array_filter(array_unique($ids)));
    }

    /**
     * Resolves the active Official Canvasser Employee for the given office.
     * - LHIOs (and PBCs under an LHIO) resolve their LHIO's Official Canvasser slot first.
     * - Regional Office divisions/sections/units (and fallback if an LHIO canvasser isn't assigned yet)
     *   resolve the Regional Office X Official Canvasser slot (office_id IS NULL).
     */
    public static function getOfficialCanvasserForOffice(?Office $office): ?Employee
    {
        $canvasserId = null;

        $lhio = $office?->governing_lhio;
        if ($lhio) {
            $canvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', $lhio->id);
        }

        if (!$canvasserId) {
            $canvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
        }

        return $canvasserId ? Employee::find($canvasserId) : null;
    }

    /**
     * Resolves the active Office Head Employee for the RFQ signatory & ATTENTION block.
     */
    public static function getOfficeHeadEmployeeForRfq(?Office $office): ?Employee
    {
        $headId = null;

        $lhio = $office?->governing_lhio;
        if ($lhio) {
            $headId = self::getOfficeHeadForOffice($lhio);
        }

        if (!$headId && $office) {
            $headId = self::getOfficeHeadForOffice($office);
        }

        if (!$headId) {
            $headId = self::getGsuHeadSignatory() ?? SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
        }

        return $headId ? Employee::find($headId) : null;
    }

    /**
     * Extract the numeric Salary Grade (SG) value from an employee's salary_grade string.
     */
    public static function parseSalaryGrade(?string $salaryGrade): int
    {
        if ($salaryGrade === null || trim($salaryGrade) === '') {
            return 0;
        }

        if (preg_match('/\d+/', $salaryGrade, $matches)) {
            return (int) $matches[0];
        }

        return 0;
    }

    /**
     * Resolve all employees belonging to the same office as the PR creator,
     * sorted by highest numeric Salary Grade (SG) descending, then fullname ascending.
     *
     * @return Collection<int, Employee>
     */
    public static function getSameOfficeEmployees(?Office $office, ?Employee $creatorEmployee = null): Collection
    {
        $divisionKeys = [];
        if ($office?->acronym) {
            $divisionKeys[] = strtolower(trim($office->acronym));
        }
        if ($office?->name) {
            $divisionKeys[] = strtolower(trim($office->name));
        }
        if (empty($divisionKeys) && $creatorEmployee?->office_division) {
            $divisionKeys[] = strtolower(trim($creatorEmployee->office_division));
        }
        $divisionKeys = array_values(array_unique(array_filter($divisionKeys)));

        $officeUserEmployeeIds = $office
            ? User::where('office_id', $office->id)
                ->whereNotNull('employee_id')
                ->pluck('employee_id')
                ->all()
            : [];

        $query = Employee::query();
        $hasCondition = false;

        if (!empty($divisionKeys) || !empty($officeUserEmployeeIds)) {
            $query->where(function ($q) use ($divisionKeys, $officeUserEmployeeIds, &$hasCondition) {
                if (!empty($divisionKeys)) {
                    $q->whereIn(DB::raw('LOWER(TRIM(COALESCE(office_division, \'\')))'), $divisionKeys);
                    $hasCondition = true;
                }
                if (!empty($officeUserEmployeeIds)) {
                    $method = $hasCondition ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('id', $officeUserEmployeeIds);
                    $hasCondition = true;
                }
            });
        } elseif ($creatorEmployee) {
            $query->where('id', $creatorEmployee->id);
        } else {
            return collect();
        }

        $employees = $query->get();

        if ($creatorEmployee && !$employees->contains('id', $creatorEmployee->id)) {
            $employees->push($creatorEmployee);
        }

        return $employees
            ->unique('id')
            ->sort(function (Employee $a, Employee $b): int {
                $sgDiff = self::parseSalaryGrade($b->salary_grade) <=> self::parseSalaryGrade($a->salary_grade);
                if ($sgDiff !== 0) {
                    return $sgDiff;
                }

                return strcasecmp((string) $a->fullname, (string) $b->fullname);
            })
            ->values();
    }

    /**
     * Resolve the default "Requested By" employee ID for the creator's office:
     * prioritizes the office's "Admin Designate" (not already selected in Recommended By
     * or Approved By), falling back to the same-office employee with the largest SG number.
     *
     * @param  array<int, int|string|null>  $excludeIds
     */
    public static function getDefaultRequesterForOffice(?Office $office, ?Employee $creatorEmployee = null, array $excludeIds = []): ?int
    {
        $excluded = array_map('intval', array_filter($excludeIds, fn ($id) => $id !== null && $id !== ''));

        $authUser = auth()->user();
        if (
            $authUser
            && $authUser->employee_id
            && $authUser->hasRole('Admin Designate')
            && (!$office || (int) $authUser->office_id === (int) $office->id)
            && !in_array((int) $authUser->employee_id, $excluded, true)
        ) {
            return (int) $authUser->employee_id;
        }

        if ($office) {
            $adminDesignateEmpIds = User::where('office_id', $office->id)
                ->whereNotNull('employee_id')
                ->whereHas('roles', fn ($q) => $q->where('name', 'Admin Designate'))
                ->orderBy('id')
                ->pluck('employee_id');

            foreach ($adminDesignateEmpIds as $empId) {
                if (!in_array((int) $empId, $excluded, true)) {
                    return (int) $empId;
                }
            }
        }

        $candidate = self::getSameOfficeEmployees($office, $creatorEmployee)
            ->first(fn (Employee $emp) => !in_array((int) $emp->id, $excluded, true));

        return $candidate?->id;
    }

    /**
     * Returns mapped options of valid same-office requesters ("Name — Designation").
     *
     * @return Collection<int, string>
     */
    public static function getValidRequestersOptions(?Office $office, ?Employee $creatorEmployee = null): Collection
    {
        return self::getSameOfficeEmployees($office, $creatorEmployee)
            ->mapWithKeys(function (Employee $emp): array {
                $designation = $emp->designation ?: 'Staff';

                return [$emp->id => "{$emp->fullname} — {$designation}"];
            });
    }

    /**
     * Returns mapped options of valid recommenders.
     */
    public static function getValidRecommendersOptions(float $totalCost, ?Office $office): Collection
    {
        $ids = self::getValidRecommenderIds($totalCost, $office);
        if (empty($ids)) {
            return collect();
        }

        return Employee::whereIn('id', $ids)
            ->orderBy('fullname')
            ->get()
            ->mapWithKeys(fn ($emp) => [$emp->id => "{$emp->fullname} — {$emp->designation}"]);
    }

    /**
     * Returns mapped options of valid approvers (RVP, MSD Head, and LHIO Chiefs/Heads).
     */
    public static function getValidApproversOptions(float $totalCost = 0.0): Collection
    {
        $ids = self::getValidApproverIds($totalCost);
        if (empty($ids)) {
            return collect();
        }

        $employees = Employee::whereIn('id', $ids)->get()->keyBy('id');

        // Preserve logical order (RVP, MSD Head, then LHIO Chiefs/Heads)
        return collect($ids)
            ->map(fn (int $id) => $employees->get($id))
            ->filter()
            ->mapWithKeys(fn (Employee $emp) => [$emp->id => "{$emp->fullname} — {$emp->designation}"]);
    }

    /**
     * Set active holder for a signatory slot.
     */
    public function updateActiveHolder(int $registryId, string $holder): void
    {
        $allowed = ['PRIMARY', 'OIC_1', 'OIC_2'];
        if (!in_array($holder, $allowed)) {
            throw new \InvalidArgumentException('Invalid holder value.');
        }

        $row = SignatoryRegistry::findOrFail($registryId);

        // Guard: don't allow switching to OIC_1/OIC_2 if that slot has no employee
        if ($holder === 'OIC_1' && !$row->oic_primary_employee_id) {
            throw new \RuntimeException("Cannot activate OIC 1: No employee is assigned to that slot for \"{$row->position_title}\". Edit the row to assign an OIC first.");
        }
        if ($holder === 'OIC_2' && !$row->oic_secondary_employee_id) {
            throw new \RuntimeException("Cannot activate OIC 2: No employee is assigned to that slot for \"{$row->position_title}\". Edit the row to assign an OIC first.");
        }

        $row->update(['active_holder' => $holder]);
    }

    /**
     * Update slot configuration details.
     */
    public function saveSlot(int $registryId, array $data): void
    {
        $row = SignatoryRegistry::findOrFail($registryId);

        // Guard: prevent activating OIC slots if their employee is not assigned
        if ($data['active_holder'] === 'OIC_1' && !$data['oic_primary_employee_id']) {
            throw new \RuntimeException('Cannot set active holder to OIC 1 without assigning an OIC 1 employee.');
        }
        if ($data['active_holder'] === 'OIC_2' && !$data['oic_secondary_employee_id']) {
            throw new \RuntimeException('Cannot set active holder to OIC 2 without assigning an OIC 2 employee.');
        }

        $row->update([
            'position_title' => $data['position_title'],
            'primary_employee_id' => $data['primary_employee_id'],
            'oic_primary_employee_id' => $data['oic_primary_employee_id'] ?: null,
            'oic_secondary_employee_id' => $data['oic_secondary_employee_id'] ?: null,
            'active_holder' => $data['active_holder'],
        ]);
    }

    /**
     * Resolves the Inspection Committee (Chairman + Members) and Supply Officer
     * from Signatories & Offices (source of truth for generated IAR PDFs).
     *
     * @return array{chairman: ?Employee, members: \Illuminate\Support\Collection<int, Employee>, supply_officer: ?Employee}
     */
    public static function getInspectionCommitteeSignatories(): array
    {
        $chairmanId = SignatoryRegistry::getActiveSignatoryFor('INSPECTION_CHAIRMAN');
        $chairman = $chairmanId ? Employee::find($chairmanId) : null;

        $memberCodes = ['INSPECTION_MEMBER_1', 'INSPECTION_MEMBER_2', 'INSPECTION_MEMBER_3'];
        $memberIds = collect($memberCodes)
            ->map(fn (string $code) => SignatoryRegistry::getActiveSignatoryFor($code))
            ->filter()
            ->unique()
            ->values();

        $membersById = $memberIds->isNotEmpty()
            ? Employee::whereIn('id', $memberIds)->get()->keyBy('id')
            : collect();

        $members = $memberIds
            ->map(fn ($id) => $membersById->get($id))
            ->filter()
            ->values();

        $supplyOfficerId = SignatoryRegistry::getActiveSignatoryFor('SUPPLY_OFFICER');
        $supplyOfficer = $supplyOfficerId ? Employee::find($supplyOfficerId) : null;

        return [
            'chairman' => $chairman,
            'members' => $members,
            'supply_officer' => $supplyOfficer,
        ];
    }
}
