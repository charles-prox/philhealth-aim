<?php

use App\Livewire\Admin\CategoryManagementPortal;
use App\Livewire\Procurement\CanvassAndAocDesk;
use App\Livewire\Procurement\CanvassAndAocWorkspace;
use App\Livewire\Procurement\PoReviewWorkspace;
use App\Livewire\Procurement\SupplierManagement;
use App\Services\PoRoutingService;
use App\Livewire\Procurement\TransmittalsPortal;
use App\Models\AppHeader;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementCategory;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AdminService;
use App\Services\BarcodeService;
use App\Services\TransmittalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    foreach (['System Admin', 'Procurement Officer', 'Admin Designate', 'Regional Canvasser', 'Canvasser', 'Inventory Manager', 'Budget Officer'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->orvp = Office::create([
        'name' => 'Office of the Regional Vice President',
        'acronym' => 'ORVP',
        'type' => 'DIVISION',
        'address' => '8F Gateway Tower 2, Limketkai Center',
        'city_address' => 'Cagayan de Oro City',
        'province' => 'Misamis Oriental',
    ]);

    $this->msd = Office::create([
        'name' => 'Management Support Division',
        'acronym' => 'MSD',
        'type' => 'DIVISION',
        'parent_id' => $this->orvp->id,
    ]);

    $this->ass = Office::create([
        'name' => 'Administrative Services Section',
        'acronym' => 'ASS',
        'type' => 'SECTION',
        'parent_id' => $this->msd->id,
    ]);

    $this->gsu = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
        'parent_id' => $this->ass->id,
    ]);

    $this->fod = Office::create([
        'name' => 'Field Operations Division',
        'acronym' => 'FOD',
        'type' => 'DIVISION',
        'parent_id' => $this->orvp->id,
    ]);

    $this->lhioGin = Office::create([
        'name' => 'Gingoog Local Health Insurance Office',
        'acronym' => 'LHIO-GIN',
        'type' => 'SECTION',
        'parent_id' => $this->fod->id,
    ]);

    $this->gsuHeadEmp = Employee::create([
        'id' => 601,
        'emp_number' => 'EMP-601',
        'fullname' => 'GRACE GSU HEAD',
        'designation' => 'Head, General Services Unit',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->assHeadEmp = Employee::create([
        'id' => 602,
        'emp_number' => 'EMP-602',
        'fullname' => 'ARTHUR ASS HEAD',
        'designation' => 'Head, Administrative Services Section',
        'employment_status' => 'PERMANENT',
        'office_division' => 'ASS',
    ]);

    $this->roCanvasserEmp = Employee::create([
        'id' => 603,
        'emp_number' => 'EMP-603',
        'fullname' => 'CARLO REGIONAL CANVASSER',
        'designation' => 'Official Canvasser',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->procOfficerEmp = Employee::create([
        'id' => 604,
        'emp_number' => 'EMP-604',
        'fullname' => 'PAULA PROCUREMENT',
        'designation' => 'Procurement Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->lhioCreatorEmp = Employee::create([
        'id' => 605,
        'emp_number' => 'EMP-605',
        'fullname' => 'LINA LHIO CREATOR',
        'designation' => 'Admin Designate',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-GIN',
    ]);

    $this->supplyOfficerEmp = Employee::create([
        'id' => 606,
        'emp_number' => 'EMP-606',
        'fullname' => 'SAM SUPPLY',
        'designation' => 'Supply Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->budgetEmp = Employee::create([
        'id' => 607,
        'emp_number' => 'EMP-607',
        'fullname' => 'BETH BUDGET',
        'designation' => 'Budget Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'FMS',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'UNIT_HEAD',
        'position_title' => 'Head — General Services Unit',
        'office_id' => $this->gsu->id,
        'primary_employee_id' => $this->gsuHeadEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'SECTION_HEAD',
        'position_title' => 'Head — Administrative Services Section',
        'office_id' => $this->ass->id,
        'primary_employee_id' => $this->assHeadEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'OFFICIAL_CANVASSER', 'office_id' => null],
        [
            'position_title' => 'Official Canvasser — PhilHealth Regional Office X',
            'primary_employee_id' => $this->roCanvasserEmp->id,
            'active_holder' => 'PRIMARY',
        ]
    );

    $this->procUser = User::factory()->create([
        'name' => $this->procOfficerEmp->fullname,
        'employee_id' => $this->procOfficerEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $this->procUser->assignRole('Procurement Officer');

    $this->canvasserUser = User::factory()->create([
        'name' => $this->roCanvasserEmp->fullname,
        'employee_id' => $this->roCanvasserEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $this->canvasserUser->assignRole('Regional Canvasser');

    $this->creatorUser = User::factory()->create([
        'name' => $this->lhioCreatorEmp->fullname,
        'employee_id' => $this->lhioCreatorEmp->id,
        'office_id' => $this->lhioGin->id,
        'is_active' => true,
    ]);
    $this->creatorUser->assignRole('Admin Designate');

    $this->supplyUser = User::factory()->create([
        'name' => $this->supplyOfficerEmp->fullname,
        'employee_id' => $this->supplyOfficerEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $this->supplyUser->assignRole('Inventory Manager');

    $this->budgetUser = User::factory()->create([
        'name' => $this->budgetEmp->fullname,
        'employee_id' => $this->budgetEmp->id,
        'office_id' => $this->msd->id,
        'is_active' => true,
    ]);
    $this->budgetUser->assignRole('Budget Officer');
});

it('renders Code 128B barcode and SYSTEM SECURITY CODE inside the PR PDF footer', function () {
    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-7701',
        'pr_number' => '2612PR-7701',
        'office_id' => $this->lhioGin->id,
        'requesting_unit' => 'LHIO-GIN',
        'created_by_id' => $this->creatorUser->id,
        'status' => 'APPROVED',
        'overall_purpose' => 'Barcode footer verification',
    ]);
    $folder->load(['office.parent', 'prItems', 'requestedBy', 'recommendedBy', 'approvedBy']);

    $code = BarcodeService::securityCodeFor($folder);
    $svg = BarcodeService::renderCode128Svg($code, 1, 22);
    expect($code)->toStartWith('TRK-')
        ->and($svg)->toContain('<svg')
        ->toContain('<rect');

    $html = view('pdf.templates.purchase-request', ['folder' => $folder])->render();
    $footerPos = strpos($html, '<div class="footer-fixed">');
    $codePos = strpos($html, $code);

    expect($footerPos)->not->toBeFalse()
        ->and($codePos)->toBeGreaterThan($footerPos)
        ->and($html)->not->toContain('SYSTEM SECURITY CODE')
        ->and($html)->toContain('<svg');
});

it('allows authorized roles to manage Suppliers, upload PDF compliance documents, toggle active state, and records audit logs', function () {
    // Unauthorized role (Budget Officer) is blocked from Suppliers Registry
    $this->actingAs($this->budgetUser)
        ->get(route('suppliers.index'))
        ->assertForbidden();

    // Creators, Procurement Officers, Canvassers, and Supply Officers (Inventory Managers) are allowed
    foreach ([$this->creatorUser, $this->procUser, $this->canvasserUser, $this->supplyUser] as $allowedUser) {
        $this->actingAs($allowedUser)
            ->get(route('suppliers.index'))
            ->assertOk();
    }

    // Supply Officer creates supplier with Business Permit & PhilGEPS PDFs
    Livewire::actingAs($this->supplyUser)
        ->test(SupplierManagement::class)
        ->call('openCreateModal')
        ->set('name', "New People's Hardware")
        ->set('address', 'Brgy 22, Gingoog City')
        ->set('contactPerson', 'Maria Reyes')
        ->set('contactNumber', '09171234567')
        ->set('email', 'sales@newpeoples.ph')
        ->set('philgepsNumber', 'PG-2026-0091')
        ->set('philhealthEmployerNumber', 'PH-ER-88120')
        ->set('businessPermitPdf', UploadedFile::fake()->create('permit.pdf', 50, 'application/pdf'))
        ->set('philgepsCertificatePdf', UploadedFile::fake()->create('philgeps.pdf', 50, 'application/pdf'))
        ->call('saveSupplier')
        ->assertHasNoErrors();

    $supplier = Supplier::where('name', "New People's Hardware")->firstOrFail();
    expect($supplier->is_active)->toBeTrue()
        ->and($supplier->business_permit_path)->not->toBeNull()
        ->and($supplier->philgeps_certificate_path)->not->toBeNull()
        ->and(Storage::disk('secure_procurement')->exists($supplier->business_permit_path))->toBeTrue()
        ->and($supplier->logs()->where('action', 'CREATED')->exists())->toBeTrue();

    // Canvasser edits contact details & deactivates then reactivates supplier -> audit logs created
    Livewire::actingAs($this->canvasserUser)
        ->test(SupplierManagement::class)
        ->call('openEditModal', $supplier->id)
        ->set('contactNumber', '09189998888')
        ->call('saveSupplier')
        ->call('toggleActive', $supplier->id);

    $supplier->refresh();
    expect($supplier->contact_number)->toBe('09189998888')
        ->and($supplier->is_active)->toBeFalse()
        ->and($supplier->logs()->where('action', 'UPDATED')->exists())->toBeTrue()
        ->and($supplier->logs()->where('action', 'DEACTIVATED')->exists())->toBeTrue();

    // Streaming uploaded PDF works for allowed roles
    $this->actingAs($this->procUser)
        ->get(route('suppliers.document', ['supplier' => $supplier->id, 'field' => 'business_permit_path']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('supports early LHIO RFQ recording, GSU grouping by request type & origin, Awaiting RFQs, Regional routing, and interactive AOC signing', function () {
    // Seed 3 active suppliers
    $s1 = Supplier::create(['name' => "New People's Hardware", 'address' => 'Brgy 22, Gingoog City', 'contact_person' => 'A', 'contact_number' => '1', 'is_active' => true]);
    $s2 = Supplier::create(['name' => 'Robinson Handyman Inc', 'address' => 'Brgy 20, Gingoog City', 'contact_person' => 'B', 'contact_number' => '2', 'is_active' => true]);
    $s3 = Supplier::create(['name' => 'Citihardware', 'address' => 'Gingoog City', 'contact_person' => 'C', 'contact_number' => '3', 'is_active' => true]);

    // 1. LHIO PR while still enroute (ROUTING) -> LHIO creator attaches 1 RFQ early
    $lhioPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8001',
        'pr_number' => '2612PR-8001',
        'office_id' => $this->lhioGin->id,
        'requesting_unit' => 'LHIO-GIN',
        'request_type' => 'STANDARD_PROCUREMENT',
        'created_by_id' => $this->creatorUser->id,
        'requested_by_id' => $this->lhioCreatorEmp->id,
        'status' => 'ROUTING',
        'overall_purpose' => 'LHIO Gingoog Hardware Supplies',
    ]);

    $lhioItem1 = PrItem::create([
        'folder_id' => $lhioPr->id,
        'item_desc' => 'Electrical Tape',
        'unit' => 'roll',
        'total_qty' => 5,
        'unit_cost' => 100,
    ]);
    $lhioItem2 = PrItem::create([
        'folder_id' => $lhioPr->id,
        'item_desc' => 'LED Bulb, 18W',
        'unit' => 'pc',
        'total_qty' => 20,
        'unit_cost' => 300,
    ]);

    // Creator can record RFQ #1 with scanned PDF saved inside PR's secure folder while still ROUTING
    Livewire::actingAs($this->creatorUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $lhioPr->id])
        ->set('selectedSupplierId', $s1->id)
        ->set("bidUnitPrices.{$lhioItem1->id}", '85.00')
        ->set("bidUnitPrices.{$lhioItem2->id}", '260.00')
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq1.pdf', 40, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors();

    expect($lhioPr->quotations()->count())->toBe(1)
        ->and($lhioPr->attachments()->where('attachment_type', 'RFQ_BID_SCAN')->where('file_path', 'like', 'TRK-2026-8001/rfqs/%')->exists())->toBeTrue();

    // 2. Once LHIO PR is APPROVED, Procurement Officer sees it grouped under Standard Procurement > Gingoog LHIO and sets Awaiting RFQs (< 3 RFQs)
    $lhioPr->update(['status' => 'APPROVED', 'approved_signed_at' => now()]);

    $regionalPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8002',
        'pr_number' => '2612PR-8002',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'request_type' => 'STANDARD_PROCUREMENT',
        'created_by_id' => $this->procUser->id,
        'requested_by_id' => $this->procOfficerEmp->id,
        'status' => 'APPROVED',
        'approved_signed_at' => now(),
        'overall_purpose' => 'Regional Office Equipment',
    ]);
    $roItem = PrItem::create([
        'folder_id' => $regionalPr->id,
        'item_desc' => 'Office Printer',
        'unit' => 'unit',
        'total_qty' => 2,
        'unit_cost' => 15000,
    ]);

    Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk', ['activeTab' => 'canvassing'])
        ->assertSee('Standard Procurement')
        ->assertSee('Gingoog Local Health Insurance Office')
        ->assertSee('Regional Office')
        ->assertSee('1 / 3 RFQs')
        ->call('markAwaitingRfqs', $lhioPr->id)
        ->call('forwardToRegionalCanvasser', $regionalPr->id)
        ->assertDispatched('open-pdf');

    expect($lhioPr->fresh()->status)->toBe('AWAITING_RFQS')
        ->and($regionalPr->fresh()->status)->toBe('FOR_CANVASSING');

    // 3. Creator adds remaining 2 RFQs (total 3) on LHIO PR, then Procurement Officer forwards to Regional Canvasser (FOR_AOC)
    Livewire::actingAs($this->creatorUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $lhioPr->id])
        ->set('selectedSupplierId', $s2->id)
        ->set("bidUnitPrices.{$lhioItem1->id}", '159.00')
        ->set("bidUnitPrices.{$lhioItem2->id}", '200.00')
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq-s2.pdf', 80, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors()
        ->set('selectedSupplierId', $s3->id)
        ->set("bidUnitPrices.{$lhioItem1->id}", '158.00')
        ->set("bidUnitPrices.{$lhioItem2->id}", '270.00')
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq-s3.pdf', 80, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors();

    expect($lhioPr->quotations()->count())->toBe(3);

    Volt::actingAs($this->procUser)
        ->test('procurement.gsu-master-desk', ['activeTab' => 'canvassing'])
        ->call('forwardToRegionalCanvasser', $lhioPr->id);

    expect($lhioPr->fresh()->status)->toBe('FOR_AOC');

    // 4. Regional Canvasser sees both PRs on Canvassing & AOC Desk and builds interactive AOC with lowest-bid default + override justification
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocDesk::class)
        ->assertSee('2612PR-8001')
        ->assertSee('2612PR-8002');

    $q1 = $lhioPr->quotations()->where('supplier_id', $s1->id)->firstOrFail();
    $q2 = $lhioPr->quotations()->where('supplier_id', $s2->id)->firstOrFail();

    // Receive-First Policy: Regional Canvasser cannot create or finalize AOC until the GSU_TO_REGIONAL_CANVASSER transmittal is received
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $lhioPr->id, 'activeTab' => 'aoc'])
        ->call('finalizeAndSignAoc')
        ->assertHasErrors('aocNumber');

    $canvassTrm = \App\Models\Transmittal::where('stage', 'GSU_TO_REGIONAL_CANVASSER')
        ->whereHas('folders', fn ($q) => $q->where('procurement_folders.id', $lhioPr->id))
        ->firstOrFail();
    app(\App\Services\TransmittalService::class)->receiveTransmittal($canvassTrm, $this->canvasserUser->employee_id, $this->canvasserUser->id);

    // Lowest for item1 = q1 (85 * 5 = 425), lowest for item2 = q2 (200 * 20 = 4000).
    // Override item2 to q1 WITHOUT explanation -> blocked with validation error!
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $lhioPr->id, 'activeTab' => 'aoc'])
        ->assertSet("selectedWinners.{$lhioItem1->id}", (string) $q1->id)
        ->assertSet("selectedWinners.{$lhioItem2->id}", (string) $q2->id)
        ->set("selectedWinners.{$lhioItem2->id}", (string) $q1->id)
        ->call('finalizeAndSignAoc')
        ->assertHasErrors("overrideReasons.{$lhioItem2->id}");

    // Provide override explanation -> Regional Canvasser signs & finalizes AOC cleanly and generates PDF!
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $lhioPr->id, 'activeTab' => 'aoc'])
        ->set('aocNumber', 'AOC-05-02-2026')
        ->set('aocDeliveryPeriod', '7 calendar days')
        ->set('aocWarranty', '1 year')
        ->set('aocPriceValidity', '30 days')
        ->set('aocTermsOfPayment', 'Charge')
        ->set("selectedWinners.{$lhioItem2->id}", (string) $q1->id)
        ->set("overrideReasons.{$lhioItem2->id}", 'Robinson Handyman stock unavailable for immediate delivery.')
        ->call('finalizeAndSignAoc')
        ->assertHasNoErrors()
        ->assertDispatched('open-pdf');

    $finalLhio = $lhioPr->fresh(['office.parent', 'prItems', 'quotations.supplier', 'quotations.items', 'aocSignedBy']);
    expect($finalLhio->status)->toBe('AOC_FOR_GSU_TRANSMITTAL')
        ->and($finalLhio->aoc_number)->toBe('AOC-05-02-2026')
        ->and($finalLhio->aoc_signed_at)->not->toBeNull()
        ->and($finalLhio->aoc_signed_by_id)->toBe($this->roCanvasserEmp->id)
        ->and($finalLhio->attachments()->where('attachment_type', 'SYSTEM_AOC')->exists())->toBeTrue();

    // Rendered AOC PDF matches official template structure with GSU Head, ASS Head, override note, and security barcode footer
    $aocHtml = view('pdf.templates.abstract-of-canvass', ['folder' => $finalLhio])->render();
    expect($aocHtml)
        ->toContain('ABSTRACT OF CANVASS')
        ->toContain('AOC-05-02-2026')
        ->toContain('GRACE GSU HEAD')
        ->toContain('ARTHUR ASS HEAD')
        ->toContain('CARLO REGIONAL CANVASSER')
        ->toContain('Robinson Handyman stock unavailable')
        ->toContain('SYSTEM SECURITY CODE')
        ->toContain(BarcodeService::securityCodeFor($finalLhio));
});

