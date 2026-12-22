<?php

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Livewire\Events\EventsPortal;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\EventCalendarService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->office = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);
});

test('guests cannot access events page', function () {
    $this->get('/events')->assertRedirect('/login');
});

test('status grouping maps all PR statuses into pending, processing, approved, and cancelled', function () {
    expect(EventCalendarService::resolveStatusGroup('DRAFT'))->toBe('pending');
    expect(EventCalendarService::resolveStatusGroup('SUBMITTED_TO_GSU'))->toBe('pending');
    expect(EventCalendarService::resolveStatusGroup('RETURNED_FOR_EDIT'))->toBe('pending');
    expect(EventCalendarService::resolveStatusGroup('ROUTING'))->toBe('processing');
    expect(EventCalendarService::resolveStatusGroup('RFQ_SENT'))->toBe('processing');
    expect(EventCalendarService::resolveStatusGroup('APPROVED'))->toBe('approved');
    expect(EventCalendarService::resolveStatusGroup('PO_RELEASED'))->toBe('approved');
    expect(EventCalendarService::resolveStatusGroup('CANCELLED'))->toBe('cancelled');
    expect(EventCalendarService::resolveStatusGroup('CANCELLED_BY_USER'))->toBe('cancelled');
});

test('events calendar plots event-linked PRs with status filtering, month navigation, and detail modal', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $employee = Employee::create([
        'id_number' => '12340001',
        'fullname' => 'EVENTS ADMIN',
        'designation' => 'Admin Officer',
        'salary_grade' => 15,
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);

    $admin = User::factory()->create([
        'username' => '12340001',
        'office_id' => $this->office->id,
        'employee_id' => $employee->id,
    ]);
    $admin->assignRole('System Admin');

    $otherOffice = Office::create([
        'name' => 'Comptrollership Unit',
        'acronym' => 'CU',
        'type' => 'UNIT',
    ]);

    $year = now()->year;
    $month = now()->month;
    $eventDate = now()->startOfMonth()->addDays(9)->toDateString();
    $multiEnd = now()->startOfMonth()->addDays(11)->toDateString();

    // Unnumbered DRAFT PR must NOT be plotted on the calendar
    ProcurementFolder::create([
        'tracking_number' => 'TRK-DRAFT-HIDDEN',
        'status' => 'DRAFT',
        'overall_purpose' => 'Unnumbered Draft Event',
        'procurement_category' => 'Catering Services',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    // Submitted numbered PR in user's own office (GSU)
    $processingPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-001',
        'pr_number' => '2612PR-101',
        'status' => 'ROUTING',
        'overall_purpose' => 'Quarterly Planning Workshop Catering',
        'procurement_category' => 'Catering Services',
        'event_start_date' => $eventDate,
        'event_end_date' => $multiEnd,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $approvedPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-002',
        'pr_number' => '2612PR-102',
        'status' => 'APPROVED',
        'overall_purpose' => 'Regional Summit Venue Rental',
        'procurement_category' => 'Catering Services',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $cancelledPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-003',
        'pr_number' => '2612PR-103',
        'status' => 'CANCELLED',
        'overall_purpose' => 'Cancelled Seminar Meals',
        'procurement_category' => 'Catering Services',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    // Numbered PR from another office (CU) — hidden by default until officeFilter is changed
    ProcurementFolder::create([
        'tracking_number' => 'TRK-OTHER-004',
        'pr_number' => '2612PR-204',
        'status' => 'APPROVED',
        'overall_purpose' => 'CU Annual Budget Conference',
        'procurement_category' => 'Catering Services',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $otherOffice->id,
        'created_by_id' => $admin->id,
    ]);

    // Non-event PR should not be plotted
    ProcurementFolder::create([
        'tracking_number' => 'TRK-NOEVT-999',
        'pr_number' => '2612PR-999',
        'status' => 'APPROVED',
        'overall_purpose' => 'Regular Office Supplies',
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    // Default view filters to logged-in user's office (GSU), shows PR numbers, hides drafts & other offices
    $this->actingAs($admin)
        ->get('/events')
        ->assertOk()
        ->assertSee('2612PR-101')
        ->assertSee('2612PR-102')
        ->assertSee('2612PR-103')
        ->assertDontSee('TRK-DRAFT-HIDDEN')
        ->assertDontSee('TRK-EVT-001')
        ->assertDontSee('2612PR-204')
        ->assertDontSee('2612PR-999');

    Livewire::actingAs($admin)
        ->test(EventsPortal::class)
        ->assertSet('year', $year)
        ->assertSet('month', $month)
        ->assertSet('officeFilter', (string) $this->office->id)
        ->call('setStatusFilter', 'approved')
        ->assertSee('2612PR-102')
        ->assertDontSee('2612PR-101')
        ->assertDontSee('2612PR-103')
        ->call('setStatusFilter', 'cancelled')
        ->assertSee('2612PR-103')
        ->assertDontSee('2612PR-102')
        ->call('setStatusFilter', 'all')
        ->set('officeFilter', (string) $otherOffice->id)
        ->assertSee('2612PR-204')
        ->assertDontSee('2612PR-101')
        ->set('officeFilter', 'all')
        ->assertSee('2612PR-101')
        ->assertSee('2612PR-204')
        ->call('openEventDetail', $processingPr->id)
        ->assertSee('Quarterly Planning Workshop Catering')
        ->call('closeEventDetail')
        ->assertSet('selectedEventId', null);
});

test('events calendar plots non-consecutive event dates only on selected dates and skips gap days', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $employee = Employee::create([
        'id_number' => '12340002',
        'fullname' => 'NON CONSEC ADMIN',
        'designation' => 'Admin Officer',
        'salary_grade' => 15,
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);

    $admin = User::factory()->create([
        'username' => '12340002',
        'office_id' => $this->office->id,
        'employee_id' => $employee->id,
    ]);
    $admin->assignRole('System Admin');

    $year = now()->year;
    $month = now()->month;
    $day1 = now()->startOfMonth()->addDays(4)->toDateString();
    $gapDay = now()->startOfMonth()->addDays(5)->toDateString();
    $day2 = now()->startOfMonth()->addDays(7)->toDateString();

    ProcurementFolder::create([
        'tracking_number' => 'TRK-NONCONSEC-01',
        'pr_number' => '2612PR-555',
        'status' => 'APPROVED',
        'overall_purpose' => 'Staggered Training Sessions',
        'procurement_category' => 'Training Providers',
        'event_start_date' => $day1,
        'event_end_date' => $day2,
        'event_dates' => [$day1, $day2],
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $service = app(EventCalendarService::class);
    $events = $service->getMonthEvents($admin, $year, $month, 'all', '', (string) $this->office->id);
    $grid = collect($service->buildCalendarGrid($year, $month, $events))->keyBy('date');

    expect(collect($grid[$day1]['events'])->pluck('reference')->all())->toContain('2612PR-555')
        ->and(collect($grid[$day2]['events'])->pluck('reference')->all())->toContain('2612PR-555')
        ->and(collect($grid[$gapDay]['events'])->pluck('reference')->all())->not->toContain('2612PR-555');
});

test('events page shows Needs PO Reservation KPI, urgent PR list ordered by latest PR number, and lets Procurement Officer reserve PO directly', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $procEmp = Employee::create([
        'id_number' => '12340003',
        'fullname' => 'EVENTS PROC OFFICER',
        'designation' => 'Procurement Officer',
        'salary_grade' => 15,
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);
    $procUser = User::factory()->create([
        'username' => '12340003',
        'office_id' => $this->office->id,
        'employee_id' => $procEmp->id,
    ]);
    $procUser->assignRole('Procurement Officer');

    $designateEmp = Employee::create([
        'id_number' => '12340004',
        'fullname' => 'EVENTS DESIGNATE',
        'designation' => 'Admin Designate',
        'salary_grade' => 11,
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);
    $designateUser = User::factory()->create([
        'username' => '12340004',
        'office_id' => $this->office->id,
        'employee_id' => $designateEmp->id,
    ]);
    $designateUser->assignRole('Admin Designate');

    $pastDate = now('Asia/Manila')->subDays(2)->toDateString();
    $tomorrowDate = now('Asia/Manila')->addDay()->toDateString();
    $laterDate = now('Asia/Manila')->addDays(14)->toDateString();

    $pastPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVRES-01',
        'pr_number' => '2612PR-001',
        'status' => 'ROUTING',
        'overall_purpose' => 'Urgent Past Event Meals',
        'procurement_category' => 'Catering Services',
        'request_type' => 'STANDARD_PROCUREMENT',
        'event_start_date' => $pastDate,
        'event_end_date' => $pastDate,
        'event_dates' => [$pastDate],
        'office_id' => $this->office->id,
        'created_by_id' => $procUser->id,
    ]);

    $tomorrowPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVRES-02',
        'pr_number' => '2612PR-010',
        'status' => 'FOR_CANVASSING',
        'overall_purpose' => 'Urgent Tomorrow Event Meals',
        'procurement_category' => 'Catering Services',
        'request_type' => 'STANDARD_PROCUREMENT',
        'event_start_date' => $tomorrowDate,
        'event_end_date' => $tomorrowDate,
        'event_dates' => [$tomorrowDate],
        'office_id' => $this->office->id,
        'created_by_id' => $designateUser->id,
    ]);

    ProcurementFolder::create([
        'tracking_number' => 'TRK-EVRES-03',
        'pr_number' => '2612PR-020',
        'status' => 'APPROVED',
        'overall_purpose' => 'Future Non-Urgent Event',
        'procurement_category' => 'Catering Services',
        'request_type' => 'STANDARD_PROCUREMENT',
        'event_start_date' => $laterDate,
        'event_end_date' => $laterDate,
        'event_dates' => [$laterDate],
        'office_id' => $this->office->id,
        'created_by_id' => $procUser->id,
    ]);

    // 1. Events page displays Needs PO Reservation KPI (2), urgent PR table ordered 2612PR-010 -> 2612PR-001, and filters cleanly on needs_po
    $lw = Livewire::actingAs($procUser)
        ->test(EventsPortal::class)
        ->assertViewHas('needsPoReservationCount', 2)
        ->assertSee('Needs PO Reservation')
        ->assertSee('PRs Needing PO/JO Reservation (2)')
        ->assertSeeInOrder(['2612PR-010', '2612PR-001'])
        ->call('setStatusFilter', 'needs_po')
        ->assertSet('statusFilter', 'needs_po')
        ->assertSee('2612PR-010')
        ->assertDontSee('2612PR-020');

    // 2. Opening Reserve PO modal validates PO Date <= Event Date and reserves sequentially on valid submission
    $lw->call('openReserveOrderModal', $pastPr->id)
        ->assertSet('showReserveOrderModal', true)
        ->assertSet('reserveFolderId', $pastPr->id)
        ->set('reservePoDate', now('Asia/Manila')->toDateString()) // past the pastDate -> blocked
        ->set('reserveReason', 'Reserve PO for past event')
        ->call('submitReserveOrder')
        ->assertHasErrors('reservePoDate');

    $lw->set('reservePoDate', $pastDate)
        ->set('reserveReason', 'Backdated PO reservation for urgent past event')
        ->call('submitReserveOrder')
        ->assertHasNoErrors()
        ->assertSet('showReserveOrderModal', false)
        ->assertViewHas('needsPoReservationCount', 1);

    $reservedPo = PurchaseOrder::where('folder_id', $pastPr->id)->where('status', 'RESERVED')->first();
    expect($reservedPo)->not->toBeNull()
        ->and($reservedPo->po_date->toDateString())->toBe($pastDate);

    // 3. Non-procurement Admin Designate sees the KPI for their office but receives 403 if calling openReserveOrderModal
    Livewire::actingAs($designateUser)
        ->test(EventsPortal::class)
        ->assertViewHas('needsPoReservationCount', 1)
        ->call('openReserveOrderModal', $tomorrowPr->id)
        ->assertForbidden();
});
