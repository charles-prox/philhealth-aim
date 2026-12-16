<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\DocumentAgingService;
use App\Services\TransmittalService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

test('status_badges maps office directions, document colors, and concurrent tracks accurately', function () {
    $prToCu = new ProcurementFolder([
        'tracking_number' => 'TRK-2026-00010',
        'pr_number' => '2612PR-010',
        'status' => 'READY_FOR_TRANSMITTAL',
    ]);
    $prToCu->quotations_count = 2;

    $badges = $prToCu->status_badges;
    expect($badges)->toHaveCount(2);
    expect($badges[0]['doc'])->toBe('PR');
    expect($badges[0]['label'])->toBe('GSU → CU');
    expect($badges[0]['tone'])->toBe('blue');
    expect($badges[1]['doc'])->toBe('RFQ');
    expect($badges[1]['label'])->toBe('2/3');
    expect($badges[1]['tone'])->toBe('amber');

    $aocWithApr = new ProcurementFolder([
        'tracking_number' => 'TRK-2026-00011',
        'pr_number' => '2612PR-011',
        'aoc_number' => 'AOC-12-15-2026',
        'status' => 'AOC_GSU_SIGNED',
        'apr_number' => 'APR-2612-001',
        'apr_status' => 'FOR_MSD_REVIEW',
        'apr_is_urgent' => true,
    ]);

    $aocBadges = $aocWithApr->status_badges;
    expect($aocBadges)->toHaveCount(2);
    expect($aocBadges[0]['doc'])->toBe('AOC');
    expect($aocBadges[0]['label'])->toBe('GSU → ASS');
    expect($aocBadges[0]['tone'])->toBe('purple');
    expect($aocBadges[1]['doc'])->toBe('APR');
    expect($aocBadges[1]['label'])->toBe('MSD');
    expect($aocBadges[1]['tone'])->toBe('rose');
    expect($aocBadges[1]['tooltip_meta'])->toContain('Kaliwaan');

    $joReleased = new ProcurementFolder([
        'tracking_number' => 'TRK-2026-00012',
        'pr_number' => '2612PR-012',
        'procurement_category' => 'Repairs and Maintenance',
        'status' => 'PO_RELEASED',
    ]);
    $joReleased->purchase_orders_count = 2;

    $joBadges = $joReleased->status_badges;
    expect($joBadges)->toHaveCount(1);
    expect($joBadges[0]['doc'])->toBe('JO');
    expect($joBadges[0]['label'])->toBe('2 Released');
    expect($joBadges[0]['tone'])->toBe('emerald');
});

test('x-status-badges component renders color-coded pills with teleported tooltips', function () {
    $folder = new ProcurementFolder([
        'tracking_number' => 'TRK-2026-00099',
        'pr_number' => '2612PR-099',
        'status' => 'READY_FOR_TRANSMITTAL',
        'apr_number' => 'APR-2612-099',
        'apr_status' => 'FOR_BUDGET_REVIEW',
        'apr_is_urgent' => true,
    ]);

    $html = Blade::render('<x-status-badges :folder="$folder" />', ['folder' => $folder]);

    expect($html)
        ->toContain('PR')
        ->toContain('GSU → CU')
        ->toContain('APR')
        ->toContain('Budget')
        ->toContain('x-teleport="body"')
        ->toContain('PR — For Transmittal to CU')
        ->toContain('APR — For Budget Officer Sign');
});

test('workingDaysBetween excludes Saturdays and Sundays accurately', function () {
    $tz = 'Asia/Manila';
    // Friday Dec 11, 2026 -> Sunday Dec 13, 2026 = 0 working days
    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-11 09:00:00', $tz),
        Carbon::parse('2026-12-13 17:00:00', $tz)
    ))->toBe(0);

    // Friday Dec 11, 2026 -> Monday Dec 14, 2026 = 1 working day
    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-11 09:00:00', $tz),
        Carbon::parse('2026-12-14 10:00:00', $tz)
    ))->toBe(1);

    // Thursday Dec 10, 2026 -> Monday Dec 14, 2026 = 2 working days (Fri + Mon)
    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-10 14:00:00', $tz),
        Carbon::parse('2026-12-14 15:00:00', $tz)
    ))->toBe(2);

    // Monday Dec 7, 2026 -> Monday Dec 14, 2026 = 5 working days
    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-07 08:00:00', $tz),
        Carbon::parse('2026-12-14 08:00:00', $tz)
    ))->toBe(5);
});

