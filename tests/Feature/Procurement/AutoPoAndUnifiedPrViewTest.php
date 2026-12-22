<?php

use App\Livewire\Procurement\PoReviewWorkspace;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\User;
use App\Services\DocumentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    foreach (['System Admin', 'Procurement Officer', 'Regional Canvasser', 'Admin Designate', 'ASS Head', 'GSU Head'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->gsuOffice = Office::create(['name' => 'General Services Unit', 'acronym' => 'GSU', 'type' => 'UNIT']);
    $this->assOffice = Office::create(['name' => 'Administrative Services Section', 'acronym' => 'ASS', 'type' => 'SECTION']);

    $makeEmpUser = function (string $name, string $role, Office $office, string $empNo): array {
        $emp = Employee::create([
            'employee_number' => $empNo,
            'fullname' => $name,
            'designation' => $role,
            'office_division' => $office->name,
            'office_id' => $office->id,
            'employment_status' => 'PERMANENT',
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'name' => $name,
            'employee_id' => $emp->id,
            'office_id' => $office->id,
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return [$emp, $user];
    };

    [$this->procEmp, $this->procUser] = $makeEmpUser('Grace Procurement Officer', 'Procurement Officer', $this->gsuOffice, 'AUTO-1');
    [$this->assEmp, $this->assUser] = $makeEmpUser('Anna ASS Head', 'ASS Head', $this->assOffice, 'AUTO-2');
    [$this->creatorEmp, $this->creatorUser] = $makeEmpUser('Jane End User', 'Admin Designate', $this->gsuOffice, 'AUTO-3');

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'SECTION_HEAD', 'office_id' => $this->assOffice->id],
        ['position_title' => 'ASS Head', 'primary_employee_id' => $this->assEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplierOne = Supplier::create([
        'name' => 'Supplier One Trading',
        'address' => 'CDO',
        'contact_number' => '09171000111',
        'is_active' => true,
    ]);
    $this->supplierTwo = Supplier::create([
        'name' => 'Supplier Two Corp.',
        'address' => 'Iligan',
        'contact_number' => '09172000222',
        'is_active' => true,
    ]);
});

test('ASS Head approving a multi-supplier AOC automatically generates one PO per winning supplier with only their won items and honors reserved PO number/date', function () {
    $eventDate = now('Asia/Manila')->addDays(5)->toDateString();
    $reservedDate = now('Asia/Manila')->subDays(2)->toDateString();

    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-MULTI-AUTO',
            'pr_number' => '2612PR-500',
            'status' => 'AOC_FOR_ASS_REVIEW',
            'office_id' => $this->gsuOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'current_signatory_id' => $this->assEmp->id,
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
            'overall_purpose' => 'Split Award Office Supplies',
            'aoc_number' => 'AOC-12-23-2026',
            'aoc_signed_at' => now()->subDay(),
            'aoc_gsu_signed_at' => now()->subHours(6),
            'event_start_date' => $eventDate,
            'event_end_date' => $eventDate,
            'event_dates' => [$eventDate],
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $item1 = PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Bond Paper A4',
        'unit' => 'ream',
        'total_qty' => 10,
        'unit_cost' => 250.00,
    ]);
    $item2 = PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Heavy Duty Stapler',
        'unit' => 'pc',
        'total_qty' => 4,
        'unit_cost' => 600.00,
    ]);

    // Supplier One wins ONLY Item 1; Supplier Two wins ONLY Item 2
    $q1 = Quotation::create(['folder_id' => $folder->id, 'supplier_id' => $this->supplierOne->id, 'is_winning_bid' => true, 'delivery_period' => '10 days', 'terms_of_payment' => '30 days']);
    QuotationItem::create(['quotation_id' => $q1->id, 'pr_item_id' => $item1->id, 'unit_price' => 220.00, 'total_price' => 2200.00, 'is_awarded' => true]);
    QuotationItem::create(['quotation_id' => $q1->id, 'pr_item_id' => $item2->id, 'unit_price' => 650.00, 'total_price' => 2600.00, 'is_awarded' => false]);

    $q2 = Quotation::create(['folder_id' => $folder->id, 'supplier_id' => $this->supplierTwo->id, 'is_winning_bid' => true, 'delivery_period' => '7 days', 'terms_of_payment' => '15 days']);
    QuotationItem::create(['quotation_id' => $q2->id, 'pr_item_id' => $item1->id, 'unit_price' => 245.00, 'total_price' => 2450.00, 'is_awarded' => false]);
    QuotationItem::create(['quotation_id' => $q2->id, 'pr_item_id' => $item2->id, 'unit_price' => 550.00, 'total_price' => 2200.00, 'is_awarded' => true]);

    // Reserve 1 PO ahead of AOC approval with custom past PO Date
    $reserved = app(DocumentLifecycleService::class)->reserveOrderNumber($folder, $this->procUser, 'Reserved early', 'PO', $reservedDate);
    $reservedNumber = $reserved->po_number;

    // ASS Head signs & approves AOC -> automatically generates 2 POs (1 per winning supplier)
    $folder->fresh()->applyAocSignature($this->assEmp->id);

    $orders = $folder->fresh()->purchaseOrders()->orderBy('created_at')->orderBy('po_number')->get();
    expect($orders)->toHaveCount(2);

    $poSup1 = $orders->firstWhere('supplier_id', $this->supplierOne->id);
    $poSup2 = $orders->firstWhere('supplier_id', $this->supplierTwo->id);

    // Supplier 1 claims the reserved PO number + reserved PO date and holds ONLY Item 1
    expect($poSup1)->not->toBeNull()
        ->and($poSup1->po_number)->toBe($reservedNumber)
        ->and($poSup1->po_date->toDateString())->toBe($reservedDate)
        ->and($poSup1->routing_status)->toBe('PO_PENDING_FINALIZE')
        ->and($poSup1->items_json)->toHaveCount(1)
        ->and($poSup1->items_json[0]['description'])->toBe('Bond Paper A4')
        ->and((float) $poSup1->total_amount)->toBe(2200.0);

    // Supplier 2 gets the next sequential PO number + today's PO date and holds ONLY Item 2
    expect($poSup2)->not->toBeNull()
        ->and($poSup2->po_number)->not->toBe($reservedNumber)
        ->and($poSup2->po_date->toDateString())->toBe(now('Asia/Manila')->toDateString())
        ->and($poSup2->routing_status)->toBe('PO_PENDING_FINALIZE')
        ->and($poSup2->items_json)->toHaveCount(1)
        ->and($poSup2->items_json[0]['description'])->toBe('Heavy Duty Stapler')
        ->and((float) $poSup2->total_amount)->toBe(2200.0);

    // Review & Finalize workspace lets officer verify checklist, cancel, or revise
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $poSup1->id])
        ->assertSee('Pre-Finalization Checklist')
        ->assertSee('Bond Paper A4')
        ->assertDontSee('Heavy Duty Stapler')
        ->assertSee('Clerical Edit')
        ->assertSee('Major Revision (Amend AOC)')
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    expect($poSup1->fresh()->routing_status)->toBe('PO_CREATED');
});

