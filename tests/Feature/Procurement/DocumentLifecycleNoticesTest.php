<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SignatoryRegistry;
use App\Models\Supplier;
use App\Models\SupplierIncident;
use App\Models\User;
use App\Services\DocumentLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('secure_procurement');

    Role::firstOrCreate(['name' => 'Admin Designate']);
    Role::firstOrCreate(['name' => 'Procurement Officer']);
    Role::firstOrCreate(['name' => 'System Admin']);

    $this->office = Office::create([
        'name' => 'Management Support Division',
        'acronym' => 'MSD',
        'type' => 'DIVISION',
    ]);

    $this->endUserEmp = Employee::create([
        'id' => 9501,
        'emp_number' => 'EMP-9501',
        'fullname' => 'Anna Enduser',
        'designation' => 'Admin Designate',
        'employment_status' => 'PERMANENT',
        'office_division' => 'MSD',
    ]);

    $this->officeHeadEmp = Employee::create([
        'id' => 9502,
        'emp_number' => 'EMP-9502',
        'fullname' => 'Director Head Office',
        'designation' => 'Division Chief',
        'employment_status' => 'PERMANENT',
        'office_division' => 'MSD',
    ]);

    $this->procEmp = Employee::create([
        'id' => 9503,
        'emp_number' => 'EMP-9503',
        'fullname' => 'Pedro Procurement',
        'designation' => 'Procurement Officer',
        'employment_status' => 'PERMANENT',
        'office_division' => 'GSU',
    ]);

    SignatoryRegistry::create([
        'position_code' => 'DIVISION_CHIEF',
        'position_title' => 'Division Chief',
        'office_id' => $this->office->id,
        'primary_employee_id' => $this->officeHeadEmp->id,
        'active_mode' => 'PRIMARY',
    ]);

    $this->creatorUser = User::factory()->create([
        'employee_id' => $this->endUserEmp->id,
        'office_id' => $this->office->id,
        'is_active' => true,
    ]);
    $this->creatorUser->assignRole('Admin Designate');

    $this->procUser = User::factory()->create([
        'employee_id' => $this->procEmp->id,
        'office_id' => $this->office->id,
        'is_active' => true,
    ]);
    $this->procUser->assignRole('Procurement Officer');
});

test('archivePrRevision copies previous PR PDF, increments revision_no, and clears downstream signatures', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-REV-001',
            'pr_number' => '2612PR-101',
            'status' => 'RETURNED_FOR_EDIT',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'recommended_signed_at' => now(),
            'cu_stamped_at' => now(),
            'budget_signed_at' => now(),
            'overall_purpose' => 'Office Chairs',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    Storage::disk('secure_procurement')->put('TRK-REV-001/generated/PR_old.pdf', '%PDF-1.4 dummy');
    $folder->attachments()->create([
        'attachment_type' => 'SYSTEM_PR',
        'file_path' => 'TRK-REV-001/generated/PR_old.pdf',
        'original_name' => 'PR_2612PR-101.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 14,
        'uploaded_by_employee_id' => $this->endUserEmp->id,
    ]);

    $service = app(DocumentLifecycleService::class);
    $revision = $service->archivePrRevision(
        folder: $folder,
        reason: 'Updated unit price per GSU review',
        changes: ['unit_cost' => '500 -> 450'],
        actorEmployeeId: $this->endUserEmp->id,
    );

    $folder->refresh();
    expect($folder->revision_no)->toBe(1)
        ->and($folder->recommended_signed_at)->toBeNull()
        ->and($folder->cu_stamped_at)->toBeNull()
        ->and($folder->budget_signed_at)->toBeNull()
        ->and($revision->archived_pdf_path)->not->toBeNull();

    Storage::disk('secure_procurement')->assertExists($revision->archived_pdf_path);
});

