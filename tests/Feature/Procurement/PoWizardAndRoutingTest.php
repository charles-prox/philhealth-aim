<?php

use App\Livewire\Procurement\PoReviewWorkspace;
use App\Models\ApprovalTask;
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
use App\Services\DeliveryAndIarService;
use App\Services\DocumentLifecycleService;
use App\Services\PoRoutingService;
use App\Services\TransmittalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Livewire\Volt\Volt;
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
        'Canvasser',
        'Regional Canvasser',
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

    $this->msdOffice = Office::create([
        'name' => 'Management Services Division',
        'acronym' => 'MSD',
        'type' => 'DIVISION',
    ]);

    $this->orvpOffice = Office::create([
        'name' => 'Office of the Regional Vice President',
        'acronym' => 'ORVP',
        'type' => 'DIVISION',
    ]);

    $this->roUnit = Office::create([
        'name' => 'Public Affairs Unit',
        'acronym' => 'PAU',
        'type' => 'UNIT',
    ]);

    $this->lhioOffice = Office::create([
        'name' => 'Local Health Insurance Office Iligan',
        'acronym' => 'LHIO-Iligan',
        'type' => 'SECTION',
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

    [$this->adminEmp, $this->adminUser] = $makeEmpUser('Admin Tester', 'System Admin', $this->gsuOffice, 'PO-E1');
    [$this->procEmp, $this->procUser] = $makeEmpUser('Procurement Officer', 'Procurement Officer', $this->gsuOffice, 'PO-E2');
    [$this->cuEmp, $this->cuUser] = $makeEmpUser('CU Processor', 'CU Admin Officer', $this->cuOffice, 'PO-E3');
    [$this->budgetEmp, $this->budgetUser] = $makeEmpUser('Budget Officer', 'Budget Officer', $this->cuOffice, 'PO-E4');
    [$this->msdEmp, $this->msdUser] = $makeEmpUser('MSD Head', 'MSD Head', $this->msdOffice, 'PO-E5');
    [$this->rvpEmp, $this->rvpUser] = $makeEmpUser('RVP Approver', 'Regional Vice President', $this->orvpOffice, 'PO-E6');
    [$this->canvasserEmp, $this->canvasserUser] = $makeEmpUser('Regional Canvasser', 'Regional Canvasser', $this->gsuOffice, 'PO-E7');
    [$this->gsuHeadEmp, $this->gsuHeadUser] = $makeEmpUser('GSU Head', 'Admin Designate', $this->gsuOffice, 'PO-E8');
    [$this->lhioEmp, $this->lhioUser] = $makeEmpUser('LHIO Designate', 'Admin Designate', $this->lhioOffice, 'PO-E9');

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'UNIT_HEAD', 'office_id' => $this->gsuOffice->id],
        ['position_title' => 'GSU Head', 'primary_employee_id' => $this->gsuHeadEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'BUDGET_OFFICER', 'office_id' => null],
        ['position_title' => 'Budget Officer', 'primary_employee_id' => $this->budgetEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'MSD_HEAD', 'office_id' => null],
        ['position_title' => 'MSD Head', 'primary_employee_id' => $this->msdEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'RVP', 'office_id' => null],
        ['position_title' => 'RVP', 'primary_employee_id' => $this->rvpEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'OFFICIAL_CANVASSER', 'office_id' => null],
        ['position_title' => 'Official Canvasser — RO X', 'primary_employee_id' => $this->canvasserEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplier = Supplier::create([
        'name' => 'Mindanao Star Trading',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09175551234',
        'is_active' => true,
    ]);
});

