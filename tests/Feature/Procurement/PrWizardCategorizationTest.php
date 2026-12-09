<?php

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Livewire\Forms\ProcurementFolderForm;
use App\Models\AppHeader;
use App\Models\AppLineItem;
use App\Models\BudgetYear;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementCategory;
use App\Models\ProcurementFolder;
use App\Models\SignatoryRegistry;
use App\Models\User;
use App\Services\ProcurementService;
use App\Services\SignatoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Component;
use Livewire\Volt\Volt;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 0. Seed an Office
    $office = new Office;
    $office->id = 1;
    $office->name = 'General Services Unit';
    $office->acronym = 'GSU';
    $office->type = 'DIVISION';
    $office->save();

    // 1. Seed an Employee for Auth/Signatory check
    $emp = new Employee;
    $emp->id = 1;
    $emp->fullname = 'SYSTEM USER';
    $emp->designation = 'Staff';
    $emp->office_division = 'GSU';
    $emp->employment_status = 'PERMANENT';
    $emp->save();

    // 2. Create budget year and approved APP Header so APP Gate is cleared
    $year = now()->year;
    BudgetYear::create([
        'fiscal_year' => $year,
        'status' => 'OPEN',
    ]);
    $header = AppHeader::create([
        'fiscal_year' => $year,
        'is_approved' => true,
        'uploaded_by_id' => $emp->id,
    ]);

    // 3. Create an APP Line Item to fund the PR
    $item = new AppLineItem;
    $item->id = 1;
    $item->app_header_id = $header->id;
    $item->approved_budget = 100000;
    $item->utilized_budget = 0;
    $item->description = 'Office Stationery';
    $item->project_title = 'Standard Supplies';
    $item->procurement_mode = 'Shopping';
    $item->implementing_unit = 'GSU';
    $item->activity_start = 'Q1';
    $item->activity_end = 'Q4';
    $item->source_of_fund = 'COB';
    $item->is_epa = false;
    $item->save();

    // Authenticate a user
    $user = User::factory()->create([
        'employee_id' => $emp->id,
        'office_id' => 1,
    ]);
    $this->actingAs($user);
});

it('blocks advancing when category is missing', function () {
    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.procurementCategory', '')
        ->call('nextStep')
        ->assertHasErrors(['form.procurementCategory' => 'required'])
        ->assertSet('currentStep', 2);
});

it('blocks advancing when tied to event but date is missing', function () {
    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.procurementCategory', 'OFFICE_SUPPLIES')
        ->set('form.isTiedToEvent', true)
        ->set('form.eventDate', null)
        ->call('nextStep')
        ->assertHasErrors(['form.eventDate' => 'required_if'])
        ->assertSet('currentStep', 2);
});

it('blocks advancing when event date is in the past or is today', function () {
    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.procurementCategory', 'OFFICE_SUPPLIES')
        ->set('form.isTiedToEvent', true)
        ->set('form.eventDate', now()->subDay()->format('Y-m-d'))
        ->call('nextStep')
        ->assertHasErrors(['form.eventDate' => 'after'])
        ->assertSet('currentStep', 2);

    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.procurementCategory', 'OFFICE_SUPPLIES')
        ->set('form.isTiedToEvent', true)
        ->set('form.eventDate', now()->format('Y-m-d'))
        ->call('nextStep')
        ->assertHasErrors(['form.eventDate' => 'after'])
        ->assertSet('currentStep', 2);
});

it('advances to step 2 when selection is valid from step 1', function () {
    Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->call('nextStep')
        ->assertHasNoErrors()
        ->assertSet('currentStep', 2);
});

