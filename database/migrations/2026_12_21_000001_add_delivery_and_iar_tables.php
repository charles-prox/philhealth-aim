<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->timestamp('forwarded_to_canvasser_at')->nullable()->after('reservation_reason');
            $table->timestamp('canvasser_received_at')->nullable()->after('forwarded_to_canvasser_at');
            $table->unsignedBigInteger('canvasser_received_by_id')->nullable()->after('canvasser_received_at');
            $table->timestamp('served_to_supplier_at')->nullable()->after('canvasser_received_by_id');
            $table->unsignedBigInteger('served_by_id')->nullable()->after('served_to_supplier_at');
            $table->date('supplier_received_at')->nullable()->after('served_by_id');
            $table->string('supplier_receiver_name')->nullable()->after('supplier_received_at');
            $table->unsignedInteger('delivery_max_days')->nullable()->after('supplier_receiver_name');
            $table->date('delivery_due_date')->nullable()->after('delivery_max_days');
            $table->timestamp('delivery_alert_sent_at')->nullable()->after('delivery_due_date');
            $table->string('delivery_status', 40)->default('PENDING_FORWARD')->after('delivery_alert_sent_at');

            $table->string('dr_number', 100)->nullable()->after('delivery_status');
            $table->date('dr_date')->nullable()->after('dr_number');
            $table->string('dr_file_path')->nullable()->after('dr_date');

            $table->string('si_number', 100)->nullable()->after('dr_file_path');
            $table->date('si_date')->nullable()->after('si_number');
            $table->string('si_file_path')->nullable()->after('si_date');

            $table->timestamp('delivered_at')->nullable()->after('si_file_path');
            $table->unsignedBigInteger('delivery_recorded_by_id')->nullable()->after('delivered_at');

            $table->foreign('canvasser_received_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('served_by_id')->references('id')->on('employees')->nullOnDelete();
            $table->foreign('delivery_recorded_by_id')->references('id')->on('employees')->nullOnDelete();
        });

        Schema::create('inspection_acceptance_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_order_id');
            $table->uuid('folder_id');
            $table->string('iar_number', 50)->unique();
            $table->date('iar_date');
            $table->string('dr_number', 100)->nullable();
            $table->date('dr_date')->nullable();
            $table->string('si_number', 100)->nullable();
            $table->date('si_date')->nullable();
            $table->string('acceptance_type', 20)->default('COMPLETE'); // COMPLETE | PARTIAL
            $table->string('partial_remarks', 255)->nullable();
            $table->boolean('inspection_verified')->default(true);
            $table->date('inspection_date')->nullable();
            $table->text('inspection_remarks')->nullable();
            $table->date('acceptance_date')->nullable();
            $table->text('acceptance_remarks')->nullable();
            $table->boolean('end_user_complied')->default(false);
            $table->date('end_user_date')->nullable();
            $table->text('end_user_remarks')->nullable();
            $table->unsignedTinyInteger('quality_rating')->nullable(); // 1..4
            $table->json('items_json')->nullable();
            $table->unsignedBigInteger('generated_by_id')->nullable();
            $table->string('pdf_path')->nullable();
            $table->timestamps();

            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->cascadeOnDelete();
            $table->foreign('folder_id')->references('id')->on('procurement_folders')->cascadeOnDelete();
            $table->foreign('generated_by_id')->references('id')->on('employees')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_acceptance_reports');

        Schema::table('purchase_orders', function (Blueprint $table) {
            $table->dropForeign(['canvasser_received_by_id']);
            $table->dropForeign(['served_by_id']);
            $table->dropForeign(['delivery_recorded_by_id']);
            $table->dropColumn([
                'forwarded_to_canvasser_at',
                'canvasser_received_at',
                'canvasser_received_by_id',
                'served_to_supplier_at',
                'served_by_id',
                'supplier_received_at',
                'supplier_receiver_name',
                'delivery_max_days',
                'delivery_due_date',
                'delivery_alert_sent_at',
                'delivery_status',
                'dr_number',
                'dr_date',
                'dr_file_path',
                'si_number',
                'si_date',
                'si_file_path',
                'delivered_at',
                'delivery_recorded_by_id',
            ]);
        });
    }
};