test('PO reservation enforces custom PO date <= event date without blocking other PO reservations or creations, restores past-event warning badge, shows event date under Purpose, and highlights urgent rows', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $pastEventDate = now('Asia/Manila')->subDays(2)->toDateString();
        $futureEventDate = now('Asia/Manila')->addDays(15)->toDateString();

        $pastEventPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-PAST-001',
            'pr_number' => '2612PR-710',
            'status' => 'ROUTING',
            'office_id' => $this->roUnit->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Past Event Requiring Backdated PO',
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
            'event_start_date' => $pastEventDate,
            'event_end_date' => $pastEventDate,
            'event_dates' => [$pastEventDate],
        ]);

        $otherPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-FUT-002',
            'pr_number' => '2612PR-711',
            'status' => 'ROUTING',
            'office_id' => $this->roUnit->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'Future Event PR',
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
            'event_start_date' => $futureEventDate,
            'event_end_date' => $futureEventDate,
            'event_dates' => [$futureEventDate],
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $lifecycle = app(DocumentLifecycleService::class);

    // 0. Before reserving on $pastEventPr: past-event urgency warning, row class, GSU desk banner & event date under Purpose are shown
    expect($pastEventPr->event_urgency_level)->toBe('past')
        ->and($pastEventPr->needs_po_reservation)->toBeTrue()
        ->and($pastEventPr->imminent_event_warning)->not->toBeNull()
        ->and($pastEventPr->imminent_event_warning['tone'])->toBe('red')
        ->and($pastEventPr->imminent_event_warning['label'])->toContain('Event Past')
        ->and($pastEventPr->imminent_event_warning['label'])->toContain('No PO')
        ->and($pastEventPr->urgency_row_class)->toContain('border-l-[#ba1a1a]')
        ->and($pastEventPr->urgency_row_class)->toContain('bg-red-100');

    \Livewire\Volt\Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk')
        ->assertSee('2612PR-710')
        ->assertSee('Event: ' . $pastEventPr->formatted_event_dates)
        ->assertSee('Event Past')
        ->assertSee('bg-red-100/90')
        ->assertSee('Need PO/JO Reservation');

    // 1. Trying to reserve a PO for another PR while $pastEventPr has no reserved PO -> SUCCEEDS freely (not blocked)
    $otherReserved = $lifecycle->reserveOrderNumber($otherPr, $this->procUser, 'Regular reserve');
    expect($otherReserved->status)->toBe('RESERVED');

    // 2. Trying to reserve on $pastEventPr using today's date (past the event date) -> still BLOCKED by per-PR date rule
    expect(fn () => $lifecycle->reserveOrderNumber($pastEventPr, $this->procUser, 'Forgot to reserve', 'PO', now('Asia/Manila')->toDateString()))
        ->toThrow(\RuntimeException::class);

    // 3. Setting PO date <= event date ($pastEventDate) -> SUCCEEDS and clears unreserved warning
    $reserved = $lifecycle->reserveOrderNumber($pastEventPr, $this->procUser, 'Backdated PO reservation before event', 'PO', $pastEventDate);
    expect($reserved->status)->toBe('RESERVED')
        ->and($reserved->po_date->toDateString())->toBe($pastEventDate);

    $pastEventPr->refresh();
    $pastEventPr->load('purchaseOrders');
    expect($pastEventPr->needs_po_reservation)->toBeFalse()
        ->and($pastEventPr->imminent_event_warning)->toBeNull();
});