test('desk aging tracks pending receipt, on-desk working days, resets on next forward, and hides on terminal statuses', function () {
    $tz = 'Asia/Manila';
    $now = Carbon::parse('2026-12-15 14:00:00', $tz); // Tuesday

    // Terminal statuses have no desk aging
    foreach (['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_RELEASED'] as $terminalStatus) {
        $terminal = new ProcurementFolder(['status' => $terminalStatus]);
        expect(DocumentAgingService::forFolder($terminal, $now))->toBeNull();
    }

    // 1. Forwarded on Thursday Dec 10, not yet received -> Pending Receipt: Fri(1) + Mon(2) + Tue(3) = 3 working days (red)
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-AGE-001',
            'pr_number' => '2612PR-501',
            'status' => 'FOR_CU_RECEIVING',
            'overall_purpose' => 'Aging Test',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $trm1 = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9001',
        'stage' => 'GSU_TO_CU',
        'from_office' => 'GSU',
        'to_office' => 'Comptrollership Unit',
        'forwarded_at' => Carbon::parse('2026-12-10 10:00:00', $tz),
        'status' => 'IN_TRANSIT',
    ]);
    $trm1->folders()->attach($folder->id, [
        'receive_status' => 'PENDING',
    ]);

    $folder->load('transmittals');
    $pendingAging = DocumentAgingService::forFolder($folder, $now);
    expect($pendingAging)->not->toBeNull();
    expect($pendingAging['mode'])->toBe('PENDING_RECEIPT');
    expect($pendingAging['working_days'])->toBe(3);
    expect($pendingAging['label'])->toBe('Wait 3 wd');
    expect($pendingAging['tone'])->toBe('red');

    // 2. Received on Friday Dec 11 -> On Officer's Desk: Mon(1) + Tue(2) = 2 working days (amber)
    $trm1->folders()->updateExistingPivot($folder->id, [
        'receive_status' => 'RECEIVED',
        'received_at' => Carbon::parse('2026-12-11 11:00:00', $tz),
    ]);
    $folder->update(['status' => 'CU_PROCESSING', 'cu_received_at' => Carbon::parse('2026-12-11 11:00:00', $tz)]);
    $folder->load('transmittals');

    $deskAging = DocumentAgingService::forFolder($folder, $now);
    expect($deskAging['mode'])->toBe('ON_DESK');
    expect($deskAging['working_days'])->toBe(2);
    expect($deskAging['label'])->toBe('2 wd');
    expect($deskAging['tone'])->toBe('amber');

    // 3. Forwarded to Budget Officer today (Tue Dec 15) -> Clock resets to Pending Receipt 0d (slate)
    $folder->update([
        'status' => 'ROUTING',
        'recommended_signed_at' => Carbon::parse('2026-12-09 10:00:00', $tz),
        'budget_signed_at' => null,
    ]);
    $trm2 = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9002',
        'stage' => 'CU_TO_BUDGET',
        'from_office' => 'Comptrollership Unit',
        'to_office' => 'Budget Unit',
        'forwarded_at' => Carbon::parse('2026-12-15 09:30:00', $tz),
        'status' => 'IN_TRANSIT',
    ]);
    $trm2->folders()->attach($folder->id, [
        'receive_status' => 'PENDING',
    ]);
    $folder->load('transmittals');

    $resetAging = DocumentAgingService::forFolder($folder, $now);
    // 0 working days -> hidden (null), only 1+ working days are displayed
    expect($resetAging)->toBeNull();

    // 4. <x-status-badges :folder="$folder" /> renders no aging badge at 0 working days, and renders aging badge at >= 1 working day
    Carbon::setTestNow($now);
    try {
        $renderedZero = Blade::render('<x-status-badges :folder="$folder" />', ['folder' => $folder]);
    } finally {
        Carbon::setTestNow();
    }
    expect($renderedZero)->not->toContain('Wait 0 wd');

    Carbon::setTestNow($now->copy()->addDay()); // Wednesday Dec 16 -> 1 working day
    try {
        $renderedOne = Blade::render('<x-status-badges :folder="$folder" />', ['folder' => $folder]);
    } finally {
        Carbon::setTestNow();
    }
    expect($renderedOne)
        ->toContain('Wait 1 wd')
        ->toContain('Pending Receipt');

    // 5. Approved PR with 0 RFQs shows "No RFQ" warning/danger badge on a new line
    $approvedNoRfq = new ProcurementFolder([
        'tracking_number' => 'TRK-NORFQ-001',
        'pr_number' => '2612PR-601',
        'status' => 'APPROVED',
        'request_type' => 'STANDARD_PROCUREMENT',
        'approved_signed_at' => $now,
    ]);
    $approvedNoRfq->quotations_count = 0;

    $noRfqBadges = $approvedNoRfq->status_badges;
    expect($noRfqBadges)->toHaveCount(2);
    expect($noRfqBadges[1]['doc'])->toBe('RFQ');
    expect($noRfqBadges[1]['label'])->toBe('No RFQ');
    expect($noRfqBadges[1]['icon'])->toBe('warning');
    expect($noRfqBadges[1]['tone'])->toBe('red');
    expect($noRfqBadges[1]['newline'])->toBeTrue();

    $noRfqHtml = Blade::render('<x-status-badges :folder="$folder" />', ['folder' => $approvedNoRfq]);
    expect($noRfqHtml)
        ->toContain('No RFQ')
        ->toContain('basis-full');
});

