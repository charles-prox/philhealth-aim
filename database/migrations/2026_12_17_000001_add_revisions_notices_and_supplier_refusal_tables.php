<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'revision_no')) {
                $table->unsignedInteger('revision_no')->default(0)->after('status');
            }
            if (!Schema::hasColumn('procurement_folders', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable()->after('revision_no');
            }
            if (!Schema::hasColumn('procurement_folders', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('cancellation_reason');
            }
            if (!Schema::hasColumn('procurement_folders', 'cancelled_by_id')) {
                $table->unsignedBigInteger('cancelled_by_id')->nullable()->after('cancelled_at');
            }
            if (!Schema::hasColumn('procurement_folders', 'philgeps_cancelled_at')) {
                $table->timestamp('philgeps_cancelled_at')->nullable()->after('philgeps_awarded_by_id');
            }
            if (!Schema::hasColumn('procurement_folders', 'philgeps_cancellation_ref')) {
                $table->string('philgeps_cancellation_ref', 120)->nullable()->after('philgeps_cancelled_at');
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'status')) {
                $table->string('status', 40)->default('ISSUED')->after('order_type');
            }
            if (!Schema::hasColumn('purchase_orders', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('purchase_orders', 'cancelled_by_id')) {
                $table->unsignedBigInteger('cancelled_by_id')->nullable()->after('cancelled_at');
            }
            if (!Schema::hasColumn('purchase_orders', 'cancellation_reason')) {
                $table->text('cancellation_reason')->nullable()->after('cancelled_by_id');
            }
        });

        Schema::table('quotations', function (Blueprint $table) {
            if (!Schema::hasColumn('quotations', 'bid_status')) {
                $table->string('bid_status', 40)->default('ACTIVE')->after('is_winning_bid');
            }
            if (!Schema::hasColumn('quotations', 'refusal_reason')) {
                $table->text('refusal_reason')->nullable()->after('bid_status');
            }
            if (!Schema::hasColumn('quotations', 'refusal_letter_attachment_id')) {
                $table->unsignedBigInteger('refusal_letter_attachment_id')->nullable()->after('refusal_reason');
            }
        });

        if (!Schema::hasTable('procurement_revisions')) {
            Schema::create('procurement_revisions', function (Blueprint $table) {
                $table->id();
                $table->uuid('procurement_folder_id');
                $table->unsignedInteger('revision_no')->default(1);
                $table->string('revision_type', 50); // PR_EDIT, EVENT_POSTPONEMENT, PR_CANCELLATION, PO_CANCELLATION, SUPPLIER_REFUSAL, AMENDED_AOC
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->text('reason')->nullable();
                $table->json('changes')->nullable();
                $table->string('archived_pdf_path')->nullable();
                $table->unsignedBigInteger('notice_attachment_id')->nullable();
                $table->timestamps();

                $table->foreign('procurement_folder_id')
                    ->references('id')
                    ->on('procurement_folders')
                    ->cascadeOnDelete();
                $table->index(['procurement_folder_id', 'revision_no']);
            });
        }

        if (!Schema::hasTable('supplier_incidents')) {
            Schema::create('supplier_incidents', function (Blueprint $table) {
                $table->id();
                $table->uuid('supplier_id');
                $table->uuid('procurement_folder_id');
                $table->uuid('purchase_order_id')->nullable();
                $table->string('incident_type', 50)->default('PO_REFUSAL'); // PO_REFUSAL, UNABLE_TO_DELIVER
                $table->text('remarks');
                $table->unsignedBigInteger('letter_attachment_id')->nullable();
                $table->unsignedBigInteger('recorded_by_id')->nullable();
                $table->timestamps();

                $table->foreign('supplier_id')->references('id')->on('suppliers')->cascadeOnDelete();
                $table->foreign('procurement_folder_id')->references('id')->on('procurement_folders')->cascadeOnDelete();
                $table->index(['supplier_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_incidents');
        Schema::dropIfExists('procurement_revisions');

        Schema::table('quotations', function (Blueprint $table) {
            foreach (['bid_status', 'refusal_reason', 'refusal_letter_attachment_id'] as $col) {
                if (Schema::hasColumn('quotations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('purchase_orders', function (Blueprint $table) {
            foreach (['status', 'cancelled_at', 'cancelled_by_id', 'cancellation_reason'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('procurement_folders', function (Blueprint $table) {
            foreach (['revision_no', 'cancellation_reason', 'cancelled_at', 'cancelled_by_id', 'philgeps_cancelled_at', 'philgeps_cancellation_ref'] as $col) {
                if (Schema::hasColumn('procurement_folders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
