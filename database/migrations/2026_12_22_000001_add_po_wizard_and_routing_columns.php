<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->date('po_date')->nullable()->after('order_type');
            $table->text('purpose')->nullable()->after('po_date');
            $table->json('items_json')->nullable()->after('purpose');
            $table->json('pre_checklist')->nullable()->after('items_json');
            $table->string('philgeps_award_reference_number', 100)->nullable()->after('pre_checklist');

            $table->string('routing_status', 40)->default('PO_CREATED')->after('status');
            $table->string('obligation_number', 100)->nullable()->unique()->after('routing_status');

            $table->string('budget_cob_year', 50)->nullable()->after('obligation_number');
            $table->string('budget_code', 255)->nullable()->after('budget_cob_year');
            $table->string('budget_ppa_code', 100)->nullable()->after('budget_code');
            $table->text('budget_remarks')->nullable()->after('budget_ppa_code');

            $table->timestamp('cu_received_at')->nullable()->after('budget_remarks');
            $table->unsignedBigInteger('cu_received_by_id')->nullable()->after('cu_received_at');
            $table->timestamp('cu_stamped_at')->nullable()->after('cu_received_by_id');
            $table->unsignedBigInteger('cu_stamped_by_id')->nullable()->after('cu_stamped_at');

            $table->timestamp('budget_signed_at')->nullable()->after('cu_stamped_by_id');
            $table->unsignedBigInteger('budget_signed_by_id')->nullable()->after('budget_signed_at');

            $table->timestamp('msd_signed_at')->nullable()->after('budget_signed_by_id');
            $table->unsignedBigInteger('msd_signed_by_id')->nullable()->after('msd_signed_at');

            $table->timestamp('rvp_signed_at')->nullable()->after('msd_signed_by_id');
            $table->unsignedBigInteger('rvp_signed_by_id')->nullable()->after('rvp_signed_at');

            $table->timestamp('returned_to_procurement_at')->nullable()->after('rvp_signed_by_id');
            $table->unsignedBigInteger('current_signatory_id')->nullable()->after('returned_to_procurement_at');

            $table->foreign('cu_received_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('cu_stamped_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('budget_signed_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('msd_signed_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('rvp_signed_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('current_signatory_id')->references('id')->on('employees')->nullOnDelete();
        });

        // Backfill existing records cleanly
        DB::table('purchase_orders')->where('status', 'RESERVED')->update(['routing_status' => 'RESERVED']);
        DB::table('purchase_orders')->where('status', 'CANCELLED')->update(['routing_status' => 'CANCELLED']);
        DB::table('purchase_orders')
            ->where(function ($q) {
                $q->where('status', 'ISSUED')->orWhereNull('status');
            })
            ->whereNull('cancelled_at')
            ->update([
                'routing_status' => 'PO_RETURNED_TO_PROCUREMENT',
                'returned_to_procurement_at' => now(),
            ]);

        Schema::table('transmittal_items', function (Blueprint $table) {
            $table->uuid('purchase_order_id')->nullable()->after('procurement_folder_id');
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transmittal_items', function (Blueprint $table) {
            $table->dropForeign(['purchase_order_id']);
            $table->dropColumn('purchase_order_id');
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['cu_received_by_id']);
            $table->dropForeign(['cu_stamped_by_id']);
            $table->dropForeign(['budget_signed_by_id']);
            $table->dropForeign(['msd_signed_by_id']);
            $table->dropForeign(['rvp_signed_by_id']);
            $table->dropForeign(['current_signatory_id']);
            $table->dropUnique(['obligation_number']);
            $table->dropColumn([
                'po_date',
                'purpose',
                'items_json',
                'pre_checklist',
                'philgeps_award_reference_number',
                'routing_status',
                'obligation_number',
                'budget_cob_year',
                'budget_code',
                'budget_ppa_code',
                'budget_remarks',
                'cu_received_at',
                'cu_received_by_id',
                'cu_stamped_at',
                'cu_stamped_by_id',
                'budget_signed_at',
                'budget_signed_by_id',
                'msd_signed_at',
                'msd_signed_by_id',
                'rvp_signed_at',
                'rvp_signed_by_id',
                'returned_to_procurement_at',
                'current_signatory_id',
            ]);
        });
    }
};
