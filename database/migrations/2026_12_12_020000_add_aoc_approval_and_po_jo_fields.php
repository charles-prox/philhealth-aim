<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'aoc_gsu_signed_at')) {
                $table->timestamp('aoc_gsu_signed_at')->nullable()->after('aoc_signed_by_id');
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_gsu_signed_by_id')) {
                $table->foreignId('aoc_gsu_signed_by_id')->nullable()->after('aoc_gsu_signed_at')->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_ass_signed_at')) {
                $table->timestamp('aoc_ass_signed_at')->nullable()->after('aoc_gsu_signed_by_id');
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_ass_signed_by_id')) {
                $table->foreignId('aoc_ass_signed_by_id')->nullable()->after('aoc_ass_signed_at')->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_returned_to_procurement_at')) {
                $table->timestamp('aoc_returned_to_procurement_at')->nullable()->after('aoc_ass_signed_by_id');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'order_type')) {
                $table->string('order_type', 10)->default('PO')->after('po_number');
            }
            if (!Schema::hasColumn('purchase_orders', 'delivery_period')) {
                $table->string('delivery_period')->nullable()->after('mode_of_procurement');
            }
            if (!Schema::hasColumn('purchase_orders', 'term_of_payment')) {
                $table->string('term_of_payment')->nullable()->after('delivery_period');
            }
            if (!Schema::hasColumn('purchase_orders', 'remarks')) {
                $table->text('remarks')->nullable()->after('term_of_payment');
            }
            if (!Schema::hasColumn('purchase_orders', 'generated_by_id')) {
                $table->foreignId('generated_by_id')->nullable()->after('remarks')->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('purchase_orders', 'pdf_path')) {
                $table->string('pdf_path')->nullable()->after('generated_by_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            foreach (['generated_by_id'] as $fk) {
                if (Schema::hasColumn('purchase_orders', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['order_type', 'delivery_period', 'term_of_payment', 'remarks', 'pdf_path'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('procurement_folders', function (Blueprint $table) {
            foreach (['aoc_gsu_signed_by_id', 'aoc_ass_signed_by_id'] as $fk) {
                if (Schema::hasColumn('procurement_folders', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['aoc_gsu_signed_at', 'aoc_ass_signed_at', 'aoc_returned_to_procurement_at'] as $col) {
                if (Schema::hasColumn('procurement_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
