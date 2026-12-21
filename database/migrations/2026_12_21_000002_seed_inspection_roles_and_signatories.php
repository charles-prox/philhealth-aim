<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $viewInventory = Permission::firstOrCreate(['name' => 'view inventory']);
        $manageProcurement = Permission::firstOrCreate(['name' => 'manage procurement']);

        foreach (['Inspection Committee Chairman', 'Inspection Committee Member'] as $roleName) {
            $role = Role::firstOrCreate(['name' => $roleName]);
            $role->givePermissionTo([$viewInventory, $manageProcurement]);
        }

        $slots = [
            [
                'position_code' => 'INSPECTION_CHAIRMAN',
                'position_title' => 'Chairman — Inspection Committee',
            ],
            [
                'position_code' => 'INSPECTION_MEMBER_1',
                'position_title' => 'Member 1 — Inspection Committee',
            ],
            [
                'position_code' => 'INSPECTION_MEMBER_2',
                'position_title' => 'Member 2 — Inspection Committee',
            ],
            [
                'position_code' => 'INSPECTION_MEMBER_3',
                'position_title' => 'Member 3 — Inspection Committee',
            ],
            [
                'position_code' => 'SUPPLY_OFFICER',
                'position_title' => 'Supply Officer (IAR Acceptance)',
            ],
        ];

        foreach ($slots as $slot) {
            $exists = DB::table('signatory_registry')
                ->where('position_code', $slot['position_code'])
                ->whereNull('office_id')
                ->exists();

            if (!$exists) {
                DB::table('signatory_registry')->insert([
                    'position_code' => $slot['position_code'],
                    'position_title' => $slot['position_title'],
                    'office_id' => null,
                    'primary_employee_id' => null,
                    'oic_primary_employee_id' => null,
                    'oic_secondary_employee_id' => null,
                    'active_holder' => 'PRIMARY',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('signatory_registry')
            ->whereNull('office_id')
            ->whereIn('position_code', [
                'INSPECTION_CHAIRMAN',
                'INSPECTION_MEMBER_1',
                'INSPECTION_MEMBER_2',
                'INSPECTION_MEMBER_3',
                'SUPPLY_OFFICER',
            ])
            ->delete();
    }
};
