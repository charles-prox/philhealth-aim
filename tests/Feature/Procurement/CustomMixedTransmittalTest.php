<?php

use App\Livewire\Procurement\JobOrdersPortal;
use App\Livewire\Procurement\PurchaseOrdersPortal;
use App\Livewire\Procurement\TransmittalsPortal;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\TransmittalItem;
use App\Models\User;
use App\Services\TransmittalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    foreach ([
        'System Admin',
        'Procurement Officer',
        'CU Admin Officer',
        'Budget Officer',
        'MSD Head',
        'Regional Vice President',
        'Admin Designate',
    ] as $roleName) {
        Role::firstOrCreate(['name' => $roleName]);
    }

    $this->gsuOffice = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);

    $this->cuOffice = Office::create([
        'name' => 'Comptrollership Unit',
        'acronym' => 'CU',
        'type' => 'UNIT',
    ]);

    $this->otherOffice = Office::create([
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

    [$this->procEmp, $this->procUser] = $makeEmpUser('Procurement Officer One', 'Procurement Officer', $this->gsuOffice, 'MX-1');
    [$this->proc2Emp, $this->proc2User] = $makeEmpUser('Procurement Officer Two', 'Procurement Officer', $this->gsuOffice, 'MX-2');
    [$this->cuEmp, $this->cuUser] = $makeEmpUser('CU Admin Officer', 'CU Admin Officer', $this->cuOffice, 'MX-3');
    [$this->budgetEmp, $this->budgetUser] = $makeEmpUser('Budget Officer', 'Budget Officer', $this->cuOffice, 'MX-4');
    [$this->designateEmp, $this->designateUser] = $makeEmpUser('PAU Designate', 'Admin Designate', $this->otherOffice, 'MX-5');

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'BUDGET_OFFICER', 'office_id' => null],
        ['position_title' => 'Budget Officer', 'primary_employee_id' => $this->budgetEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplier = Supplier::create([
        'name' => 'Mindanao Star Enterprises',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09171112222',
        'is_active' => true,
    ]);
});

test('Viewer Mode badge is removed from Purchase Orders and Job Orders pages while restrictions remain enforced', function () {
    $this->actingAs($this->designateUser)
        ->get(route('procurement.purchase-orders'))
        ->assertOk()
        ->assertDontSee('Viewer Mode')
        ->assertDontSee('Create PO');

    $this->actingAs($this->designateUser)
        ->get(route('procurement.job-orders'))
        ->assertOk()
        ->assertDontSee('Viewer Mode')
        ->assertDontSee('Create JO');

    Livewire::actingAs($this->designateUser)
        ->test(PurchaseOrdersPortal::class)
        ->call('generateFromApprovedAoc', 'dummy-id')
        ->assertForbidden();

    Livewire::actingAs($this->designateUser)
        ->test(JobOrdersPortal::class)
        ->call('generateFromApprovedAoc', 'dummy-id')
        ->assertForbidden();
});