test('Unified split-screen PR view consolidates PDF tabs, details, and workflow actions while officer tables hide Tracking Number column', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-HIDE-901',
            'pr_number' => '2612PR-901',
            'status' => 'FOR_CANVASSING',
            'office_id' => $this->gsuOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
            'overall_purpose' => 'Unified PR View & Hidden Tracking Check',
            'aoc_number' => 'AOC-12-23-901',
            'aoc_signed_at' => now(),
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Lunch Meals',
        'unit' => 'pax',
        'total_qty' => 20,
        'unit_cost' => 300.00,
    ]);

    // 1. GSU Procurement Desk PR Registry does not show Tracking Number column/value, and exposes unified View / Review PR
    Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk')
        ->assertSee('2612PR-901')
        ->assertDontSee('Tracking Number')
        ->assertDontSee('TRK-HIDE-901')
        ->assertSee('View / Review PR');

    // 2. Unified split-screen custodian-review opens for active/approved/canvassing PR with PDFs & right-side actions
    Volt::actingAs($this->procUser)
        ->test('procurement.custodian-review', ['folderId' => $folder->id])
        ->assertSee('2612PR-901')
        ->assertSee('Unified PR View & Hidden Tracking Check')
        ->assertSee('Print RFQ')
        ->assertSee('Record Canvass / RFQs')
        ->assertSee('Reserve PO Number')
        ->assertSee('Clerical Edit')
        ->assertSee('Major Revision (Amend AOC)')
        ->assertSee('Request Cancellation');
});
