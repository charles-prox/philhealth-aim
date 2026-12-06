<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'philgeps_reference_number')) {
                $table->string('philgeps_reference_number', 100)
                    ->nullable()
                    ->after('gsu_checklist');
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_folders', 'philgeps_reference_number')) {
                $table->dropColumn('philgeps_reference_number');
            }
        });
    }
};
