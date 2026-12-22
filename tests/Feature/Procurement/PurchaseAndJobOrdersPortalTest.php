<?php

use App\Livewire\Procurement\JobOrdersPortal;
use App\Livewire\Procurement\PoJoCreationWizard;
use App\Livewire\Procurement\PurchaseOrdersPortal;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\QuotationItem;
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

    foreach ([
        'System Admin',
        'Procurement Officer',
        'Admin Designate',
        'Office Head',
        'Regional Canvasser',
        'Inventory Manager',
    ] as $roleName) {
        Role::firstOrCreate(['name' => $roleName]);
    }

    $this->gsuOffice = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);

    $this->officeA = Office::create([
        'name' => 'Local Health Insurance Office Iligan',
        'acronym' => 'LHIO-Iligan',
        'type' => 'SECTION',
    ]);

    $this->officeB = Office::create([
        'name' => 'Public Affairs Unit',
        'acronym' => 'PAU',
        'type' => 'UNIT',
    ]);

    $makeUser = function (string $name, string $role, Office $office, string $empNum): User {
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

        return $user;
    };

    $this->procUser = $makeUser('Procurement Officer', 'Procurement Officer', $this->gsuOffice, 'PJO-1');
    $this->adminOnlyUser = $makeUser('Pure System Admin', 'System Admin', $this->gsuOffice, 'PJO-2');
    $this->officeAUser = $makeUser('LHIO Designate', 'Admin Designate', $this->officeA, 'PJO-3');
    $this->officeBUser = $makeUser('PAU Head', 'Office Head', $this->officeB, 'PJO-4');

    // Also test a plain authenticated user with an office and no special procurement role
    $plainEmp = Employee::create([
        'employee_number' => 'PJO-5',
        'fullname' => 'Regular Office Staff',
        'designation' => 'Clerk',
        'office_division' => $this->officeA->name,
        'office_id' => $this->officeA->id,
        'employment_status' => 'PERMANENT',
        'is_active' => true,
    ]);
    $this->plainOfficeAUser = User::factory()->create([
        'name' => 'Regular Office Staff',
        'employee_id' => $plainEmp->id,
        'office_id' => $this->officeA->id,
        'is_active' => true,
    ]);

    $this->supplier = Supplier::create([
        'name' => 'Northern Mindanao Merchandising',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09171234567',
        'is_active' => true,
    ]);
});

test('sidebar renames Procurement Portal to Purchase Requests and organizes menus into Procurement, Inventory & Assets, and Tracking & Reports groups', function () {
    $superEmp = Employee::create([
        'employee_number' => 'PJO-SUPER',
        'fullname' => 'Full Menu Officer',
        'designation' => 'Officer',
        'office_division' => $this->gsuOffice->name,
        'office_id' => $this->gsuOffice->id,
        'employment_status' => 'PERMANENT',
        'is_active' => true,
    ]);
    $superUser = User::factory()->create([
        'name' => 'Full Menu Officer',
        'employee_id' => $superEmp->id,
        'office_id' => $this->gsuOffice->id,
        'is_active' => true,
    ]);
    $superUser->assignRole(['System Admin', 'Procurement Officer', 'Regional Canvasser', 'Inventory Manager']);

    $this->actingAs($superUser);
    $html = Volt::test('layout.navigation')->html();

    expect($html)
        ->toContain('Procurement')
        ->toContain('Purchase Requests')
        ->toContain('Purchase Orders')
        ->toContain('Job Orders')
        ->toContain('Canvassing &amp; AOC')
        ->toContain('MPhilGEPS Monitor')
        ->toContain('Suppliers')
        ->toContain('Inventory &amp; Assets')
        ->toContain('Inventory')
        ->toContain('Accountability')
        ->toContain('Tracking &amp; Reports')
        ->toContain('Transmittals')
        ->toContain('Events')
        ->toContain('Reports')
        ->not->toContain('Procurement Portal')
        ->not->toContain('PO Deliveries &amp; IAR');

    // Verify group ordering in DOM:
    // Procurement -> Purchase Requests -> Purchase Orders -> Job Orders -> Inventory & Assets -> Tracking & Reports -> Transmittals
    $posProcurement = strpos($html, '>Procurement<');
    $posPr = strpos($html, 'Purchase Requests');
    $posPo = strpos($html, 'Purchase Orders');
    $posJo = strpos($html, 'Job Orders');
    $posInvGroup = strpos($html, 'Inventory &amp; Assets');
    $posInv = strpos($html, '>Inventory<') ?: strpos($html, 'Inventory');
    $posAcct = strpos($html, 'Accountability');
    $posTrackGroup = strpos($html, 'Tracking &amp; Reports');
    $posTrm = strpos($html, '>Transmittals<') ?: strpos($html, 'Transmittals');
    $posEvents = strpos($html, '>Events<') ?: strpos($html, 'Events');
    $posReports = strpos($html, '>Reports<') ?: strpos($html, 'Reports');

    expect($posProcurement)->toBeLessThan($posPr)
        ->and($posPr)->toBeLessThan($posPo)
        ->and($posPo)->toBeLessThan($posJo)
        ->and($posJo)->toBeLessThan($posInvGroup)
        ->and($posInvGroup)->toBeLessThan($posInv)
        ->and($posInvGroup)->toBeLessThan($posAcct)
        ->and($posInvGroup)->toBeLessThan($posTrackGroup)
        ->and($posTrackGroup)->toBeLessThan($posTrm)
        ->and($posTrackGroup)->toBeLessThan($posEvents)
        ->and($posTrackGroup)->toBeLessThan($posReports);
});