test('postponeEvent updates event dates and generates Notice of Postponement with End-User and Head of Office signatures', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-POST-001',
            'pr_number' => '2612PR-202',
            'status' => 'APPROVED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'event_dates' => ['2026-12-20'],
            'event_start_date' => '2026-12-20',
            'event_end_date' => '2026-12-20',
            'overall_purpose' => 'Annual Planning Workshop',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $service = app(DocumentLifecycleService::class);
    $result = $service->postponeEvent(
        folder: $folder,
        actor: $this->creatorUser,
        newEventDates: ['2027-01-14', '2027-01-15'],
        reason: 'Typhoon warning advisory; moved to January.',
    );

    $folder->refresh();
    expect($folder->resolved_event_dates)->toBe(['2027-01-14', '2027-01-15'])
        ->and($folder->revision_no)->toBe(1)
        ->and($result['notice_attachment']->attachment_type)->toBe('NOTICE_POSTPONEMENT');

    Storage::disk('secure_procurement')->assertExists($result['notice_attachment']->file_path);

    // Verify rendered HTML matches official PhilHealth memo format with repeating header/footer and exact signatories
    $sigs = $service->resolveNoticeSignatories($folder, false);
    $html = view('pdf.templates.notice-postponement', [
        'folder' => $folder,
        'oldDatesLabel' => 'Dec 20, 2026',
        'newDatesLabel' => 'Jan 14 – Jan 15, 2027',
        'reason' => 'Typhoon warning advisory; moved to January.',
        'activeOrders' => collect(),
        'endUser' => $sigs['preparedBy'],
        'endorsedBy' => $sigs['endorsedBy'],
        'budgetOfficer' => $sigs['budgetOfficer'],
        'gsuHead' => $sigs['gsuHead'],
        'officeHead' => $service->resolveOfficeHeadForFolder($folder),
        'noticeDate' => 'December 17, 2026',
    ])->render();

    expect($html)
        ->toContain('aim-header-fixed')
        ->toContain('aim-footer-fixed')
        ->toContain('FOR')
        ->toContain('THRU')
        ->toContain('SUBJECT')
        ->toContain('Prepared by:')
        ->toContain('Endorsed by:')
        ->toContain('Noted by:')
        ->toContain('Approved by:')
        ->toContain('Anna Enduser');
});

test('cancelProcurement enforces stage-gated rules, generates Cancellation Notice with End-User and Head of Office signatures, and preserves cancelled POs', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-CANC-001',
            'pr_number' => '2612PR-303',
            'status' => 'PO_RELEASED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'approved_by_id' => $this->officeHeadEmp->id,
            'philgeps_reference_number' => 'GEPS-303',
            'overall_purpose' => 'Cancelled Regional Summit',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Catering Meals',
        'unit' => 'pax',
        'total_qty' => 100,
        'estimated_unit_cost' => 600.00,
    ]);

    $supplier = Supplier::create([
        'name' => 'Golden Catering Services',
        'address' => 'CDO City',
        'contact_number' => '09170001111',
        'is_active' => true,
    ]);

    $po = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-303',
        'order_type' => 'PO',
        'status' => 'ISSUED',
        'supplier_id' => $supplier->id,
        'total_amount' => 60000.00,
        'generated_by_id' => $this->procEmp->id,
    ]);

    $service = app(DocumentLifecycleService::class);

    // Creator cannot self-cancel an issued PO
    expect(fn () => $service->cancelProcurement($folder, $this->creatorUser, 'Event cancelled'))
        ->toThrow(\RuntimeException::class);

    // Procurement Officer cancels PO -> status PO_CANCELLED, PO preserved as CANCELLED, Notice PDF generated
    $result = $service->cancelProcurement($folder, $this->procUser, 'Regional Summit formally cancelled per Memorandum.');

    $folder->refresh();
    $po->refresh();

    expect($folder->status)->toBe('PO_CANCELLED')
        ->and($folder->philgeps_cancelled_at)->not->toBeNull()
        ->and($po->status)->toBe('CANCELLED')
        ->and($po->po_number)->toBe('2612P-303')
        ->and($result['notice_attachment']->attachment_type)->toBe('NOTICE_PO_CANCELLATION');

    Storage::disk('secure_procurement')->assertExists($result['notice_attachment']->file_path);

    $poSigs = $service->resolveNoticeSignatories($folder, true);
    $html = view('pdf.templates.notice-cancellation', [
        'folder' => $folder,
        'reason' => 'Regional Summit formally cancelled per Memorandum.',
        'isPoCancellation' => true,
        'cancelledPoNumbers' => ['2612P-303'],
        'endUser' => $poSigs['preparedBy'],
        'endorsedBy' => $poSigs['endorsedBy'],
        'budgetOfficer' => $poSigs['budgetOfficer'],
        'gsuHead' => $poSigs['gsuHead'],
        'officeHead' => $service->resolveOfficeHeadForFolder($folder),
        'noticeDate' => 'December 17, 2026',
    ])->render();

    expect($html)
        ->toContain('aim-header-fixed')
        ->toContain('aim-footer-fixed')
        ->toContain('Request for Cancellation of Order(s) 2612P-303')
        ->toContain('Anna Enduser')
        ->toContain('Director Head Office')
        ->toContain('Noted by:')
        ->toContain('Approved by:');
});

