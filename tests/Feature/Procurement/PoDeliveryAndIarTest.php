<?php

use App\Models\Employee;
use App\Models\InspectionAcceptanceReport;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\PoDeliveryDueAlertNotification;
use App\Services\DeliveryAndIarService;
use App\Services\SignatoryService;
use App\Services\TransmittalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    foreach ([
        'System Admin',
        'Procurement Officer',
        'Canvasser',
        'Regional Canvasser',
        'Inventory Manager',
        'Inspection Committee Chairman',
        'Inspection Committee Member',
        'Admin Designate',
    ] as $roleName) {
        Role::firstOrCreate(['name' => $roleName]);
    }

    $this->gsuOffice = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);

    $this->pauOffice = Office::create([
        'name' => 'Public Affairs Unit',
        'acronym' => 'PAU',
        'type' => 'UNIT',
    ]);

    $makeEmpUser = function (string $name, string $role, Office $office, string $empNum): array {
        $emp = Employee::create([
            'employee_number' => $empNum,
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

    [$this->adminEmp, $this->adminUser] = $makeEmpUser('System Admin User', 'System Admin', $this->gsuOffice, 'EMP-A1');
    [$this->procEmp, $this->procUser] = $makeEmpUser('Procurement Officer User', 'Procurement Officer', $this->gsuOffice, 'EMP-P1');
    [$this->canvasserEmp, $this->canvasserUser] = $makeEmpUser('Official Canvasser User', 'Canvasser', $this->gsuOffice, 'EMP-C1');
    [$this->gsuHeadEmp, $this->gsuHeadUser] = $makeEmpUser('GSU Head Officer', 'Admin Designate', $this->gsuOffice, 'EMP-G1');
    [$this->chairmanEmp, $this->chairmanUser] = $makeEmpUser('Michelle M. Tirol', 'Inspection Committee Chairman', $this->gsuOffice, 'EMP-IC1');
    [$this->member1Emp, $this->member1User] = $makeEmpUser('Erlyn T. Ovalo', 'Inspection Committee Member', $this->gsuOffice, 'EMP-IM1');
    [$this->member2Emp, $this->member2User] = $makeEmpUser('Harvey D. Pabua', 'Inspection Committee Member', $this->gsuOffice, 'EMP-IM2');
    [$this->supplyEmp, $this->supplyUser] = $makeEmpUser('Jackie Lou G. Rudinas', 'Inventory Manager', $this->gsuOffice, 'EMP-S1');

    // Configure Signatories & Offices slots
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'UNIT_HEAD', 'office_id' => $this->gsuOffice->id],
        ['position_title' => 'Head — General Services Unit', 'primary_employee_id' => $this->gsuHeadEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'OFFICIAL_CANVASSER', 'office_id' => null],
        ['position_title' => 'Official Canvasser — RO X', 'primary_employee_id' => $this->canvasserEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'INSPECTION_CHAIRMAN', 'office_id' => null],
        ['position_title' => 'Chairman — Inspection Committee', 'primary_employee_id' => $this->chairmanEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'INSPECTION_MEMBER_1', 'office_id' => null],
        ['position_title' => 'Member 1 — Inspection Committee', 'primary_employee_id' => $this->member1Emp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'INSPECTION_MEMBER_2', 'office_id' => null],
        ['position_title' => 'Member 2 — Inspection Committee', 'primary_employee_id' => $this->member2Emp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'SUPPLY_OFFICER', 'office_id' => null],
        ['position_title' => 'Supply Officer (IAR Acceptance)', 'primary_employee_id' => $this->supplyEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplier = Supplier::create([
        'name' => 'Signhead Graphics Advertising',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09171234567',
        'is_active' => true,
    ]);
});

test('approved PO forwards to Canvasser, tracks delivery aging, triggers 3-day auto-alert to Procurement Officer, System Admin, and GSU Head, and generates IAR with Inspection Committee signatories', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-DELIV-001',
            'pr_number' => '2612PR-336',
            'status' => 'PO_RELEASED',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Tarpaulin Horizontal Banners',
            'procurement_category' => 'Printing Services',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Tarpaulin Horizontal Banner 2x5 ft - YAKAP Step 1',
        'unit' => 'pc',
        'total_qty' => 4,
        'estimated_unit_cost' => 500.00,
    ]);

    $po = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-176',
        'order_type' => 'PO',
        'status' => 'ISSUED',
        'routing_status' => 'PO_RETURNED_TO_PROCUREMENT',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 2000.00,
        'delivery_period' => '15 days',
        'term_of_payment' => '30 days',
        'generated_by_id' => $this->procEmp->id,
    ]);

    // 1. Procurement Officer forwards PO to Canvasser via Transmittal
    $this->actingAs($this->procUser);
    $transmittalService = app(TransmittalService::class);
    $trm = $transmittalService->createBulkTransmittal([$folder->id], 'PO_TO_CANVASSER', $this->procEmp->id);

    expect($po->fresh()->delivery_status)->toBe('FORWARDED_TO_CANVASSER')
        ->and($trm->to_employee_id)->toBe($this->canvasserEmp->id);

    // 2. Canvasser receives the transmittal
    $this->actingAs($this->canvasserUser);
    $transmittalService->receiveTransmittal($trm, $this->canvasserEmp->id, $this->canvasserUser->id);

    expect($po->fresh()->delivery_status)->toBe('RECEIVED_BY_CANVASSER')
        ->and($po->fresh()->canvasser_received_by_id)->toBe($this->canvasserEmp->id);

    // 3. Procurement Officer records supplier receipt 13 days ago (so 15-day max delivery is due in 2 days <= 3-day threshold!)
    $deliveryService = app(DeliveryAndIarService::class);
    $servedDate = now('Asia/Manila')->subDays(13)->toDateString();
    $servedPo = $deliveryService->markServedToSupplier($po->fresh(), $this->procUser, $servedDate, 'Juan Dela Cruz');

    expect($servedPo->delivery_status)->toBe('SERVED_TO_SUPPLIER')
        ->and($servedPo->delivery_max_days)->toBe(15)
        ->and($servedPo->delivery_days_remaining)->toBe(2)
        ->and($servedPo->delivery_alert_sent_at)->not->toBeNull();

    // Verify auto-alert was dispatched to Procurement Officer, System Admin, AND GSU Head
    expect($this->procUser->notifications()->where('type', PoDeliveryDueAlertNotification::class)->count())->toBe(1)
        ->and($this->adminUser->notifications()->where('type', PoDeliveryDueAlertNotification::class)->count())->toBe(1)
        ->and($this->gsuHeadUser->notifications()->where('type', PoDeliveryDueAlertNotification::class)->count())->toBe(1);

    // Repeat scan must NOT send duplicate alerts
    expect($deliveryService->checkAndSendDeliveryAlerts())->toBe(0);

    // 4. Record delivery with DR & S.I. -> generates IAR PDF with Signatories & Offices names
    $drFile = UploadedFile::fake()->create('dr-19890.pdf', 80, 'application/pdf');
    $siFile = UploadedFile::fake()->create('si-1230.pdf', 80, 'application/pdf');

    $result = $deliveryService->recordDeliveryAndGenerateIar(
        $servedPo,
        $this->chairmanUser,
        [
            'dr_number' => '19890',
            'dr_date' => now('Asia/Manila')->toDateString(),
            'si_number' => '1230',
            'si_date' => now('Asia/Manila')->toDateString(),
            'iar_date' => now('Asia/Manila')->toDateString(),
            'acceptance_type' => 'COMPLETE',
        ],
        $drFile,
        $siFile
    );

    $iar = $result['iar'];
    expect($result['skipped_iar_for_food'])->toBeFalse()
        ->and($iar)->toBeInstanceOf(InspectionAcceptanceReport::class)
        ->and($iar->iar_number)->toMatch('/^\d{3}-\d{4}$/')
        ->and($result['po']->delivery_status)->toBe('DELIVERED');

    Storage::disk('secure_procurement')->assertExists($iar->pdf_path);

    // Verify IAR HTML contains Inspection Committee Chairman, Members, Supply Officer & repeating header/footer
    $sigs = SignatoryService::getInspectionCommitteeSignatories();
    $html = view('pdf.templates.inspection-acceptance-report', [
        'iar' => $iar,
        'po' => $result['po'],
        'folder' => $folder->fresh(['office', 'prItems']),
        'items' => $folder->prItems,
        'chairman' => $sigs['chairman'],
        'members' => $sigs['members'],
        'supplyOfficer' => $sigs['supply_officer'],
    ])->render();

    expect($html)
        ->toContain('INSPECTION AND ACCEPTANCE REPORT')
        ->toContain('aim-header-fixed')
        ->toContain('aim-footer-fixed')
        ->toContain('MICHELLE M. TIROL')
        ->toContain('ERLYN T. OVALO')
        ->toContain('HARVEY D. PABUA')
        ->toContain('JACKIE LOU G. RUDINAS')
        ->toContain('19890')
        ->toContain('1230');

    // Verify PDF print route returns 200
    $this->actingAs($this->chairmanUser)
        ->get(route('procurement.iar.pdf', $iar->id))
        ->assertOk();
});