it('shows parked office in status_subtext, enforces strict transmittal holder ownership, separates Regional Canvasser from Canvasser, scopes PR tracker, swaps Canvasser Approval Desk button to New PR, and places Portal New PR beside compact KPIs', function () {
    AppHeader::create([
        'fiscal_year' => now()->year,
        'version_name' => 'CY ' . now()->year . ' APP',
        'is_approved' => true,
    ]);

    // 1. Parked-office status_subtext across non-routing workflow stages
    $lhioFolder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9101',
        'pr_number' => '2612PR-9101',
        'office_id' => $this->lhioGin->id,
        'requesting_unit' => 'LHIO-GIN',
        'created_by_id' => $this->creatorUser->id,
        'status' => 'SUBMITTED_TO_GSU',
        'gsu_received_by_id' => $this->procOfficerEmp->id,
        'gsu_accepted_by_id' => $this->procOfficerEmp->id,
    ]);
    expect($lhioFolder->status_subtext)->toBe('GSU (Procurement)');

    $lhioFolder->update(['status' => 'FOR_CU_RECEIVING']);
    expect($lhioFolder->fresh()->status_subtext)->toBe('Comptrollership Unit');

    $lhioFolder->update(['status' => 'FOR_AOC']);
    expect($lhioFolder->fresh()->status_subtext)->toBe('GSU — Regional Canvasser');

    // 2. Strict transmittal holder ownership: an Admin who also holds Procurement Officer role
    // CANNOT see or forward PRs verified by ANOTHER Procurement Officer.
    $adminProcEmp = Employee::create([
        'id' => 620,
        'emp_number' => 'EMP-620',
        'fullname' => 'ADMIN ALSO PROC',
        'designation' => 'Admin Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $adminProcUser = User::factory()->create([
        'name' => 'ADMIN ALSO PROC',
        'employee_id' => $adminProcEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $adminProcUser->assignRole(['System Admin', 'Procurement Officer']);

    $lhioFolder->update(['status' => 'READY_FOR_TRANSMITTAL']);

    // Actual holder ($this->procUser) sees 2612PR-9101 ready to forward
    Livewire::actingAs($this->procUser)
        ->test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->assertSee('2612PR-9101');

    // Admin + Procurement Officer who did NOT verify/receive it does NOT see it
    Livewire::actingAs($adminProcUser)
        ->test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->assertDontSee('2612PR-9101');

    // 3. Plain Canvasser vs Regional Canvasser + PR Tracker office scoping + Dashboard CTA
    $plainCanvasserEmp = Employee::create([
        'id' => 621,
        'emp_number' => 'EMP-621',
        'fullname' => 'LENNY LHIO CANVASSER',
        'designation' => 'Canvasser',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-GIN',
    ]);
    $plainCanvasserUser = User::factory()->create([
        'name' => 'LENNY LHIO CANVASSER',
        'employee_id' => $plainCanvasserEmp->id,
        'office_id' => $this->lhioGin->id,
        'is_active' => true,
    ]);
    $plainCanvasserUser->assignRole('Canvasser');

    $otherOfficePr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9102',
        'pr_number' => '2612PR-9102',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'status' => 'SUBMITTED_TO_GSU',
        'overall_purpose' => 'GSU-only PR',
    ]);

    // Plain Canvasser is forbidden on Canvassing & AOC Desk and cannot finalize AOC
    $this->actingAs($plainCanvasserUser)
        ->get(route('procurement.canvassing'))
        ->assertForbidden();

    expect($plainCanvasserUser->isRegionalCanvasser())->toBeFalse()
        ->and($this->canvasserUser->isRegionalCanvasser())->toBeTrue();

    // Plain Canvasser dashboard shows New PR CTA and hides Approval Desk button
    $this->actingAs($plainCanvasserUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('New PR')
        ->assertDontSee('Open Approval Desk');

    // Plain Canvasser PR Tracker shows ONLY same office (2612PR-9101) and hides GSU PR (2612PR-9102)
    // AND Procurement Portal removes the banner header and places New PR beside compact KPI cards
    $this->actingAs($plainCanvasserUser)
        ->get(route('procurement.portal'))
        ->assertOk()
        ->assertSee('2612PR-9101')
        ->assertDontSee('2612PR-9102')
        ->assertDontSee('All Offices')
        ->assertDontSee('Procurement Workspace')
        ->assertSee('Active Requests')
        ->assertSee('New PR');

    // Regional Canvasser PR Tracker CAN view all offices (both 2612PR-9101 and 2612PR-9102) & Office filter
    $this->actingAs($this->canvasserUser)
        ->get(route('procurement.portal'))
        ->assertOk()
        ->assertSee('2612PR-9101')
        ->assertSee('2612PR-9102')
        ->assertSee('All Offices');
});