test('recordSupplierRefusal cancels unacknowledged PO, logs supplier incident, and promotes 2nd lowest bidder to Amended AOC', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-REFUSE-001',
            'pr_number' => '2612PR-404',
            'status' => 'PO_RELEASED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'approved_by_id' => $this->officeHeadEmp->id,
            'approved_signed_at' => now(),
            'aoc_number' => 'AOC-12-17-2026',
            'aoc_signed_at' => now(),
            'overall_purpose' => 'Desktop Computers',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $item = PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Desktop PC',
        'unit' => 'unit',
        'total_qty' => 2,
        'estimated_unit_cost' => 30000.00,
    ]);

    $s1 = Supplier::create(['name' => 'First Lowest Tech', 'address' => 'CDO', 'contact_number' => '09171111111', 'is_active' => true]);
    $s2 = Supplier::create(['name' => 'Second Lowest Tech', 'address' => 'CDO', 'contact_number' => '09172222222', 'is_active' => true]);

    $q1 = Quotation::create(['folder_id' => $folder->id, 'supplier_id' => $s1->id, 'is_winning_bid' => true, 'bid_status' => 'ACTIVE']);
    QuotationItem::create(['quotation_id' => $q1->id, 'pr_item_id' => $item->id, 'unit_price' => 25000, 'total_price' => 50000, 'is_awarded' => true]);

    $q2 = Quotation::create(['folder_id' => $folder->id, 'supplier_id' => $s2->id, 'is_winning_bid' => false, 'bid_status' => 'ACTIVE']);
    QuotationItem::create(['quotation_id' => $q2->id, 'pr_item_id' => $item->id, 'unit_price' => 27000, 'total_price' => 54000, 'is_awarded' => false]);

    $po = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-404',
        'order_type' => 'PO',
        'status' => 'ISSUED',
        'supplier_id' => $s1->id,
        'total_amount' => 50000.00,
        'generated_by_id' => $this->procEmp->id,
    ]);

    $letter = UploadedFile::fake()->create('supplier-regret-letter.pdf', 120, 'application/pdf');
    $service = app(DocumentLifecycleService::class);
    $result = $service->recordSupplierRefusal(
        folder: $folder,
        po: $po,
        actor: $this->procUser,
        reason: 'Supplier sent letter stating stocks are unavailable and declined PO.',
        nextAction: 'AWARD_SECOND_LOWEST',
        refusalLetter: $letter,
    );

    $folder->refresh();
    $po->refresh();
    $q1->refresh();
    $q2->refresh();

    expect($po->status)->toBe('CANCELLED')
        ->and($q1->bid_status)->toBe('WITHDRAWN_REFUSED')
        ->and($q1->is_winning_bid)->toBeFalse()
        ->and($q2->is_winning_bid)->toBeTrue()
        ->and($q2->items()->first()->is_awarded)->toBeTrue()
        ->and($folder->status)->toBe('FOR_AOC')
        ->and($folder->aoc_signed_at)->toBeNull()
        ->and($result['promoted_suppliers'])->toBe(['Second Lowest Tech'])
        ->and(SupplierIncident::where('supplier_id', $s1->id)->where('incident_type', 'PO_REFUSAL')->exists())->toBeTrue();
});

