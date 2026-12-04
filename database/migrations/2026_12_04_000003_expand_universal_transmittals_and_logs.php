<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transmittals', function (Blueprint $table) {
            if (!Schema::hasColumn('transmittals', 'from_office_id')) {
                $table->unsignedBigInteger('from_office_id')->nullable()->after('from_office');
            }
            if (!Schema::hasColumn('transmittals', 'to_office_id')) {
                $table->unsignedBigInteger('to_office_id')->nullable()->after('to_office');
            }
            if (!Schema::hasColumn('transmittals', 'to_employee_id')) {
                $table->unsignedBigInteger('to_employee_id')->nullable()->after('to_office_id');
            }
            if (!Schema::hasColumn('transmittals', 'to_role')) {
                $table->string('to_role', 80)->nullable()->after('to_employee_id');
            }
            if (!Schema::hasColumn('transmittals', 'status')) {
                $table->string('status', 30)->default('IN_TRANSIT')->after('received_at');
            }
        });

        Schema::table('approval_tasks', function (Blueprint $table) {
            if (!Schema::hasColumn('approval_tasks', 'transmittal_id')) {
                $table->uuid('transmittal_id')->nullable()->after('document_id');
            }
            if (!Schema::hasColumn('approval_tasks', 'received_at')) {
                $table->timestamp('received_at')->nullable()->after('viewed_by_employee_id');
            }
            if (!Schema::hasColumn('approval_tasks', 'received_by_employee_id')) {
                $table->unsignedBigInteger('received_by_employee_id')->nullable()->after('received_at');
            }
        });

        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'gsu_received_at')) {
                $table->timestamp('gsu_received_at')->nullable()->after('gsu_checklist');
            }
            if (!Schema::hasColumn('procurement_folders', 'gsu_received_by_id')) {
                $table->unsignedBigInteger('gsu_received_by_id')->nullable()->after('gsu_received_at');
            }
        });

        if (!Schema::hasTable('transmittal_logs')) {
            Schema::create('transmittal_logs', function (Blueprint $table) {
                $table->id();
                $table->uuid('transmittal_id');
                $table->uuid('procurement_folder_id')->nullable();
                $table->string('action', 30); // FORWARDED, RECEIVED
                $table->unsignedBigInteger('actor_employee_id')->nullable();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('from_office')->nullable();
                $table->string('to_office')->nullable();
                $table->unsignedBigInteger('to_employee_id')->nullable();
                $table->text('remarks')->nullable();
                $table->timestamp('logged_at');
                $table->timestamps();

                $table->foreign('transmittal_id')->references('id')->on('transmittals')->cascadeOnDelete();
                $table->foreign('procurement_folder_id')->references('id')->on('procurement_folders')->nullOnDelete();
                $table->index(['action', 'logged_at']);
                $table->index('procurement_folder_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transmittal_logs');

        Schema::table('procurement_folders', function (Blueprint $table) {
            $table->dropColumn(['gsu_received_at', 'gsu_received_by_id']);
        });

        Schema::table('approval_tasks', function (Blueprint $table) {
            $table->dropColumn(['transmittal_id', 'received_at', 'received_by_employee_id']);
        });

        Schema::table('transmittals', function (Blueprint $table) {
            $table->dropColumn(['from_office_id', 'to_office_id', 'to_employee_id', 'to_role', 'status']);
        });
    }
};
