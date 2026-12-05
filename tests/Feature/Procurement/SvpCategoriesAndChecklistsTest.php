<?php

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Livewire\Admin\CategoryManagementPortal;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementCategory;
use App\Models\ProcurementCategoryRequest;
use App\Models\ProcurementFolder;
use App\Models\User;
use App\Services\TransmittalService;
use Database\Seeders\ProcurementCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Admin']);
    Role::firstOrCreate(['name' => 'Procurement Officer']);

    $this->office = Office::firstOrCreate(
        ['acronym' => 'GSU'],
        ['name' => 'General Services Unit', 'type' => 'DIVISION']
    );

    $this->employee = Employee::create([
        'fullname' => 'MARIA SANTOS',
        'designation' => 'Procurement Officer',
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);

    $this->adminUser = User::factory()->create([
        'employee_id' => $this->employee->id,
        'office_id' => $this->office->id,
    ]);
    $this->adminUser->assignRole('Admin', 'Procurement Officer');
});

it('completely removes the Category Request database table, model, and route', function () {
    expect(Schema::hasTable('procurement_category_requests'))->toBeFalse()
        ->and(class_exists(ProcurementCategoryRequest::class))->toBeFalse();

    $this->actingAs($this->adminUser)
        ->get('/admin/category-requests')
        ->assertNotFound();
});

it('seeds the 8 individual Small Value Procurement categories grouped across SVP1–SVP4 with exact CM 2026-0001 checklists', function () {
    // Insert a legacy non-SVP category to verify seeder purges non-SVP entries
    ProcurementCategory::create([
        'name' => 'Legacy Non-SVP Category',
        'uacs_code' => '50203010',
        'budget_class' => 'MOOE',
        'tracking_type' => 'CONSUMABLE',
        'audit_requirement' => 'Old Log',
    ]);

    $this->seed(ProcurementCategorySeeder::class);

    $categories = ProcurementCategory::svpOnly()->get();

    expect(ProcurementCategory::count())->toBe(8)
        ->and($categories->where('svp_code', 'SVP1')->pluck('name')->values()->all())->toBe([
            'Catering Services',
            'Training Providers',
            'Marketing & Promotional Items - Customized',
            'Give-Away',
            'Leasehold Improvements',
        ])
        ->and($categories->where('svp_code', 'SVP2')->count())->toBe(1)
        ->and($categories->where('svp_code', 'SVP3')->count())->toBe(1)
        ->and($categories->where('svp_code', 'SVP4')->count())->toBe(1);

    // Verify grouped dropdown options structure per SVP
    $grouped = ProcurementCategory::groupedDropdownOptions();
    expect(array_keys($grouped))->toBe([
        'SVP1 — Small Value Procurement',
        'SVP2 — Small Value Procurement',
        'SVP3 — Small Value Procurement',
        'SVP4 — Small Value Procurement',
    ])
        ->and(count($grouped['SVP1 — Small Value Procurement']))->toBe(5)
        ->and($grouped['SVP1 — Small Value Procurement']['Catering Services'])->toBe('Catering Services')
        ->and($grouped['SVP1 — Small Value Procurement']['Training Providers'])->toBe('Training Providers');

    $expectedCounts = [
        'SVP1' => ['total' => 9, 'required' => 7, 'optional' => 2],
        'SVP2' => ['total' => 14, 'required' => 8, 'optional' => 6],
        'SVP3' => ['total' => 8, 'required' => 6, 'optional' => 2],
        'SVP4' => ['total' => 9, 'required' => 7, 'optional' => 2],
    ];

    foreach ($categories as $category) {
        $expected = $expectedCounts[$category->svp_code];
        expect(count($category->checklist_items))->toBe($expected['total'])
            ->and($category->required_checklist_count)->toBe($expected['required'])
            ->and($category->optional_checklist_count)->toBe($expected['optional']);
    }
});

it('displays individual categories as a grouped list per SVP on the Procurement Categories page and opens the checklist modal', function () {
    $this->seed(ProcurementCategorySeeder::class);

    $svp2 = ProcurementCategory::where('svp_code', 'SVP2')->firstOrFail();

    $this->actingAs($this->adminUser)
        ->get(route('admin.categories'))
        ->assertOk()
        ->assertSee('SVP1')
        ->assertSee('Catering Services')
        ->assertSee('Training Providers')
        ->assertSee('Marketing & Promotional Items - Customized')
        ->assertSee('Give-Away')
        ->assertSee('Leasehold Improvements')
        ->assertSee('SVP2')
        ->assertSee('SVP3')
        ->assertSee('SVP4')
        ->assertDontSee('Category Requests');

    Livewire::actingAs($this->adminUser)
        ->test(CategoryManagementPortal::class)
        ->call('openChecklistModal', $svp2->id)
        ->assertSet('showChecklistModal', true)
        ->assertSee('Pre/Post Repair Inspection Report Form (for repairs)')
        ->assertSee('Technical Evaluation and Repair Form')
        ->call('closeChecklistModal')
        ->assertSet('showChecklistModal', false);
});