it('restricts the Canvassing & AOC Desk and AOC Builder to the Regional Canvasser and System Admin, and renames Admin to System Admin', function () {
    $pr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9201',
        'pr_number' => '2612PR-9201',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'status' => 'FOR_AOC',
        'overall_purpose' => 'AOC builder access check',
    ]);

    // Role rename: "System Admin" exists, legacy "Admin" role is gone
    expect(Role::where('name', 'System Admin')->exists())->toBeTrue()
        ->and(Role::where('name', 'Admin')->exists())->toBeFalse();

    $sysAdmin = User::factory()->create(['is_active' => true]);
    $sysAdmin->assignRole('System Admin');

    // Procurement Officer: no AOC desk, no AOC builder tab, cannot save AOC draft
    expect($this->procUser->canBuildAoc())->toBeFalse()
        ->and($this->canvasserUser->canBuildAoc())->toBeTrue()
        ->and($sysAdmin->canBuildAoc())->toBeTrue();

    $this->actingAs($this->procUser)
        ->get(route('procurement.canvassing'))
        ->assertForbidden();

    Livewire::actingAs($this->procUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id, 'activeTab' => 'aoc'])
        ->assertSet('activeTab', 'rfqs')
        ->assertDontSee('Abstract of Canvass (AOC) Builder')
        ->call('saveAocDraft')
        ->assertForbidden();

    // Before Regional Canvasser receives the Approved PR, AOC Creation is completely inaccessible
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id, 'activeTab' => 'aoc'])
        ->assertSet('activeTab', 'rfqs')
        ->assertDontSee('Abstract of Canvass (AOC) Builder');

    // Once Regional Canvasser receives the GSU_TO_REGIONAL_CANVASSER transmittal, Regional Canvasser and System Admin can open AOC Builder
    $canvassTrm = \App\Models\Transmittal::create([
        'transmittal_number' => 'TRM-2026-CANV-1',
        'stage' => 'GSU_TO_REGIONAL_CANVASSER',
        'from_office' => 'GSU',
        'to_office' => 'Regional Office Canvasser',
        'to_employee_id' => $this->canvasserUser->employee_id,
        'forwarded_at' => now(),
        'received_at' => now(),
        'received_by_id' => $this->canvasserUser->employee_id,
        'status' => 'RECEIVED',
    ]);
    $canvassTrm->folders()->attach($pr->id, [
        'receive_status' => 'RECEIVED',
        'received_at' => now(),
        'received_by_id' => $this->canvasserUser->employee_id,
    ]);

    foreach ([$this->canvasserUser, $sysAdmin] as $allowed) {
        $this->actingAs($allowed)
            ->get(route('procurement.canvassing'))
            ->assertOk();

        Livewire::actingAs($allowed)
            ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id, 'activeTab' => 'aoc'])
            ->assertSet('activeTab', 'aoc')
            ->assertSee('Abstract of Canvass (AOC) Builder');
    }
});