test('3-step PO/JO Creation Wizard enforces MPhilGEPS ref & checklist only when >= 50K and supports full CU -> Budget -> MSD -> RVP -> Procurement routing and LHIO/Non-LHIO delivery alerts', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        // Folder A: Non-LHIO (RO Unit), Total >= 50,000
        $roPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-WIZ-RO-1',
            'pr_number' => '2612PR-801',
            'status' => 'AWARDED',
            'office_id' => $this->roUnit->id,
            'created_by_id' => $this->procUser->id,
            'requested_by_id' => $this->procEmp->id,
            'overall_purpose' => 'IT Monitors for PRO X',
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
            'budget_cob_year' => '2026',
            'budget_code' => '5020305000',
            'budget_ppa_code' => 'A.XII.f.X.a.01',
            'philgeps_reference_number' => 'MPH-POST-801',
            'philgeps_award_reference_number' => 'MPH-AWD-801',
            'philgeps_awarded_at' => now(),
            'aoc_number' => 'AOC-12-22-2026',
            'aoc_signed_at' => now(),
        ]);

        // Folder B: LHIO Office, Total < 50,000
        $lhioPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-WIZ-LHIO-2',
            'pr_number' => '2612PR-802',
            'status' => 'AWARDED',
            'office_id' => $this->lhioOffice->id,
            'created_by_id' => $this->lhioUser->id,
            'requested_by_id' => $this->lhioEmp->id,
            'overall_purpose' => 'Catering Snacks for LHIO Iligan',
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
            'budget_cob_year' => '2026',
            'budget_code' => '5020301001',
            'budget_ppa_code' => 'B.II.a.1',
            'aoc_number' => 'AOC-12-22-2027',
            'aoc_signed_at' => now(),
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $roItem = PrItem::create([
        'folder_id' => $roPr->id,
        'item_description_override' => '27-inch Monitor',
        'unit' => 'unit',
        'total_qty' => 5,
        'unit_cost' => 12000.00,
    ]);
    $roQuote = Quotation::create([
        'folder_id' => $roPr->id,
        'supplier_id' => $this->supplier->id,
        'is_winning_bid' => true,
        'delivery_period' => '20 days',
        'terms_of_payment' => '15 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $roQuote->id,
        'pr_item_id' => $roItem->id,
        'unit_price' => 11000.00,
        'total_price' => 55000.00,
        'is_awarded' => true,
    ]);

    $lhioItem = PrItem::create([
        'folder_id' => $lhioPr->id,
        'item_description_override' => 'Bond Paper Boxes',
        'unit' => 'box',
        'total_qty' => 10,
        'unit_cost' => 1500.00,
    ]);
    $lhioQuote = Quotation::create([
        'folder_id' => $lhioPr->id,
        'supplier_id' => $this->supplier->id,
        'is_winning_bid' => true,
        'delivery_period' => '10 days',
        'terms_of_payment' => '30 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $lhioQuote->id,
        'pr_item_id' => $lhioItem->id,
        'unit_price' => 1200.00,
        'total_price' => 12000.00,
        'is_awarded' => true,
    ]);

    // 1. Auto-generate POs from approved AOC & finalize via PoReviewWorkspace
    $poRouting = app(PoRoutingService::class);
    $roPo = $poRouting->autoGenerateOrdersFromApprovedAoc($roPr, $this->procEmp->id)->first();
    $lhioPo = $poRouting->autoGenerateOrdersFromApprovedAoc($lhioPr, $this->procEmp->id)->first();

    expect($roPo->delivery_period)->toBe('20 days')
        ->and($roPo->term_of_payment)->toBe('15 days')
        ->and($roPo->routing_status)->toBe('PO_PENDING_FINALIZE')
        ->and($lhioPo->routing_status)->toBe('PO_PENDING_FINALIZE');

    // >= 50K RO PR requires Printed PhilGEPS Award checklist
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $roPo->id])
        ->assertSet('requiresPhilgepsAward', true)
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasErrors('checkPhilgepsAwardNotice')
        ->set('checkPhilgepsAwardNotice', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    // < 50K LHIO PR does NOT require Printed PhilGEPS Award checklist
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $lhioPo->id])
        ->assertSet('requiresPhilgepsAward', false)
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    $roPo = $roPo->fresh();
    $lhioPo = $lhioPo->fresh();

    expect($roPo->routing_status)->toBe('PO_CREATED')
        ->and((float) $roPo->total_amount)->toBe(55000.0)
        ->and($lhioPo->routing_status)->toBe('PO_CREATED');

    // 3. Full PO Routing: Procurement -> CU Admin Officer (unique obligation_number) -> Budget -> MSD -> RVP -> Procurement
    $trmSvc = app(TransmittalService::class);
    $poRouting = app(PoRoutingService::class);

    // 3a. Forward both POs to CU Admin Officer
    $this->actingAs($this->procUser);
    $tCu = $trmSvc->createBulkPoTransmittal([$roPo->id, $lhioPo->id], 'PO_TO_CU', $this->procEmp->id);
    expect($roPo->fresh()->routing_status)->toBe('PO_FOR_CU_RECEIVING');

    // 3b. CU Admin Officer receives and stamps unique Obligation Numbers (duplicate rejected)
    $this->actingAs($this->cuUser);
    $trmSvc->receiveTransmittal($tCu, $this->cuEmp->id, $this->cuUser->id);
    expect($roPo->fresh()->routing_status)->toBe('PO_CU_PROCESSING');

    $poRouting->stampByCuAdminOfficer($roPo->fresh(), [
        'obligation_number' => 'ORS-2026-001',
        'budget_cob_year' => '2026',
        'budget_code' => '5020305000',
        'budget_ppa_code' => 'A.XII.f.X.a.01',
    ], $this->cuEmp->id);

    expect(fn () => $poRouting->stampByCuAdminOfficer($lhioPo->fresh(), [
        'obligation_number' => 'ORS-2026-001', // Duplicate must fail
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001',
        'budget_ppa_code' => 'B.II.a.1',
    ], $this->cuEmp->id))->toThrow(ValidationException::class);

    $poRouting->stampByCuAdminOfficer($lhioPo->fresh(), [
        'obligation_number' => 'ORS-2026-002',
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001',
        'budget_ppa_code' => 'B.II.a.1',
    ], $this->cuEmp->id);

    expect($roPo->fresh()->routing_status)->toBe('PO_CU_STAMPED');

    // 3c. Forward to Budget Officer -> Budget edits expense code & signs
    $tBudget = $trmSvc->createBulkPoTransmittal([$roPo->id, $lhioPo->id], 'PO_CU_TO_BUDGET', $this->cuEmp->id);
    $this->actingAs($this->budgetUser);
    $trmSvc->receiveTransmittal($tBudget, $this->budgetEmp->id, $this->budgetUser->id);

    $poRouting->applySignature($roPo->fresh(), $this->budgetEmp->id, [
        'obligation_number' => 'ORS-2026-001',
        'budget_cob_year' => '2026',
        'budget_code' => '5020305999', // Budget Officer corrected expense code
        'budget_ppa_code' => 'A.XII.f.X.a.01',
        'budget_remarks' => 'Verified against Q4 allotment',
    ]);
    $poRouting->applySignature($lhioPo->fresh(), $this->budgetEmp->id);
    ApprovalTask::where('document_type', PurchaseOrder::class)->where('target_employee_id', $this->budgetEmp->id)->update(['status' => 'SIGNED']);

    expect($roPo->fresh()->budget_code)->toBe('5020305999')
        ->and($roPo->fresh()->routing_status)->toBe('PO_BUDGET_SIGNED');

    // 3d. Budget -> MSD Head -> RVP -> Returned to Procurement Officer
    $tMsd = $trmSvc->createBulkPoTransmittal([$roPo->id, $lhioPo->id], 'PO_BUDGET_TO_MSD', $this->budgetEmp->id);
    $trmSvc->receiveTransmittal($tMsd, $this->msdEmp->id, $this->msdUser->id);
    $poRouting->applySignature($roPo->fresh(), $this->msdEmp->id);
    $poRouting->applySignature($lhioPo->fresh(), $this->msdEmp->id);
    expect($roPo->fresh()->routing_status)->toBe('PO_MSD_SIGNED');

    $tRvp = $trmSvc->createBulkPoTransmittal([$roPo->id, $lhioPo->id], 'PO_MSD_TO_RVP', $this->msdEmp->id);
    $trmSvc->receiveTransmittal($tRvp, $this->rvpEmp->id, $this->rvpUser->id);
    $poRouting->applySignature($roPo->fresh(), $this->rvpEmp->id);
    $poRouting->applySignature($lhioPo->fresh(), $this->rvpEmp->id);
    expect($roPo->fresh()->routing_status)->toBe('PO_APPROVED');

    $tBackProc = $trmSvc->createBulkPoTransmittal([$roPo->id, $lhioPo->id], 'PO_RVP_TO_PROCUREMENT', $this->rvpEmp->id);
    $trmSvc->receiveTransmittal($tBackProc, $this->procEmp->id, $this->procUser->id);
    expect($roPo->fresh()->routing_status)->toBe('PO_RETURNED_TO_PROCUREMENT');

    // 4. Post-Approval Serving Split & Role Restrictions + 3-Day Global Delivery Alert
    $delivSvc = app(DeliveryAndIarService::class);

    // 4a. Non-LHIO forwards to Canvasser, and Procurement Officer records supplier receipt date
    expect($trmSvc->resolvePoForwardMeta($roPo->fresh())['stage'])->toBe('PO_TO_CANVASSER')
        ->and($trmSvc->resolvePoForwardMeta($lhioPo->fresh())['stage'])->toBe('PO_TO_LHIO_END_USER');

    // Canvasser CANNOT record supplier receipt date directly (signed PO must return to Procurement Officer)
    expect(fn () => $delivSvc->markServedToSupplier($roPo->fresh(), $this->canvasserUser, now('Asia/Manila')->toDateString()))
        ->toThrow(\RuntimeException::class);

    // Procurement Officer records supplier receipt date 18 days ago on 20-day PO (2 days left <= 3-day threshold!)
    $roServed = $delivSvc->markServedToSupplier($roPo->fresh(), $this->procUser, now('Asia/Manila')->subDays(18)->toDateString(), 'Signed Rep');
    expect($roServed->delivery_days_remaining)->toBe(2)
        ->and($roServed->delivery_alert_sent_at)->not->toBeNull();

    // 4b. LHIO PO forwards to LHIO End-User, and LHIO Admin Designate records supplier receipt date
    $delivSvc->markServedToSupplier($lhioPo->fresh(), $this->lhioUser, now('Asia/Manila')->subDays(8)->toDateString(), 'LHIO Supplier Rep');
    expect($lhioPo->fresh()->delivery_days_remaining)->toBe(2);

    // Verify Global 3-Day Auto-Alert Banner helper returns alerts for Procurement Officer and scoped LHIO alert for LHIO Designate
    expect($delivSvc->getGlobalDueDeliveryAlertsForUser($this->procUser))->toHaveCount(2)
        ->and($delivSvc->getGlobalDueDeliveryAlertsForUser($this->lhioUser))->toHaveCount(1)
        ->and($delivSvc->getGlobalDueDeliveryAlertsForUser($this->lhioUser)->first()->id)->toBe($lhioPo->id);
});