test('two-step cancellation allows withdrawal before confirmation, restricts confirmation to officers, and supports Clone as New PR', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-2STEP-001',
            'pr_number' => '2612PR-505',
            'status' => 'APPROVED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'approved_by_id' => $this->officeHeadEmp->id,
            'overall_purpose' => 'Two-Step Cancellation & Clone Test',
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Workshop Lunch & Snacks',
        'unit' => 'pax',
        'total_qty' => 50,
        'unit_cost' => 450.00,
        'estimated_unit_cost' => 450.00,
    ]);

    $service = app(DocumentLifecycleService::class);

    // 1. Creator requests cancellation -> PENDING_CANCELLATION, notice PDF generated
    $req = $service->requestCancellation($folder, $this->creatorUser, 'Tentative event hold');
    $folder->refresh();
    expect($folder->status)->toBe('PENDING_CANCELLATION')
        ->and($folder->pre_cancellation_status)->toBe('APPROVED')
        ->and($folder->cancelled_at)->toBeNull();
    Storage::disk('secure_procurement')->assertExists($req['notice_attachment']->file_path);

    // 2. Creator changes mind -> Withdraw restores exact previous status (APPROVED)
    $service->withdrawCancellationRequest($folder, $this->creatorUser);
    $folder->refresh();
    expect($folder->status)->toBe('APPROVED')
        ->and($folder->pre_cancellation_status)->toBeNull();

    // 3. Creator requests cancellation again -> Creator CANNOT self-confirm; Procurement Officer confirms
    $service->requestCancellation($folder, $this->creatorUser, 'Event formally called off');
    $folder->refresh();

    expect(fn () => $service->confirmCancellation($folder, $this->creatorUser))
        ->toThrow(\RuntimeException::class);

    $service->confirmCancellation($folder, $this->procUser);
    $folder->refresh();
    expect($folder->status)->toBe('CANCELLED')
        ->and($folder->cancelled_at)->not->toBeNull();

    // 4. Clone as New PR -> creates fresh DRAFT PR linked to cancelled PR, original remains CANCELLED
    $cloned = $service->cloneAsNewPr($folder, $this->creatorUser);
    expect($cloned->id)->not->toBe($folder->id)
        ->and($cloned->status)->toBe('DRAFT')
        ->and($cloned->pr_number)->toBeNull()
        ->and($cloned->cloned_from_folder_id)->toBe($folder->id)
        ->and($cloned->prItems)->toHaveCount(1)
        ->and((float) $cloned->total_amount)->toBe(22500.0)
        ->and($folder->fresh()->status)->toBe('CANCELLED');
});

