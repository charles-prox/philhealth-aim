<?php

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Livewire\Procurement\CuProcessorDesk;
use App\Livewire\Procurement\TransmittalsPortal;
use App\Models\AppHeader;
use App\Models\ApprovalTask;
use App\Models\BudgetYear;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\SignatoryRegistry;
use App\Models\Transmittal;
use App\Models\TransmittalLog;
use App\Models\User;
use App\Notifications\DocumentReadyToForwardNotification;
use App\Notifications\IncomingTransmittalNotification;
use App\Notifications\TransmittalReceivedNotification;
use App\Services\TransmittalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    foreach (['System Admin', 'Admin Designate', 'Procurement Officer', 'CU Admin Officer', 'Budget Officer', 'MSD Head', 'Office Head'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->office = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);

    $makeActor = function (string $name, string $designation, string $role): array {
        $emp = Employee::create([
            'fullname' => $name,
            'designation' => $designation,
            'office_division' => 'GSU',
            'employment_status' => 'PERMANENT',
        ]);

        $user = User::factory()->create([
            'name' => $name,
            'username' => strtolower(str_replace(' ', '.', $name)) . '.' . $emp->id,
            'employee_id' => $emp->id,
            'office_id' => $this->office->id,
            'is_active' => true,
        ]);
        $user->assignRole($role);

        return [$emp, $user];
    };

    [$this->creatorEmp, $this->creatorUser] = $makeActor('Jane Creator', 'Admin Officer I', 'Admin Designate');
    [$this->recEmp, $this->recUser] = $makeActor('Juan Recommending', 'Division Chief', 'Office Head');
    [$this->gsuEmp, $this->gsuUser] = $makeActor('Pedro Procurement', 'Procurement Officer', 'Procurement Officer');
    [$this->cuEmp, $this->cuUser] = $makeActor('Maria CU Admin', 'Comptrollership Admin Officer', 'CU Admin Officer');
    [$this->budgetEmp, $this->budgetUser] = $makeActor('Alia Budget', 'Fiscal Examiner A', 'Budget Officer');
    [$this->approverEmp, $this->approverUser] = $makeActor('Carlos Approver', 'MSD Head', 'MSD Head');

    SignatoryRegistry::create([
        'position_code' => 'DIVISION_CHIEF',
        'position_title' => 'Division Chief',
        'office_id' => $this->office->id,
        'primary_employee_id' => $this->recEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'BUDGET_OFFICER',
        'position_title' => 'Budget Officer',
        'primary_employee_id' => $this->budgetEmp->id,
        'active_holder' => 'PRIMARY',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'MSD_HEAD',
        'position_title' => 'MSD Head',
        'primary_employee_id' => $this->approverEmp->id,
        'active_holder' => 'PRIMARY',
    ]);
});

function createDraftPrFolder(
    Employee $creatorEmp,
    User $creatorUser,
    Employee $recEmp,
    Employee $approverEmp,
    Office $office,
    string $trackingNumber,
    string $purpose
): ProcurementFolder {
    $folder = ProcurementFolder::create([
        'tracking_number' => $trackingNumber,
        'office_id' => $office->id,
        'office_division' => $office->acronym,
        'requesting_unit' => $office->name,
        'overall_purpose' => $purpose,
        'procurement_category' => 'Office Supplies',
        'status' => 'DRAFT',
        'created_by_id' => $creatorUser->id,
        'requested_by_id' => $creatorEmp->id,
        'recommended_by_id' => $recEmp->id,
        'approved_by_id' => $approverEmp->id,
    ]);

    $folder->prItems()->create([
        'item_description_override' => 'Bond Paper A4 80gsm',
        'unit' => 'reams',
        'total_qty' => 20,
        'estimated_unit_cost' => 250.00,
        'estimated_total_cost' => 5000.00,
    ]);

    return $folder->fresh(['prItems', 'attachments']);
}

