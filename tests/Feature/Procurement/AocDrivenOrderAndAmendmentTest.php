<?php

use App\Livewire\Procurement\CanvassAndAocWorkspace;
use App\Livewire\Procurement\JobOrdersPortal;
use App\Livewire\Procurement\PoJoCreationWizard;
use App\Livewire\Procurement\PurchaseOrdersPortal;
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
use App\Models\Transmittal;
use App\Models\User;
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
        'Regional Canvasser',
        'Admin Designate',
        'GSU Head',
        'ASS Head',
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

    [$this->procEmp, $this->procUser] = $makeEmpUser('Procurement Officer', 'Procurement Officer', $this->gsuOffice, 'AOC-E1');
    [$this->canvasserEmp, $this->canvasserUser] = $makeEmpUser('Regional Canvasser', 'Regional Canvasser', $this->gsuOffice, 'AOC-E2');
    [$this->creatorEmp, $this->creatorUser] = $makeEmpUser('PAU Creator', 'Admin Designate', $this->pauOffice, 'AOC-E3');

    SignatoryRegistry::updateOrCreate(
        ['position_code' => 'OFFICIAL_CANVASSER', 'office_id' => null],
        ['position_title' => 'Official Canvasser', 'primary_employee_id' => $this->canvasserEmp->id, 'active_holder' => 'PRIMARY']
    );

    $this->winnerSupplier = Supplier::create([
        'name' => 'Winner Tech Supply',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09170001111',
        'is_active' => true,
    ]);

    $this->losingSupplier = Supplier::create([
        'name' => 'Losing Runner-Up Corp',
        'address' => 'Cagayan de Oro City',
        'contact_number' => '09170002222',
        'is_active' => true,
    ]);
});

function createApprovedAocFolderForTest(object $ctx, string $status = 'AWARDED', string $category = 'Office Supplies & Equipment'): array
{
    ProcurementFolder::$skipAutoDocumentGeneration = true;
    try {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-AOC-' . uniqid(),
            'pr_number' => '2612PR-' . rand(100, 999),
            'status' => $status,
            'office_id' => $ctx->pauOffice->id,
            'created_by_id' => $ctx->creatorUser->id,
            'requested_by_id' => $ctx->creatorEmp->id,
            'approved_signed_at' => now()->subDays(2),
            'returned_to_procurement_at' => now()->subDay(),
            'overall_purpose' => 'AOC Driven Order Procurement',
            'procurement_category' => $category,
            'request_type' => 'STANDARD_PROCUREMENT',
            'aoc_number' => 'AOC-12-22-' . rand(100, 999),
            'aoc_canvass_date' => '2026-12-22',
            'aoc_delivery_period' => '15 days',
            'aoc_terms_of_payment' => '30 days',
            'aoc_signed_at' => in_array($status, ['AWARDED', 'PO_RELEASED'], true) ? now()->subHours(4) : null,
            'aoc_signed_by_id' => in_array($status, ['AWARDED', 'PO_RELEASED'], true) ? $ctx->canvasserEmp->id : null,
            'aoc_gsu_signed_at' => in_array($status, ['AWARDED', 'PO_RELEASED'], true) ? now()->subHours(2) : null,
            'aoc_ass_signed_at' => in_array($status, ['AWARDED', 'PO_RELEASED'], true) ? now()->subHour() : null,
            'aoc_returned_to_procurement_at' => in_array($status, ['AWARDED', 'PO_RELEASED'], true) ? now()->subMinutes(30) : null,
        ]);
    } finally {
        ProcurementFolder::$skipAutoDocumentGeneration = false;
    }

    $trm = Transmittal::create([
        'transmittal_number' => 'TRM-' . rand(1000, 9999),
        'stage' => 'GSU_TO_REGIONAL_CANVASSER',
        'from_office' => 'GSU',
        'to_office' => 'Regional Canvasser',
        'to_employee_id' => $ctx->canvasserEmp->id,
        'forwarded_by_id' => $ctx->procEmp->id,
        'forwarded_at' => now()->subDays(2),
        'received_by_id' => $ctx->canvasserEmp->id,
        'received_at' => now()->subDays(2),
        'status' => 'RECEIVED',
    ]);
    $trm->items()->create([
        'procurement_folder_id' => $folder->id,
        'received_at' => now()->subDays(2),
        'received_by_id' => $ctx->canvasserEmp->id,
        'receive_status' => 'RECEIVED',
    ]);

    $item = PrItem::create([
        'folder_id' => $folder->id,
        'item_description_override' => 'Printer Ink Bottle Set',
        'unit' => 'set',
        'total_qty' => 5,
        'unit_cost' => 1800.00,
    ]);

    $winQ = Quotation::create([
        'folder_id' => $folder->id,
        'supplier_id' => $ctx->winnerSupplier->id,
        'is_winning_bid' => true,
        'delivery_period' => '10 days',
        'terms_of_payment' => '30 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $winQ->id,
        'pr_item_id' => $item->id,
        'unit_price' => 1500.00,
        'total_price' => 7500.00,
        'is_awarded' => true,
    ]);

    $loseQ = Quotation::create([
        'folder_id' => $folder->id,
        'supplier_id' => $ctx->losingSupplier->id,
        'is_winning_bid' => false,
        'delivery_period' => '15 days',
        'terms_of_payment' => '30 days',
    ]);
    QuotationItem::create([
        'quotation_id' => $loseQ->id,
        'pr_item_id' => $item->id,
        'unit_price' => 1750.00,
        'total_price' => 8750.00,
        'is_awarded' => false,
    ]);

    return [$folder, $item, $winQ, $loseQ];
}

