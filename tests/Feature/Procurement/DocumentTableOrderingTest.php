<?php

use App\Livewire\Procurement\CanvassAndAocDesk;
use App\Livewire\Procurement\JobOrdersPortal;
use App\Livewire\Procurement\PhilgepsMonitor;
use App\Livewire\Procurement\PurchaseOrdersPortal;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    foreach (['System Admin', 'Procurement Officer', 'Regional Canvasser', 'MSD Head'] as $roleName) {
        Role::firstOrCreate(['name' => $roleName]);
    }

    $this->office = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);

    $this->procEmp = Employee::create([
        'employee_number' => 'ORD-001',
        'fullname' => 'Grace Procurement Officer',
        'designation' => 'Procurement Officer',
        'office_division' => $this->office->name,
        'office_id' => $this->office->id,
        'employment_status' => 'PERMANENT',
        'is_active' => true,
    ]);
    $this->procUser = User::factory()->create([
        'name' => 'Grace Procurement Officer',
        'employee_id' => $this->procEmp->id,
        'office_id' => $this->office->id,
        'is_active' => true,
    ]);
    $this->procUser->assignRole(['System Admin', 'Procurement Officer', 'Regional Canvasser', 'MSD Head']);

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'MSD_HEAD', 'office_id' => null],
        ['position_title' => 'MSD Head', 'primary_employee_id' => $this->procEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplier = Supplier::create([
        'name' => 'Ordered Supplier Inc.',
        'address' => 'Cagayan de Oro',
        'contact_number' => '09170001122',
        'is_active' => true,
    ]);
});

test('tables order PRs, POs, JOs, and AOCs from latest to oldest document number across scopes and portals', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        // Create PRs intentionally out of document-number order
        $makePr = function (string $trk, ?string $prNo, ?string $aocNo = null, string $status = 'ROUTING'): ProcurementFolder {
            $folder = ProcurementFolder::create([
                'tracking_number' => $trk,
                'pr_number' => $prNo,
                'aoc_number' => $aocNo,
                'aoc_signed_at' => $aocNo ? now() : null,
                'philgeps_reference_number' => $prNo ? "MPH-{$prNo}" : null,
                'philgeps_posted_at' => $prNo ? now() : null,
                'status' => $status,
                'office_id' => $this->office->id,
                'created_by_id' => $this->procUser->id,
                'requested_by_id' => $this->procEmp->id,
                'overall_purpose' => "Purpose for {$trk}",
                'procurement_category' => 'Catering Services',
                'request_type' => 'STANDARD_PROCUREMENT',
            ]);

            PrItem::create([
                'folder_id' => $folder->id,
                'item_description_override' => "Item {$trk}",
                'unit' => 'pc',
                'total_qty' => 1,
                'unit_cost' => 1000.00,
                'estimated_unit_cost' => 1000.00,
            ]);

            return $folder;
        };

        $prOldest = $makePr('TRK-ORD-1', '2612PR-001', 'AOC-12-15-2026');
        $prLatest = $makePr('TRK-ORD-2', '2701PR-001', 'AOC-01-05-2027');
        $prMidTen = $makePr('TRK-ORD-3', '2612PR-010', 'AOC-12-22-2026-10');
        $prMidTwo = $makePr('TRK-ORD-4', '2612PR-002', 'AOC-12-22-2026-2');
        $prAocBase = $makePr('TRK-ORD-5', '2611PR-009', 'AOC-12-22-2026');
        $prDraft = $makePr('TRK-ORD-6', null, null, 'DRAFT');
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // 1. PR Number ordering (latest YYMM + numeric seq first, unnumbered draft last)
    expect(ProcurementFolder::orderByLatestPrNumber()->pluck('tracking_number')->all())
        ->toBe(['TRK-ORD-2', 'TRK-ORD-3', 'TRK-ORD-4', 'TRK-ORD-1', 'TRK-ORD-5', 'TRK-ORD-6']);

    // 2. AOC Number ordering (YYYY DESC, MM DESC, DD DESC, SEQ DESC)
    expect(ProcurementFolder::whereNotNull('aoc_number')->orderByLatestAocNumber()->pluck('aoc_number')->all())
        ->toBe(['AOC-01-05-2027', 'AOC-12-22-2026-10', 'AOC-12-22-2026-2', 'AOC-12-22-2026', 'AOC-12-15-2026']);

    // 3. Purchase Requests portal, GSU Desk, and MPhilGEPS Monitor preserve PR number order
    Volt::actingAs($this->procUser)
        ->test('procurement.custodian-portal')
        ->assertSeeInOrder(['2701PR-001', '2612PR-010', '2612PR-002', '2612PR-001', '2611PR-009']);

    Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk')
        ->assertSeeInOrder(['2701PR-001', '2612PR-010', '2612PR-002', '2612PR-001', '2611PR-009']);

    Livewire::actingAs($this->procUser)
        ->test(PhilgepsMonitor::class)
        ->assertSeeInOrder(['2701PR-001', '2612PR-010', '2612PR-002', '2612PR-001', '2611PR-009']);

    // 4. Canvassing & AOC Desk (FINALIZED tab) orders by AOC number latest to oldest
    Livewire::actingAs($this->procUser)
        ->test(CanvassAndAocDesk::class)
        ->set('activeTab', 'FINALIZED')
        ->assertSeeInOrder(['AOC-01-05-2027', 'AOC-12-22-2026-10', 'AOC-12-22-2026-2', 'AOC-12-22-2026', 'AOC-12-15-2026']);

    // 5. PO & JO Number ordering (latest YYMM + numeric seq first)
    PurchaseOrder::create(['folder_id' => $prOldest->id, 'po_number' => '2612P-002', 'order_type' => 'PO', 'po_date' => '2026-12-10', 'status' => 'ISSUED', 'routing_status' => 'PO_CREATED', 'supplier_id' => $this->supplier->id, 'total_amount' => 1000]);
    PurchaseOrder::create(['folder_id' => $prLatest->id, 'po_number' => '2701P-001', 'order_type' => 'PO', 'po_date' => '2027-01-05', 'status' => 'ISSUED', 'routing_status' => 'PO_CREATED', 'supplier_id' => $this->supplier->id, 'total_amount' => 1000]);
    PurchaseOrder::create(['folder_id' => $prMidTen->id, 'po_number' => '2612P-015', 'order_type' => 'PO', 'po_date' => '2026-12-20', 'status' => 'ISSUED', 'routing_status' => 'PO_CREATED', 'supplier_id' => $this->supplier->id, 'total_amount' => 1000]);

    PurchaseOrder::create(['folder_id' => $prOldest->id, 'po_number' => '2612J-002', 'order_type' => 'JO', 'po_date' => '2026-12-10', 'status' => 'ISSUED', 'routing_status' => 'PO_CREATED', 'supplier_id' => $this->supplier->id, 'total_amount' => 1000]);
    PurchaseOrder::create(['folder_id' => $prMidTen->id, 'po_number' => '2612J-010', 'order_type' => 'JO', 'po_date' => '2026-12-20', 'status' => 'ISSUED', 'routing_status' => 'PO_CREATED', 'supplier_id' => $this->supplier->id, 'total_amount' => 1000]);

    expect(PurchaseOrder::where('order_type', 'PO')->orderByLatestOrderNumber()->pluck('po_number')->all())
        ->toBe(['2701P-001', '2612P-015', '2612P-002']);

    expect(PurchaseOrder::where('order_type', 'JO')->orderByLatestOrderNumber()->pluck('po_number')->all())
        ->toBe(['2612J-010', '2612J-002']);

    Livewire::actingAs($this->procUser)
        ->test(PurchaseOrdersPortal::class)
        ->assertSeeInOrder(['2701P-001', '2612P-015', '2612P-002']);

    Livewire::actingAs($this->procUser)
        ->test(JobOrdersPortal::class)
        ->assertSeeInOrder(['2612J-010', '2612J-002']);
});