it('validates ProcurementFolderForm event dates correctly', function () {
    $component = new class extends Component {};
    $form = new ProcurementFolderForm($component, 'form');

    // 1. Valid future range
    $form->event_range = now()->addDays(2)->format('Y-m-d') . ' to ' . now()->addDays(5)->format('Y-m-d');
    expect($form->validateEventDates())->toBeTrue();
    expect($form->event_start_date)->toBe(now()->addDays(2)->format('Y-m-d'));
    expect($form->event_end_date)->toBe(now()->addDays(5)->format('Y-m-d'));

    // 2. Reject today
    $form = new ProcurementFolderForm($component, 'form');
    $form->event_range = now()->format('Y-m-d') . ' to ' . now()->addDays(2)->format('Y-m-d');
    expect($form->validateEventDates())->toBeFalse();

    // 3. Reject past dates
    $form = new ProcurementFolderForm($component, 'form');
    $form->event_range = now()->subDays(2)->format('Y-m-d') . ' to ' . now()->addDays(2)->format('Y-m-d');
    expect($form->validateEventDates())->toBeFalse();
});

it('validates and persists all four PR request types with correct PO/JO metadata', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.requestType', 'INVALID_TYPE')
        ->call('nextStep')
        ->assertHasErrors(['form.requestType' => 'in']);

    expect(ProcurementFolder::requestTypeOptions())->toBe([
        'STANDARD_PROCUREMENT' => 'Standard Procurement',
        'KALIWAAN' => 'Kaliwaan (Urgent)',
        'REIMBURSEMENT_PETTY_CASH' => 'Reimbursement / Petty Cash',
        'CASH_ADVANCE' => 'Cash Advance',
    ]);

    $service = app(ProcurementService::class);

    foreach (['STANDARD_PROCUREMENT' => true, 'KALIWAAN' => true, 'REIMBURSEMENT_PETTY_CASH' => false, 'CASH_ADVANCE' => false] as $type => $requiresPo) {
        $folder = $service->compileAndSavePr(
            basket: [
                'item_1' => [
                    'app_line_item_id' => 1,
                    'description' => 'Sample Item ' . $type,
                    'unit' => 'pcs',
                    'qty' => 2,
                    'unit_cost' => 500,
                ],
            ],
            stagedFiles: [],
            stagedFileNames: [],
            folderData: [
                'trackingNumber' => 'TRK-TYPE-' . $type,
                'purpose' => 'Testing ' . $type,
                'recommendedById' => 1,
                'approvedById' => 1,
                'procurementCategory' => 'Office Supplies',
                'requestType' => $type,
                'isTiedToEvent' => false,
                'eventDate' => null,
            ]
        );

        expect($folder->request_type)->toBe($type)
            ->and($folder->requiresPoJo())->toBe($requiresPo)
            ->and($folder->request_type_label)->toBe(ProcurementFolder::REQUEST_TYPES[$type]['label']);
    }
});

