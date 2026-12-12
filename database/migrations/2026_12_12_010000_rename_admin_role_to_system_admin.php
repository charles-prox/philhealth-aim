<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Renames the "Admin" role to "System Admin" so it is clearly distinct from
 * "Admin Designate", "Admin Head", and "CU Admin Officer". Existing user
 * assignments and permissions are preserved (merged if "System Admin" already exists).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->renameRole('Admin', 'System Admin');
    }

    public function down(): void
    {
        $this->renameRole('System Admin', 'Admin');
    }

    protected function renameRole(string $from, string $to): void
    {
        if (Schema::hasTable('roles')) {
            $oldRoles = DB::table('roles')->where('name', $from)->get();

            foreach ($oldRoles as $oldRole) {
                $targetRole = DB::table('roles')
                    ->where('name', $to)
                    ->where('guard_name', $oldRole->guard_name)
                    ->first();

                if (!$targetRole) {
                    DB::table('roles')->where('id', $oldRole->id)->update([
                        'name' => $to,
                        'updated_at' => now(),
                    ]);

                    continue;
                }

                foreach (DB::table('model_has_roles')->where('role_id', $oldRole->id)->get() as $a) {
                    $exists = DB::table('model_has_roles')
                        ->where('role_id', $targetRole->id)
                        ->where('model_type', $a->model_type)
                        ->where('model_id', $a->model_id)
                        ->exists();
                    if (!$exists) {
                        DB::table('model_has_roles')->insert([
                            'role_id' => $targetRole->id,
                            'model_type' => $a->model_type,
                            'model_id' => $a->model_id,
                        ]);
                    }
                }

                foreach (DB::table('role_has_permissions')->where('role_id', $oldRole->id)->get() as $rp) {
                    $exists = DB::table('role_has_permissions')
                        ->where('role_id', $targetRole->id)
                        ->where('permission_id', $rp->permission_id)
                        ->exists();
                    if (!$exists) {
                        DB::table('role_has_permissions')->insert([
                            'role_id' => $targetRole->id,
                            'permission_id' => $rp->permission_id,
                        ]);
                    }
                }

                DB::table('model_has_roles')->where('role_id', $oldRole->id)->delete();
                DB::table('role_has_permissions')->where('role_id', $oldRole->id)->delete();
                DB::table('roles')->where('id', $oldRole->id)->delete();
            }

            if (class_exists(PermissionRegistrar::class)) {
                app()[PermissionRegistrar::class]->forgetCachedPermissions();
            }
        }

        if (Schema::hasTable('transmittals') && Schema::hasColumn('transmittals', 'to_role')) {
            DB::table('transmittals')->where('to_role', $from)->update([
                'to_role' => $to,
                'updated_at' => now(),
            ]);
        }
    }
};