test('Purchase Orders and Job Orders pages are accessible by all users, strictly scoped by user office and order type, and enforce viewer-only mode for non-Procurement Officers', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folderA = ProcurementFolder::create([
            'tracking_number' => 'TRK-OFF-A',
            'pr_number' => '2612PR-101',
            'status' => 'PO_RELEASED',
            'office_id' => $this->officeA->id,
            'created_by_id' => $this->officeAUser->id,
            'requested_by_id' => $this->officeAUser->employee_id,
            'overall_purpose' => 'Office A Supplies',
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);

        $folderB = ProcurementFolder::create([
            'tracking_number' => 'TRK-OFF-B',
            'pr_number' => '2612PR-102',
            'status' => 'PO_RELEASED',
            'office_id' => $this->officeB->id,
            'created_by_id' => $this->officeBUser->id,
            'requested_by_id' => $this->officeBUser->employee_id,
            'overall_purpose' => 'Office B Aircon Repair',
            'procurement_category' => 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.)',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $poA = PurchaseOrder::create([
        'folder_id' => $folderA->id,
        'po_number' => '2612P-501',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 15000.00,
    ]);

    $poB = PurchaseOrder::create([
        'folder_id' => $folderB->id,
        'po_number' => '2612P-502',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 25000.00,
    ]);

    $joB = PurchaseOrder::create([
        'folder_id' => $folderB->id,
        'po_number' => '2612J-501',
        'order_type' => 'JO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplier->id,
        'total_amount' => 18000.00,
    ]);

    // 1. Plain Office A user (no procurement role) can access both routes via HTTP
    $this->actingAs($this->plainOfficeAUser)
        ->get(route('procurement.purchase-orders'))
        ->assertOk()
        ->assertSee('2612P-501')
        ->assertDontSee('2612P-502')
        ->assertDontSee('2612J-501')
        ->assertDontSee('Create PO');

    $this->actingAs($this->officeBUser)
        ->get(route('procurement.job-orders'))
        ->assertOk()
        ->assertSee('2612J-501')
        ->assertDontSee('2612P-502')
        ->assertDontSee('2612P-501')
        ->assertDontSee('Create JO');

    // 2. Office A user is blocked from viewing Office B PO details or PO PDF (403)
    Livewire::actingAs($this->officeAUser)
        ->test(PurchaseOrdersPortal::class)
        ->call('viewOrderDetails', $poB->id)
        ->assertForbidden();

    $this->actingAs($this->officeAUser)
        ->get(route('procurement.po-jo.pdf', ['folder' => $folderB->id, 'po' => $poB->id]))
        ->assertForbidden();

    // Office A user CAN view/print Office A PO details and PDF
    $this->actingAs($this->officeAUser)
        ->get(route('procurement.po-jo.pdf', ['folder' => $folderA->id, 'po' => $poA->id]))
        ->assertOk();

    // 3. Non-Procurement-Officer (even pure System Admin without Procurement Officer role) CANNOT create or edit PO/JO
    Livewire::actingAs($this->adminOnlyUser)
        ->test(PurchaseOrdersPortal::class)
        ->assertSee('2612P-501')
        ->assertSee('2612P-502')
        ->assertDontSee('Create PO')
        ->call('openCreateOrderModal')
        ->assertForbidden();

    Livewire::actingAs($this->adminOnlyUser)
        ->test(PurchaseOrdersPortal::class)
        ->call('openEditOrder', $poA->id)
        ->assertForbidden();

    Livewire::actingAs($this->adminOnlyUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $folderA->id])
        ->assertForbidden();
});

