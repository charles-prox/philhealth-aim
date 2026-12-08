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
use App\Models\User;
use App\Services\ProcurementService;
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
