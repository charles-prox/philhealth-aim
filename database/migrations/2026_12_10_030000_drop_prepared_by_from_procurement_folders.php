<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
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
    }
};