test('Food / Catering delivery skips IAR and DR and records Sales Invoice only', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-FOOD-001',
            'pr_number' => '2612PR-888',
            'status' => 'PO_RELEASED',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Meals and Snacks for Seminar',
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $po = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-888',
        'order_type' => 'PO',
        'status' => 'ISSUED',
        'delivery_status' => 'SERVED_TO_SUPPLIER',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 15000.00,
        'delivery_period' => '15 days',
        'generated_by_id' => $this->procEmp->id,
    ]);

    expect($folder->isFoodCategory())->toBeTrue();

    $result = app(DeliveryAndIarService::class)->recordDeliveryAndGenerateIar(
        $po,
        $this->procUser,
        [
            'dr_number' => 'SHOULD-BE-IGNORED',
            'si_number' => 'OR-5551',
            'si_date' => now('Asia/Manila')->toDateString(),
        ]
    );

    expect($result['skipped_iar_for_food'])->toBeTrue()
        ->and($result['iar'])->toBeNull()
        ->and($result['po']->delivery_status)->toBe('DELIVERED')
        ->and($result['po']->dr_number)->toBeNull()
        ->and($result['po']->si_number)->toBe('OR-5551')
        ->and(InspectionAcceptanceReport::where('purchase_order_id', $po->id)->exists())->toBeFalse();
});
