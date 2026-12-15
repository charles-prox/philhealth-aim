<?php

use App\Livewire\Procurement\CuProcessorDesk;
use App\Livewire\Procurement\TransmittalsPortal;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\SignatoryRegistry;
use App\Models\Transmittal;
use App\Models\User;
use App\Services\ProcurementPdfService;
use App\Services\SignatoryService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'System Admin']);
    Role::firstOrCreate(['name' => 'Procurement Officer']);

    $this->orvp = Office::create([
        'name' => 'Office of the Regional Vice President',
        'acronym' => 'ORVP',
        'type' => 'DIVISION',
        'address' => '8F Gateway Tower 2, Limketkai Center, C.M. Recto Avenue',
        'city_address' => 'Cagayan de Oro City',
        'province' => 'Misamis Oriental',
    ]);

    $this->fod = Office::create([
        'name' => 'Field Operations Division',
        'acronym' => 'FOD',
        'type' => 'DIVISION',
        'parent_id' => $this->orvp->id,
    ]);

    $this->gsu = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
        'parent_id' => $this->orvp->id,
    ]);

    $this->lhioBuk = Office::create([
        'name' => 'Bukidnon Local Health Insurance Office',
        'acronym' => 'LHIO-BUK',
        'type' => 'SECTION',
        'parent_id' => $this->fod->id,
    ]);

    $this->pbcUnderBuk = Office::create([
        'name' => 'PBC Malaybalay Sub-Unit',
        'acronym' => 'PBC-MAL',
        'type' => 'UNIT',
        'parent_id' => $this->lhioBuk->id,
    ]);

    $this->adminEmp = Employee::create([
        'id' => 501,
        'emp_number' => 'EMP-501',
        'fullname' => 'Admin Officer',
        'designation' => 'Systems Admin',
        'employment_status' => 'PERMANENT',
        'office_division' => 'ORVP',
    ]);

    $this->roCanvasser = Employee::create([
        'id' => 502,
        'emp_number' => 'EMP-502',
        'fullname' => 'Maria Regional Canvasser',
        'designation' => 'Procurement Assistant',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->lhioCanvasser = Employee::create([
        'id' => 503,
        'emp_number' => 'EMP-503',
        'fullname' => 'Juan Bukidnon Canvasser',
        'designation' => 'Admin Aide VI',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-BUK',
    ]);

    $this->lhioHead = Employee::create([
        'id' => 504,
        'emp_number' => 'EMP-504',
        'fullname' => 'Elena Bukidnon Chief',
        'designation' => 'Chief Social Insurance Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-BUK',
    ]);

    $this->gsuHead = Employee::create([
        'id' => 505,
        'emp_number' => 'EMP-505',
        'fullname' => 'Carlos GSU Head',
        'designation' => 'Supervising Administrative Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    $this->adminUser = User::factory()->create([
        'employee_id' => $this->adminEmp->id,
        'office_id' => $this->orvp->id,
    ]);
    $this->adminUser->assignRole('System Admin');
});

it('removes the redundant Transmittals (to CU) tab from GSU Procurement Desk', function () {
    $this->actingAs($this->adminUser);

    Volt::test('procurement.gsu-master-desk')
        ->assertSee('Procurement Registry')
        ->assertSee('GSU Inbox')
        ->assertDontSee('Transmittals (to CU)');

    // Visiting with stale ?tab=transmittals gracefully falls back to registry
    Volt::withQueryParams(['tab' => 'transmittals'])
        ->test('procurement.gsu-master-desk')
        ->assertSet('activeTab', 'registry')
        ->assertDontSee('Transmittals (to CU)');
});

it('places GSU Verification Reminders before the SVP Document Checklist in GSU Inbox Review', function () {
    $this->actingAs($this->adminUser);

    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8801',
        'status' => 'SUBMITTED_TO_GSU',
        'office_id' => $this->gsu->id,
        'requesting_unit' => $this->gsu->name,
        'procurement_category' => 'Office Supplies',
        'overall_purpose' => 'Quarterly office supplies',
        'created_by_id' => $this->adminUser->id,
        'requested_by_id' => $this->adminEmp->id,
        'gsu_received_at' => now(),
        'gsu_received_by_id' => $this->adminEmp->id,
    ]);

    $html = Volt::test('procurement.gsu-inbox-review', ['folderId' => $folder->id])->html();

    $remindersPos = strpos($html, 'GSU Verification Reminders');
    $checklistPos = strpos($html, 'Document Checklist');

    expect($remindersPos)->not->toBeFalse()
        ->and($checklistPos)->not->toBeFalse()
        ->and($remindersPos)->toBeLessThan($checklistPos);
});

