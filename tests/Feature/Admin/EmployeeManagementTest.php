<?php

use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // Seed standard test office
    Office::create(['name' => 'General Services Unit', 'acronym' => 'GSU', 'type' => 'UNIT']);
});

test('non-admin users cannot access employee management', function () {
    $user = User::factory()->create(); // standard user, no roles

    $this->actingAs($user);

    $response = $this->get('/admin/employees');
    $response->assertStatus(403);
});

test('admin users can access employee management', function () {
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    $response = $this->get('/admin/employees');
    $response->assertStatus(200);
});

test('admin can create a new employee record', function () {
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    Volt::test('admin.employee-management')
        ->set('empIdNumber', 'TEST1234')
        ->set('empFullname', 'TEST EMPLOYEE')
        ->set('empDesignation', 'Test Staff')
        ->set('empSalaryGrade', 10)
        ->set('empOfficeDivision', 'GSU')
        ->set('empStatus', 'PERMANENT')
        ->call('saveEmployee')
        ->assertHasNoErrors();

    $this->assertTrue(Employee::where('id_number', 'TEST1234')->exists());
    $emp = Employee::where('id_number', 'TEST1234')->first();
    $this->assertEquals('TEST EMPLOYEE', $emp->fullname);
});

test('admin can edit an existing employee record', function () {
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    $emp = Employee::create([
        'id_number' => 'EDIT1234',
        'fullname' => 'ORIGINAL NAME',
        'designation' => 'Original Staff',
        'salary_grade' => 5,
        'office_division' => 'GSU',
        'employment_status' => 'PERMANENT',
    ]);

    $this->actingAs($admin);

    Volt::test('admin.employee-management')
        ->call('openEditModal', $emp->id)
        ->set('empFullname', 'UPDATED NAME')
        ->call('saveEmployee')
        ->assertHasNoErrors();

    $this->assertEquals('UPDATED NAME', $emp->fresh()->fullname);
});

test('admin can bulk import employees from pasted text', function () {
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    $this->actingAs($admin);

    $bulkData = "BULK001\tBulk Employee A\tOfficer III\t11\tGSU\t\tRegular\n" .
                "BULK002\tBulk Employee B\tOfficer II\t9\tGSU\tProcurement\tCasual";

    Volt::test('admin.employee-management')
        ->set('bulkText', $bulkData)
        ->call('importBulk')
        ->assertHasNoErrors()
        ->assertSet('bulkResults.inserted', 2);

    $this->assertTrue(Employee::where('id_number', 'BULK001')->exists());
    $this->assertTrue(Employee::where('id_number', 'BULK002')->exists());

    $empB = Employee::where('id_number', 'BULK002')->first();
    $this->assertEquals('CASUAL', $empB->employment_status);
});

test('employee management paginates cleanly and resets page when searching', function () {
    $admin = User::factory()->create();
    $admin->assignRole('System Admin');

    foreach (range(1, 20) as $i) {
        Employee::create([
            'id_number' => sprintf('EMP%05d', $i),
            'fullname' => sprintf('EMPLOYEE %02d', $i),
            'designation' => 'Staff',
            'salary_grade' => 10,
            'office_division' => 'GSU',
            'employment_status' => 'PERMANENT',
        ]);
    }

    $this->actingAs($admin);

    Volt::test('admin.employee-management')
        ->assertSee('Pagination Navigation')
        ->assertSee('EMPLOYEE 01')
        ->assertDontSee('EMPLOYEE 20')
        ->call('gotoPage', 2)
        ->assertSee('EMPLOYEE 20')
        ->set('search', 'EMPLOYEE 01')
        ->assertSee('EMPLOYEE 01');
});