test('PoJoCreationWizard strictly enforces AOC approval, locks available suppliers to AOC winners, and rebuilds items & pricing from AOC', function () {
    // 1. PR without approved AOC (still FOR_AOC) cannot mount PO/JO wizard
    [$unapprovedFolder] = createApprovedAocFolderForTest($this, 'FOR_AOC');

    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $unapprovedFolder->id])
        ->assertStatus(422);

    // 2. Approved AOC PR cannot be mounted for a non-winning RFQ supplier
    [$awardedFolder] = createApprovedAocFolderForTest($this, 'AWARDED');

    Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, [
            'folderId' => $awardedFolder->id,
            'supplierId' => (string) $this->losingSupplier->id,
        ])
        ->assertStatus(422);

    // 3. Valid mount exposes ONLY the AOC winner, locks poItems against client tampering, and persists exact AOC values on finalizeOrder()
    $component = Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $awardedFolder->id]);

    expect($component->get('availableSuppliers'))->toHaveCount(1)
        ->and($component->get('selectedSupplierId'))->toBe((string) $this->winnerSupplier->id)
        ->and((float) $component->get('computedTotal'))->toBe(7500.0);

    expect(fn () => $component->set('poItems.0.unit_price', 99999.00))
        ->toThrow(\Exception::class, 'Cannot update locked property');

    $component
        ->set('checkAbcApproved', true)
        ->set('checkApprovedPr', true)
        ->call('finalizeOrder')
        ->assertHasNoErrors()
        ->assertDispatched('po-created');

    $po = $awardedFolder->fresh('purchaseOrder')->purchaseOrder;
    expect($po)->not->toBeNull()
        ->and((string) $po->supplier_id)->toBe((string) $this->winnerSupplier->id)
        ->and((float) $po->total_amount)->toBe(7500.0)
        ->and((float) $po->items_json[0]['unit_price'])->toBe(1500.0)
        ->and((float) $po->items_json[0]['qty'])->toBe(5.0);
});

test('Approved AOC directly assigns and launches PO or JO wizard from deep-link query parameters', function () {
    [$poFolder] = createApprovedAocFolderForTest($this, 'AWARDED', 'Office Supplies & Equipment');
    [$joFolder] = createApprovedAocFolderForTest($this, 'AWARDED', 'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.)');

    Livewire::actingAs($this->procUser)
        ->withQueryParams([
            'create_folder' => $poFolder->id,
            'create_supplier' => (string) $this->winnerSupplier->id,
        ])
        ->test(PurchaseOrdersPortal::class)
        ->assertSet('isCreatingOrEditingOrder', true)
        ->assertSet('wizardFolderId', $poFolder->id)
        ->assertSet('wizardSupplierId', (string) $this->winnerSupplier->id);

    Livewire::actingAs($this->procUser)
        ->withQueryParams([
            'create_folder' => $joFolder->id,
            'create_supplier' => (string) $this->winnerSupplier->id,
        ])
        ->test(JobOrdersPortal::class)
        ->assertSet('isCreatingOrEditingOrder', true)
        ->assertSet('wizardFolderId', $joFolder->id)
        ->assertSet('wizardSupplierId', (string) $this->winnerSupplier->id);
});