it('separates signing from transmittal forwarding, enforces receive-first on Transmittals, and logs all handoffs end-to-end', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $folder1 = createDraftPrFolder($this->creatorEmp, $this->creatorUser, $this->recEmp, $this->approverEmp, $this->office, 'TRK-2026-00101', 'Quarterly Office Supplies');
    $folder2 = createDraftPrFolder($this->creatorEmp, $this->creatorUser, $this->recEmp, $this->approverEmp, $this->office, 'TRK-2026-00102', 'Annual Filing Folders');

    // 1A. Creator signs PR #1 & #2 on Review page (SIGNING ONLY — does NOT auto-submit yet)
    $this->actingAs($this->creatorUser);
    Volt::test('procurement.custodian-review', ['folderId' => $folder1->id])
        ->call('submitToGsu')
        ->assertRedirect(route('transmittals.index', ['tab' => 'forward']));

    Volt::test('procurement.custodian-review', ['folderId' => $folder2->id])
        ->call('submitToGsu');

    $folder1->refresh();
    $folder2->refresh();
    expect($folder1->status)->toBe('CREATOR_SIGNED')
        ->and($folder1->requested_signed_at)->not->toBeNull()
        ->and(ApprovalTask::where('document_id', $folder1->id)->count())->toBe(0);

    // 1B. Creator selects BOTH signed PRs on Transmittals -> Forward Documents and creates a bulk Transmittal (2 copies notice)
    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('selectedWorkflowFolders', [$folder1->id, $folder2->id])
        ->set('forwardRemarks', 'For Recommending Officer review')
        ->call('forwardWorkflowSelected')
        ->assertDispatched('open-pdf')
        ->assertSee('Please Print Two (2) Copies');

    $recTransmittal = Transmittal::where('stage', 'CREATOR_TO_RECOMMENDING')->first();
    expect($recTransmittal)->not->toBeNull()
        ->and($recTransmittal->folders()->count())->toBe(2)
        ->and($folder1->fresh()->status)->toBe('ROUTING')
        ->and($folder1->fresh()->current_signatory_id)->toBe($this->recEmp->id);

    // Verify Transmittal PDF template is A4 Portrait, has 2-copy instruction, forwarder below line, and blank receiver name
    $trmHtml = view('pdf.templates.transmittal', ['transmittal' => $recTransmittal->load(['forwardedBy', 'receivedBy', 'folders.office', 'folders.prItems', 'folders.attachments', 'folders.requestedBy', 'folders.cuStampedBy'])])->render();
    expect($trmHtml)
        ->toContain('size: A4 portrait')
        ->toContain('PRINT TWO (2) COPIES')
        ->toContain('Copy 1 for the Receiving Office/Officer')
        ->toContain('Copy 2 for the Forwarding Officer')
        ->toContain('Signature Over Printed Name')
        ->toContain($this->creatorEmp->fullname);

    $recTask1 = ApprovalTask::where('document_id', $folder1->id)->where('target_employee_id', $this->recEmp->id)->where('status', 'PENDING')->first();
    $recTask2 = ApprovalTask::where('document_id', $folder2->id)->where('target_employee_id', $this->recEmp->id)->where('status', 'PENDING')->first();
    expect($recTask1->transmittal_id)->toBe($recTransmittal->id)
        ->and($recTask1->received_at)->toBeNull();

    // 2A. Recommending Officer CANNOT sign PR #1 before receiving it on Transmittals page!
    $this->actingAs($this->recUser);
    Volt::test('admin.unified-approval-desk')
        ->assertSee('Receive on Transmittals Page First');

    Volt::test('admin.document-review-workspace', ['taskId' => $recTask1->id])
        ->assertSee('Receive Transmittal First')
        ->assertSee('Go to Transmittals Page to Receive')
        ->call('executeApprovalSignature');

    expect($folder1->fresh()->recommended_signed_at)->toBeNull();

    // 2B. Interactive partial checklist receipt: receive ONLY PR #1 first -> transmittal becomes PARTIALLY_RECEIVED
    Livewire::test(TransmittalsPortal::class)
        ->call('openReceiveModal', $recTransmittal->id)
        ->set('checkedReceiveFolders', [$folder1->id])
        ->set('receiveRemarks', 'PR #2 not yet delivered')
        ->call('confirmReceiveSelected')
        ->assertDispatched('toast');

    expect($recTransmittal->fresh()->status)->toBe('PARTIALLY_RECEIVED')
        ->and($recTransmittal->fresh()->received_at)->toBeNull()
        ->and($recTask1->fresh()->received_at)->not->toBeNull()
        ->and($recTask2->fresh()->received_at)->toBeNull();

    // Now receive the remaining PR #2 via checklist -> transmittal becomes RECEIVED
    Livewire::test(TransmittalsPortal::class)
        ->call('openReceiveModal', $recTransmittal->id)
        ->set('checkedReceiveFolders', [$folder2->id])
        ->call('confirmReceiveSelected')
        ->assertDispatched('toast');

    expect($recTransmittal->fresh()->status)->toBe('RECEIVED')
        ->and($recTransmittal->fresh()->received_at)->not->toBeNull()
        ->and($recTask2->fresh()->received_at)->not->toBeNull();

    // 2C. Recommending Officer signs both PRs (SIGNING ONLY -> RECOMMENDED_SIGNED)
    // Fluid continuity: signing PR #1 moves directly to next pending document (PR #2)
    Volt::test('admin.document-review-workspace', ['taskId' => $recTask1->id])
        ->assertSet('selectedQueueTaskId', (string) $recTask1->id)
        ->call('executeApprovalSignature')
        ->assertRedirect(route('admin.document-workspace', ['taskId' => $recTask2->id]));

    Volt::test('admin.document-review-workspace', ['taskId' => $recTask2->id])
        ->call('executeApprovalSignature')
        ->assertNoRedirect()
        ->assertSee('Document Signed')
        ->assertSee('Go to Transmittals to Forward');

    expect($folder1->fresh()->status)->toBe('RECOMMENDED_SIGNED')
        ->and($folder2->fresh()->status)->toBe('RECOMMENDED_SIGNED')
        ->and($recTask1->fresh()->status)->toBe('SIGNED');

    // 2D. Recommending Officer bulk-forwards both RECOMMENDED_SIGNED PRs to GSU Procurement via Transmittals
    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('selectedWorkflowFolders', [$folder1->id, $folder2->id])
        ->call('forwardWorkflowSelected')
        ->assertDispatched('open-pdf');

    $gsuIncomingTrm = Transmittal::where('stage', 'RECOMMENDING_TO_GSU')->first();
    expect($gsuIncomingTrm)->not->toBeNull()
        ->and($gsuIncomingTrm->folders()->count())->toBe(2)
        ->and($folder1->fresh()->status)->toBe('SUBMITTED_TO_GSU')
        ->and($folder1->fresh()->gsu_received_at)->toBeNull();

    // 3A. Procurement Officer CANNOT verify checklist BEFORE receiving!
    $this->actingAs($this->gsuUser);
    $service = app(TransmittalService::class);
    $checklist1 = $service->buildAttachmentChecklist($folder1->fresh());
    $allKeys1 = collect($checklist1)->pluck('key')->all();

    Volt::test('procurement.gsu-inbox-review', ['folderId' => $folder1->id])
        ->assertSee('Receive Transmittal First')
        ->assertSee('Go to Transmittals Page to Receive')
        ->set('checkedItems', $allKeys1)
        ->set('prNumber', '2612PR-001')
        ->call('acceptAndRoute')
        ->assertHasErrors('checkedItems');

    // 3B. Procurement Officer receives transmittal on /transmittals -> unlocks both PRs in GSU
    Livewire::test(TransmittalsPortal::class)
        ->call('receiveTransmittal', $gsuIncomingTrm->id);

    expect($folder1->fresh()->gsu_received_at)->not->toBeNull()
        ->and($folder2->fresh()->gsu_received_at)->not->toBeNull();

    // Partial checklist still blocked; full checklist assigns PR Number
    Volt::test('procurement.gsu-inbox-review', ['folderId' => $folder1->id])
        ->set('checkedItems', [$checklist1[0]['key']])
        ->set('prNumber', '2612PR-001')
        ->call('acceptAndRoute')
        ->assertHasErrors('checkedItems');

    // Fluid continuity: verifying PR #1 automatically advances to next pending PR (#2)
    Volt::test('procurement.gsu-inbox-review', ['folderId' => $folder1->id])
        ->assertSet('selectedQueueFolderId', (string) $folder1->id)
        ->set('checkedItems', $allKeys1)
        ->set('prNumber', '2612PR-001')
        ->call('acceptAndRoute')
        ->assertRedirect(route('procurement.gsu.review', ['folderId' => $folder2->id]));

    $allKeys2 = collect($service->buildAttachmentChecklist($folder2->fresh()))->pluck('key')->all();
    Volt::test('procurement.gsu-inbox-review', ['folderId' => $folder2->id])
        ->set('checkedItems', $allKeys2)
        ->set('prNumber', '2612PR-002')
        ->call('acceptAndRoute')
        ->assertNoRedirect()
        ->assertSet('completedState', 'VERIFIED')
        ->assertSee('Go to Transmittals to Forward to CU');

    // 3C. Procurement Officer bulk-forwards both PRs to CU Admin Officer via Transmittals page
    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('selectedWorkflowFolders', [$folder1->id, $folder2->id])
        ->call('forwardWorkflowSelected')
        ->assertDispatched('open-pdf');

    $gsuToCuTrm = Transmittal::where('stage', 'GSU_TO_CU')->first();
    $this->get(route('procurement.transmittal.pdf', $gsuToCuTrm->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    // 4. CU Admin Officer receives transmittal via Transmittals page, stamps both PRs on CU Admin Officer Desk, and forwards to Budget Officer via Transmittals page
    $this->actingAs($this->cuUser);
    Livewire::test(TransmittalsPortal::class)
        ->call('openReceiveModal', $gsuToCuTrm->id)
        ->set('checkedReceiveFolders', [$folder1->id, $folder2->id])
        ->call('confirmReceiveSelected')
        ->assertDispatched('sidebar-badges-updated');

    foreach ([$folder1, $folder2] as $folder) {
        Livewire::test(CuProcessorDesk::class)
            ->call('openStampModal', $folder->id)
            ->set('budgetCobYear', '2026')
            ->set('budgetCode', '5020301000')
            ->set('budgetPpaCode', 'A.XII.f.X.a.01')
            ->set('budgetRemarks', 'Verified against CY 2026 COB')
            ->call('applyCuStamp')
            ->assertSet('showStampModal', false);
    }

    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('selectedWorkflowFolders', [$folder1->id, $folder2->id])
        ->set('forwardRemarks', 'Stamped & verified for Budget Officer signature')
        ->call('forwardWorkflowSelected')
        ->assertDispatched('open-pdf');

    $budgetTransmittal = Transmittal::where('stage', 'CU_TO_BUDGET')->first();
    $budgetTask1 = ApprovalTask::where('document_id', $folder1->id)->where('target_employee_id', $this->budgetEmp->id)->where('status', 'PENDING')->first();

    // 5A. Budget Officer receives transmittal on /transmittals, signs PR #1 (SIGNING ONLY -> BUDGET_SIGNED)
    $this->actingAs($this->budgetUser);
    Livewire::test(TransmittalsPortal::class)
        ->call('receiveTransmittal', $budgetTransmittal->id);

    $budgetTask2 = ApprovalTask::where('document_id', $folder2->id)->where('target_employee_id', $this->budgetEmp->id)->where('status', 'PENDING')->first();

    // Budget Officer sees CU Admin Officer's stamped values in editable inputs, can correct them before confirming, and MUST confirm budget availability before signing
    Volt::test('admin.document-review-workspace', ['taskId' => $budgetTask1->id])
        ->assertSee('Stamped by CU Admin Officer')
        ->assertSet('budgetCobYear', '2026')
        ->assertSet('budgetCode', '5020301000')
        ->assertSet('budgetPpaCode', 'A.XII.f.X.a.01')
        ->call('executeApprovalSignature')
        ->assertHasErrors('budgetConfirmed');

    Volt::test('admin.document-review-workspace', ['taskId' => $budgetTask1->id])
        ->set('budgetCode', '5020301001 - Office Supplies Expenses')
        ->set('budgetPpaCode', 'A.XII.f.X.b.02')
        ->set('budgetRemarks', 'Corrected account code & verified in CY 2026 COB')
        ->set('budgetConfirmed', true)
        ->call('executeApprovalSignature')
        ->assertRedirect(route('admin.document-workspace', ['taskId' => $budgetTask2->id]));

    $freshFolder1 = $folder1->fresh();
    expect($freshFolder1->status)->toBe('BUDGET_SIGNED')
        ->and($freshFolder1->budget_signed_at)->not->toBeNull()
        ->and($freshFolder1->budget_signed_by_id)->toBe($this->budgetEmp->id)
        ->and($freshFolder1->budget_cob_year)->toBe('2026')
        ->and($freshFolder1->budget_code)->toBe('5020301001 - Office Supplies Expenses')
        ->and($freshFolder1->budget_ppa_code)->toBe('A.XII.f.X.b.02')
        ->and($freshFolder1->budget_remarks)->toBe('Corrected account code & verified in CY 2026 COB')
        ->and(ApprovalTask::where('document_id', $folder1->id)->where('target_employee_id', $this->approverEmp->id)->count())->toBe(0);

    // Verify rendered PR stamp and ABC template both reflect the Budget Officer signature and finalized values after confirmation
    $renderedPr = view('pdf.templates.purchase-request', ['folder' => $freshFolder1->load(['office', 'prItems', 'cuStampedBy', 'budgetSignedBy', 'requestedBy', 'recommendedBy', 'approvedBy'])])->render();
    $renderedAbc = view('pdf.templates.approved-budget-contract', ['folder' => $freshFolder1])->render();
    expect($renderedPr)
        ->not->toContain('Checked &amp; Stamped by CU Admin Officer')
        ->not->toContain('STAMPED BY CU ADMIN OFFICER')
        ->toContain($this->budgetEmp->fullname)
        ->toContain('5020301001')
        ->not->toContain('Office Supplies Expenses')
        ->toContain('A.XII.f.X.b.02')
        ->and($renderedAbc)->toContain('Certified funded in COB:')->toContain($this->budgetEmp->fullname);

    // 5B. Budget Officer forwards PR #1 to Approving Officer via Transmittals
    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('selectedWorkflowFolders', [$folder1->id])
        ->call('forwardWorkflowSelected')
        ->assertDispatched('open-pdf');

    $approverTrm = Transmittal::where('stage', 'BUDGET_TO_APPROVING')->first();
    $approverTask1 = ApprovalTask::where('document_id', $folder1->id)->where('target_employee_id', $this->approverEmp->id)->where('status', 'PENDING')->first();
    expect($approverTrm)->not->toBeNull()
        ->and($approverTask1->transmittal_id)->toBe($approverTrm->id)
        ->and($approverTask1->received_at)->toBeNull();

    // 6. Approving Officer receives transmittal on /transmittals & signs -> APPROVED
    $this->actingAs($this->approverUser);
    Livewire::test(TransmittalsPortal::class)
        ->call('receiveTransmittal', $approverTrm->id);

    Volt::test('admin.document-review-workspace', ['taskId' => $approverTask1->id])
        ->call('executeApprovalSignature')
        ->assertNoRedirect()
        ->assertSee('Document Signed')
        ->assertSee('Return to Approval Desk');

    expect($folder1->fresh()->status)->toBe('APPROVED');

    // Verify all 5 FORWARDED + 5 RECEIVED movement logs exist for PR #1
    expect(TransmittalLog::where('procurement_folder_id', $folder1->id)->where('action', 'FORWARDED')->count())->toBe(5)
        ->and(TransmittalLog::where('procurement_folder_id', $folder1->id)->where('action', 'RECEIVED')->count())->toBe(5);

    // Verify signing actions are logged in Audit Trail and no "Print 2 copies" text pollutes audit remarks
    $logActions = $folder1->fresh()->logs->pluck('action')->all();
    expect($logActions)
        ->toContain('SIGNED_BY_CREATOR')
        ->toContain('RECOMMENDED')
        ->toContain('BUDGET_VERIFIED')
        ->toContain('APPROVED');

    $allRemarks = $folder1->fresh()->logs->pluck('remarks')->implode(' ');
    expect($allRemarks)->not->toContain('Print 2 copies');

    // Verify Philippines timezone is active in both PHP and Postgres
    expect(date_default_timezone_get())->toBe('Asia/Manila')
        ->and(DB::selectOne('SHOW TIMEZONE')->TimeZone)->toBe('Asia/Manila');
});

it('allows any user to forward documents via general transmittal and logs forwarding and receiving on the Transmittals portal', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $folder = createDraftPrFolder($this->creatorEmp, $this->creatorUser, $this->recEmp, $this->approverEmp, $this->office, 'TRK-2026-00999', 'General Memo Attachment PR');

    $this->actingAs($this->creatorUser);
    $this->get(route('transmittals.index'))->assertOk();

    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'forward')
        ->set('forwardMode', 'general')
        ->set('selectedDocuments', [$folder->id])
        ->set('recipientMode', 'employee')
        ->set('toEmployeeId', (string) $this->cuEmp->id)
        ->set('forwardRemarks', 'For advance technical review')
        ->call('forwardSelected')
        ->assertDispatched('open-pdf')
        ->assertSee('Please Print Two (2) Copies');

    $generalTrm = Transmittal::where('stage', 'GENERAL_FORWARD')->first();
    expect($generalTrm)->not->toBeNull()
        ->and($generalTrm->forwarded_by_id)->toBe($this->creatorEmp->id)
        ->and($generalTrm->to_employee_id)->toBe($this->cuEmp->id)
        ->and($generalTrm->status)->toBe('IN_TRANSIT')
        ->and(TransmittalLog::where('transmittal_id', $generalTrm->id)->where('action', 'FORWARDED')->count())->toBe(1);

    $this->get(route('procurement.transmittal.pdf', $generalTrm->id))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->actingAs($this->cuUser);
    Livewire::test(TransmittalsPortal::class)
        ->assertSee($generalTrm->transmittal_number)
        ->call('receiveTransmittal', $generalTrm->id)
        ->assertDispatched('toast');

    $generalTrm->refresh();
    expect($generalTrm->status)->toBe('RECEIVED')
        ->and($generalTrm->received_by_id)->toBe($this->cuEmp->id)
        ->and(TransmittalLog::where('transmittal_id', $generalTrm->id)->where('action', 'RECEIVED')->count())->toBe(1);

    Livewire::test(TransmittalsPortal::class)
        ->set('activeTab', 'logs')
        ->assertSee($generalTrm->transmittal_number)
        ->assertSee('Forwarded')
        ->assertSee('Received');
});

