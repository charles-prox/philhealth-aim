<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transmittal_items', function (Blueprint $table) {
            $table->dropUnique(['transmittal_id', 'procurement_folder_id']);
            $table->string('document_type', 20)->nullable()->after('purchase_order_id');
            $table->string('item_stage', 60)->nullable()->after('document_type');
        });
    }

    public function down(): void
    {
        Schema::table('transmittal_items', function (Blueprint $table) {
            $table->dropColumn(['document_type', 'item_stage']);
            $table->unique(['transmittal_id', 'procurement_folder_id']);
        });
    }
};
