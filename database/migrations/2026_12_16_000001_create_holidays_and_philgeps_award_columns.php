<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('holidays')) {
            Schema::create('holidays', function (Blueprint $table) {
                $table->id();
                $table->date('date')->unique();
                $table->string('name', 150);
                $table->string('type', 40)->default('REGULAR'); // REGULAR, SPECIAL_NON_WORKING
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'philgeps_posted_at')) {
                $table->timestamp('philgeps_posted_at')->nullable()->after('philgeps_reference_number');
            }
            if (!Schema::hasColumn('procurement_folders', 'philgeps_award_reference_number')) {
                $table->string('philgeps_award_reference_number', 120)->nullable()->after('philgeps_posted_at');
            }
            if (!Schema::hasColumn('procurement_folders', 'philgeps_awarded_at')) {
                $table->timestamp('philgeps_awarded_at')->nullable()->after('philgeps_award_reference_number');
            }
            if (!Schema::hasColumn('procurement_folders', 'philgeps_awarded_by_id')) {
                $table->unsignedBigInteger('philgeps_awarded_by_id')->nullable()->after('philgeps_awarded_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            foreach (['philgeps_posted_at', 'philgeps_award_reference_number', 'philgeps_awarded_at', 'philgeps_awarded_by_id'] as $col) {
                if (Schema::hasColumn('procurement_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('holidays');
    }
};