it('delivers incoming transmittal and ready-to-forward notifications and exposes New PR button on Transmittals page', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    // 0. Ensure APP Gate is cleared so New PR button renders on /transmittals
    $year = now()->year;
    BudgetYear::firstOrCreate(['fiscal_year' => $year], ['status' => 'OPEN']);
    AppHeader::firstOrCreate(
        ['fiscal_year' => $year],
        ['is_approved' => true, 'uploaded_by_id' => $this->creatorEmp->id]
    );

    // 1. Authorized PR Creator sees New PR button on /transmittals and can open the wizard modal
    $this->actingAs($this->creatorUser);
    $this->get(route('transmittals.index'))
        ->assertOk()
        ->assertSee('New PR');

    Livewire::test(TransmittalsPortal::class)
        ->call('openNewPr')
        ->assertSet('isCreatingPr', true)
        ->call('closePrCreation')
        ->assertSet('isCreatingPr', false);

    // 2. Creator signs a PR -> receives DocumentReadyToForwardNotification
    $folder = ProcurementFolder::create([
        'tracking_number' => 'TRK-NOTIF-001',
        'status' => 'DRAFT',
        'overall_purpose' => 'Notification Test Supplies',
        'procurement_category' => 'Common-Use Supplies and Equipment (CSE)',
        'office_id' => $this->office->id,
        'created_by_id' => $this->creatorUser->id,
        'requested_by_id' => $this->creatorEmp->id,
        'recommended_by_id' => $this->recEmp->id,
        'approved_by_id' => $this->approverEmp->id,
    ]);

    Volt::test('procurement.custodian-review', ['folderId' => $folder->id])
        ->call('submitToGsu');

    $creatorReadyNotif = $this->creatorUser->fresh()->unreadNotifications()->first();
    expect($creatorReadyNotif)->not->toBeNull()
        ->and($creatorReadyNotif->type)->toBe(DocumentReadyToForwardNotification::class)
        ->and($creatorReadyNotif->data['title'])->toContain('TRK-NOTIF-001');

    // Creator topbar bell on dashboard shows live PRs Ready to Be Forwarded alert (without redundant dashboard cards)
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Asset Lifecycle Pipeline')
        ->assertDontSee('System Alerts')
        ->assertSee('PRs Ready to Be Forwarded')
        ->assertSee('PR Ready to Forward (TRK-NOTIF-001)');

    // 3. Creator forwards PR via Transmittal -> Recommending Officer receives IncomingTransmittalNotification
    //    and Creator's Ready-to-Forward notification is automatically marked read
    $service = app(TransmittalService::class);
    $trm = $service->createBulkTransmittal(
        [$folder->id],
        'CREATOR_TO_RECOMMENDING',
        $this->creatorEmp->id,
        'For recommendation signature'
    );

    expect($this->creatorUser->fresh()->unreadNotifications()->where('type', DocumentReadyToForwardNotification::class)->count())->toBe(0);

    $recNotif = $this->recUser->fresh()->unreadNotifications()->first();
    expect($recNotif)->not->toBeNull()
        ->and($recNotif->type)->toBe(IncomingTransmittalNotification::class)
        ->and($recNotif->data['transmittal_number'])->toBe($trm->transmittal_number)
        ->and($recNotif->data['action_url'])->toBe(route('transmittals.index', ['tab' => 'incoming']));

    // Recommending Officer sees the incoming transmittal notification in topbar & dashboard
    $this->actingAs($this->recUser);
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Incoming Transmittals to Receive')
        ->assertSee("Incoming Transmittal ({$trm->transmittal_number})");

    // 4. Recommending Officer receives transmittal -> Incoming notification marked read,
    //    and Forwarding Officer (Creator) receives TransmittalReceivedNotification
    $service->receiveTransmittalItems($trm, [$folder->id], $this->recEmp->id, $this->recUser->id);

    expect($this->recUser->fresh()->unreadNotifications()->where('type', IncomingTransmittalNotification::class)->count())->toBe(0);

    $receivedNotif = $this->creatorUser->fresh()->unreadNotifications()
        ->where('type', TransmittalReceivedNotification::class)
        ->first();
    expect($receivedNotif)->not->toBeNull()
        ->and($receivedNotif->data['title'])->toContain("Transmittal Received ({$trm->transmittal_number})");

    // 5. Single notification mark-as-read endpoint works
    $this->actingAs($this->creatorUser)
        ->postJson(route('notifications.read-one', $receivedNotif->id))
        ->assertOk()
        ->assertJson(['success' => true]);

    expect($this->creatorUser->fresh()->unreadNotifications()->where('id', $receivedNotif->id)->count())->toBe(0);
});