it('manages Official Canvassers and Office Addresses on Authorized Signatories without polluting Approving Officers', function () {
    $roSlot = SignatoryRegistry::firstOrCreate(
        [
            'position_code' => 'OFFICIAL_CANVASSER',
            'office_id' => null,
        ],
        [
            'position_title' => 'Official Canvasser — PhilHealth Regional Office X',
            'active_holder' => 'PRIMARY',
        ]
    );

    $lhioSlot = SignatoryRegistry::firstOrCreate(
        [
            'position_code' => 'OFFICIAL_CANVASSER',
            'office_id' => $this->lhioBuk->id,
        ],
        [
            'position_title' => 'Official Canvasser — Bukidnon Local Health Insurance Office',
            'active_holder' => 'PRIMARY',
        ]
    );

    SignatoryRegistry::create([
        'position_code' => 'SECTION_HEAD',
        'position_title' => 'Head — Bukidnon Local Health Insurance Office',
        'office_id' => $this->lhioBuk->id,
        'primary_employee_id' => $this->lhioHead->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'UNIT_HEAD',
        'position_title' => 'Head — General Services Unit',
        'office_id' => $this->gsu->id,
        'primary_employee_id' => $this->gsuHead->id,
        'active_holder' => 'PRIMARY',
    ]);

    $this->actingAs($this->adminUser);

    // Assign Regional Office & LHIO Official Canvassers via Authorized Signatories UI
    Volt::test('admin.signatory-switchboard')
        ->assertSee('Official Canvassers (RFQ)')
        ->call('openEdit', $roSlot->id)
        ->set('primaryEmployeeId', $this->roCanvasser->id)
        ->call('saveSlot')
        ->call('openEdit', $lhioSlot->id)
        ->set('primaryEmployeeId', $this->lhioCanvasser->id)
        ->call('saveSlot')
        ->set('activeTab', 'addresses')
        ->assertSee('Office Addresses — PhilHealth Regional Office X & LHIOs')
        ->call('openAddressEdit', $this->lhioBuk->id)
        ->set('officeAddress', 'Fortich Street, Barangay 9')
        ->set('officeCityAddress', 'Malaybalay City')
        ->set('officeProvince', 'Bukidnon')
        ->call('saveOfficeAddress')
        ->assertSee('Fortich Street, Barangay 9')
        ->assertSee('Malaybalay City');

    // Verify resolvers: LHIO & PBC under LHIO resolve LHIO canvasser/address; Regional Unit resolves RO canvasser/address
    expect(SignatoryService::getOfficialCanvasserForOffice($this->lhioBuk->fresh())?->id)->toBe($this->lhioCanvasser->id)
        ->and(SignatoryService::getOfficialCanvasserForOffice($this->pbcUnderBuk->fresh())?->id)->toBe($this->lhioCanvasser->id)
        ->and(SignatoryService::getOfficialCanvasserForOffice($this->gsu->fresh())?->id)->toBe($this->roCanvasser->id)
        ->and($this->lhioBuk->fresh()->resolveAddressParts()['address'])->toBe('Fortich Street, Barangay 9')
        ->and($this->pbcUnderBuk->fresh()->resolveAddressParts()['city_address'])->toBe('Malaybalay City')
        ->and($this->gsu->fresh()->resolveAddressParts()['city_address'])->toBe('Cagayan de Oro City');

    // Critical guard: Official Canvassers must NOT be treated as Approving Officers or Approval Desk signatories
    $validApprovers = SignatoryService::getValidApproverIds();
    expect($validApprovers)->toContain($this->lhioHead->id)
        ->and($validApprovers)->not->toContain($this->lhioCanvasser->id)
        ->and($validApprovers)->not->toContain($this->roCanvasser->id)
        ->and(SignatoryRegistry::isEmployeeSignatory($this->lhioCanvasser->id))->toBeFalse()
        ->and(SignatoryRegistry::isEmployeeSignatory($this->lhioHead->id))->toBeTrue();
});

it('renders the official RFQ template with office address, canvasser, office head, and generates SYSTEM_RFQ alongside PR', function () {
    $this->lhioBuk->update([
        'address' => 'Fortich Street, Barangay 9',
        'city_address' => 'Malaybalay City',
        'province' => 'Bukidnon',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'OFFICIAL_CANVASSER',
        'position_title' => 'Official Canvasser — Bukidnon Local Health Insurance Office',
        'office_id' => $this->lhioBuk->id,
        'primary_employee_id' => $this->lhioCanvasser->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'SECTION_HEAD',
        'position_title' => 'Head — Bukidnon Local Health Insurance Office',
        'office_id' => $this->lhioBuk->id,
        'primary_employee_id' => $this->lhioHead->id,
        'active_holder' => 'PRIMARY',
    ]);

    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9901',
        'pr_number' => '2612PR-099',
        'status' => 'DRAFT',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => $this->lhioBuk->name,
        'overall_purpose' => 'Procurement of office printers for LHIO Bukidnon frontlines',
        'created_by_id' => $this->adminUser->id,
        'requested_by_id' => $this->adminEmp->id,
    ]);

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'All-in-One Ink Tank Printer',
        'unit' => 'unit',
        'total_qty' => 3,
        'estimated_unit_cost' => 14500,
    ]);

    $folder->load(['office.parent', 'prItems']);

    // Verify RFQ template content matches official PhilHealth Region X layout
    $renderedRfq = view('pdf.templates.request-for-quotation', compact('folder'))->render();
    expect($renderedRfq)
        ->toContain('REQUEST FOR QUOTATION')
        ->toContain('Bukidnon Local Health Insurance Office')
        ->toContain('2612PR-099')
        ->toContain('General Conditions:')
        ->toContain('G-EPS website')
        ->toContain('JUAN BUKIDNON CANVASSER')
        ->toContain('Official Canvasser')
        ->toContain('ELENA BUKIDNON CHIEF')
        ->toContain('Chief Social Insurance Officer')
        ->toContain('Fortich Street, Barangay 9')
        ->toContain('Malaybalay City, Bukidnon')
        ->toContain('All-in-One Ink Tank Printer')
        ->toContain('Procurement of office printers for LHIO Bukidnon frontlines')
        ->toContain('Tax Identification Number');

    // Verify ProcurementPdfService compiles SYSTEM_RFQ together with SYSTEM_PR, SYSTEM_COVER_LETTER, SYSTEM_ABC
    Storage::fake('secure_procurement');
    Pdf::fake();

    $this->actingAs($this->adminUser);
    app(ProcurementPdfService::class)->compileCoreComplianceTemplates($folder, "PR_{$folder->id}");

    $types = $folder->attachments()->pluck('attachment_type')->all();
    expect($types)
        ->toContain('SYSTEM_PR')
        ->toContain('SYSTEM_COVER_LETTER')
        ->toContain('SYSTEM_ABC')
        ->toContain('SYSTEM_RFQ');

    $rfqAttachment = $folder->attachments()->where('attachment_type', 'SYSTEM_RFQ')->first();
    expect($rfqAttachment->original_name)->toBe('RFQ_2612PR-099.pdf');
});