test('New Transmittal replaces New PR on Transmittals page and bundles PR + PO + JO going to CU Admin Officer into one transmittal with per-item partial receipt', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        // 1. PR verified & held by Procurement Officer One (ready for CU Admin Officer)
        $prForCu = ProcurementFolder::create([
            'tracking_number' => 'TRK-MIX-PR',
            'pr_number' => '2612PR-111',
            'status' => 'READY_FOR_TRANSMITTAL',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->designateUser->id,
            'requested_by_id' => $this->designateEmp->id,
            'gsu_received_at' => now(),
            'gsu_received_by_id' => $this->procEmp->id,
            'gsu_accepted_at' => now(),
            'gsu_accepted_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Office Supplies PR to CU',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
        PrItem::create([
            'folder_id' => $prForCu->id,
            'item_description_override' => 'Bond Paper A4',
            'unit' => 'ream',
            'total_qty' => 20,
            'unit_cost' => 250.00,
        ]);

        // 2. Folder + PO + JO generated by Procurement Officer One (ready for CU Admin Officer)
        $orderFolder = ProcurementFolder::create([
            'tracking_number' => 'TRK-MIX-PO',
            'pr_number' => '2612PR-112',
            'status' => 'PO_RELEASED',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->designateUser->id,
            'requested_by_id' => $this->designateEmp->id,
            'overall_purpose' => 'Equipment & Repair Orders',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $po = PurchaseOrder::create([
        'folder_id' => $orderFolder->id,
        'po_number' => '2612P-112',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 35000.00,
        'generated_by_id' => $this->procEmp->id,
        'purpose' => 'Desktop Printer Purchase',
    ]);

    $jo = PurchaseOrder::create([
        'folder_id' => $orderFolder->id,
        'po_number' => '2612J-112',
        'order_type' => 'JO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 14500.00,
        'generated_by_id' => $this->procEmp->id,
        'purpose' => 'Printer Head Servicing',
    ]);

    // 3. Another PR verified by Procurement Officer TWO (must NOT appear in Procurement Officer ONE's New Transmittal modal!)
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $otherProcPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-OTHER-PROC',
            'pr_number' => '2612PR-999',
            'status' => 'READY_FOR_TRANSMITTAL',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->designateUser->id,
            'requested_by_id' => $this->designateEmp->id,
            'gsu_received_at' => now(),
            'gsu_received_by_id' => $this->proc2Emp->id,
            'gsu_accepted_at' => now(),
            'gsu_accepted_by_id' => $this->proc2Emp->id,
            'overall_purpose' => 'Other Officer Verified PR',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);

        // Unreceived SUBMITTED_TO_GSU PR must ALSO NOT appear
        $unreceivedPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-UNRCV',
            'status' => 'SUBMITTED_TO_GSU',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->designateUser->id,
            'requested_by_id' => $this->designateEmp->id,
            'overall_purpose' => 'Not Yet Received in GSU',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // Verify UI button replacement on /transmittals
    $this->actingAs($this->procUser)
        ->get(route('transmittals.index'))
        ->assertOk()
        ->assertSee('New Transmittal')
        ->assertDontSee('openNewPr');

    // Open Custom Transmittal Modal and confirm only procUser's held items appear
    Livewire::actingAs($this->procUser)
        ->test(TransmittalsPortal::class)
        ->call('openCustomTransmittalModal')
        ->assertSet('showCustomTransmittalModal', true)
        ->assertSee('2612PR-111')
        ->assertSee('2612P-112')
        ->assertSee('2612J-112')
        ->assertDontSee('2612PR-999')
        ->assertDontSee('TRK-UNRCV')
        ->set('selectedCustomKeys', ["PR:{$prForCu->id}", "PO:{$po->id}", "PO:{$jo->id}"])
        ->set('customRemarks', 'Mixed PR + PO + JO batch for CU obligation & stamping')
        ->call('createCustomTransmittal')
        ->assertHasNoErrors()
        ->assertDispatched('open-pdf');

    $transmittal = \App\Models\Transmittal::with('items')->latest('created_at')->first();
    expect($transmittal->stage)->toBe('CUSTOM_MIXED')
        ->and($transmittal->items)->toHaveCount(3)
        ->and($prForCu->fresh()->status)->toBe('FOR_CU_RECEIVING')
        ->and($po->fresh()->routing_status)->toBe('PO_FOR_CU_RECEIVING')
        ->and($jo->fresh()->routing_status)->toBe('PO_FOR_CU_RECEIVING');

    // Check Transmittal Slip HTML renders all 3 document types and combined total (5,000 + 35,000 + 14,500 = 54,500.00)
    $pdfHtml = view('pdf.templates.transmittal', [
        'transmittal' => $transmittal->fresh([
            'forwardedBy',
            'receivedBy',
            'toEmployee',
            'items.purchaseOrder.supplier',
            'items.folder.office',
            'items.folder.prItems',
            'folders',
        ]),
    ])->render();

    expect($pdfHtml)
        ->toContain('[PR] 2612PR-111')
        ->toContain('[PO] 2612P-112')
        ->toContain('[JO] 2612J-112')
        ->toContain('54,500.00');

    // CU Admin Officer partially receives PR + PO first (leaving JO pending) via item IDs
    $prItemRow = TransmittalItem::where('transmittal_id', $transmittal->id)->whereNull('purchase_order_id')->first();
    $poItemRow = TransmittalItem::where('transmittal_id', $transmittal->id)->where('purchase_order_id', $po->id)->first();
    $joItemRow = TransmittalItem::where('transmittal_id', $transmittal->id)->where('purchase_order_id', $jo->id)->first();

    Livewire::actingAs($this->cuUser)
        ->test(TransmittalsPortal::class)
        ->call('openReceiveModal', $transmittal->id)
        ->set('checkedReceiveFolders', [(string) $prItemRow->id, (string) $poItemRow->id])
        ->call('confirmReceiveSelected')
        ->assertHasNoErrors();

    expect($transmittal->fresh()->status)->toBe('PARTIALLY_RECEIVED')
        ->and($prForCu->fresh()->status)->toBe('CU_PROCESSING')
        ->and($po->fresh()->routing_status)->toBe('PO_CU_PROCESSING')
        ->and($jo->fresh()->routing_status)->toBe('PO_FOR_CU_RECEIVING');

    // Receive remaining JO item -> transmittal becomes RECEIVED
    Livewire::actingAs($this->cuUser)
        ->test(TransmittalsPortal::class)
        ->call('openReceiveModal', $transmittal->id)
        ->set('checkedReceiveFolders', [(string) $joItemRow->id])
        ->call('confirmReceiveSelected')
        ->assertHasNoErrors();

    expect($transmittal->fresh()->status)->toBe('RECEIVED')
        ->and($jo->fresh()->routing_status)->toBe('PO_CU_PROCESSING');
});

test('CustomMixedTransmittal blocks bundling documents held by other users or addressed to different recipients', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        // Held by CU Admin Officer -> goes to Budget Officer
        $cuPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-CU-1',
            'pr_number' => '2612PR-201',
            'status' => 'CU_STAMPED',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->designateUser->id,
            'requested_by_id' => $this->designateEmp->id,
            'cu_stamped_by_id' => $this->cuEmp->id,
            'cu_stamped_at' => now(),
            'overall_purpose' => 'CU Stamped PR',
        ]);
        ApprovalTask::create([
            'document_type' => ProcurementFolder::class,
            'document_id' => $cuPr->id,
            'target_employee_id' => $this->budgetEmp->id,
            'status' => 'PENDING',
            'tracking_number' => '2612PR-201',
            'document_label' => 'Purchase Request (PR)',
            'originating_office' => 'PAU',
        ]);

        // Held by Designate -> goes to Budget Officer? No, CREATOR_SIGNED goes to Recommending Officer (different recipient!)
        $creatorPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-CRT-1',
            'status' => 'CREATOR_SIGNED',
            'office_id' => $this->otherOffice->id,
            'created_by_id' => $this->cuUser->id,
            'requested_by_id' => $this->cuEmp->id,
            'recommended_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Creator Signed PR going to GSU',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $poStampedByCu = PurchaseOrder::create([
        'folder_id' => $cuPr->id,
        'po_number' => '2612P-201',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CU_STAMPED',
        'obligation_number' => 'ORS-MIX-201',
        'cu_stamped_by_id' => $this->cuEmp->id,
        'cu_stamped_at' => now(),
        'supplier_id' => $this->supplier->id,
        'total_amount' => 10000.00,
    ]);

    $service = app(TransmittalService::class);

    // 1. Different recipients -> must throw RuntimeException
    expect(fn () => $service->createCustomMixedTransmittal(
        ["PR:{$cuPr->id}", "PR:{$creatorPr->id}"],
        $this->cuUser
    ))->toThrow(\RuntimeException::class);

    // 2. Document NOT held/received by actor (procUser tries to transmit cuUser's CU_STAMPED PR) -> must throw RuntimeException
    expect(fn () => $service->createCustomMixedTransmittal(
        ["PR:{$cuPr->id}"],
        $this->procUser
    ))->toThrow(\RuntimeException::class);

    // 3. Same recipient (CU_STAMPED PR + PO_CU_STAMPED PO both going to Budget Officer) -> SUCCEEDS & Budget Officer can receive both tasks
    $trm = $service->createCustomMixedTransmittal(
        ["PR:{$cuPr->id}", "PO:{$poStampedByCu->id}"],
        $this->cuUser,
        'Mixed PR & PO to Budget Officer'
    );

    expect($trm->stage)->toBe('CUSTOM_MIXED')
        ->and($trm->to_employee_id)->toBe($this->budgetEmp->id)
        ->and($trm->items)->toHaveCount(2);

    $service->receiveTransmittal($trm, $this->budgetEmp->id, $this->budgetUser->id);

    expect(ApprovalTask::where('document_type', ProcurementFolder::class)->where('document_id', $cuPr->id)->value('received_at'))->not->toBeNull()
        ->and(ApprovalTask::where('document_type', PurchaseOrder::class)->where('document_id', $poStampedByCu->id)->value('received_at'))->not->toBeNull();
});