test('holidays added by System Admin are excluded from working-day aging and restricted from non-admins', function () {
    $tz = 'Asia/Manila';
    \App\Models\Holiday::clearCache();

    // Thu Dec 10 -> Tue Dec 15 without holidays = Fri(1), Mon(2), Tue(3) = 3 working days
    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-10 09:00:00', $tz),
        Carbon::parse('2026-12-15 09:00:00', $tz)
    ))->toBe(3);

    // Add Mon Dec 14 as a Holiday -> working days drops to 2 (Fri + Tue)
    \App\Models\Holiday::create([
        'date' => '2026-12-14',
        'name' => 'Special Local Holiday',
        'type' => 'SPECIAL_NON_WORKING',
    ]);

    expect(DocumentAgingService::workingDaysBetween(
        Carbon::parse('2026-12-10 09:00:00', $tz),
        Carbon::parse('2026-12-15 09:00:00', $tz)
    ))->toBe(2);

    // System Admin can add holiday via EventsPortal; non-admin gets 403
    $adminRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'System Admin']);
    $admin = User::factory()->create(['is_active' => true]);
    $admin->assignRole($adminRole);

    $regularUser = User::factory()->create(['is_active' => true]);

    \Livewire\Livewire::actingAs($regularUser)
        ->test(\App\Livewire\Events\EventsPortal::class)
        ->call('openHolidayModal')
        ->assertForbidden();

    \Livewire\Livewire::actingAs($admin)
        ->test(\App\Livewire\Events\EventsPortal::class)
        ->call('openHolidayModal', '2026-12-25')
        ->set('holidayName', 'Christmas Day')
        ->set('holidayType', 'REGULAR')
        ->call('saveHoliday')
        ->assertHasNoErrors();

    expect(\App\Models\Holiday::whereDate('date', '2026-12-25')->where('name', 'Christmas Day')->exists())->toBeTrue();
});

test('MPhilGEPS Monitor is restricted strictly to Procurement Officer and gates PO/JO/APR until Award Reference is recorded', function () {
    $procRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Procurement Officer']);
    $adminRole = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'System Admin']);

    $procEmp = Employee::create([
        'id' => 9401,
        'emp_number' => 'EMP-9401',
        'fullname' => 'Paula Procurement',
        'designation' => 'Procurement Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $procUser = User::factory()->create(['employee_id' => $procEmp->id, 'is_active' => true]);
    $procUser->assignRole($procRole);

    $adminUser = User::factory()->create(['is_active' => true]);
    $adminUser->assignRole($adminRole);

    // Strictly Procurement Officer only (even System Admin is 403!)
    $this->actingAs($adminUser)
        ->get(route('procurement.philgeps'))
        ->assertForbidden();

    $this->actingAs($procUser)
        ->get(route('procurement.philgeps'))
        ->assertOk();

    // Create a >= 50,000 PR with MPhilGEPS posting ref + winning supplier in AOC
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-GEPS-50K',
            'pr_number' => '2612PR-500',
            'status' => 'AWARDED',
            'philgeps_reference_number' => 'GEPS-POST-50001',
            'philgeps_posted_at' => now(),
            'approved_signed_at' => now(),
            'aoc_number' => 'AOC-12-16-2026',
            'aoc_signed_at' => now(),
            'overall_purpose' => 'IT Workstations',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $item = \App\Models\PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Desktop Workstation',
        'unit' => 'unit',
        'total_qty' => 1,
        'estimated_unit_cost' => 50000.00,
    ]);

    $supplier = \App\Models\Supplier::create([
        'name' => 'Apex Tech Supply',
        'address' => 'CDO City',
        'contact_number' => '09171234567',
        'is_active' => true,
    ]);

    $quote = \App\Models\Quotation::create([
        'folder_id' => $folder->id,
        'supplier_id' => $supplier->id,
        'total_bid_amount' => 49500.00,
        'is_winning_bid' => true,
    ]);
    \App\Models\QuotationItem::create([
        'quotation_id' => $quote->id,
        'pr_item_id' => $item->id,
        'unit_price' => 49500.00,
        'total_price' => 49500.00,
        'is_awarded' => true,
    ]);

    // Exactly 50,000 requires MPhilGEPS posting & Award Ref before PO/JO/APR
    expect($folder->fresh('prItems')->requiresPhilgepsPosting())->toBeTrue();
    expect($folder->fresh('prItems')->isPhilgepsAwardReadyForOrder())->toBeFalse();

    // Procurement Officer records Award Reference Number on MPhilGEPS Monitor
    \Livewire\Livewire::actingAs($procUser)
        ->test(\App\Livewire\Procurement\PhilgepsMonitor::class)
        ->assertSee('2612PR-500')
        ->assertSee('GEPS-POST-50001')
        ->assertSee('Apex Tech Supply')
        ->call('openAwardModal', $folder->id)
        ->set('awardReferenceNumber', 'GEPS-AWARD-2026-999')
        ->call('saveAwardNotice')
        ->assertHasNoErrors();

    $folder->refresh();
    expect($folder->philgeps_award_reference_number)->toBe('GEPS-AWARD-2026-999');
    expect($folder->isPhilgepsAwardReadyForOrder())->toBeTrue();
});