test('Procurement Officer can create and edit PO from Purchase Orders page and JO from Job Orders page', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $poPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-NEW-PO',
            'pr_number' => '2612PR-601',
            'status' => 'AWARDED',
            'office_id' => $this->officeA->id,
            'created_by_id' => $this->officeAUser->id,
            'requested_by_id' => $this->officeAUser->employee_id,
            'overall_purpose' => 'Office Printer Toner',
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
            'aoc_number' => 'AOC-12-22-901',
            'aoc_signed_at' => now(),
        ]);

        $joPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-NEW-JO',
            'pr_number' => '2612PR-602',
            'status' => 'AWARDED',
            'office_id' => $this->officeB->id,
            'created_by_id' => $this->officeBUser->id,
            'requested_by_id' => $this->officeBUser->employee_id,
            'overall_purpose' => 'Aircon Cleaning & Maintenance',
            'procurement_category' => 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.)',
            'request_type' => 'STANDARD_PROCUREMENT',
            'aoc_number' => 'AOC-12-22-902',
            'aoc_signed_at' => now(),
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $poItem = PrItem::create([
        'folder_id' => $poPr->id,
        'item_description_override' => 'LaserJet Toner Cartridge',
        'unit' => 'cartridge',
        'total_qty' => 4,
        'unit_cost' => 3500.00,
    ]);
    $poQuote = Quotation::create([
        'folder_id' => $poPr->id,
        'supplier_id' => $this->supplier->id,
        'is_winning_bid' => true,
        'delivery_period' => '10 days',
        'terms_of_payment' => '30 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $poQuote->id,
        'pr_item_id' => $poItem->id,
        'unit_price' => 3200.00,
        'total_price' => 12800.00,
        'is_awarded' => true,
    ]);

    $joItem = PrItem::create([
        'folder_id' => $joPr->id,
        'item_description_override' => 'Split-Type Aircon Servicing',
        'unit' => 'unit',
        'total_qty' => 6,
        'unit_cost' => 1500.00,
    ]);
    $joQuote = Quotation::create([
        'folder_id' => $joPr->id,
        'supplier_id' => $this->supplier->id,
        'is_winning_bid' => true,
        'delivery_period' => '7 days',
        'terms_of_payment' => '15 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $joQuote->id,
        'pr_item_id' => $joItem->id,
        'unit_price' => 1400.00,
        'total_price' => 8400.00,
        'is_awarded' => true,
    ]);

    // 1. Launch PO Wizard from Purchase Orders page & create PO
    Livewire::actingAs($this->procUser)
        ->test(PurchaseOrdersPortal::class)
        ->call('openCreateOrderModal')
        ->assertSet('showCreateSelectModal', true)
        ->assertSee('2612PR-601')
        ->assertDontSee('2612PR-602')
        ->call('launchCreateWizard', $poPr->id)
        ->assertSet('isCreatingOrEditingOrder', true)
        ->assertSet('wizardFolderId', $poPr->id);

    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $poPr->id, 'forcedOrderType' => 'PO'])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors()
        ->assertDispatched('po-created');

    $createdPo = $poPr->fresh('purchaseOrder')->purchaseOrder;
    expect($createdPo->order_type)->toBe('PO')
        ->and((float) $createdPo->total_amount)->toBe(12800.0);

    // 2. Edit the PO before RVP approval from Purchase Orders page
    Livewire::actingAs($this->procUser)
        ->test(PurchaseOrdersPortal::class)
        ->call('openEditOrder', $createdPo->id)
        ->assertSet('isCreatingOrEditingOrder', true)
        ->assertSet('wizardPoId', $createdPo->id);

    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, [
            'folderId' => $poPr->id,
            'supplierId' => $this->supplier->id,
            'poId' => $createdPo->id,
            'forcedOrderType' => 'PO',
        ])
        ->set('deliveryPeriod', '12 days')
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    expect($createdPo->fresh()->delivery_period)->toBe('12 days');

    // 3. Launch JO Wizard from Job Orders page & create JO
    Livewire::actingAs($this->procUser)
        ->test(JobOrdersPortal::class)
        ->call('openCreateOrderModal')
        ->assertSee('2612PR-602')
        ->assertDontSee('2612PR-601')
        ->call('launchCreateWizard', $joPr->id)
        ->assertSet('isCreatingOrEditingOrder', true);

    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $joPr->id, 'forcedOrderType' => 'JO'])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    $createdJo = $joPr->fresh('purchaseOrder')->purchaseOrder;
    expect($createdJo->order_type)->toBe('JO')
        ->and((float) $createdJo->total_amount)->toBe(8400.0);

    // 4. Backward compatibility redirect from /procurement/deliveries -> Purchase Orders
    $this->actingAs($this->procUser)
        ->get(route('procurement.deliveries', ['filter' => 'due_soon']))
        ->assertRedirect(route('procurement.purchase-orders', ['filter' => 'due_soon']));
});
