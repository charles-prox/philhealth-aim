<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            $table->json('gsu_checklist')->nullable()->after('gsu_accepted_by_id');
            $table->timestamp('cu_received_at')->nullable()->after('gsu_checklist');
            $table->foreignId('cu_received_by_id')->nullable()->after('cu_received_at')->constrained('employees')->nullOnDelete();
            $table->timestamp('cu_stamped_at')->nullable()->after('cu_received_by_id');
            $table->foreignId('cu_stamped_by_id')->nullable()->after('cu_stamped_at')->constrained('employees')->nullOnDelete();
        });

        Schema::create('transmittals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('transmittal_number')->unique();
            $table->string('stage')->index(); // GSU_TO_CU, CU_TO_BUDGET
            $table->string('from_office');
            $table->string('to_office');
            $table->foreignId('forwarded_by_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('forwarded_at');
            $table->foreignId('received_by_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('transmittal_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('transmittal_id');
            $table->uuid('procurement_folder_id');
            $table->string('item_remarks')->nullable();
            $table->timestamps();

            $table->foreign('transmittal_id')->references('id')->on('transmittals')->cascadeOnDelete();
            $table->foreign('procurement_folder_id')->references('id')->on('procurement_folders')->cascadeOnDelete();
            $table->unique(['transmittal_id', 'procurement_folder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transmittal_items');
        Schema::dropIfExists('transmittals');

        Schema::table('procurement_folders', function (Blueprint $table) {
            $table->dropForeign(['cu_received_by_id']);
            $table->dropForeign(['cu_stamped_by_id']);
            $table->dropColumn([
                'gsu_checklist',
                'cu_received_at',
                'cu_received_by_id',
                'cu_stamped_at',
                'cu_stamped_by_id',
            ]);
        });
    }
};
