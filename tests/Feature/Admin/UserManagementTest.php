<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->office = Office::create([
        'name' => 'General Services Unit',
        'acronym' => 'GSU',
        'type' => 'UNIT',
    ]);
});

test('admin can assign both Admin and Procurement Officer roles to their own account', function () {
    $admin = User::factory()->create([
        'username' => '12345678',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('openEditModal', $admin->id)
        ->assertSet('userRoles', ['System Admin'])
        ->set('userRoles', ['System Admin', 'Procurement Officer'])
        ->call('saveUser')
        ->assertHasNoErrors();

    $admin->refresh();
    expect($admin->hasRole('System Admin'))->toBeTrue();
    expect($admin->hasRole('Procurement Officer'))->toBeTrue();
});

test('admin can create a new user with multiple roles', function () {
    $admin = User::factory()->create([
        'username' => '11111111',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('openCreateModal')
        ->set('userName', 'Dual Role Officer')
        ->set('userUsername', '87654321')
        ->set('userEmail', 'dualrole@philhealth.gov.ph')
        ->set('userOfficeId', $this->office->id)
        ->set('userRoles', ['System Admin', 'Procurement Officer'])
        ->set('userPassword', 'Password123!')
        ->set('userPassword_confirmation', 'Password123!')
        ->call('saveUser')
        ->assertHasNoErrors();

    $created = User::where('username', '87654321')->firstOrFail();
    expect($created->hasRole('System Admin'))->toBeTrue();
    expect($created->hasRole('Procurement Officer'))->toBeTrue();
});

test('user management requires at least one role', function () {
    $admin = User::factory()->create([
        'username' => '22222222',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('openEditModal', $admin->id)
        ->set('userRoles', [])
        ->call('saveUser')
        ->assertHasErrors(['userRoles']);
});

test('editing a user and selecting an HRIS employee profile updates full name, HRIS ID, and office', function () {
    $admin = User::factory()->create([
        'username' => '44444444',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $otherOffice = Office::create([
        'name' => 'Management Services Division',
        'acronym' => 'MSD',
        'type' => 'DIVISION',
    ]);

    $targetUser = User::factory()->create([
        'name' => 'OLD NAME',
        'username' => '00000001',
        'office_id' => $this->office->id,
    ]);
    $targetUser->assignRole('Procurement Officer');

    $employee = Employee::create([
        'id_number' => '99887766',
        'fullname' => 'JUAN DELA CRUZ',
        'designation' => 'Division Chief',
        'salary_grade' => 24,
        'office_division' => 'MSD',
        'employment_status' => 'PERMANENT',
    ]);

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('openEditModal', $targetUser->id)
        ->assertSet('userName', 'OLD NAME')
        ->assertSet('userUsername', '00000001')
        ->assertSet('userOfficeId', $this->office->id)
        ->call('selectEmployee', $employee->id)
        ->assertSet('userName', 'JUAN DELA CRUZ')
        ->assertSet('userUsername', '99887766')
        ->assertSet('userOfficeId', $otherOffice->id)
        ->call('saveUser')
        ->assertHasNoErrors();

    $targetUser->refresh();
    expect($targetUser->name)->toBe('JUAN DELA CRUZ');
    expect($targetUser->username)->toBe('99887766');
    expect($targetUser->office_id)->toBe($otherOffice->id);
    expect($targetUser->employee_id)->toBe($employee->id);
});

test('creating a new user and selecting an HRIS employee profile auto-fills full name, HRIS ID, and office', function () {
    $admin = User::factory()->create([
        'username' => '55555555',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $otherOffice = Office::create([
        'name' => 'Finance Management Section',
        'acronym' => 'FMS',
        'type' => 'SECTION',
    ]);

    $employee = Employee::create([
        'id_number' => '77665544',
        'fullname' => 'MARIA CLARA',
        'designation' => 'Budget Officer',
        'salary_grade' => 18,
        'office_division' => 'FMS',
        'employment_status' => 'PERMANENT',
    ]);

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('openCreateModal')
        ->call('selectEmployee', $employee->id)
        ->assertSet('userName', 'MARIA CLARA')
        ->assertSet('userUsername', '77665544')
        ->assertSet('userOfficeId', $otherOffice->id)
        ->assertSet('userEmail', 'maria@philhealth.gov.ph')
        ->assertSee('Locked to linked HRIS Employee Profile');
});

test('admin can deactivate and reactivate a user and filter by status', function () {
    $admin = User::factory()->create([
        'name' => 'SYSTEM ADMIN',
        'username' => '66666666',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $formerStaff = User::factory()->create([
        'name' => 'FORMER STAFF',
        'username' => '77777777',
        'office_id' => $this->office->id,
    ]);
    $formerStaff->assignRole('Procurement Officer');

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('toggleActiveStatus', $formerStaff->id)
        ->assertSet('statusFilter', 'all')
        ->assertSee('FORMER STAFF')
        ->set('statusFilter', 'active')
        ->assertDontSee('FORMER STAFF')
        ->set('statusFilter', 'deactivated')
        ->assertSee('FORMER STAFF')
        ->call('toggleActiveStatus', $formerStaff->id);

    $formerStaff->refresh();
    expect($formerStaff->is_active)->toBeTrue();
    expect($formerStaff->deactivated_at)->toBeNull();
});

test('admin cannot deactivate their own account', function () {
    $admin = User::factory()->create([
        'username' => '88888888',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    Volt::test('admin.user-management')
        ->call('toggleActiveStatus', $admin->id);

    expect($admin->fresh()->is_active)->toBeTrue();
});

test('deactivated users are blocked from logging in and forced out of active sessions', function () {
    $deactivated = User::factory()->create([
        'username' => '99999999',
        'password' => bcrypt('Password123!'),
        'is_active' => false,
        'deactivated_at' => now(),
    ]);

    Volt::test('pages.auth.login')
        ->set('form.username', '99999999')
        ->set('form.password', 'Password123!')
        ->call('login')
        ->assertHasErrors(['form.username']);

    $this->assertGuest();

    // If a deactivated user already holds a session, middleware logs them out on next request
    $this->actingAs($deactivated)
        ->get('/dashboard')
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('app version config resolves to a non-empty version and renders in user management page footer', function () {
    $admin = User::factory()->create([
        'username' => '33333333',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    expect(config('app.version'))->toBeString()->not->toBeEmpty();

    $this->get('/admin/users')
        ->assertOk()
        ->assertSee(config('app.version'));
});

test('creating a new user assigns the default password and forces password change on first login', function () {
    $office = Office::firstOrCreate(
        ['name' => 'General Services Unit'],
        ['acronym' => 'GSU', 'type' => 'UNIT']
    );

    $admin = User::factory()->create([
        'username' => '80000001',
        'office_id' => $office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    // Create a user using the default password without manually typing any password
    Volt::test('admin.user-management')
        ->call('openCreateModal')
        ->assertSet('useDefaultPassword', true)
        ->set('userName', 'New Hire User')
        ->set('userUsername', '80000002')
        ->set('userEmail', 'newhire@philhealth.gov.ph')
        ->set('userOfficeId', $office->id)
        ->set('userRoles', ['Procurement Officer'])
        ->call('saveUser')
        ->assertHasNoErrors();

    $defaultPassword = (string) config('auth.default_user_password');
    $newUser = User::where('username', '80000002')->firstOrFail();

    expect($newUser->must_change_password)->toBeTrue()
        ->and($newUser->password_changed_at)->toBeNull()
        ->and(Hash::check($defaultPassword, $newUser->password))->toBeTrue();

    // Sign out admin and log in as the newly created user using the default password
    $this->post('/logout');

    Volt::test('pages.auth.login')
        ->set('form.username', '80000002')
        ->set('form.password', $defaultPassword)
        ->call('login')
        ->assertRedirect(route('password.force-change', absolute: false));

    // Middleware blocks access to dashboard and other routes until password is changed
    $this->get('/dashboard')->assertRedirect(route('password.force-change'));
    $this->get('/transmittals')->assertRedirect(route('password.force-change'));
    $this->get(route('password.force-change'))->assertOk();

    // Reusing the same default password must fail validation
    Volt::test('pages.auth.force-change-password')
        ->set('current_password', $defaultPassword)
        ->set('password', $defaultPassword)
        ->set('password_confirmation', $defaultPassword)
        ->call('updatePassword')
        ->assertHasErrors(['password']);

    // Setting a new personal password clears must_change_password and redirects to dashboard
    Volt::test('pages.auth.force-change-password')
        ->set('current_password', $defaultPassword)
        ->set('password', 'MySecureNewPass!2026')
        ->set('password_confirmation', 'MySecureNewPass!2026')
        ->call('updatePassword')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $newUser->refresh();
    expect($newUser->must_change_password)->toBeFalse()
        ->and($newUser->password_changed_at)->not->toBeNull()
        ->and(Hash::check('MySecureNewPass!2026', $newUser->password))->toBeTrue();

    // Dashboard is now accessible
    $this->get('/dashboard')->assertOk();
});

test('administration pages display their own navbar header title and clarify that document signatories come from Signatories & Offices', function () {
    $admin = User::factory()->create([
        'username' => '44444444',
        'office_id' => $this->office->id,
    ]);
    $admin->assignRole('System Admin');

    $this->actingAs($admin)
        ->get(route('admin.users'))
        ->assertOk()
        ->assertSee('User Management')
        ->assertSee('Signatories &amp; Offices', false)
        ->assertSee('not from System User accounts');

    $this->actingAs($admin)
        ->get(route('admin.employees'))
        ->assertOk()
        ->assertSee('Employee Directory');

    $this->actingAs($admin)
        ->get(route('admin.signatory'))
        ->assertOk()
        ->assertSee('Signatories &amp; Offices', false)
        ->assertSee('Official Document Signatories Source of Truth');
});
