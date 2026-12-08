<?php

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Livewire\Events\EventsPortal;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementFolder;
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
    $admin->assignRole('Admin');

    $year = now()->year;
    $month = now()->month;
    $eventDate = now()->startOfMonth()->addDays(9)->toDateString();
    $multiEnd = now()->startOfMonth()->addDays(11)->toDateString();

    $pendingPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-001',
        'status' => 'DRAFT',
        'overall_purpose' => 'Quarterly Planning Workshop Catering',
        'procurement_category' => 'Catering & Meals',
        'event_start_date' => $eventDate,
        'event_end_date' => $multiEnd,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $approvedPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-002',
        'pr_number' => '2612PR-001',
        'status' => 'APPROVED',
        'overall_purpose' => 'Regional Summit Venue Rental',
        'procurement_category' => 'Venue Rental',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $cancelledPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-EVT-003',
        'status' => 'CANCELLED',
        'overall_purpose' => 'Cancelled Seminar Meals',
        'procurement_category' => 'Catering & Meals',
        'event_start_date' => $eventDate,
        'event_end_date' => $eventDate,
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    // Non-event PR should not be plotted
    ProcurementFolder::create([
        'tracking_number' => 'TRK-NOEVT-999',
        'status' => 'APPROVED',
        'overall_purpose' => 'Regular Office Supplies',
        'office_id' => $this->office->id,
        'created_by_id' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get('/events')
        ->assertOk()
        ->assertSee('TRK-EVT-001')
        ->assertSee('2612PR-001')
        ->assertSee('TRK-EVT-003')
        ->assertDontSee('TRK-NOEVT-999');

    Livewire::actingAs($admin)
        ->test(EventsPortal::class)
        ->assertSet('year', $year)
        ->assertSet('month', $month)
        ->call('setStatusFilter', 'approved')
        ->assertSee('2612PR-001')
        ->assertDontSee('TRK-EVT-001')
        ->assertDontSee('TRK-EVT-003')
        ->call('setStatusFilter', 'cancelled')
        ->assertSee('TRK-EVT-003')
        ->assertDontSee('2612PR-001')
        ->call('setStatusFilter', 'all')
        ->call('openEventDetail', $pendingPr->id)
        ->assertSee('Quarterly Planning Workshop Catering')
        ->assertSee('Sign & Submit', false)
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
    $admin->assignRole('Admin');

    $year = now()->year;
    $month = now()->month;
    $day1 = now()->startOfMonth()->addDays(4)->toDateString();
    $gapDay = now()->startOfMonth()->addDays(5)->toDateString();
    $day2 = now()->startOfMonth()->addDays(7)->toDateString();

    ProcurementFolder::create([
        'tracking_number' => 'TRK-NONCONSEC-01',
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
    $events = $service->getMonthEvents($admin, $year, $month);
    $grid = collect($service->buildCalendarGrid($year, $month, $events))->keyBy('date');

    expect(collect($grid[$day1]['events'])->pluck('tracking_number')->all())->toContain('TRK-NONCONSEC-01')
        ->and(collect($grid[$day2]['events'])->pluck('tracking_number')->all())->toContain('TRK-NONCONSEC-01')
        ->and(collect($grid[$gapDay]['events'])->pluck('tracking_number')->all())->not->toContain('TRK-NONCONSEC-01');
});
