<?php

use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use App\Services\DocumentAgingService;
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
    expect($pendingAging['label'])->toBe('Wait 3d');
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
    expect($deskAging['label'])->toBe('2d');
    expect($deskAging['tone'])->toBe('amber');

    // 3. Forwarded to next officer today (Tue Dec 15) -> Clock resets to Pending Receipt 0d (slate)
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
    expect($resetAging['mode'])->toBe('PENDING_RECEIPT');
    expect($resetAging['working_days'])->toBe(0);
    expect($resetAging['label'])->toBe('Wait 0d');
    expect($resetAging['tone'])->toBe('slate');

    // 4. <x-status-badges :folder="$folder" /> renders the aging pill automatically
    $rendered = Blade::render('<x-status-badges :folder="$folder" />', ['folder' => $folder]);
    expect($rendered)
        ->toContain('Wait 0d')
        ->toContain('Pending Receipt');
});
