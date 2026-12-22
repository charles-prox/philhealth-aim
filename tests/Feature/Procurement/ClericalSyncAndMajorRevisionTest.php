<?php

use App\Livewire\Procurement\CanvassAndAocWorkspace;
use App\Livewire\Procurement\PoJoCreationWizard;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PrItem;
use App\Models\ProcurementAttachment;
use App\Models\ProcurementFolder;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\QuotationItem;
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

    foreach ([
        'System Admin',
        'Procurement Officer',
        'Regional Canvasser',
        'Canvasser',
        'Admin Designate',
        'CU Admin Officer',
        'Budget Officer',
        'MSD Head',
        'Regional Vice President',
    ] as $roleName) {
        Role::firstOrCreate(['name' => $roleName]);
    }

    $this->gsuOffice = Office::create(['name' => 'General Services Unit', 'acronym' => 'GSU', 'type' => 'UNIT']);
    $this->pauOffice = Office::create(['name' => 'Public Affairs Unit', 'acronym' => 'PAU', 'type' => 'UNIT']);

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

    [$this->procEmp, $this->procUser] = $makeEmpUser('Procurement Officer', 'Procurement Officer', $this->gsuOffice, 'CS-1');
    [$this->canvasserEmp, $this->canvasserUser] = $makeEmpUser('Canvasser User', 'Canvasser', $this->pauOffice, 'CS-2');
    [$this->creatorEmp, $this->creatorUser] = $makeEmpUser('End-User Creator', 'Admin Designate', $this->pauOffice, 'CS-3');
    [$this->budgetEmp, $this->budgetUser] = $makeEmpUser('Budget Officer', 'Budget Officer', $this->gsuOffice, 'CS-4');
    [$this->gsuHeadEmp, $this->gsuHeadUser] = $makeEmpUser('GSU Head', 'Admin Designate', $this->gsuOffice, 'CS-5');
    [$this->msdEmp, $this->msdUser] = $makeEmpUser('MSD Head', 'MSD Head', $this->gsuOffice, 'CS-6');

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'BUDGET_OFFICER', 'office_id' => null],
        ['position_title' => 'Budget Officer', 'primary_employee_id' => $this->budgetEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'GSU_HEAD', 'office_id' => null],
        ['position_title' => 'GSU Head', 'primary_employee_id' => $this->gsuHeadEmp->id, 'active_holder' => 'PRIMARY']
    );
    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'MSD_HEAD', 'office_id' => null],
        ['position_title' => 'MSD Head', 'primary_employee_id' => $this->msdEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->supplierA = Supplier::create([
        'name' => 'Alpha Stationary Inc.',
        'address' => 'CDO',
        'contact_number' => '09171110001',
        'is_active' => true,
    ]);
    $this->supplierB = Supplier::create([
        'name' => 'Beta Trading Corp.',
        'address' => 'CDO',
        'contact_number' => '09171110002',
        'is_active' => true,
    ]);
});

