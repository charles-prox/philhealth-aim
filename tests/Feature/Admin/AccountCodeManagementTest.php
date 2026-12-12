<?php

use App\Livewire\Admin\AccountCodePortal;
use App\Models\AccountCode;
use App\Models\BudgetYear;
use App\Models\User;
use Database\Seeders\AccountCodeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'System Admin']);
    Role::firstOrCreate(['name' => 'Admin Designate']);

    BudgetYear::create([
        'fiscal_year' => 2026,
        'status' => 'OPEN',
    ]);

    $this->admin = User::factory()->create();
    $this->admin->assignRole('System Admin');

    $this->regularUser = User::factory()->create();
    $this->regularUser->assignRole('Admin Designate');
});

it('restricts Account Codes page to Admin users only', function () {
    $this->actingAs($this->regularUser)
        ->get(route('admin.account-codes'))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('admin.account-codes'))
        ->assertOk()
        ->assertSee('Account Codes Registry');
});

it('seeds all 262 official PhilHealth account codes with correct account groups and active year', function () {
    $this->seed(AccountCodeSeeder::class);

    expect(AccountCode::count())->toBe(262)
        ->and(AccountCode::where('account_code', '5010101001')->first()->account_group)->toBe('PS')
        ->and(AccountCode::where('account_code', '5020301001')->first()->account_group)->toBe('MOOE')
        ->and(AccountCode::where('account_code', '502170100101')->first()->account_group)->toBe('BENEFITS')
        ->and(AccountCode::where('account_code', '50301040')->first()->account_group)->toBe('FINEX')
        ->and(AccountCode::where('account_code', '10605030')->first()->account_group)->toBe('CO')
        ->and(AccountCode::forYear(2026)->count())->toBe(262);
});

it('allows Admin to add, edit with multiple years, deactivate, soft-remove, and restore account codes', function () {
    // 1. Create with single year + custom year
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('openCreateModal')
        ->set('form.account_code', '5029999901')
        ->set('form.account_name', 'Special Regional Operations Expense')
        ->set('form.account_group', 'MOOE')
        ->set('form.active_years', [2026])
        ->set('form.customYear', '2027')
        ->call('addCustomFormYear')
        ->set('form.description', 'Active for CY 2026 and CY 2027')
        ->call('save')
        ->assertHasNoErrors();

    $account = AccountCode::where('account_code', '5029999901')->firstOrFail();
    expect($account->active_years)->toBe([2026, 2027])
        ->and($account->is_active)->toBeTrue();

    // 2. Edit to remove 2027 so it is only active in 2026
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('openEditModal', $account->id)
        ->set('form.account_name', 'Special Regional Operations Expense (Updated)')
        ->call('toggleFormYear', 2027)
        ->call('save')
        ->assertHasNoErrors();

    $account->refresh();
    expect($account->account_name)->toBe('Special Regional Operations Expense (Updated)')
        ->and($account->active_years)->toBe([2026])
        ->and($account->isActiveForYear(2026))->toBeTrue()
        ->and($account->isActiveForYear(2027))->toBeFalse();

    // 3. Deactivate -> excluded from Budget Officer options
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('toggleStatus', $account->id);

    expect($account->fresh()->is_active)->toBeFalse()
        ->and(AccountCode::groupedOptionsForYear(2026))->toBeEmpty();

    // 4. Reactivate
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('toggleStatus', $account->id);

    expect($account->fresh()->is_active)->toBeTrue()
        ->and(AccountCode::groupedOptionsForYear(2026))->not->toBeEmpty();

    // 5. Soft-remove (archive) -> hidden from active queries, preserved in DB
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('promptSoftDelete', $account->id)
        ->assertSet('showConfirmModal', true)
        ->call('executeConfirmedAction')
        ->assertSet('showConfirmModal', false);

    expect(AccountCode::find($account->id))->toBeNull()
        ->and(AccountCode::onlyTrashed()->find($account->id))->not->toBeNull()
        ->and(AccountCode::groupedOptionsForYear(2026))->toBeEmpty();

    // 6. Restore
    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->set('filterStatus', 'archived')
        ->call('promptRestore', $account->id)
        ->call('executeConfirmedAction');

    expect(AccountCode::find($account->id))->not->toBeNull();
});

it('carries over only active accounts from a source year to a target year and filters Budget Officer dropdown per year', function () {
    $continuing = AccountCode::create([
        'account_code' => '5020301001',
        'account_name' => 'Office Supplies Expenses - Regular Office Supplies',
        'account_group' => 'MOOE',
        'active_years' => [2026],
        'is_active' => true,
    ]);

    $deactivated = AccountCode::create([
        'account_code' => '5021199006',
        'account_name' => 'Project Based/Contractors COVID Hazard Pay',
        'account_group' => 'MOOE',
        'active_years' => [2026],
        'is_active' => false,
    ]);

    Livewire::actingAs($this->admin)
        ->test(AccountCodePortal::class)
        ->call('openCarryOverModal')
        ->set('carrySourceYear', 2026)
        ->set('carryTargetYear', 2027)
        ->call('executeCarryOver')
        ->assertHasNoErrors();

    expect($continuing->fresh()->active_years)->toBe([2026, 2027])
        ->and($deactivated->fresh()->active_years)->toBe([2026]);

    $options2027 = AccountCode::groupedOptionsForYear(2027);
    $flat2027 = collect($options2027)->collapse()->all();

    expect($flat2027)->toHaveKey('5020301001 - Office Supplies Expenses - Regular Office Supplies')
        ->and($flat2027)->not->toHaveKey('5021199006 - Project Based/Contractors COVID Hazard Pay');
});