it('uses accurate concise status labels including For GSU Head Review', function () {
    $expected = [
        'DRAFT' => 'Draft',
        'CREATOR_SIGNED' => 'For Transmittal (Recommender)',
        'RECOMMENDED_SIGNED' => 'For Transmittal (GSU)',
        'SUBMITTED_TO_GSU' => 'For GSU Head Review',
        'READY_FOR_TRANSMITTAL' => 'For Transmittal (CU)',
        'FOR_CU_RECEIVING' => 'For CU Admin Receipt',
        'CU_PROCESSING' => 'For CU Admin Stamping',
        'CU_STAMPED' => 'For Transmittal (Budget)',
        'BUDGET_SIGNED' => 'For Transmittal (Approver)',
        'APPROVED' => 'Approved PR',
    ];

    foreach ($expected as $status => $label) {
        $folder = new ProcurementFolder(['status' => $status]);
        expect($folder->status_label)->toBe($label);
    }
});

it('defaults Requested By to the office Admin Designate and allows printing RFQ anytime after submission', function () {
    Role::firstOrCreate(['name' => 'Admin Designate']);

    $designateEmp = Employee::create([
        'id' => 506,
        'emp_number' => 'EMP-506',
        'fullname' => 'Nora Admin Designate',
        'designation' => 'Admin Assistant II',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-BUK',
    ]);

    $designateUser = User::factory()->create([
        'employee_id' => $designateEmp->id,
        'office_id' => $this->lhioBuk->id,
    ]);
    $designateUser->assignRole('Admin Designate');

    // Even when another officer in the same office creates a PR, default Requested By resolves to the office's Admin Designate
    expect(SignatoryService::getDefaultRequesterForOffice($this->lhioBuk, $this->lhioHead))
        ->toBe($designateEmp->id);

    // RFQ print route: blocked on DRAFT, allowed immediately after creator submits (CREATOR_SIGNED)
    $draftFolder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9950',
        'status' => 'DRAFT',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => $this->lhioBuk->name,
        'overall_purpose' => 'Draft RFQ check',
        'created_by_id' => $designateUser->id,
        'requested_by_id' => $designateEmp->id,
    ]);

    $this->actingAs($designateUser)
        ->get(route('procurement.rfq.pdf', $draftFolder->id))
        ->assertForbidden();

    $draftFolder->update(['status' => 'CREATOR_SIGNED', 'requested_signed_at' => now()]);

    $this->actingAs($designateUser)
        ->get(route('procurement.rfq.pdf', $draftFolder->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('uses reusable x-form-select components with zero raw native select tags in Blade views and renames Signatories & Offices page', function () {
    $bladeFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    $offenders = [];

    foreach ($bladeFiles as $file) {
        if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
            $contents = file_get_contents($file->getPathname());
            if (preg_match('/<select\b/i', $contents)) {
                $offenders[] = str_replace(base_path() . '/', '', $file->getPathname());
            }
        }
    }

    expect($offenders)->toBeEmpty();

    $this->actingAs($this->adminUser);
    Volt::test('admin.signatory-switchboard')
        ->assertSee('Signatories & Offices')
        ->assertDontSee('Authorized Signatories</h1>', false);
});

it('blocks Budget Officer from signing an unstamped PR that has not been stamped by a CU Admin Officer', function () {
    Role::firstOrCreate(['name' => 'Budget Officer']);
    Role::firstOrCreate(['name' => 'CU Admin Officer']);

    $budgetEmp = Employee::create([
        'id' => 507,
        'emp_number' => 'EMP-507',
        'fullname' => 'Elena Budget Officer',
        'designation' => 'Fiscal Examiner A',
        'employment_status' => 'PERMANENT',
        'office_division' => 'ORVP',
    ]);

    $budgetUser = User::factory()->create([
        'employee_id' => $budgetEmp->id,
        'office_id' => $this->orvp->id,
    ]);
    $budgetUser->assignRole('Budget Officer');

    SignatoryRegistry::create([
        'position_code' => 'BUDGET_OFFICER',
        'position_title' => 'Budget Officer',
        'primary_employee_id' => $budgetEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    $unstampedFolder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9960',
        'pr_number' => '2612PR-960',
        'status' => 'ROUTING',
        'office_id' => $this->gsu->id,
        'requesting_unit' => $this->gsu->name,
        'overall_purpose' => 'Unstamped budget guard check',
        'created_by_id' => $this->adminUser->id,
        'requested_by_id' => $this->adminEmp->id,
        'recommended_by_id' => $this->gsuHead->id,
        'recommended_signed_at' => now(),
        'cu_stamped_at' => null,
    ]);

    expect(fn () => $unstampedFolder->applySignature($budgetEmp->id))
        ->toThrow(RuntimeException::class, 'must be stamped with account codes by a CU Admin Officer');

    $task = ApprovalTask::where('document_id', $unstampedFolder->id)
        ->where('target_employee_id', $budgetEmp->id)
        ->firstOrFail();

    $task->update(['received_at' => now(), 'received_by_id' => $budgetEmp->id, 'viewed_at' => now()]);

    $this->actingAs($budgetUser);
    Volt::test('admin.document-review-workspace', ['taskId' => $task->id])
        ->assertSee('CU Admin Officer Stamp Required First')
        ->set('budgetConfirmed', true)
        ->call('executeApprovalSignature')
        ->assertHasErrors('budgetConfirmed');

    expect($unstampedFolder->fresh()->budget_signed_at)->toBeNull();
});

it('embeds base64 Gelasio font consistently across all generated PDF templates', function () {
    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9970',
        'pr_number' => '2612PR-970',
        'status' => 'SUBMITTED_TO_GSU',
        'office_id' => $this->gsu->id,
        'requesting_unit' => $this->gsu->name,
        'overall_purpose' => 'Font consistency verification',
        'created_by_id' => $this->adminUser->id,
        'requested_by_id' => $this->adminEmp->id,
    ]);

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Bond Paper A4',
        'unit' => 'ream',
        'total_qty' => 5,
        'estimated_unit_cost' => 250,
    ]);

    $folder->load(['office.parent', 'prItems', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'cuStampedBy', 'budgetSignedBy']);

    $transmittal = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9970',
        'stage' => 'GSU_TO_CU',
        'from_office' => 'General Services Unit (GSU)',
        'to_office' => 'Comptrollership Unit (CU Admin Officer)',
        'forwarded_by_id' => $this->adminEmp->id,
        'forwarded_at' => now(),
        'status' => 'IN_TRANSIT',
    ]);
    $transmittal->load(['forwardedBy', 'receivedBy', 'toEmployee', 'folders']);

    foreach ([
        view('pdf.templates.purchase-request', compact('folder'))->render(),
        view('pdf.templates.cover-letter', compact('folder'))->render(),
        view('pdf.templates.approved-budget-contract', compact('folder'))->render(),
        view('pdf.templates.request-for-quotation', compact('folder'))->render(),
        view('pdf.templates.transmittal', compact('transmittal'))->render(),
    ] as $html) {
        expect($html)
            ->toContain("font-family: 'Gelasio'")
            ->toContain('data:font/ttf;base64,');
    }
});