it('matches the Procurement Officer GSU checklist to the selected individual SVP category and enforces only required items', function () {
    Bus::fake([GenerateProcurementDocumentsJob::class]);
    $this->seed(ProcurementCategorySeeder::class);

    $service = app(TransmittalService::class);

    $categoryChecks = [
        'Catering Services' => [
            'svp_code' => 'SVP1',
            'count' => 9,
            'unique_snippet' => 'Abstract of Quotations (for determination of ABC) with valid quotations from at least three (3) suppliers',
        ],
        'Training Providers' => [
            'svp_code' => 'SVP1',
            'count' => 9,
            'unique_snippet' => 'Abstract of Quotations (for determination of ABC) with valid quotations from at least three (3) suppliers',
        ],
        'Repairs and Maintenance (Motor Vehicle, Appliances, Office Equipment, IT Equipment, etc.) - applicable for items outside the warranty' => [
            'svp_code' => 'SVP2',
            'count' => 14,
            'unique_snippet' => 'Pre/Post Repair Inspection Report Form (for repairs)',
        ],
        'Non-Common-Use Supplies and Equipment (Non-CSE), non-bulk procurement' => [
            'svp_code' => 'SVP3',
            'count' => 8,
            'unique_snippet' => 'Technical Specifications signed based on DSA',
        ],
        'Common-Use Supplies and Equipment (CSE)' => [
            'svp_code' => 'SVP4',
            'count' => 9,
            'unique_snippet' => 'Proof of Non-availability of Common-Use Supplies and Equipment (CSE) at Virtual Store',
        ],
    ];

    $seq = 1;
    foreach ($categoryChecks as $catName => $meta) {
        $folder = ProcurementFolder::create([
            'tracking_number' => 'TRK-SVP-' . str_pad((string) $seq++, 3, '0', STR_PAD_LEFT),
            'office_id' => $this->office->id,
            'office_division' => 'GSU',
            'requesting_unit' => $this->office->name,
            'overall_purpose' => "Test {$catName}",
            'procurement_category' => $catName,
            'status' => 'SUBMITTED_TO_GSU',
            'gsu_received_at' => now(),
            'gsu_received_by_id' => $this->employee->id,
            'created_by_id' => $this->adminUser->id,
            'requested_by_id' => $this->employee->id,
        ]);

        $checklist = $service->buildAttachmentChecklist($folder);
        expect($checklist)->toHaveCount($meta['count'])
            ->and($checklist[0]['svp_code'])->toBe($meta['svp_code'])
            ->and(collect($checklist)->pluck('label')->implode(' '))->toContain($meta['unique_snippet']);
    }

    // Test GSU inbox review UI & enforcement on SVP4 (7 required, 2 if-applicable)
    $svp4Folder = ProcurementFolder::where('procurement_category', 'Common-Use Supplies and Equipment (CSE)')->firstOrFail();
    $svp4Checklist = $service->buildAttachmentChecklist($svp4Folder);
    $requiredKeys = collect($svp4Checklist)->where('required', true)->pluck('key')->values()->all();
    $missingOneRequired = array_slice($requiredKeys, 0, -1);

    $this->actingAs($this->adminUser);

    Volt::test('procurement.gsu-inbox-review', ['folderId' => $svp4Folder->id])
        ->assertSee('SVP4 Document Checklist')
        ->assertSee('Proof of Non-availability of Common-Use Supplies and Equipment (CSE) at Virtual Store')
        ->set('checkedItems', $missingOneRequired)
        ->set('prNumber', '2612PR-401')
        ->call('acceptAndRoute')
        ->assertHasErrors('checkedItems');

    Volt::test('procurement.gsu-inbox-review', ['folderId' => $svp4Folder->id])
        ->set('checkedItems', $requiredKeys)
        ->set('prNumber', '2612PR-401')
        ->call('acceptAndRoute')
        ->assertRedirect(route('procurement.admin', ['tab' => 'transmittals']));

    $svp4Folder->refresh();
    expect($svp4Folder->status)->toBe('READY_FOR_TRANSMITTAL')
        ->and($svp4Folder->pr_number)->toBe('2612PR-401')
        ->and($svp4Folder->gsu_checklist)->toHaveCount(9)
        ->and(collect($svp4Folder->gsu_checklist)->where('checked', true)->count())->toBe(7)
        ->and(collect($svp4Folder->gsu_checklist)->where('checked', false)->count())->toBe(2);
});