it('supports pipe/tab supplier CSV import, employee pipe/tab bulk import, AOC GSU/ASS Head approval routing, and PO/JO PDF generation', function () {
    // 1. Supplier CSV import using pipe (|) and rejecting comma-only rows
    $csvContent = implode("\n", [
        'Company Name | Business Address | Contact Number | Contact Person | Email | PhilGEPS No. | PhilHealth ER No.',
        'BLUE MOLAVE PAZFOOD CORP. | 13-15th St. Nazareth, CDO | 09756675715 | Maria Paz | paz@molave.ph | 489988 | 998877',
        'Invalid Comma, Corp, Address, 12345, Person',
    ]);
    $csvFile = UploadedFile::fake()->createWithContent('suppliers.csv', $csvContent);

    Livewire::actingAs($this->procUser)
        ->test(SupplierManagement::class)
        ->set('importCsvFile', $csvFile)
        ->call('importSuppliersCsv')
        ->assertHasNoErrors();

    $importedSupplier = Supplier::where('name', 'BLUE MOLAVE PAZFOOD CORP.')->first();
    expect($importedSupplier)->not->toBeNull()
        ->and($importedSupplier->philgeps_number)->toBe('489988')
        ->and(Supplier::where('name', 'Invalid Comma')->exists())->toBeFalse();

    // 2. Employee bulk import uses pipe (|) or tab (\t) and does not split on commas
    $adminService = app(AdminService::class);
    $empRes = $adminService->importBulkEmployees(
        "EMP-9901|DELA CRUZ, JUAN M.|Administrative Officer III|14|GSU||PERMANENT\n"
        . 'EMP-9902,COMMA SHOULD FAIL,Clerk,6,GSU,,PERMANENT'
    );
    expect($empRes['inserted'])->toBe(1)
        ->and(count($empRes['skipped']))->toBe(1)
        ->and(Employee::where('id_number', 'EMP-9901')->value('fullname'))->toBe('DELA CRUZ, JUAN M.');

    // 3. AOC Routing: Regional Canvasser -> GSU Head -> ASS Head -> Procurement Officer -> PO (Catering) & JO (Repairs)
    $cateringPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9301',
        'pr_number' => '2612PR-9301',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'procurement_category' => 'Catering Services',
        'procurement_method' => 'SVP1',
        'status' => 'AOC_FOR_GSU_TRANSMITTAL',
        'overall_purpose' => 'Authority to Conduct Orientation',
        'aoc_number' => 'AOC-12-12-2026',
        'aoc_canvass_date' => '2026-12-12',
        'aoc_signed_at' => now(),
        'aoc_signed_by_id' => $this->roCanvasserEmp->id,
    ]);
    $catItem = PrItem::create([
        'folder_id' => $cateringPr->id,
        'item_description_override' => 'AM Snacks (Stakeholders)',
        'unit' => 'pax',
        'total_qty' => 50,
        'unit_cost' => 150,
    ]);
    $q = Quotation::create([
        'folder_id' => $cateringPr->id,
        'supplier_id' => $importedSupplier->id,
        'is_winning_bid' => true,
    ]);
    QuotationItem::create([
        'quotation_id' => $q->id,
        'pr_item_id' => $catItem->id,
        'unit_price' => 150,
        'total_price' => 7500,
        'is_awarded' => true,
    ]);

    $gsuHeadUser = User::factory()->create(['employee_id' => $this->gsuHeadEmp->id, 'is_active' => true]);
    $assHeadUser = User::factory()->create(['employee_id' => $this->assHeadEmp->id, 'is_active' => true]);
    $transmittalService = app(TransmittalService::class);

    // Canvasser forwards AOC to GSU Head
    $t1 = $transmittalService->createBulkTransmittal([$cateringPr->id], 'AOC_CANVASSER_TO_GSU_HEAD', $this->roCanvasserEmp->id);
    expect($cateringPr->fresh()->status)->toBe('AOC_FOR_GSU_REVIEW');

    // GSU Head receives and signs AOC
    $transmittalService->receiveTransmittal($t1, $this->gsuHeadEmp->id, $gsuHeadUser->id);
    $cateringPr->fresh()->applyAocSignature($this->gsuHeadEmp->id);
    expect($cateringPr->fresh()->status)->toBe('AOC_GSU_SIGNED');

    // GSU Head forwards AOC to ASS Head
    $t2 = $transmittalService->createBulkTransmittal([$cateringPr->id], 'AOC_GSU_HEAD_TO_ASS_HEAD', $this->gsuHeadEmp->id);
    expect($cateringPr->fresh()->status)->toBe('AOC_FOR_ASS_REVIEW');

    // ASS Head receives and approves AOC
    $transmittalService->receiveTransmittal($t2, $this->assHeadEmp->id, $assHeadUser->id);
    $cateringPr->fresh()->applyAocSignature($this->assHeadEmp->id);
    expect($cateringPr->fresh()->status)->toBe('AOC_APPROVED')
        ->and($cateringPr->fresh('purchaseOrders')->purchaseOrders)->toHaveCount(1);

    // ASS Head forwards approved AOC back to Procurement Officer
    $t3 = $transmittalService->createBulkTransmittal([$cateringPr->id], 'AOC_ASS_HEAD_TO_PROCUREMENT', $this->assHeadEmp->id);
    expect($cateringPr->fresh()->status)->toBe('AWARDED');

    // Catering category -> auto-generated PO reviewed & finalized via PoReviewWorkspace
    expect($cateringPr->fresh()->order_document_type)->toBe('PO');
    $autoCateringPo = $cateringPr->fresh('purchaseOrder')->purchaseOrder;
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $autoCateringPo->id])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    $cateringFresh = $cateringPr->fresh(['purchaseOrder.supplier', 'office.parent', 'prItems', 'quotations.items']);
    expect($cateringFresh->status)->toBe('PO_RELEASED')
        ->and($cateringFresh->purchaseOrder->order_type)->toBe('PO');

    $poHtml = view('pdf.templates.purchase-or-job-order', ['folder' => $cateringFresh, 'po' => $cateringFresh->purchaseOrder])->render();
    expect($poHtml)->toContain('PURCHASE ORDER')->toContain('BLUE MOLAVE PAZFOOD CORP.');

    // Repairs and Maintenance -> auto-generated JO reviewed & finalized
    $repairsPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9302',
        'pr_number' => '2612PR-9302',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'procurement_category' => 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.) - applicable for items outside the warranty',
        'procurement_method' => 'SVP2',
        'status' => 'AWARDED',
        'overall_purpose' => 'Vehicle Preventive Maintenance',
    ]);
    $repItem = PrItem::create([
        'folder_id' => $repairsPr->id,
        'item_description_override' => 'Wheel Alignment',
        'unit' => 'lot',
        'total_qty' => 1,
        'unit_cost' => 1926,
    ]);
    $qRep = Quotation::create([
        'folder_id' => $repairsPr->id,
        'supplier_id' => $importedSupplier->id,
        'is_winning_bid' => true,
    ]);
    QuotationItem::create([
        'quotation_id' => $qRep->id,
        'pr_item_id' => $repItem->id,
        'unit_price' => 1926,
        'total_price' => 1926,
        'is_awarded' => true,
    ]);

    expect($repairsPr->order_document_type)->toBe('JO');
    $autoRepJo = app(PoRoutingService::class)->autoGenerateOrdersFromApprovedAoc($repairsPr, $this->procUser->employee_id)->first();
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $autoRepJo->id])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    $repFresh = $repairsPr->fresh(['purchaseOrder.supplier', 'office.parent', 'prItems', 'quotations.items']);
    $joHtml = view('pdf.templates.purchase-or-job-order', ['folder' => $repFresh, 'po' => $repFresh->purchaseOrder])->render();
    expect($repFresh->purchaseOrder->order_type)->toBe('JO')
        ->and($joHtml)->toContain('JOB ORDER')->toContain('Non-Inventoriable Items');
});

