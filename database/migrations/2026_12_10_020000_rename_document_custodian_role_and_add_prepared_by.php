<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add prepared_by_id & prepared_by_designation to procurement_folders
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'prepared_by_id')) {
                $table->unsignedBigInteger('prepared_by_id')->nullable()->after('created_by_id');
                $table->foreign('prepared_by_id')
                    ->references('id')
                    ->on('employees')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'prepared_by_designation')) {
                $table->string('prepared_by_designation')->nullable()->after('prepared_by_id');
            }
        });

        // 2. Rename "Document custodian" / "Document Custodian" role to "Admin Designate"
        if (Schema::hasTable('roles')) {
            $oldRoles = DB::table('roles')
                ->whereRaw("LOWER(name) = 'document custodian'")
                ->get();

            $targetRole = DB::table('roles')
                ->where('name', 'Admin Designate')
                ->first();

            foreach ($oldRoles as $oldRole) {
                if (!$targetRole) {
                    DB::table('roles')
                        ->where('id', $oldRole->id)
                        ->update([
                            'name' => 'Admin Designate',
                            'updated_at' => now(),
                        ]);
                    $targetRole = DB::table('roles')->where('id', $oldRole->id)->first();
                } else {
                    // Merge assignments & permissions into existing Admin Designate role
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
    }

    public function down(): void
    {
        if (Schema::hasTable('roles')) {
            DB::table('roles')
                ->where('name', 'Admin Designate')
                ->update([
                    'name' => 'Document custodian',
                    'updated_at' => now(),
                ]);

            if (class_exists(PermissionRegistrar::class)) {
                app()[PermissionRegistrar::class]->forgetCachedPermissions();
            }
        }

        Schema::table('procurement_folders', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_folders', 'prepared_by_id')) {
                $table->dropForeign(['prepared_by_id']);
                $table->dropColumn('prepared_by_id');
            }
            if (Schema::hasColumn('procurement_folders', 'prepared_by_designation')) {
                $table->dropColumn('prepared_by_designation');
            }
        });
    }
};