test('stage-aware aging never bleeds old MSD transmittals into AOC stages and computes audit trail bottlenecks', function () {
    $tz = 'Asia/Manila';
    $now = Carbon::parse('2026-12-15 15:00:00', $tz);

    $msdHead = Employee::create([
        'id' => 9101,
        'emp_number' => 'EMP-9101',
        'fullname' => 'Mary Kay Uy',
        'designation' => 'MSD Head',
        'employment_status' => 'PERMANENT',
        'office_division' => 'MSD',
    ]);
    $canvasser = Employee::create([
        'id' => 9102,
        'emp_number' => 'EMP-9102',
        'fullname' => 'Carlos Canvasser',
        'designation' => 'Regional Canvasser',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-STAGE-001',
            'pr_number' => '2612PR-701',
            'status' => 'FOR_AOC',
            'approved_by_id' => $msdHead->id,
            'approved_signed_at' => Carbon::parse('2026-12-08 10:00:00', $tz),
            'overall_purpose' => 'Stage-Aware Aging Check',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // Older transmittal to MSD Head (Mary Kay Uy) from 5 working days ago
    $oldTrm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9101',
        'stage' => 'BUDGET_TO_APPROVING',
        'from_office' => 'Budget Unit',
        'to_office' => 'Mary Kay Uy (MSD Head)',
        'to_employee_id' => $msdHead->id,
        'forwarded_at' => Carbon::parse('2026-12-07 09:00:00', $tz),
        'received_at' => Carbon::parse('2026-12-07 10:00:00', $tz),
        'status' => 'RECEIVED',
    ]);
    $oldTrm->folders()->attach($folder->id, [
        'receive_status' => 'RECEIVED',
        'received_at' => Carbon::parse('2026-12-07 10:00:00', $tz),
        'received_by_id' => $msdHead->id,
    ]);

    // Current stage transmittal to Regional Canvasser received yesterday (Mon Dec 14 -> 1 working day)
    $canvassTrm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9102',
        'stage' => 'GSU_TO_REGIONAL_CANVASSER',
        'from_office' => 'GSU',
        'to_office' => 'Carlos Canvasser (Regional Office Canvasser)',
        'to_employee_id' => $canvasser->id,
        'forwarded_at' => Carbon::parse('2026-12-14 08:00:00', $tz),
        'received_at' => Carbon::parse('2026-12-14 09:00:00', $tz),
        'status' => 'RECEIVED',
    ]);
    $canvassTrm->folders()->attach($folder->id, [
        'receive_status' => 'RECEIVED',
        'received_at' => Carbon::parse('2026-12-14 09:00:00', $tz),
        'received_by_id' => $canvasser->id,
    ]);

    $folder->load(['transmittals', 'approvedBy']);

    $aging = DocumentAgingService::forFolder($folder, $now);
    expect($aging['holder'])->toContain('Carlos Canvasser');
    expect($aging['holder'])->not->toContain('Mary Kay Uy');
    expect($aging['working_days'])->toBe(1);
    expect($folder->isReceivedByRegionalCanvasser())->toBeTrue();

    // Audit trail aging & bottleneck summary
    $log1 = ProcurementLog::create([
        'procurement_folder_id' => $folder->id,
        'action' => 'DOCUMENT_RECEIVED',
        'actor_id' => $msdHead->id,
        'remarks' => 'Received by MSD Head',
        'created_at' => Carbon::parse('2026-12-07 10:00:00', $tz),
    ]);
    $log2 = ProcurementLog::create([
        'procurement_folder_id' => $folder->id,
        'action' => 'APPROVED',
        'actor_id' => $msdHead->id,
        'remarks' => 'Approved by MSD Head',
        'created_at' => Carbon::parse('2026-12-11 10:00:00', $tz), // 4 working days later
    ]);
    $log3 = ProcurementLog::create([
        'procurement_folder_id' => $folder->id,
        'action' => 'CANVASSER_RECEIVED',
        'actor_id' => $canvasser->id,
        'remarks' => 'Received by Regional Canvasser',
        'created_at' => Carbon::parse('2026-12-14 09:00:00', $tz), // 1 working day later
    ]);

    $folder->load('logs.actor');
    $audit = DocumentAgingService::buildAuditTrailAging($folder, $now);
    expect($audit['total_working_days'])->toBe(6);
    expect($audit['log_deltas'][$log2->id]['working_days'])->toBe(4);
    expect($audit['log_deltas'][$log2->id]['is_longest'])->toBeTrue();
    expect($audit['log_deltas'][$log3->id]['working_days'])->toBe(1);
    expect($audit['longest_stage']['actor'])->toBe('Mary Kay Uy');
});