it('restricts CU Admin Officer Desk strictly to CU Admin Officer and matches Approval Desk layout without transmittal tabs', function () {
    Role::firstOrCreate(['name' => 'CU Admin Officer']);
    Role::firstOrCreate(['name' => 'Budget Officer']);

    $cuEmp = Employee::create([
        'id' => 520,
        'emp_number' => 'EMP-520',
        'fullname' => 'CU Processor',
        'designation' => 'Administrative Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);
    $cuUser = User::factory()->create([
        'name' => 'CU Processor',
        'employee_id' => $cuEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $cuUser->assignRole('CU Admin Officer');

    $otherEmp = Employee::create([
        'id' => 521,
        'emp_number' => 'EMP-521',
        'fullname' => 'Non-CU Officer',
        'designation' => 'Procurement Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $otherUser = User::factory()->create([
        'name' => 'Non-CU Officer',
        'employee_id' => $otherEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $otherUser->assignRole('Procurement Officer');

    // Admin and other roles cannot view CU Admin Officer Desk
    $this->actingAs($this->adminUser)
        ->get(route('procurement.cu-desk'))
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->get(route('procurement.cu-desk'))
        ->assertForbidden();

    // Seed PRs in FOR_CU_RECEIVING, CU_PROCESSING, and CU_STAMPED states
    $pendingReceipt = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8811',
        'pr_number' => '2612PR-8811',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'status' => 'FOR_CU_RECEIVING',
        'overall_purpose' => 'Awaiting transmittal receipt',
    ]);

    $readyToStamp = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8812',
        'pr_number' => '2612PR-8812',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'status' => 'CU_PROCESSING',
        'cu_received_at' => now(),
        'cu_received_by_id' => $cuEmp->id,
        'overall_purpose' => 'Ready for CU check and stamp',
    ]);

    $stampedHistory = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-8813',
        'pr_number' => '2612PR-8813',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'status' => 'CU_STAMPED',
        'cu_received_at' => now()->subHour(),
        'cu_received_by_id' => $cuEmp->id,
        'cu_stamped_at' => now()->subMinutes(10),
        'cu_stamped_by_id' => $cuEmp->id,
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001 - Office Supplies',
        'budget_ppa_code' => 'PPA-88',
        'overall_purpose' => 'Already stamped PR',
    ]);

    // CU Admin Officer sees Approval Desk-aligned layout without Incoming Transmittals or Forward to Budget Officer tabs
    $this->actingAs($cuUser)
        ->get(route('procurement.cu-desk'))
        ->assertOk()
        ->assertSee('Documents for Your Check & Stamp')
        ->assertSee('Pending Stamping')
        ->assertSee('Action History')
        ->assertDontSee('Incoming Transmittals')
        ->assertDontSee('Forward to Budget Officer')
        ->assertSee('2612PR-8811')
        ->assertSee('Pending Receipt')
        ->assertSee('Receive on Transmittals Page First')
        ->assertSee('2612PR-8812')
        ->assertSee('Check & Stamp PR');

    // Switching to Action History shows previously stamped PRs
    Livewire::actingAs($cuUser)
        ->test(CuProcessorDesk::class)
        ->set('activeTab', 'HISTORY')
        ->assertSee('2612PR-8813')
        ->assertSee('CU → Budget')
        ->assertSee('PR — For Transmittal to Budget Officer');
});