test('GSU Procurement Desk supports bulk forwarding multiple Approved PRs to Regional Canvasser', function () {
    $pr1 = ProcurementFolder::create([
        'tracking_number' => 'TRK-BULK-1',
        'pr_number' => '2612PR-901',
        'status' => 'APPROVED',
        'office_id' => $this->roUnit->id,
        'created_by_id' => $this->procUser->id,
        'requested_by_id' => $this->procEmp->id,
        'overall_purpose' => 'Bulk Canvass 1',
        'request_type' => 'STANDARD_PROCUREMENT',
    ]);
    $pr2 = ProcurementFolder::create([
        'tracking_number' => 'TRK-BULK-2',
        'pr_number' => '2612PR-902',
        'status' => 'APPROVED',
        'office_id' => $this->roUnit->id,
        'created_by_id' => $this->procUser->id,
        'requested_by_id' => $this->procEmp->id,
        'overall_purpose' => 'Bulk Canvass 2',
        'request_type' => 'STANDARD_PROCUREMENT',
    ]);

    Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk')
        ->set('activeTab', 'canvassing')
        ->set('selectedCanvassFolders', [$pr1->id, $pr2->id])
        ->call('bulkForwardToRegionalCanvasser')
        ->assertHasNoErrors()
        ->assertDispatched('open-pdf');

    expect($pr1->fresh()->status)->toBe('FOR_CANVASSING')
        ->and($pr2->fresh()->status)->toBe('FOR_CANVASSING');
});