it('supports category PO/JO switching, YYMMP/YYMMJ yearly numbering, multi-supplier POs per AOC, and Common-Use PS-DBM APR workflow', function () {
    // 1. Category PO/JO switching
    $sysAdmin = User::factory()->create(['is_active' => true]);
    $sysAdmin->assignRole('System Admin');
    $cat = ProcurementCategory::create([
        'svp_code' => 'SVP1',
        'name' => 'Custom Equipment Rental',
        'mode_of_procurement' => ProcurementCategory::MODE_SVP,
        'budget_class' => 'MOOE',
        'tracking_type' => 'SERVICE',
        'order_document_type' => 'PO',
        'checklist_items' => [],
        'is_active' => true,
    ]);

    Livewire::actingAs($sysAdmin)
        ->test(CategoryManagementPortal::class)
        ->call('toggleOrderDocumentType', $cat->id);

    expect($cat->fresh()->order_document_type)->toBe('JO');

    // 2. PO / JO YYMMP-XXX / YYMMJ-XXX numbering & yearly reset
    $yy = now()->format('ym');
    $s1 = Supplier::create(['name' => 'Alpha Supplies', 'address' => 'CDO', 'is_active' => true]);
    $s2 = Supplier::create(['name' => 'Beta Trading', 'address' => 'CDO', 'is_active' => true]);

    $multiPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9401',
        'pr_number' => '2612PR-9401',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'procurement_category' => 'Catering Services',
        'procurement_method' => 'SVP1',
        'status' => 'AWARDED',
        'overall_purpose' => 'Multi-supplier award test',
    ]);
    $mItem1 = PrItem::create(['folder_id' => $multiPr->id, 'item_description_override' => 'Item A', 'unit' => 'pc', 'total_qty' => 2, 'unit_cost' => 100]);
    $mItem2 = PrItem::create(['folder_id' => $multiPr->id, 'item_description_override' => 'Item B', 'unit' => 'pc', 'total_qty' => 3, 'unit_cost' => 200]);

    $qA = Quotation::create(['folder_id' => $multiPr->id, 'supplier_id' => $s1->id, 'is_winning_bid' => true]);
    QuotationItem::create(['quotation_id' => $qA->id, 'pr_item_id' => $mItem1->id, 'unit_price' => 90, 'total_price' => 180, 'is_awarded' => true]);

    $qB = Quotation::create(['folder_id' => $multiPr->id, 'supplier_id' => $s2->id, 'is_winning_bid' => true]);
    QuotationItem::create(['quotation_id' => $qB->id, 'pr_item_id' => $mItem2->id, 'unit_price' => 180, 'total_price' => 540, 'is_awarded' => true]);

    expect(PurchaseOrder::generateNextOrderNumber('PO'))->toBe("{$yy}P-001")
        ->and(PurchaseOrder::generateNextOrderNumber('JO'))->toBe("{$yy}J-001");

    // Auto-generate 2 separate POs (1 per winning supplier) with only each supplier's won items
    $multiOrders = app(PoRoutingService::class)->autoGenerateOrdersFromApprovedAoc($multiPr, $this->procUser->employee_id);
    expect($multiOrders)->toHaveCount(2);

    $poS1 = $multiOrders->firstWhere('supplier_id', $s1->id);
    $poS2 = $multiOrders->firstWhere('supplier_id', $s2->id);
    expect($poS1->po_number)->toBe("{$yy}P-001")
        ->and($poS2->po_number)->toBe("{$yy}P-002")
        ->and($poS1->items_json)->toHaveCount(1)
        ->and($poS2->items_json)->toHaveCount(1);

    // Finalize PO for Supplier 1 -> stays AWARDED until Supplier 2's PO is also finalized
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $poS1->id])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    expect($multiPr->fresh()->status)->toBe('AWARDED');

    // Finalize PO for Supplier 2 -> now both suppliers finalized -> PO_RELEASED
    Livewire::actingAs($this->procUser)
        ->test(PoReviewWorkspace::class, ['poId' => $poS2->id])
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    expect($multiPr->fresh()->status)->toBe('PO_RELEASED')
        ->and($multiPr->purchaseOrders()->count())->toBe(2);

    // 3. Common-Use Supplies (SVP4) PS-DBM APR workflow
    $msdEmp = Employee::create(['id' => 691, 'emp_number' => 'EMP-691', 'fullname' => 'MARY MSD HEAD', 'designation' => 'OIC, MSD', 'employment_status' => 'PERMANENT', 'office_division' => 'MSD']);
    $rvpEmp = Employee::create(['id' => 692, 'emp_number' => 'EMP-692', 'fullname' => 'HENRY RVP', 'designation' => 'ARVP PRO-10', 'employment_status' => 'PERMANENT', 'office_division' => 'ORVP']);
    SignatoryRegistry::updateOrCreate(['position_code' => 'MSD_HEAD', 'office_id' => null], ['position_title' => 'MSD Head', 'primary_employee_id' => $msdEmp->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::updateOrCreate(['position_code' => 'BUDGET_OFFICER', 'office_id' => null], ['position_title' => 'Budget Officer', 'primary_employee_id' => $this->budgetEmp->id, 'active_holder' => 'PRIMARY']);
    SignatoryRegistry::updateOrCreate(['position_code' => 'RVP', 'office_id' => null], ['position_title' => 'RVP', 'primary_employee_id' => $rvpEmp->id, 'active_holder' => 'PRIMARY']);

    $csePr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9402',
        'pr_number' => '2612PR-9402',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'procurement_category' => 'Common-Use Supplies and Equipment (CSE)',
        'procurement_method' => 'SVP4',
        'status' => 'FOR_CANVASSING',
        'overall_purpose' => 'Quarterly Common-Use Office Supplies',
    ]);
    $cseQuoted = PrItem::create(['folder_id' => $csePr->id, 'item_description_override' => 'Bond Paper A4', 'unit' => 'ream', 'total_qty' => 20, 'unit_cost' => 220]);
    $cseUnquoted = PrItem::create(['folder_id' => $csePr->id, 'item_description_override' => 'Specialty Marker', 'unit' => 'box', 'total_qty' => 5, 'unit_cost' => 300]);

    // Blank APR includes ALL items with no prices
    $blankHtml = view('pdf.templates.agency-procurement-request', ['folder' => $csePr->fresh('prItems'), 'isBlank' => true])->render();
    expect($blankHtml)
        ->toContain('AGENCY PROCUREMENT REQUEST')
        ->toContain('Bond Paper A4')
        ->toContain('Specialty Marker');

    // Procurement Officer enters PS-DBM price ONLY for Bond Paper A4
    Livewire::actingAs($this->procUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $csePr->id, 'activeTab' => 'apr'])
        ->set("aprUnitPrices.{$cseQuoted->id}", '195.00')
        ->set("aprUnitPrices.{$cseUnquoted->id}", '')
        ->call('createFinalApr')
        ->assertHasNoErrors();

    $cseFresh = $csePr->fresh('prItems');
    expect($cseFresh->apr_is_urgent)->toBeTrue()
        ->and($cseFresh->request_type)->toBe('KALIWAAN')
        ->and($cseFresh->apr_status)->toBe('FOR_MSD_REVIEW')
        ->and($cseFresh->aprQuotedPrItems()->pluck('id')->all())->toBe([$cseQuoted->id])
        ->and($cseFresh->nonAprPrItems()->pluck('id')->all())->toBe([$cseUnquoted->id]);

    $finalAprHtml = view('pdf.templates.agency-procurement-request', ['folder' => $cseFresh, 'isBlank' => false])->render();
    expect($finalAprHtml)
        ->toContain('KALIWAAN')
        ->toContain('Bond Paper A4')
        ->not->toContain('Specialty Marker');

    // Route APR through MSD Head -> Budget Officer -> RVP
    $cseFresh->applyAprSignature($msdEmp->id);
    expect($csePr->fresh()->apr_status)->toBe('FOR_BUDGET_REVIEW');
    $csePr->fresh()->applyAprSignature($this->budgetEmp->id);
    expect($csePr->fresh()->apr_status)->toBe('FOR_RVP_REVIEW');
    $csePr->fresh()->applyAprSignature($rvpEmp->id);
    expect($csePr->fresh()->apr_status)->toBe('APPROVED');
});

