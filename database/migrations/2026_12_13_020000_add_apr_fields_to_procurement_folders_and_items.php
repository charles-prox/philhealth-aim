<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'apr_number')) {
                $table->string('apr_number')->nullable()->unique();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_ps_no')) {
                $table->string('apr_ps_no')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_agency_acct_code')) {
                $table->string('apr_agency_acct_code')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_date')) {
                $table->date('apr_date')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_total_amount')) {
                $table->decimal('apr_total_amount', 15, 2)->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_is_urgent')) {
                $table->boolean('apr_is_urgent')->default(false);
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_actions')) {
                $table->json('apr_actions')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_other_action')) {
                $table->string('apr_other_action')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_created_at')) {
                $table->timestamp('apr_created_at')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_created_by_id')) {
                $table->foreignId('apr_created_by_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_msd_signed_at')) {
                $table->timestamp('apr_msd_signed_at')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_msd_signed_by_id')) {
                $table->foreignId('apr_msd_signed_by_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_budget_signed_at')) {
                $table->timestamp('apr_budget_signed_at')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_budget_signed_by_id')) {
                $table->foreignId('apr_budget_signed_by_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_rvp_signed_at')) {
                $table->timestamp('apr_rvp_signed_at')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_rvp_signed_by_id')) {
                $table->foreignId('apr_rvp_signed_by_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_status')) {
                $table->string('apr_status', 40)->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'apr_current_signatory_id')) {
                $table->foreignId('apr_current_signatory_id')->nullable()->constrained('employees')->nullOnDelete();
            }
        });

        Schema::table('pr_items', function (Blueprint $table) {
            if (!Schema::hasColumn('pr_items', 'is_apr_quoted')) {
                $table->boolean('is_apr_quoted')->default(false);
            }
            if (!Schema::hasColumn('pr_items', 'apr_unit_price')) {
                $table->decimal('apr_unit_price', 15, 2)->nullable();
            }
            if (!Schema::hasColumn('pr_items', 'apr_total_price')) {
                $table->decimal('apr_total_price', 15, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('pr_items', function (Blueprint $table) {
            foreach (['is_apr_quoted', 'apr_unit_price', 'apr_total_price'] as $col) {
                if (Schema::hasColumn('pr_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('procurement_folders', function (Blueprint $table) {
            foreach (['apr_created_by_id', 'apr_msd_signed_by_id', 'apr_budget_signed_by_id', 'apr_rvp_signed_by_id', 'apr_current_signatory_id'] as $fk) {
                if (Schema::hasColumn('procurement_folders', $fk)) {
                    $table->dropConstrainedForeignId($fk);
                }
            }
            foreach (['apr_number', 'apr_ps_no', 'apr_agency_acct_code', 'apr_date', 'apr_total_amount', 'apr_is_urgent', 'apr_actions', 'apr_other_action', 'apr_created_at', 'apr_msd_signed_at', 'apr_budget_signed_at', 'apr_rvp_signed_at', 'apr_status'] as $col) {
                if (Schema::hasColumn('procurement_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
