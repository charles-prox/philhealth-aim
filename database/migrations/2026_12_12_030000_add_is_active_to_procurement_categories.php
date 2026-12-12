<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_categories', 'is_active')) {
                $table->boolean('is_active')->default(true)->index()->after('checklist_items');
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_categories', 'is_active')) {
                $table->dropColumn('is_active');
            }
        });
    }
};