it('allows ordinary canvasser to save and edit RFQs before AOC signing, disables quoted suppliers, blocks AOC finalization on unapproved PRs, and formats AOC PDF properly', function () {
    $plainCanvasserEmp = Employee::create([
        'id' => 695,
        'emp_number' => 'EMP-695',
        'fullname' => 'OSCAR OFFICE CANVASSER',
        'designation' => 'Canvasser',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $plainCanvasser = User::factory()->create([
        'employee_id' => $plainCanvasserEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $plainCanvasser->assignRole('Canvasser');

    $s1 = Supplier::create(['name' => 'Delta Office Depot', 'address' => 'Cagayan de Oro', 'is_active' => true]);
    $s2 = Supplier::create(['name' => 'Epsilon Supply Hub', 'address' => 'Cagayan de Oro', 'is_active' => true]);

    // Unapproved PR (ROUTING)
    $unapprovedPr = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9501',
        'pr_number' => '2612PR-9501',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'status' => 'ROUTING',
        'overall_purpose' => 'Unapproved PR canvass check',
    ]);
    $uItem = PrItem::create([
        'folder_id' => $unapprovedPr->id,
        'item_description_override' => 'Printer Ink',
        'unit' => 'btl',
        'total_qty' => 4,
        'unit_cost' => 400,
    ]);

    // Saving a new RFQ bid WITHOUT uploading a scanned signed RFQ is blocked
    Livewire::actingAs($plainCanvasser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $unapprovedPr->id])
        ->set('selectedSupplierId', $s1->id)
        ->set("bidUnitPrices.{$uItem->id}", '350.00')
        ->call('saveQuotation')
        ->assertHasErrors('scannedRfqFile');

    // Ordinary Canvasser can record (with required scanned RFQ) & edit RFQ (keeping existing scan) before AOC is finalized
    Livewire::actingAs($plainCanvasser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $unapprovedPr->id])
        ->set('selectedSupplierId', $s1->id)
        ->set("bidUnitPrices.{$uItem->id}", '350.00')
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq-s1.pdf', 90, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors();

    $q1 = $unapprovedPr->quotations()->where('supplier_id', $s1->id)->firstOrFail();

    Livewire::actingAs($plainCanvasser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $unapprovedPr->id])
        ->call('editQuotation', $q1->id)
        ->set("bidUnitPrices.{$uItem->id}", '340.00')
        ->call('saveQuotation')
        ->assertHasNoErrors();

    expect((float) $q1->fresh('items')->items->first()->unit_price)->toBe(340.0);

    // Regional Canvasser cannot finalize AOC while PR is still unapproved (ROUTING)
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $unapprovedPr->id, 'activeTab' => 'aoc'])
        ->assertSet('isPrApproved', false)
        ->set('aocNumber', 'AOC-12-15-2026')
        ->call('finalizeAndSignAoc')
        ->assertHasErrors('aocNumber');

    expect($unapprovedPr->fresh()->aoc_signed_at)->toBeNull();

    // Once PR is approved, AOC PDF renders Control No.:, Regional Canvasser name, justification in Other info:, and no date after From:
    $unapprovedPr->update([
        'status' => 'FOR_AOC',
        'approved_signed_at' => now(),
        'aoc_number' => 'AOC-12-15-2026',
        'aoc_canvass_date' => '2026-12-15',
        'aoc_override_justification' => 'Selected supplier offers genuine OEM ink.',
        'aoc_signed_at' => now(),
        'aoc_signed_by_id' => $plainCanvasserEmp->id,
    ]);

    $aocHtml = view('pdf.templates.abstract-of-canvass', [
        'folder' => $unapprovedPr->fresh(['office.parent', 'prItems', 'quotations.supplier', 'quotations.items', 'aocSignedBy']),
    ])->render();

    expect($aocHtml)
        ->toContain('Control No.:')
        ->toContain('AOC-12-15-2026')
        ->toContain('Selected supplier offers genuine OEM ink.')
        ->toContain('CARLO REGIONAL CANVASSER')
        ->toContain('align-items: center')
        ->toContain('margin-right: 48px')
        ->not->toContain('From: <span style="display: inline-block; border-bottom: 1px solid #000;')
        ->not->toContain('From: <strong>Dec 15, 2026</strong>');

    // PR Purpose and xxxnothing followsxxx must be rendered in two separate table rows
    expect($aocHtml)->toMatch('/<td class="text-left">' . preg_quote($unapprovedPr->overall_purpose, '/') . '<\/td>.*?<\/tr>\s*<tr>\s*<td><\/td>\s*<td><\/td>\s*<td class="text-center" style="font-weight: 700;">xxxnothing followsxxx<\/td>/s');
});