it('supports consecutive date ranges and multiple non-consecutive event dates while rejecting past or today dates', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $d1 = now()->addDays(2)->format('Y-m-d');
    $d2 = now()->addDays(5)->format('Y-m-d');
    $d3 = now()->addDays(9)->format('Y-m-d');

    // Reject if any date in a multi-date selection is today or in the past
    Volt::test('procurement.end-user-portal')
        ->set('currentStep', 2)
        ->set('form.procurementCategory', 'Catering Services')
        ->set('form.isTiedToEvent', true)
        ->set('form.eventDates', [$d1, now()->format('Y-m-d'), $d2])
        ->call('nextStep')
        ->assertHasErrors(['form.eventDates.0' => 'after'])
        ->assertSet('currentStep', 2);

    // Save non-consecutive dates via ProcurementService
    $service = app(ProcurementService::class);
    $nonConsecutive = $service->compileAndSavePr(
        basket: [
            'item_1' => [
                'app_line_item_id' => 1,
                'description' => 'Workshop Meals',
                'unit' => 'pax',
                'qty' => 10,
                'unit_cost' => 500,
            ],
        ],
        stagedFiles: [],
        stagedFileNames: [],
        folderData: [
            'trackingNumber' => 'TRK-MULTI-001',
            'purpose' => 'Non-consecutive training sessions',
            'recommendedById' => 1,
            'approvedById' => 1,
            'procurementCategory' => 'Catering Services',
            'requestType' => 'STANDARD_PROCUREMENT',
            'isTiedToEvent' => true,
            'eventDates' => [$d3, $d1, $d2, $d1], // unsorted with duplicate
            'creatorChecklist' => ['svp1_1', 'svp1_2'],
        ]
    );

    expect($nonConsecutive->event_dates)->toBe([$d1, $d2, $d3])
        ->and($nonConsecutive->event_start_date->toDateString())->toBe($d1)
        ->and($nonConsecutive->event_end_date->toDateString())->toBe($d3)
        ->and($nonConsecutive->resolved_event_dates)->toBe([$d1, $d2, $d3])
        ->and($nonConsecutive->creator_checklist)->toBe(['svp1_1', 'svp1_2']);

    // Save consecutive date range
    $r1 = now()->addDays(10)->format('Y-m-d');
    $r2 = now()->addDays(11)->format('Y-m-d');
    $r3 = now()->addDays(12)->format('Y-m-d');

    $rangeFolder = $service->compileAndSavePr(
        basket: [
            'item_1' => [
                'app_line_item_id' => 1,
                'description' => '3-Day Seminar Catering',
                'unit' => 'pax',
                'qty' => 10,
                'unit_cost' => 500,
            ],
        ],
        stagedFiles: [],
        stagedFileNames: [],
        folderData: [
            'trackingNumber' => 'TRK-RANGE-001',
            'purpose' => '3-day consecutive workshop',
            'recommendedById' => 1,
            'approvedById' => 1,
            'procurementCategory' => 'Catering Services',
            'requestType' => 'STANDARD_PROCUREMENT',
            'isTiedToEvent' => true,
            'eventDates' => [$r1, $r2, $r3],
        ]
    );

    expect($rangeFolder->event_dates)->toBe([$r1, $r2, $r3])
        ->and($rangeFolder->event_start_date->toDateString())->toBe($r1)
        ->and($rangeFolder->event_end_date->toDateString())->toBe($r3);
});

it('shows the exact SVP document checklist on Review & Submit and Custodian Review based on selected procurement category', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    foreach (ProcurementCategory::svpDefinitions() as $def) {
        ProcurementCategory::create($def);
    }

    // SVP4 category on Wizard Step 3 ("Review & Submit") should show SVP4-specific CNAS item #9
    Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->set('basket', [
            'item_1' => [
                'app_line_item_id' => 1,
                'project_title' => 'Standard Supplies',
                'description' => 'Bond Paper A4',
                'unit' => 'ream',
                'qty' => 20,
                'unit_cost' => 250,
                'total_cost' => 5000,
            ],
        ])
        ->set('form.procurementCategory', 'Common-Use Supplies and Equipment (CSE)')
        ->set('currentStep', 3)
        ->assertSee('SVP4 Pre-Submission Attachment Checklist')
        ->assertSee('Proof of Non-availability of Common-Use Supplies and Equipment (CSE)')
        ->assertSee('0 / 7 Required Checked')
        ->set('creatorCheckedItems', ['svp4_1', 'svp4_2', 'svp4_9'])
        ->assertSee('3 / 7 Required Checked');

    // SVP2 category should show Pre/Post Repair Inspection Report Form and Cost of Repair
    Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->set('basket', [
            'item_1' => [
                'app_line_item_id' => 1,
                'project_title' => 'Standard Supplies',
                'description' => 'Vehicle Brake Repair',
                'unit' => 'lot',
                'qty' => 1,
                'unit_cost' => 12000,
                'total_cost' => 12000,
            ],
        ])
        ->set('form.procurementCategory', 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.) - applicable for items outside the warranty')
        ->set('currentStep', 3)
        ->assertSee('SVP2 Pre-Submission Attachment Checklist')
        ->assertSee('Pre/Post Repair Inspection Report Form (for repairs)')
        ->assertSee('Cost of Repair')
        ->assertSee('0 / 8 Required Checked');

    // Custodian Review screen also renders & persists the PR creator's SVP checklist
    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-CHK-REVIEW-01',
        'status' => 'DRAFT',
        'overall_purpose' => 'Testing review checklist',
        'procurement_category' => 'Catering Services',
        'creator_checklist' => ['svp1_1'],
        'office_id' => 1,
        'created_by_id' => auth()->id(),
    ]);

    Volt::test('procurement.custodian-review', ['folderId' => $folder->id])
        ->assertSee('SVP1 Attachment Checklist')
        ->assertSee('Abstract of Quotations (for determination of ABC)')
        ->assertSee('1 / 7 Required')
        ->set('creatorCheckedItems', ['svp1_1', 'svp1_2'])
        ->assertSee('2 / 7 Required');

    expect($folder->fresh()->creator_checklist)->toBe(['svp1_1', 'svp1_2']);
});