it('scopes document tables by office for custodians, allows office filtering for officers, and shows End-User / Office column to officers only', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);

    $otherOffice = Office::create([
        'name' => 'Field Operations Division',
        'acronym' => 'FOD',
        'type' => 'DIVISION',
    ]);

    $otherCustodianEmp = Employee::create([
        'fullname' => 'Other Custodian',
        'designation' => 'Admin Assistant',
        'office_division' => 'FOD',
        'employment_status' => 'PERMANENT',
    ]);

    $otherCustodianUser = User::factory()->create([
        'name' => 'Other Custodian',
        'username' => 'other.custodian.' . $otherCustodianEmp->id,
        'employee_id' => $otherCustodianEmp->id,
        'office_id' => $otherOffice->id,
        'is_active' => true,
    ]);
    $otherCustodianUser->assignRole('Admin Designate');

    $prMine = ProcurementFolder::create([
        'tracking_number' => 'TRK-SCOPE-MINE',
        'pr_number' => '2612PR-801',
        'status' => 'ROUTING',
        'overall_purpose' => 'GSU Custodian Own PR',
        'office_id' => $this->office->id,
        'created_by_id' => $this->creatorUser->id,
        'requested_by_id' => $this->creatorEmp->id,
        'recommended_by_id' => $this->recEmp->id,
        'approved_by_id' => $this->approverEmp->id,
    ]);

    $prOther = ProcurementFolder::create([
        'tracking_number' => 'TRK-SCOPE-OTHER',
        'pr_number' => '2612PR-802',
        'status' => 'ROUTING',
        'overall_purpose' => 'FOD Other Custodian PR',
        'office_id' => $otherOffice->id,
        'created_by_id' => $otherCustodianUser->id,
        'requested_by_id' => $otherCustodianEmp->id,
        'recommended_by_id' => $this->recEmp->id,
        'approved_by_id' => $this->approverEmp->id,
    ]);

    // 1. Document Custodian only sees their own PR and NEVER sees End-User / Office column or All Offices filter
    $this->actingAs($this->creatorUser);
    Volt::test('procurement.custodian-portal')
        ->assertSee('2612PR-801')
        ->assertDontSee('2612PR-802')
        ->assertDontSee('Tracking Number')
        ->assertSee('Request Type / Category')
        ->assertDontSee('End-User / Office')
        ->assertDontSee('All Offices');

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('2612PR-801')
        ->assertDontSee('2612PR-802')
        ->assertDontSee('End-User / Office');

    // 2. Officer (Procurement Officer) sees ALL PRs, sees End-User / Office column, and can filter by office
    $this->actingAs($this->gsuUser);
    Volt::test('procurement.gsu-master-desk')
        ->assertSee('End-User / Office')
        ->assertSee('Jane Creator')
        ->assertSee('Other Custodian')
        ->set('officeFilter', (string) $otherOffice->id)
        ->assertSee('Other Custodian')
        ->assertSee('TRK-SCOPE-OTHER')
        ->assertDontSee('TRK-SCOPE-MINE');

    // 3. Approval Desk (Signatory Officer) shows End-User / Office column and filters tasks by office
    $this->actingAs($this->recUser);
    Volt::test('admin.unified-approval-desk')
        ->assertSee('End-User / Office')
        ->assertSee('Jane Creator')
        ->assertSee('Other Custodian')
        ->set('officeFilter', (string) $otherOffice->id)
        ->assertSee('Other Custodian')
        ->assertSee('2612PR-802')
        ->assertDontSee('2612PR-801');
});