test('RFQs remain locked after AOC unless Clerical Edit Mode is active, syncs clerical RFQ edits to AOC & PO, blocks supplier switch, and paginates RFQ card to 3 items with Show All modal', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-CLERICAL-001',
            'pr_number' => '2612PR-777',
            'status' => 'PO_RELEASED',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'overall_purpose' => 'Multi-Item Office Supplies',
            'procurement_category' => 'Office Supplies & Equipment',
            'request_type' => 'STANDARD_PROCUREMENT',
            'aoc_number' => 'AOC-12-22-777',
            'aoc_canvass_date' => '2026-12-22',
            'aoc_delivery_period' => '15 days',
            'aoc_terms_of_payment' => '30 days',
            'aoc_signed_at' => now()->subHours(3),
            'aoc_signed_by_id' => $this->procEmp->id,
            'aoc_gsu_signed_at' => now()->subHours(2),
            'aoc_ass_signed_at' => now()->subHour(),
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    // Create 5 PR items (> 3 so Show All button triggers)
    $items = collect(range(1, 5))->map(fn ($i) => PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => "Supply Item #{$i}",
        'unit' => 'pc',
        'total_qty' => 2,
        'unit_cost' => 100.00,
    ]));

    $scanAtt = ProcurementAttachment::create([
        'procurement_folder_id' => $folder->id,
        'attachment_type' => 'RFQ_BID_SCAN',
        'file_path' => 'TRK-CLERICAL-001/rfqs/scan.pdf',
        'original_name' => 'scan.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 1024,
        'uploaded_by_employee_id' => $this->procEmp->id,
    ]);

    $winQuote = Quotation::create([
        'folder_id' => $folder->id,
        'supplier_id' => $this->supplierA->id,
        'is_winning_bid' => true,
        'delivery_period' => '15 days',
        'terms_of_payment' => '30 days',
        'scanned_rfq_attachment_id' => $scanAtt->id,
    ]);

    foreach ($items as $item) {
        QuotationItem::create([
            'quotation_id' => $winQuote->id,
            'pr_item_id' => $item->id,
            'unit_price' => 100.00,
            'total_price' => 200.00,
            'is_awarded' => true,
        ]);
    }

    $po = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-777',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->supplierA->id,
        'delivery_period' => '15 days',
        'term_of_payment' => '30 days',
        'total_amount' => 1000.00,
        'items_json' => $items->map(fn ($it) => [
            'pr_item_id' => (string) $it->id,
            'description' => $it->item_desc,
            'unit' => 'pc',
            'qty' => 2,
            'unit_price' => 100.00,
            'total_price' => 200.00,
        ])->values()->all(),
    ]);

    // 1. Default view shows max 3 items inline + "Show All (5 Items)" button, and editQuotation is locked
    $ws = Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $folder->id])
        ->assertSee('Supply Item #1')
        ->assertSee('Supply Item #3')
        ->assertDontSee('Supply Item #5')
        ->assertSee('Show All (5 Items)')
        ->call('editQuotation', $winQuote->id)
        ->assertSet('editingQuotationId', null);

    // Clicking Show All opens modal showing all 5 items
    $ws->call('openRfqDetailsModal', $winQuote->id)
        ->assertSet('viewingQuotationId', $winQuote->id)
        ->assertSee('RFQ Full Item Breakdown')
        ->assertSee('Supply Item #5')
        ->call('closeRfqDetailsModal')
        ->assertSet('viewingQuotationId', null);

    // 2. Enable Clerical Edit Mode -> cannot switch supplier, CAN update clerical amount & terms and sync to AOC + PO
    $ws->call('enableClericalEditMode')
        ->assertSet('clericalEditMode', true)
        ->call('editQuotation', $winQuote->id)
        ->assertSet('editingQuotationId', $winQuote->id);

    // Attempting to switch supplier is blocked
    $ws->set('selectedSupplierId', (string) $this->supplierB->id)
        ->call('saveQuotation')
        ->assertHasErrors('selectedSupplierId');

    // Revert to supplierA, change Item #1 unit price 100 -> 125 and delivery_period '15 days' -> '12 days'
    $firstItemId = (string) $items->first()->id;
    $ws->set('selectedSupplierId', (string) $this->supplierA->id)
        ->set("bidUnitPrices.{$firstItemId}", '125.00')
        ->set('deliveryPeriod', '12 days')
        ->set('termsOfPayment', '45 days')
        ->call('saveQuotation')
        ->assertHasNoErrors();

    $folder->refresh();
    $po->refresh();

    // Synced to AOC & PO while preserving AOC signatures
    expect($folder->aoc_signed_at)->not->toBeNull()
        ->and($folder->aoc_delivery_period)->toBe('12 days')
        ->and($folder->aoc_terms_of_payment)->toBe('45 days')
        ->and((float) $po->total_amount)->toBe(1050.0)
        ->and((float) $po->items_json[0]['unit_price'])->toBe(125.0)
        ->and($po->delivery_period)->toBe('12 days')
        ->and($po->term_of_payment)->toBe('45 days')
        ->and($folder->logs()->where('action', 'CLERICAL_SYNC_RFQ_AOC_PO')->exists())->toBeTrue();
});