it('allows PR creators to save a PR as draft in step 2 and update it in step 3 without losing data or duplicating drafts', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $eventDay1 = now()->addDays(4)->format('Y-m-d');
    $eventDay2 = now()->addDays(7)->format('Y-m-d');

    // Save partial draft from Step 2 (no purpose, no signatories yet)
    $component = Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->set('currentStep', 2)
        ->set('form.trackingNumber', 'TRK-DRAFT-STEP2')
        ->set('form.procurementCategory', 'Catering Services')
        ->set('form.isTiedToEvent', true)
        ->set('form.eventDates', [$eventDay1, $eventDay2])
        ->set('basket', [
            'item_1' => [
                'app_line_item_id' => 1,
                'project_title' => 'Standard Supplies',
                'description' => 'Draft Workshop Snacks',
                'unit' => 'pax',
                'qty' => 25,
                'unit_cost' => 150,
                'total_cost' => 3750,
            ],
        ])
        ->assertSee('Save as Draft')
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->assertDispatched('pr-draft-saved')
        ->assertDispatched('toast');

    $draft = ProcurementFolder::where('tracking_number', 'TRK-DRAFT-STEP2')->first();
    expect($draft)->not->toBeNull()
        ->and($draft->status)->toBe('DRAFT')
        ->and($draft->event_dates)->toBe([$eventDay1, $eventDay2])
        ->and($draft->prItems()->count())->toBe(1);

    // Update the SAME draft from Step 3 (with purpose and checklist items) — must not duplicate
    $component
        ->set('currentStep', 3)
        ->set('form.purpose', 'Updated draft purpose in Step 3')
        ->set('creatorCheckedItems', ['svp1_1', 'svp1_2'])
        ->assertSee('Save as Draft')
        ->call('saveDraft')
        ->assertHasNoErrors();

    expect(ProcurementFolder::where('tracking_number', 'TRK-DRAFT-STEP2')->count())->toBe(1);
    $draft->refresh();
    expect($draft->overall_purpose)->toBe('Updated draft purpose in Step 3')
        ->and($draft->creator_checklist)->toBe(['svp1_1', 'svp1_2'])
        ->and($draft->logs()->where('action', 'DRAFT_SAVED')->count())->toBe(2);

    // Verify event date picker renders consistent expand_more caret icon
    $pickerSource = file_get_contents(resource_path('views/components/event-date-picker.blade.php'));
    expect($pickerSource)->toContain('name="expand_more"');
});

