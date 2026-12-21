<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->boolean('is_not_available')->default(false)->after('pr_item_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE quotation_items ALTER COLUMN unit_price DROP NOT NULL');
            DB::statement('ALTER TABLE quotation_items ALTER COLUMN total_price DROP NOT NULL');
        } else {
            Schema::table('quotation_items', function (Blueprint $table) {
                $table->decimal('unit_price', 15, 2)->nullable()->change();
                $table->decimal('total_price', 15, 2)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        DB::table('quotation_items')->whereNull('unit_price')->update(['unit_price' => 0]);
        DB::table('quotation_items')->whereNull('total_price')->update(['total_price' => 0]);

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropColumn('is_not_available');
        });
    }
};