test('Major Revision return resets entire approval chain across PR Approval, AOC Approval, and PO/JO Approval', function () {
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        // 1. PR Approval Return -> resets all prior PR signatures/stamps & sets RETURNED_FOR_EDIT
        $prFolder = ProcurementFolder::create([
            'tracking_number' => 'TRK-MAJ-PR',
            'pr_number' => '2612PR-811',
            'status' => 'ROUTING',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'requested_signed_at' => now()->subDays(3),
            'recommended_by_id' => $this->gsuHeadEmp->id,
            'recommended_signed_at' => now()->subDays(2),
            'gsu_received_at' => now()->subDays(2),
            'gsu_accepted_at' => now()->subDays(2),
            'cu_received_at' => now()->subDay(),
            'cu_stamped_at' => now()->subDay(),
            'overall_purpose' => 'PR Major Revision Test',
        ]);

        $prTask = ApprovalTask::where('document_type', ProcurementFolder::class)
            ->where('document_id', $prFolder->id)
            ->where('status', 'PENDING')
            ->first();

        if ($prTask) {
            $prTask->update([
                'received_at' => now(),
                'received_by_employee_id' => $this->budgetEmp->id,
            ]);
        } else {
            $prTask = ApprovalTask::create([
                'document_type' => ProcurementFolder::class,
                'document_id' => $prFolder->id,
                'target_employee_id' => $this->budgetEmp->id,
                'status' => 'PENDING',
                'tracking_number' => '2612PR-811',
                'document_label' => 'Purchase Request (PR)',
                'originating_office' => 'PAU',
                'received_at' => now(),
                'received_by_employee_id' => $this->budgetEmp->id,
            ]);
        }

        // 2. AOC Approval Return -> clears AOC signatures and returns directly to FOR_AOC (RFQ & AOC Editing)
        $aocFolder = ProcurementFolder::create([
            'tracking_number' => 'TRK-MAJ-AOC',
            'pr_number' => '2612PR-812',
            'status' => 'AOC_FOR_GSU_REVIEW',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'aoc_number' => 'AOC-12-22-812',
            'aoc_signed_at' => now()->subHours(2),
            'aoc_signed_by_id' => $this->procEmp->id,
            'overall_purpose' => 'AOC Major Revision Test',
        ]);

        $aocTask = ApprovalTask::create([
            'document_type' => ProcurementFolder::class,
            'document_id' => $aocFolder->id,
            'target_employee_id' => $this->gsuHeadEmp->id,
            'status' => 'PENDING',
            'tracking_number' => 'AOC-12-22-812',
            'document_label' => 'Abstract of Canvass (AOC)',
            'originating_office' => 'PAU',
            'received_at' => now(),
            'received_by_employee_id' => $this->gsuHeadEmp->id,
        ]);

        // 3. PO Approval Return -> clears CU/Budget/MSD/RVP signatures & returns to PO_RETURNED_FOR_EDIT
        $poFolder = ProcurementFolder::create([
            'tracking_number' => 'TRK-MAJ-PO',
            'pr_number' => '2612PR-813',
            'status' => 'PO_RELEASED',
            'office_id' => $this->pauOffice->id,
            'created_by_id' => $this->creatorUser->id,
            'requested_by_id' => $this->creatorEmp->id,
            'aoc_number' => 'AOC-12-22-813',
            'aoc_signed_at' => now()->subDays(2),
            'overall_purpose' => 'PO Major Revision Test',
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $poItem = PrItem::create([
        'folder_id' => $poFolder->id,
        'item_description_override' => 'Office Chairs',
        'unit' => 'pc',
        'total_qty' => 2,
        'unit_cost' => 2500.00,
    ]);
    $poQuote = Quotation::create([
        'folder_id' => $poFolder->id,
        'supplier_id' => $this->supplierA->id,
        'is_winning_bid' => true,
    ]);
    QuotationItem::create([
        'quotation_id' => $poQuote->id,
        'pr_item_id' => $poItem->id,
        'unit_price' => 2500.00,
        'total_price' => 5000.00,
        'is_awarded' => true,
    ]);

    $po = PurchaseOrder::create([
        'folder_id' => $poFolder->id,
        'po_number' => '2612P-813',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_MSD_REVIEW',
        'obligation_number' => 'ORS-813',
        'cu_stamped_at' => now()->subDay(),
        'cu_stamped_by_id' => $this->procEmp->id,
        'budget_signed_at' => now()->subHours(4),
        'budget_signed_by_id' => $this->budgetEmp->id,
        'supplier_id' => $this->supplierA->id,
        'total_amount' => 5000.00,
        'generated_by_id' => $this->procEmp->id,
    ]);

    $poTask = ApprovalTask::create([
        'document_type' => PurchaseOrder::class,
        'document_id' => $po->id,
        'target_employee_id' => $this->msdEmp->id,
        'status' => 'PENDING',
        'tracking_number' => '2612P-813',
        'document_label' => 'Purchase Order (PO)',
        'originating_office' => 'PAU',
        'received_at' => now(),
        'received_by_employee_id' => $this->msdEmp->id,
    ]);

    // Execute Major Revision Return on PR Approval
    Volt::actingAs($this->budgetUser)
        ->test('admin.document-review-workspace', ['taskId' => $prTask->id])
        ->set('rejectionType', 'EDIT')
        ->set('rejectionRemarks', 'Quantities and technical specifications need major revision by end-user.')
        ->call('submitDocumentRejection')
        ->assertHasNoErrors();

    $prFolder->refresh();
    expect($prFolder->status)->toBe('RETURNED_FOR_EDIT')
        ->and($prFolder->requested_signed_at)->toBeNull()
        ->and($prFolder->recommended_signed_at)->toBeNull()
        ->and($prFolder->gsu_accepted_at)->toBeNull()
        ->and($prFolder->cu_stamped_at)->toBeNull()
        ->and($prTask->fresh()->status)->toBe('REJECTED');

    // Execute Major Revision Return on AOC Approval
    Volt::actingAs($this->gsuHeadUser)
        ->test('admin.document-review-workspace', ['taskId' => $aocTask->id])
        ->set('rejectionType', 'EDIT')
        ->set('rejectionRemarks', 'One quotation is non-responsive; return to RFQ & AOC editing.')
        ->call('submitDocumentRejection')
        ->assertHasNoErrors();

    $aocFolder->refresh();
    expect($aocFolder->status)->toBe('FOR_AOC')
        ->and($aocFolder->aoc_signed_at)->toBeNull()
        ->and($aocFolder->aoc_gsu_signed_at)->toBeNull()
        ->and($aocFolder->aoc_ass_signed_at)->toBeNull()
        ->and($aocTask->fresh()->status)->toBe('REJECTED')
        ->and($aocFolder->logs()->where('action', 'AOC_RETURNED_MAJOR_REVISION')->exists())->toBeTrue();

    // Execute Major Revision Return on PO Approval -> re-editing in PoJoCreationWizard restarts PO_CREATED
    Volt::actingAs($this->msdUser)
        ->test('admin.document-review-workspace', ['taskId' => $poTask->id])
        ->set('rejectionType', 'EDIT')
        ->set('rejectionRemarks', 'PO requires updated delivery terms and full re-approval through CU & Budget.')
        ->call('submitDocumentRejection')
        ->assertHasNoErrors();

    $po->refresh();
    expect($po->routing_status)->toBe('PO_RETURNED_FOR_EDIT')
        ->and($po->cu_stamped_at)->toBeNull()
        ->and($po->budget_signed_at)->toBeNull()
        ->and($po->msd_signed_at)->toBeNull()
        ->and($poTask->fresh()->status)->toBe('REJECTED')
        ->and($poFolder->logs()->where('action', 'PO_RETURNED_MAJOR_REVISION')->exists())->toBeTrue();

    // Procurement Officer re-finalizes PO -> routing_status resets to PO_CREATED
    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $poFolder->id, 'poId' => $po->id])
        ->set('deliveryPeriod', '20 days')
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors();

    expect($po->fresh()->routing_status)->toBe('PO_CREATED')
        ->and($po->fresh()->delivery_period)->toBe('20 days');
});