test('creator can recall a CREATOR_SIGNED PR for edit and Procurement Officer can return an Approved PR for revision', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $signedPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-RECALL-001',
            'status' => 'CREATOR_SIGNED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'requested_signed_at' => now(),
            'overall_purpose' => 'Recall Test PR',
        ]);

        $approvedPr = ProcurementFolder::create([
            'tracking_number' => 'TRK-REVRET-001',
            'pr_number' => '2612PR-606',
            'status' => 'APPROVED',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'recommended_signed_at' => now(),
            'budget_signed_at' => now(),
            'approved_signed_at' => now(),
            'overall_purpose' => 'Return For Revision PR',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $service = app(DocumentLifecycleService::class);

    // Creator recalls CREATOR_SIGNED PR -> back to DRAFT
    $service->recallForEdit($signedPr, $this->creatorUser);
    expect($signedPr->fresh()->status)->toBe('DRAFT')
        ->and($signedPr->fresh()->requested_signed_at)->toBeNull();

    // Creator cannot return an Approved PR for revision; Procurement Officer can
    expect(fn () => $service->returnForRevision($approvedPr, $this->creatorUser, 'Need quantity change'))
        ->toThrow(\RuntimeException::class);

    $service->returnForRevision($approvedPr, $this->procUser, 'End-user requested unit price revision');
    $approvedPr->refresh();
    expect($approvedPr->status)->toBe('RETURNED_FOR_EDIT')
        ->and($approvedPr->revision_no)->toBe(1)
        ->and($approvedPr->recommended_signed_at)->toBeNull()
        ->and($approvedPr->budget_signed_at)->toBeNull()
        ->and($approvedPr->approved_signed_at)->toBeNull();
});

test('Procurement Officer can reserve a sequential PO/JO number for imminent event PRs, blocks PDF printing until issued, skips reserved number for next PO, and cancels cleanly if PR is cancelled', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $tomorrow = now('Asia/Manila')->addDay()->toDateString();
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-RESV-001',
            'pr_number' => '2612PR-707',
            'status' => 'FOR_CANVASSING',
            'office_id' => $this->office->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->endUserEmp->id,
            'overall_purpose' => 'Urgent Tomorrow Event Catering',
            'procurement_category' => 'Catering Services',
            'request_type' => 'STANDARD_PROCUREMENT',
            'is_event' => true,
            'event_start_date' => $tomorrow,
            'event_end_date' => $tomorrow,
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $service = app(DocumentLifecycleService::class);

    // 1. Creator / non-Procurement Officer cannot reserve a PO/JO number
    expect(fn () => $service->reserveOrderNumber($folder, $this->creatorUser, 'Unauthorized reservation attempt'))
        ->toThrow(\RuntimeException::class);

    // 2. Imminent event badge appears before reservation
    $badgesBefore = collect($folder->fresh('purchaseOrders')->status_badges);
    expect($badgesBefore->pluck('label')->implode(' | '))->toContain('Event');

    // 3. Procurement Officer reserves the next PO number
    $reservedPo = $service->reserveOrderNumber(
        $folder,
        $this->procUser,
        'Event is tomorrow; reserving PO number while canvassing completes.'
    );

    expect($reservedPo->status)->toBe('RESERVED')
        ->and($reservedPo->isReserved())->toBeTrue()
        ->and($reservedPo->isIssued())->toBeFalse()
        ->and($reservedPo->supplier_id)->toBeNull()
        ->and($reservedPo->reserved_at)->not->toBeNull()
        ->and($reservedPo->reserved_by_id)->toBe($this->procEmp->id);

    // 4. Subsequent PO number generation automatically skips the reserved number
    $nextNumber = PurchaseOrder::generateNextOrderNumber('PO');
    expect($nextNumber)->not->toBe($reservedPo->po_number);

    // 5. Status badges include the Reserved PO badge
    $badgesAfter = collect($folder->fresh('purchaseOrders')->status_badges);
    expect($badgesAfter->pluck('label')->implode(' | '))
        ->toContain("Reserved ({$reservedPo->po_number})");

    // 6. Printing a RESERVED PO PDF is strictly blocked with 403
    $this->actingAs($this->procUser)
        ->get(route('procurement.po-jo.pdf', ['folder' => $folder->id, 'po' => $reservedPo->id]))
        ->assertForbidden();

    // 7. Cancelling the PR archives the RESERVED PO as CANCELLED (number preserved for COA)
    $service->requestCancellation($folder->fresh(), $this->creatorUser, 'Event cancelled due to typhoon');
    $service->confirmCancellation($folder->fresh(), $this->procUser);

    expect($reservedPo->fresh()->status)->toBe('CANCELLED')
        ->and($reservedPo->fresh()->po_number)->toBe($reservedPo->po_number);
});