it('renders personal and office-focused dashboards distinct from the Admin dashboard for Officers and Admin Designates', function () {
    Role::firstOrCreate(['name' => 'Procurement Officer']);
    Role::firstOrCreate(['name' => 'Admin Designate']);

    $officerEmp = Employee::create([
        'id' => 508,
        'emp_number' => 'EMP-508',
        'fullname' => 'Marco GSU Officer',
        'designation' => 'Procurement Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $officerUser = User::factory()->create([
        'name' => 'Marco GSU Officer',
        'employee_id' => $officerEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $officerUser->assignRole('Procurement Officer');

    $designateEmp = Employee::create([
        'id' => 509,
        'emp_number' => 'EMP-509',
        'fullname' => 'Liza LHIO Designate',
        'designation' => 'Admin Designate',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-BUK',
    ]);
    $designateUser = User::factory()->create([
        'name' => 'Liza LHIO Designate',
        'employee_id' => $designateEmp->id,
        'office_id' => $this->lhioBuk->id,
        'is_active' => true,
    ]);
    $designateUser->assignRole('Admin Designate');

    // Admin sees Region X executive dashboard
    $this->actingAs($this->adminUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Region X Administration')
        ->assertSee('COB Balance')
        ->assertDontSee('My Pending Action Queue');

    // Officer sees personal review queue and per-office requests
    $this->actingAs($officerUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('My Pending Action Queue')
        ->assertSee('My Office Requests')
        ->assertSee('My Officer Desk')
        ->assertDontSee('COB Balance');

    // Admin Designate sees personal drafts, office requests, and Admin Designate workspace
    $this->actingAs($designateUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Admin Designate Workspace')
        ->assertSee('My Draft PRs')
        ->assertSee('Office Purchase Requests')
        ->assertSee('My Office Workspace')
        ->assertDontSee('COB Balance');
});

it('keeps ROUTING status_label concise and exposes current signatory in status_subtext', function () {
    $officer = Employee::create([
        'id' => 510,
        'emp_number' => 'EMP-510',
        'fullname' => 'ALIAH B. ASUM',
        'designation' => 'Fiscal Examiner A',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);

    $recommending = new ProcurementFolder([
        'status' => 'ROUTING',
        'current_signatory_id' => $officer->id,
    ]);
    $recommending->setRelation('currentSignatory', $officer);

    expect($recommending->status_label)->toBe('For Recommending Review')
        ->and($recommending->status_subtext)->toBe('ALIAH B. ASUM · Comptrollership Unit');

    $budget = new ProcurementFolder([
        'status' => 'ROUTING',
        'recommended_signed_at' => now(),
        'current_signatory_id' => $officer->id,
    ]);
    $budget->setRelation('currentSignatory', $officer);

    expect($budget->status_label)->toBe('For Budget Officer Sign')
        ->and($budget->status_subtext)->toBe('ALIAH B. ASUM · Budget Unit');

    $final = new ProcurementFolder([
        'status' => 'ROUTING',
        'recommended_signed_at' => now(),
        'budget_signed_at' => now(),
        'current_signatory_id' => $officer->id,
    ]);
    $final->setRelation('currentSignatory', $officer);

    expect($final->status_label)->toBe('For Final Approval')
        ->and($final->status_subtext)->toBe('ALIAH B. ASUM · Comptrollership Unit');
});

it('renders cleaned comptrollership stamp and 12-hour DIGITALLY SIGNED format without seconds across PR, ABC, and Cover Letter templates', function () {
    $cuEmp = Employee::create([
        'id' => 511,
        'emp_number' => 'EMP-511',
        'fullname' => 'MARLON JAN B. BALABA',
        'designation' => 'Administrative Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);
    $budgetEmp = Employee::create([
        'id' => 512,
        'emp_number' => 'EMP-512',
        'fullname' => 'ALIAH B. ASUM',
        'designation' => 'Fiscal Examiner A',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);
    $reqEmp = Employee::create([
        'id' => 513,
        'emp_number' => 'EMP-513',
        'fullname' => 'JUAN DELA CRUZ',
        'designation' => 'LHIO Chief',
        'employment_status' => 'PERMANENT',
        'office_division' => 'LHIO-BUK',
    ]);

    $signedAt = Carbon::create(2026, 12, 11, 14, 35, 42, 'Asia/Manila');

    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9901',
        'pr_number' => '2612PR-9901',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'requested_by_id' => $reqEmp->id,
        'requested_by_designation' => 'LHIO Chief',
        'requested_signed_at' => $signedAt,
        'recommended_by_id' => $reqEmp->id,
        'recommended_by_designation' => 'OIC, MSD',
        'recommended_signed_at' => $signedAt,
        'approved_by_id' => $reqEmp->id,
        'approved_by_designation' => 'Regional Vice President',
        'approved_signed_at' => $signedAt,
        'cu_stamped_at' => $signedAt->copy()->subHour(),
        'cu_stamped_by_id' => $cuEmp->id,
        'budget_signed_at' => $signedAt,
        'budget_signed_by_id' => $budgetEmp->id,
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001 - Office Supplies Expenses',
        'budget_ppa_code' => 'PPA-101',
        'budget_remarks' => 'Verified funded',
        'status' => 'BUDGET_SIGNED',
        'overall_purpose' => 'Office supplies replenishment',
    ]);
    $folder->load(['office.parent', 'prItems.cobItem', 'requestedBy', 'recommendedBy', 'approvedBy', 'cuStampedBy', 'budgetSignedBy']);

    // Stamped but unsigned PR (pending budget officer)
    $unsignedPr = clone $folder;
    $unsignedPr->budget_signed_at = null;
    $unsignedPr->budget_signed_by_id = null;

    $unsignedHtml = view('pdf.templates.purchase-request', ['folder' => $unsignedPr])->render();
    expect($unsignedHtml)
        ->toContain('5020301001')
        ->not->toContain('Office Supplies Expenses')
        ->not->toContain('Checked &amp; Stamped by CU Admin Officer')
        ->not->toContain('STAMPED BY CU ADMIN OFFICER')
        ->toContain('PENDING BUDGET OFFICER SIGNATURE');

    // Signed PR, ABC, and Cover Letter all use 12-hour time without seconds (Dec 11, 2026 02:35 PM)
    $signedPrHtml = view('pdf.templates.purchase-request', ['folder' => $folder])->render();
    $abcHtml = view('pdf.templates.approved-budget-contract', ['folder' => $folder])->render();
    $coverHtml = view('pdf.templates.cover-letter', ['folder' => $folder])->render();

    foreach ([$signedPrHtml, $abcHtml, $coverHtml] as $docHtml) {
        expect($docHtml)
            ->toContain("font-family: 'Courier New', monospace;")
            ->toContain('DIGITALLY SIGNED')
            ->toContain('Dec 11, 2026 02:35 PM')
            ->not->toContain('2026-12-11 14:35:42');
    }

    // Budget Officer stamp keeps DIGITALLY SIGNED stacked on its own block line above the name
    expect($signedPrHtml)
        ->toMatch('/\.comptrollership-name\s*\{[^}]*display:\s*block;/s')
        ->toMatch('/<div style="margin-bottom:\s*4px;\s*text-align:\s*center;">\s*<div class="comptrollership-digital-sign">/s');
});

it('hides RFQ in officer reviews and Cover Letter after GSU acceptance while keeping files and Print RFQ button', function () {
    $budgetEmp = Employee::create([
        'id' => 514,
        'emp_number' => 'EMP-514',
        'fullname' => 'ALIAH B. ASUM',
        'designation' => 'Fiscal Examiner A',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);
    $budgetUser = User::factory()->create([
        'name' => 'ALIAH B. ASUM',
        'employee_id' => $budgetEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    Role::firstOrCreate(['name' => 'Budget Officer']);
    $budgetUser->assignRole('Budget Officer');

    SignatoryRegistry::create([
        'position_code' => 'BUDGET_OFFICER',
        'position_title' => 'Budget Officer',
        'primary_employee_id' => $budgetEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    $gsuEmp = Employee::create([
        'id' => 515,
        'emp_number' => 'EMP-515',
        'fullname' => 'GSU Verifier',
        'designation' => 'Procurement Officer III',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $gsuUser = User::factory()->create([
        'name' => 'GSU Verifier',
        'employee_id' => $gsuEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $gsuUser->assignRole('Procurement Officer');

    // GSU review folder still shows Cover Letter, but hides RFQ and offers Print RFQ
    $gsuFolder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9910',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'status' => 'SUBMITTED_TO_GSU',
        'gsu_received_at' => now(),
        'overall_purpose' => 'Test GSU visibility',
    ]);
    foreach (['SYSTEM_PR' => 'PR.pdf', 'SYSTEM_COVER_LETTER' => 'Cover.pdf', 'SYSTEM_ABC' => 'ABC.pdf', 'SYSTEM_RFQ' => 'RFQ.pdf'] as $type => $name) {
        $gsuFolder->attachments()->create([
            'attachment_type' => $type,
            'file_path' => "test/{$name}",
            'original_name' => $name,
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by_employee_id' => $gsuEmp->id,
        ]);
    }

    Volt::actingAs($gsuUser)
        ->test('procurement.gsu-inbox-review', ['folderId' => $gsuFolder->id])
        ->assertSee('Purchase Request')
        ->assertSee('Cover Letter')
        ->assertSee('Print RFQ')
        ->assertDontSee('<span>RFQ</span>', false);

    // Budget Officer workspace (post-GSU acceptance) hides both RFQ and Cover Letter, keeps them in DB, and renders Print RFQ
    $budgetFolder = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9911',
        'pr_number' => '2612PR-9911',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'status' => 'ROUTING',
        'recommended_signed_at' => now()->subHour(),
        'gsu_accepted_at' => now()->subMinutes(45),
        'cu_stamped_at' => now()->subMinutes(30),
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001 - Office Supplies',
        'budget_ppa_code' => 'PPA-01',
        'current_signatory_id' => $budgetEmp->id,
        'overall_purpose' => 'Test Budget visibility',
    ]);
    foreach (['SYSTEM_PR' => 'PR.pdf', 'SYSTEM_COVER_LETTER' => 'Cover.pdf', 'SYSTEM_ABC' => 'ABC.pdf', 'SYSTEM_RFQ' => 'RFQ.pdf'] as $type => $name) {
        $budgetFolder->attachments()->create([
            'attachment_type' => $type,
            'file_path' => "test/budget_{$name}",
            'original_name' => $name,
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by_employee_id' => $budgetEmp->id,
        ]);
    }
    $task = ApprovalTask::create([
        'target_employee_id' => $budgetEmp->id,
        'document_type' => ProcurementFolder::class,
        'document_id' => $budgetFolder->id,
        'tracking_number' => '2612PR-9911',
        'document_label' => 'Purchase Request',
        'originating_office' => 'GSU',
        'status' => 'PENDING',
        'received_at' => now(),
    ]);

    Volt::actingAs($budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $task->id])
        ->assertSee('Purchase Request')
        ->assertSee('ABC')
        ->assertDontSee('Print RFQ')
        ->assertDontSee('<span>Cover Letter</span>', false)
        ->assertDontSee('<span>RFQ</span>', false);

    // Print RFQ endpoint is strictly restricted to Creator, Canvasser, and Procurement Officer
    Role::firstOrCreate(['name' => 'Canvasser']);
    $canvasserEmp = Employee::create([
        'id' => 518,
        'emp_number' => 'EMP-518',
        'fullname' => 'Carl Canvasser',
        'designation' => 'Administrative Aide VI',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);
    $canvasserUser = User::factory()->create([
        'name' => 'Carl Canvasser',
        'employee_id' => $canvasserEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    $canvasserUser->assignRole('Canvasser');

    // Budget Officer is forbidden from printing RFQ
    $this->actingAs($budgetUser)
        ->get(route('procurement.rfq.pdf', $budgetFolder->id))
        ->assertForbidden();

    // Creator, Canvasser, and Procurement Officer are allowed
    expect($budgetFolder->canUserPrintRfq($this->adminUser))->toBeTrue()
        ->and($budgetFolder->canUserPrintRfq($canvasserUser))->toBeTrue()
        ->and($budgetFolder->canUserPrintRfq($gsuUser))->toBeTrue()
        ->and($budgetFolder->canUserPrintRfq($budgetUser))->toBeFalse();

    $this->actingAs($gsuUser)
        ->get(route('procurement.rfq.pdf', $budgetFolder->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($budgetFolder->attachments()->where('attachment_type', 'SYSTEM_RFQ')->exists())->toBeTrue()
        ->and($budgetFolder->attachments()->where('attachment_type', 'SYSTEM_COVER_LETTER')->exists())->toBeTrue();
});

it('dispatches sidebar-badges-updated event when receiving transmittals and supports Prev/Next & auto-advance for multiple Budget Officer tasks', function () {
    $budgetEmp = Employee::create([
        'id' => 516,
        'emp_number' => 'EMP-516',
        'fullname' => 'ALIAH B. ASUM',
        'designation' => 'Fiscal Examiner A',
        'employment_status' => 'PERMANENT',
        'office_division' => 'Comptrollership Unit',
    ]);
    $budgetUser = User::factory()->create([
        'name' => 'ALIAH B. ASUM',
        'employee_id' => $budgetEmp->id,
        'office_id' => $this->gsu->id,
        'is_active' => true,
    ]);
    Role::firstOrCreate(['name' => 'Budget Officer']);
    $budgetUser->assignRole('Budget Officer');

    SignatoryRegistry::create([
        'position_code' => 'BUDGET_OFFICER',
        'position_title' => 'Budget Officer',
        'primary_employee_id' => $budgetEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    $approverEmp = Employee::create([
        'id' => 517,
        'emp_number' => 'EMP-517',
        'fullname' => 'DELIO A. ASERON II',
        'designation' => 'Regional Vice President',
        'employment_status' => 'PERMANENT',
        'office_division' => 'ORVP',
    ]);

    $folder1 = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9921',
        'pr_number' => '2612PR-9921',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'approved_by_id' => $approverEmp->id,
        'status' => 'ROUTING',
        'recommended_signed_at' => now()->subHours(2),
        'cu_stamped_at' => now()->subHour(),
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001 - Office Supplies',
        'budget_ppa_code' => 'PPA-01',
        'current_signatory_id' => $budgetEmp->id,
        'overall_purpose' => 'Budget PR 1',
    ]);

    $folder2 = ProcurementFolder::create([
        'tracking_number' => 'TRK-2026-9922',
        'pr_number' => '2612PR-9922',
        'office_id' => $this->lhioBuk->id,
        'requesting_unit' => 'LHIO-BUK',
        'created_by_id' => $this->adminUser->id,
        'approved_by_id' => $approverEmp->id,
        'status' => 'ROUTING',
        'recommended_signed_at' => now()->subHours(2),
        'cu_stamped_at' => now()->subHour(),
        'budget_cob_year' => '2026',
        'budget_code' => '5020301001 - Office Supplies',
        'budget_ppa_code' => 'PPA-02',
        'current_signatory_id' => $budgetEmp->id,
        'overall_purpose' => 'Budget PR 2',
    ]);

    $transmittal = Transmittal::create([
        'transmittal_number' => 'TRM-2026-9920',
        'stage' => 'CU_TO_BUDGET',
        'from_office' => 'Comptrollership Unit',
        'to_office' => 'Budget Officer',
        'to_employee_id' => $budgetEmp->id,
        'forwarded_by_id' => $budgetEmp->id,
        'forwarded_at' => now()->subMinutes(15),
    ]);
    $transmittal->items()->create(['procurement_folder_id' => $folder1->id, 'tracking_number' => $folder1->pr_number]);
    $transmittal->items()->create(['procurement_folder_id' => $folder2->id, 'tracking_number' => $folder2->pr_number]);

    $task1 = ApprovalTask::where('document_id', $folder1->id)
        ->where('target_employee_id', $budgetEmp->id)
        ->firstOrFail();
    $task1->update(['transmittal_id' => $transmittal->id]);

    $task2 = ApprovalTask::where('document_id', $folder2->id)
        ->where('target_employee_id', $budgetEmp->id)
        ->firstOrFail();
    $task2->update(['transmittal_id' => $transmittal->id]);

    // Receiving transmittal dispatches sidebar-badges-updated in real time
    Livewire::actingAs($budgetUser)
        ->test(TransmittalsPortal::class)
        ->call('openReceiveModal', $transmittal->id)
        ->set('checkedReceiveFolders', [$folder1->id, $folder2->id])
        ->call('confirmReceiveSelected')
        ->assertDispatched('sidebar-badges-updated');

    // Task 1 has Next enabled (to Task 2) and shows 1 / 2
    Volt::actingAs($budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $task1->id])
        ->assertSee('1 / 2')
        ->assertSee("Next Pending Document ({$task2->tracking_number})")
        ->assertDontSee('Previous Pending Document');

    // Task 2 has Previous enabled (to Task 1) and shows 2 / 2
    Volt::actingAs($budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $task2->id])
        ->assertSee('2 / 2')
        ->assertSee("Previous Pending Document ({$task1->tracking_number})")
        ->assertDontSee('Next Pending Document');

    // Signing Task 1 auto-advances via redirect to Task 2
    Volt::actingAs($budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $task1->id])
        ->set('budgetConfirmed', true)
        ->call('executeApprovalSignature')
        ->assertRedirect(route('admin.document-workspace', ['taskId' => $task2->id]));

    // Signing the final Task 2 stays on workspace and bumps pdfRefreshKey + iframe cache-buster immediately
    $folder2->attachments()->create([
        'attachment_type' => 'SYSTEM_PR',
        'file_path' => 'test/pr2.pdf',
        'original_name' => 'PR_2612PR-9922.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'uploaded_by_employee_id' => $budgetEmp->id,
    ]);

    Volt::actingAs($budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $task2->id])
        ->assertSet('pdfRefreshKey', 0)
        ->set('budgetConfirmed', true)
        ->call('executeApprovalSignature')
        ->assertSet('pdfRefreshKey', 1)
        ->assertSee('?v=1-');
});
