<?php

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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Admin']);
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
    $this->adminUser->assignRole('Admin');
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
            ->toContain('data:font/ttf;base64,')
            ->not->toContain("font-family: 'Courier New'");
    }
});

it('renders Received Transmittals Log and Transmittals Forwarded to Budget Officer as right-side lists with print actions', function () {
    $receivedTrm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-8801',
        'stage' => 'GSU_TO_CU',
        'from_office' => 'General Services Unit (GSU)',
        'to_office' => 'Comptrollership Unit (CU Admin Officer)',
        'forwarded_by_id' => $this->gsuHead->id,
        'forwarded_at' => now()->subHour(),
        'received_by_id' => $this->adminEmp->id,
        'received_at' => now(),
        'status' => 'RECEIVED',
    ]);
    $receivedTrm->load(['forwardedBy', 'receivedBy', 'folders']);

    $forwardedTrm = Transmittal::create([
        'transmittal_number' => 'TRM-2026-8802',
        'stage' => 'CU_TO_BUDGET',
        'from_office' => 'Comptrollership Unit (CU Admin Officer)',
        'to_office' => 'Budget Officer',
        'forwarded_by_id' => $this->adminEmp->id,
        'forwarded_at' => now(),
        'status' => 'IN_TRANSIT',
    ]);
    $forwardedTrm->load(['forwardedBy', 'folders']);

    $incomingHtml = view('livewire.procurement.partials.cu-incoming-transmittals', [
        'incomingTransmittals' => collect(),
        'receivedTransmittals' => collect([$receivedTrm]),
    ])->render();

    $forwardHtml = view('livewire.procurement.partials.cu-forward-budget', [
        'offices' => collect(),
        'stampedFolders' => collect(),
        'selectedForBudget' => [],
        'budgetTransmittals' => collect([$forwardedTrm]),
    ])->render();

    expect($incomingHtml)
        ->toContain('xl:grid-cols-12')
        ->toContain('xl:col-span-4')
        ->toContain('Received Transmittals Log')
        ->toContain('TRM-2026-8801')
        ->toContain(route('procurement.transmittal.pdf', $receivedTrm->id))
        ->and($forwardHtml)
        ->toContain('xl:grid-cols-12')
        ->toContain('xl:col-span-4')
        ->toContain('Transmittals Forwarded to Budget Officer')
        ->toContain('TRM-2026-8802')
        ->toContain(route('procurement.transmittal.pdf', $forwardedTrm->id));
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