test('reimbursement and cash advance skip RFQ and AOC and return directly to the PR creator for payment processing', function () {
    $office = Office::create(['name' => 'Planning Unit', 'acronym' => 'PLAN', 'type' => 'UNIT']);

    $creatorEmp = Employee::create([
        'id' => 9201,
        'emp_number' => 'EMP-9201',
        'fullname' => 'Elena Creator',
        'designation' => 'Admin Designate',
        'employment_status' => 'PERMANENT',
        'office_division' => 'PLAN',
    ]);
    $requestedByEmp = Employee::create([
        'id' => 9202,
        'emp_number' => 'EMP-9202',
        'fullname' => 'Chief Prepared',
        'designation' => 'Division Chief',
        'employment_status' => 'PERMANENT',
        'office_division' => 'PLAN',
    ]);
    $approverEmp = Employee::create([
        'id' => 9203,
        'emp_number' => 'EMP-9203',
        'fullname' => 'RVP Approver',
        'designation' => 'RVP',
        'employment_status' => 'PERMANENT',
        'office_division' => 'ORVP',
    ]);

    $creatorUser = User::factory()->create([
        'employee_id' => $creatorEmp->id,
        'office_id' => $office->id,
        'is_active' => true,
    ]);

    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-REIMB-001',
            'pr_number' => '2612PR-888',
            'request_type' => 'REIMBURSEMENT_PETTY_CASH',
            'status' => 'APPROVED',
            'office_id' => $office->id,
            'created_by_id' => $creatorUser->id,
            'requested_by_id' => $requestedByEmp->id,
            'approved_by_id' => $approverEmp->id,
            'approved_signed_at' => now(),
            'overall_purpose' => 'Petty Cash Fuel Reimbursement',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // Cannot print RFQ or manage Canvass/AOC
    expect($folder->canUserManageCanvass($creatorUser))->toBeFalse();
    expect($folder->canUserPrintRfq($creatorUser))->toBeFalse();
    expect($folder->isPrApprovedForAoc())->toBeFalse();

    // Workflow forward meta routes directly to Creator (Elena Creator), NOT Requested By (Chief Prepared)
    $service = app(TransmittalService::class);
    $meta = $service->resolveWorkflowForwardMeta($folder);
    expect($meta['stage'])->toBe('APPROVING_TO_CREATOR');
    expect($meta['to_employee_id'])->toBe($creatorEmp->id);

    // Approving officer forwards to Creator -> Creator receives -> FOR_PAYMENT_PROCESSING
    $trm = $service->createBulkTransmittal([$folder->id], 'APPROVING_TO_CREATOR', $approverEmp->id);
    expect($trm->to_employee_id)->toBe($creatorEmp->id);

    $service->receiveTransmittal($trm, $creatorEmp->id, $creatorUser->id);
    $folder->refresh();
    expect($folder->status)->toBe('FOR_PAYMENT_PROCESSING');
    expect($folder->status_badges[0]['label'])->toBe('Payment');
});