test('Amending an AOC voids unapproved PO, reopens AOC so winning supplier can be changed, and is blocked once PO is RVP-approved', function () {
    [$folder, $item, $winQ, $loseQ] = createApprovedAocFolderForTest($this, 'PO_RELEASED');

    $draftPo = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-901',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_CREATED',
        'delivery_status' => 'PENDING_APPROVAL',
        'supplier_id' => $this->winnerSupplier->id,
        'total_amount' => 7500.00,
    ]);

    ApprovalTask::create([
        'document_type' => PurchaseOrder::class,
        'document_id' => $draftPo->id,
        'target_employee_id' => $this->procEmp->id,
        'status' => 'PENDING',
        'tracking_number' => $draftPo->po_number,
        'document_label' => 'Purchase Order (PO)',
        'originating_office' => 'GSU',
    ]);

    // 1. Amend AOC -> cancels unapproved PO, clears AOC signatures, sets status = FOR_AOC
    Livewire::actingAs($this->procUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $folder->id, 'activeTab' => 'aoc'])
        ->call('openAmendAocModal')
        ->assertSet('showAmendAocModal', true)
        ->set('amendAocReason', 'Supplier cannot honor quoted stock; re-awarding to 2nd lowest bidder in AOC.')
        ->call('confirmAmendAoc')
        ->assertHasNoErrors();

    $folder->refresh();
    $draftPo->refresh();

    expect($draftPo->status)->toBe('CANCELLED')
        ->and($draftPo->routing_status)->toBe('CANCELLED')
        ->and($folder->status)->toBe('FOR_AOC')
        ->and($folder->aoc_signed_at)->toBeNull()
        ->and($folder->aoc_ass_signed_at)->toBeNull()
        ->and($folder->logs()->where('action', 'AOC_AMENDED_REOPENED')->exists())->toBeTrue();

    // 2. Regional Canvasser switches winner to 2nd supplier & re-signs AOC
    Livewire::actingAs($this->canvasserUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $folder->id, 'activeTab' => 'aoc'])
        ->set("selectedWinners.{$item->id}", (string) $loseQ->id)
        ->set("overrideReasons.{$item->id}", 'First bidder withdrew capability; awarded to second lowest compliant bidder.')
        ->call('finalizeAndSignAoc')
        ->assertHasNoErrors();

    // Simulate GSU/ASS re-approval
    $folder->update([
        'status' => 'AWARDED',
        'aoc_gsu_signed_at' => now(),
        'aoc_ass_signed_at' => now(),
    ]);

    // New PO wizard now strictly reflects the NEW AOC winner (losingSupplier @ ₱8,750)
    $wizard = Livewire::actingAs($this->procUser)
        ->test(PoJoCreationWizard::class, ['folderId' => $folder->id]);

    expect($wizard->get('selectedSupplierId'))->toBe((string) $this->losingSupplier->id)
        ->and((float) $wizard->get('computedTotal'))->toBe(8750.0);

    // 3. Once PO completes RVP approval, AOC amendment is blocked
    $approvedPo = PurchaseOrder::create([
        'folder_id' => $folder->id,
        'po_number' => '2612P-902',
        'order_type' => 'PO',
        'po_date' => '2026-12-22',
        'status' => 'ISSUED',
        'routing_status' => 'PO_RETURNED_TO_PROCUREMENT',
        'rvp_signed_at' => now(),
        'delivery_status' => 'PENDING_FORWARD',
        'supplier_id' => $this->losingSupplier->id,
        'total_amount' => 8750.00,
    ]);

    $ws = Livewire::actingAs($this->procUser)
        ->test(CanvassAndAocWorkspace::class, ['folderId' => $folder->id, 'activeTab' => 'aoc']);

    expect($ws->instance()->canAmendApprovedAoc())->toBeFalse();
});
