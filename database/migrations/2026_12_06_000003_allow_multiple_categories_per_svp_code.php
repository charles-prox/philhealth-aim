<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            $table->dropUnique(['svp_code']);
            $table->index('svp_code');
        });

        if (Schema::hasTable('procurement_folders')) {
            DB::table('procurement_folders')
                ->where('procurement_category', 'Catering Services, Training Providers, Marketing & Promotional Items - Customized, Give-Away and Leasehold Improvements')
                ->update(['procurement_category' => 'Catering Services']);
        }
    }

    public function down(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            $table->dropIndex(['svp_code']);
            $table->unique('svp_code');
        });
    }
};
