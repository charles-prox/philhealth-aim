<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'pre_cancellation_status')) {
                $table->string('pre_cancellation_status', 60)->nullable()->after('cancelled_by_id');
            }
            if (!Schema::hasColumn('procurement_folders', 'cancellation_requested_at')) {
                $table->timestamp('cancellation_requested_at')->nullable()->after('pre_cancellation_status');
            }
            if (!Schema::hasColumn('procurement_folders', 'cancellation_requested_by_id')) {
                $table->unsignedBigInteger('cancellation_requested_by_id')->nullable()->after('cancellation_requested_at');
            }
            if (!Schema::hasColumn('procurement_folders', 'cloned_from_folder_id')) {
                $table->uuid('cloned_from_folder_id')->nullable()->after('cancellation_requested_by_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            foreach (['pre_cancellation_status', 'cancellation_requested_at', 'cancellation_requested_by_id', 'cloned_from_folder_id'] as $col) {
                if (Schema::hasColumn('procurement_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