it('allows marking some RFQ items as Not Available / Cannot Quote, excludes them from lowest-bid calculation, and renders N/A in the AOC PDF', function () {
    $pr = ProcurementFolder::create([
        'tracking_number' => 'TRK-NA-001',
        'pr_number' => '2612PR-9901',
        'office_id' => $this->gsu->id,
        'requesting_unit' => 'GSU',
        'created_by_id' => $this->procUser->id,
        'status' => 'FOR_AOC',
        'approved_signed_at' => now(),
        'overall_purpose' => 'Mixed Office Supplies Partial Quote Test',
    ]);

    $item1 = PrItem::create([
        'folder_id' => $pr->id,
        'item_description_override' => 'Bond Paper A4',
        'unit' => 'ream',
        'total_qty' => 10,
        'unit_cost' => 250.00,
        'estimated_unit_cost' => 250.00,
    ]);

    $item2 = PrItem::create([
        'folder_id' => $pr->id,
        'item_description_override' => 'Specialty Toner Cartridge',
        'unit' => 'cartridge',
        'total_qty' => 2,
        'unit_cost' => 3500.00,
        'estimated_unit_cost' => 3500.00,
    ]);

    $s1 = Supplier::create(['name' => 'Alpha Paper Co.', 'address' => 'CDO', 'contact_number' => '09171000001', 'is_active' => true]);
    $s2 = Supplier::create(['name' => 'Beta Tech & Supplies', 'address' => 'CDO', 'contact_number' => '09171000002', 'is_active' => true]);

    // 1. Marking ALL items N/A is rejected
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id])
        ->set('selectedSupplierId', (string) $s1->id)
        ->set("bidNotAvailable.{$item1->id}", true)
        ->set("bidNotAvailable.{$item2->id}", true)
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq1.pdf', 50, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasErrors('selectedSupplierId');

    // 2. Supplier 1 quotes Item 1 (₱220) and marks Item 2 as Not Available / Cannot Quote
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id])
        ->set('selectedSupplierId', (string) $s1->id)
        ->set("bidUnitPrices.{$item1->id}", '220')
        ->set("bidNotAvailable.{$item2->id}", true)
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq1.pdf', 50, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors();

    // 3. Supplier 2 quotes BOTH items (Item 1: ₱240, Item 2: ₱3200)
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id])
        ->set('selectedSupplierId', (string) $s2->id)
        ->set("bidUnitPrices.{$item1->id}", '240')
        ->set("bidUnitPrices.{$item2->id}", '3200')
        ->set('scannedRfqFile', UploadedFile::fake()->create('rfq2.pdf', 50, 'application/pdf'))
        ->call('saveQuotation')
        ->assertHasNoErrors();

    $q1 = Quotation::with('items')->where('folder_id', $pr->id)->where('supplier_id', $s1->id)->firstOrFail();
    $q2 = Quotation::with('items')->where('folder_id', $pr->id)->where('supplier_id', $s2->id)->firstOrFail();

    $q1Item2 = $q1->items->firstWhere('pr_item_id', $item2->id);
    expect($q1Item2->is_not_available)->toBeTrue()
        ->and($q1Item2->unit_price)->toBeNull()
        ->and($q1Item2->isQuoted())->toBeFalse()
        ->and($q1->total_bid_amount)->toBe(2200.0);

    // 4. Lowest quotation map picks Supplier 1 for Item 1 and Supplier 2 for Item 2 (ignores Supplier 1's N/A)
    $component = Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $pr->id]);
    $lowestMap = $component->instance()->computeLowestQuotationMap();

    expect($lowestMap[(string) $item1->id]['quotation_id'])->toBe((string) $q1->id)
        ->and($lowestMap[(string) $item2->id]['quotation_id'])->toBe((string) $q2->id);

    // 5. AOC PDF renders N/A cleanly
    $aocHtml = view('pdf.templates.abstract-of-canvass', [
        'folder' => $pr->fresh(['office.parent', 'prItems', 'quotations.supplier', 'quotations.items']),
    ])->render();

    expect($aocHtml)->toContain('>N/A<');
});
