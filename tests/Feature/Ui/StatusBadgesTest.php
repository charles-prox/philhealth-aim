<?php

use App\Models\ProcurementFolder;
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
