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
            if (!Schema::hasColumn('procurement_categories', 'order_document_type')) {
                $table->string('order_document_type', 10)->default('PO')->after('tracking_type');
            }
        });

        DB::table('procurement_categories')
            ->where(function ($q): void {
                $q->where('svp_code', 'SVP2')
                    ->orWhereRaw("LOWER(name) LIKE '%repairs and maintenance%'");
            })
            ->update(['order_document_type' => 'JO']);
    }

    public function down(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_categories', 'order_document_type')) {
                $table->dropColumn('order_document_type');
            }
        });
    }
};