test('Unified Approval Desk orders mixed PR, AOC, and PO/JO tasks from latest to oldest document number', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $fOldPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-MIX-1',
            'pr_number' => '2612PR-002',
            'status' => 'DRAFT',
            'office_id' => $this->office->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Old PR',
        ]);
        $fNewPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-MIX-2',
            'pr_number' => '2612PR-010',
            'status' => 'DRAFT',
            'office_id' => $this->office->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'New PR',
        ]);
        $fAoc = ProcurementFolder::create([
            'tracking_number' => 'TRK-MIX-3',
            'pr_number' => '2611PR-001',
            'aoc_number' => 'AOC-12-22-2026',
            'status' => 'DRAFT',
            'office_id' => $this->office->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'AOC Review Task',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $poLatest = PurchaseOrder::create([
        'folder_id' => $fOldPr->id,
        'po_number' => '2701P-001',
        'order_type' => 'PO',
        'po_date' => '2027-01-05',
        'status' => 'ISSUED',
        'routing_status' => 'PO_MSD_REVIEW',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 1000,
    ]);

    ApprovalTask::create([
        'document_type' => ProcurementFolder::class,
        'document_id' => $fOldPr->id,
        'target_employee_id' => $this->procEmp->id,
        'status' => 'PENDING',
        'tracking_number' => '2612PR-002',
        'document_label' => 'Purchase Request',
        'originating_office' => 'GSU',
    ]);
    ApprovalTask::create([
        'document_type' => ProcurementFolder::class,
        'document_id' => $fAoc->id,
        'target_employee_id' => $this->procEmp->id,
        'status' => 'PENDING',
        'tracking_number' => 'AOC-12-22-2026',
        'document_label' => 'Abstract of Canvass (AOC)',
        'originating_office' => 'GSU',
    ]);
    ApprovalTask::create([
        'document_type' => PurchaseOrder::class,
        'document_id' => $poLatest->id,
        'target_employee_id' => $this->procEmp->id,
        'status' => 'PENDING',
        'tracking_number' => '2701P-001',
        'document_label' => 'Purchase Order (PO)',
        'originating_office' => 'GSU',
    ]);
    ApprovalTask::create([
        'document_type' => ProcurementFolder::class,
        'document_id' => $fNewPr->id,
        'target_employee_id' => $this->procEmp->id,
        'status' => 'PENDING',
        'tracking_number' => '2612PR-010',
        'document_label' => 'Purchase Request',
        'originating_office' => 'GSU',
    ]);

    $tasks = Volt::actingAs($this->procUser)
        ->test('admin.unified-approval-desk')
        ->instance()
        ->tasks();

    expect($tasks->pluck('tracking_number')->all())
        ->toBe(['2701P-001', 'AOC-12-22-2026', '2612PR-010', '2612PR-002']);
});