it('defaults Requested By to the highest-SG same-office employee, restricts choices to same office, and persists selected requester', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    // Update logged-in creator (GSU) to SG 6
    Employee::where('id', 1)->update(['salary_grade' => '6']);

    // Same office (GSU) colleagues with SG 9 and SG 15 (numeric SG 15 must beat SG 9 and SG 6!)
    $midSgEmp = new Employee;
    $midSgEmp->id = 10;
    $midSgEmp->fullname = 'MID SG OFFICER';
    $midSgEmp->designation = 'Admin Officer II';
    $midSgEmp->salary_grade = '9';
    $midSgEmp->office_division = 'GSU';
    $midSgEmp->employment_status = 'PERMANENT';
    $midSgEmp->save();

    $topSgEmp = new Employee;
    $topSgEmp->id = 11;
    $topSgEmp->fullname = 'HIGHEST SG HEAD';
    $topSgEmp->designation = 'Supervising Admin Officer';
    $topSgEmp->salary_grade = '15';
    $topSgEmp->office_division = 'GSU';
    $topSgEmp->employment_status = 'PERMANENT';
    $topSgEmp->save();

    // Different office employee with even higher SG 24 — must NOT appear or be allowed
    $otherOfficeEmp = new Employee;
    $otherOfficeEmp->id = 12;
    $otherOfficeEmp->fullname = 'OTHER OFFICE EXEC';
    $otherOfficeEmp->designation = 'Division Chief';
    $otherOfficeEmp->salary_grade = '24';
    $otherOfficeEmp->office_division = 'CU';
    $otherOfficeEmp->employment_status = 'PERMANENT';
    $otherOfficeEmp->save();

    $component = Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->set('currentStep', 2);

    // 1. Default Requested By must be the highest-SG same-office employee (SG 15), without exposing SG text
    $component
        ->assertSet('form.requestedById', $topSgEmp->id)
        ->assertSee('Requested By')
        ->assertSee('HIGHEST SG HEAD')
        ->assertSee('MID SG OFFICER')
        ->assertDontSee('SG 15')
        ->assertDontSee('OTHER OFFICE EXEC');

    // 2. Forged/cross-office Requested By ID must fail validation
    $component
        ->set('form.requestedById', $otherOfficeEmp->id)
        ->call('nextStep')
        ->assertHasErrors(['form.requestedById' => 'in']);

    // 3. Creator can pick a different same-office employee (e.g. MID SG OFFICER) and save draft / compile
    $component
        ->set('form.trackingNumber', 'TRK-REQBY-001')
        ->set('form.requestedById', $midSgEmp->id)
        ->set('basket', [
            'item_1' => [
                'app_line_item_id' => 1,
                'project_title' => 'Standard Supplies',
                'description' => 'Printer Ink',
                'unit' => 'bottle',
                'qty' => 2,
                'unit_cost' => 300,
                'total_cost' => 600,
            ],
        ])
        ->call('saveDraft')
        ->assertHasNoErrors();

    $draft = ProcurementFolder::where('tracking_number', 'TRK-REQBY-001')->first();
    expect($draft)->not->toBeNull()
        ->and($draft->requested_by_id)->toBe($midSgEmp->id)
        ->and($draft->requested_by_designation)->toBe('Admin Officer II')
        ->and($draft->created_by_id)->toBe(auth()->id());
});

