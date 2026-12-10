<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            $oldRoles = DB::table('roles')
                ->whereRaw("LOWER(name) = 'cu processor'")
                ->get();

            $targetRole = DB::table('roles')
                ->where('name', 'CU Admin Officer')
                ->first();

            foreach ($oldRoles as $oldRole) {
                if (!$targetRole) {
                    DB::table('roles')
                        ->where('id', $oldRole->id)
                        ->update([
                            'name' => 'CU Admin Officer',
                            'updated_at' => now(),
                        ]);
                    $targetRole = DB::table('roles')->where('id', $oldRole->id)->first();
                } else {
                    $assignments = DB::table('model_has_roles')->where('role_id', $oldRole->id)->get();
                    foreach ($assignments as $a) {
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

                    $rolePerms = DB::table('role_has_permissions')->where('role_id', $oldRole->id)->get();
                    foreach ($rolePerms as $rp) {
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
            }

            if (class_exists(PermissionRegistrar::class)) {
                app()[PermissionRegistrar::class]->forgetCachedPermissions();
            }
        }

        if (Schema::hasTable('transmittals') && Schema::hasColumn('transmittals', 'to_role')) {
            DB::table('transmittals')
                ->where('to_role', 'CU Processor')
                ->update([
                    'to_role' => 'CU Admin Officer',
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('transmittals') && Schema::hasColumn('transmittals', 'to_role')) {
            DB::table('transmittals')
                ->where('to_role', 'CU Admin Officer')
                ->update([
                    'to_role' => 'CU Processor',
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable('roles')) {
            DB::table('roles')
                ->where('name', 'CU Admin Officer')
                ->update([
                    'name' => 'CU Processor',
                    'updated_at' => now(),
                ]);

            if (class_exists(PermissionRegistrar::class)) {
                app()[PermissionRegistrar::class]->forgetCachedPermissions();
            }
        }
    }
};