it('applies 200k signatory rules, populates Approved By with RVP, MSD Head, and LHIO Chiefs, and disables overlapping Requested By names', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    // Offices: GSU (id=1 already seeded), ITMS, LHIO-CDO
    $itmsOffice = new Office;
    $itmsOffice->id = 20;
    $itmsOffice->name = 'Information Technology Management Section';
    $itmsOffice->acronym = 'ITMS';
    $itmsOffice->type = 'SECTION';
    $itmsOffice->save();

    $lhioOffice = new Office;
    $lhioOffice->id = 21;
    $lhioOffice->name = 'Cagayan De Oro Local Health Insurance Office';
    $lhioOffice->acronym = 'LHIO-CDO';
    $lhioOffice->type = 'SECTION';
    $lhioOffice->save();

    $makeEmp = function (int $id, string $name, string $desig, string $sg, string $div): Employee {
        $e = new Employee;
        $e->id = $id;
        $e->fullname = $name;
        $e->designation = $desig;
        $e->salary_grade = $sg;
        $e->office_division = $div;
        $e->employment_status = 'PERMANENT';
        $e->save();

        return $e;
    };

    $gsuHead = $makeEmp(30, 'GLADYS GSU HEAD', 'Admin Officer III', '18', 'GSU');
    $gsuStaff = $makeEmp(31, 'JUNIOR GSU STAFF', 'Admin Officer I', '11', 'GSU');
    $msdHead = $makeEmp(32, 'MARIA MSD HEAD', 'MSD Division Chief', '24', 'MSD');
    $rvpExec = $makeEmp(33, 'DELIO RVP EXEC', 'Regional Vice President', '27', 'ORVP');
    $itmsHead = $makeEmp(34, 'CARLOS ITMS HEAD', 'IT Officer III', '22', 'ITMS');
    $itmsStaff = $makeEmp(35, 'ANA ITMS STAFF', 'Computer Programmer II', '15', 'ITMS');
    $lhioChief = $makeEmp(36, 'MARLON LHIO CHIEF', 'Chief Social Insurance Officer', '22', 'LHIO-CDO');

    // Configure Authorized Signatories Registry
    SignatoryRegistry::create(['position_code' => 'RVP', 'position_title' => 'Regional Vice President', 'primary_employee_id' => $rvpExec->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::create(['position_code' => 'MSD_HEAD', 'position_title' => 'Management Support Division Head', 'primary_employee_id' => $msdHead->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::create(['position_code' => 'UNIT_HEAD', 'position_title' => 'Head — General Services Unit', 'office_id' => 1, 'primary_employee_id' => $gsuHead->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::create(['position_code' => 'SECTION_HEAD', 'position_title' => 'Head — ITMS', 'office_id' => $itmsOffice->id, 'primary_employee_id' => $itmsHead->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::create(['position_code' => 'SECTION_HEAD', 'position_title' => 'Head — Cagayan De Oro Local Health Insurance Office', 'office_id' => $lhioOffice->id, 'primary_employee_id' => $lhioChief->id, 'active_holder' => 'PRIMARY']);

    // 1. Approved By options MUST contain RVP, MSD Head, and LHIO Chiefs/Heads (and NOT GSU Head or ITMS Head)
    $approverIds = SignatoryService::getValidApproverIds();
    expect($approverIds)->toContain($rvpExec->id, $msdHead->id, $lhioChief->id)
        ->not->toContain($gsuHead->id, $itmsHead->id);

    // 2. Threshold rule: ₱200,000.00 and below -> GSU Head (Recommended) + MSD Head (Approved)
    expect(SignatoryService::getRecommendedSignatory(200000.00, $itmsOffice))->toBe($gsuHead->id)
        ->and(SignatoryService::getApprovedSignatory(200000.00))->toBe($msdHead->id);

    // 3. Threshold rule: Above ₱200,000.00 -> Creator's Office Head (Recommended) + RVP (Approved)
    expect(SignatoryService::getRecommendedSignatory(200000.01, $itmsOffice))->toBe($itmsHead->id)
        ->and(SignatoryService::getApprovedSignatory(200000.01))->toBe($rvpExec->id);

    // 4. Creator in GSU: GSU Head (SG 18) is auto-selected in Recommended By for <= 200k,
    //    so Requested By MUST disable GSU Head and auto-default to next highest SG (GSU Staff, SG 11)!
    Employee::where('id', 1)->update(['salary_grade' => '6']);
    $gsuComponent = Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->call('nextStep');

    $gsuComponent
        ->assertSet('form.recommendedById', $gsuHead->id)
        ->assertSet('form.approvedById', $msdHead->id)
        ->assertSet('form.requestedById', $gsuStaff->id)
        ->assertSee('GLADYS GSU HEAD')
        ->assertSee('MARLON LHIO CHIEF');

    // Attempting to force Requested By = Recommended By (GSU Head) must fail validation
    $gsuComponent
        ->set('form.requestedById', $gsuHead->id)
        ->set('form.procurementCategory', 'Catering Services')
        ->set('form.isTiedToEvent', false)
        ->set('form.purpose', 'Overlap validation check')
        ->call('nextStep')
        ->assertHasErrors(['form.requestedById' => 'different']);

    // 5. Creator in ITMS with PR > 200k: Recommended By flips to ITMS Head (SG 22), Approved By flips to RVP,
    //    and Requested By automatically skips ITMS Head and selects ITMS Staff (SG 15)!
    $itmsUser = User::factory()->create([
        'employee_id' => $itmsStaff->id,
        'office_id' => $itmsOffice->id,
    ]);
    $this->actingAs($itmsUser);

    AppLineItem::where('id', 1)->update(['approved_budget' => 500000]);

    Volt::test('procurement.end-user-portal')
        ->set('selectedAppLineId', 1)
        ->set('currentStep', 2)
        ->set('basket', [
            'item_1' => [
                'app_line_item_id' => 1,
                'project_title' => 'Standard Supplies',
                'description' => 'Core Network Switch',
                'unit' => 'unit',
                'qty' => 1,
                'unit_cost' => 250000,
                'total_cost' => 250000,
            ],
        ])
        ->call('autoSelectSignatories')
        ->assertSet('form.recommendedById', $itmsHead->id)
        ->assertSet('form.approvedById', $rvpExec->id)
        ->assertSet('form.requestedById', $itmsStaff->id);
});

it('updates SignatoryRegistry primary and OIC holders cleanly and re-routes in-flight PRs without SQL errors', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $makeEmp = function (int $id, string $name): Employee {
        $e = new Employee;
        $e->id = $id;
        $e->fullname = $name;
        $e->designation = 'Officer';
        $e->salary_grade = '22';
        $e->office_division = 'GSU';
        $e->employment_status = 'PERMANENT';
        $e->save();

        return $e;
    };

    $oldPrimary = $makeEmp(40, 'OLD PRIMARY');
    $newPrimary = $makeEmp(41, 'NEW PRIMARY');
    $oic1 = $makeEmp(42, 'OIC ONE');
    $oic2 = $makeEmp(43, 'OIC TWO');

    $slot = SignatoryRegistry::create([
        'position_code' => 'SECTION_HEAD',
        'position_title' => 'Head — Gingoog Local Health Insurance Office',
        'office_id' => 1,
        'primary_employee_id' => $oldPrimary->id,
        'oic_primary_employee_id' => $oic1->id,
        'oic_secondary_employee_id' => $oic2->id,
        'active_holder' => 'PRIMARY',
    ]);

    $inFlight = ProcurementFolder::create([
        'tracking_number' => 'TRK-REROUTE-001',
        'status' => 'ROUTING',
        'overall_purpose' => 'In-flight PR for signatory migration test',
        'office_id' => 1,
        'created_by_id' => auth()->id(),
        'recommended_by_id' => $oldPrimary->id,
        'approved_by_id' => $oldPrimary->id,
    ]);

    expect($inFlight->fresh()->current_signatory_id)->toBe($oldPrimary->id);

    // 1. Update primary_employee_id (this previously threw Undefined column "pendingSignatoryMigration")
    $slot->update(['primary_employee_id' => $newPrimary->id]);
    expect($slot->fresh()->primary_employee_id)->toBe($newPrimary->id)
        ->and($inFlight->fresh()->current_signatory_id)->toBe($newPrimary->id);

    // 2. Switch active_holder to OIC_1 (verifies $registry is captured in closure & sends OIC notification)
    $slot->update(['active_holder' => 'OIC_1']);
    expect($slot->fresh()->getActiveSignatoryId())->toBe($oic1->id)
        ->and($inFlight->fresh()->current_signatory_id)->toBe($oic1->id);

    // 3. Switch active_holder to OIC_2
    $slot->update(['active_holder' => 'OIC_2']);
    expect($slot->fresh()->getActiveSignatoryId())->toBe($oic2->id)
        ->and($inFlight->fresh()->current_signatory_id)->toBe($oic2->id);
});
