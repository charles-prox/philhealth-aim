<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            if (!Schema::hasColumn('suppliers', 'email')) {
                $table->string('email')->nullable()->after('contact_number');
            }
            if (!Schema::hasColumn('suppliers', 'philhealth_employer_number')) {
                $table->string('philhealth_employer_number')->nullable()->after('philgeps_number');
            }
            if (!Schema::hasColumn('suppliers', 'business_permit_path')) {
                $table->string('business_permit_path')->nullable();
            }
            if (!Schema::hasColumn('suppliers', 'omnibus_sworn_statement_path')) {
                $table->string('omnibus_sworn_statement_path')->nullable();
            }
            if (!Schema::hasColumn('suppliers', 'itr_tax_clearance_path')) {
                $table->string('itr_tax_clearance_path')->nullable();
            }
            if (!Schema::hasColumn('suppliers', 'philgeps_certificate_path')) {
                $table->string('philgeps_certificate_path')->nullable();
            }
            if (!Schema::hasColumn('suppliers', 'philhealth_contribution_cert_path')) {
                $table->string('philhealth_contribution_cert_path')->nullable();
            }
            if (!Schema::hasColumn('suppliers', 'is_active')) {
                $table->boolean('is_active')->default(true)->index();
            }
            if (!Schema::hasColumn('suppliers', 'created_by_id')) {
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('suppliers', 'updated_by_id')) {
                $table->foreignId('updated_by_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });

        Schema::create('supplier_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('actor_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('action', 50);
            $table->json('changes')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::table('quotations', function (Blueprint $table) {
            if (!Schema::hasColumn('quotations', 'terms_of_payment')) {
                $table->string('terms_of_payment')->nullable()->after('price_validity_to');
            }
            if (!Schema::hasColumn('quotations', 'price_validity_text')) {
                $table->string('price_validity_text')->nullable()->after('terms_of_payment');
            }
            if (!Schema::hasColumn('quotations', 'scanned_rfq_attachment_id')) {
                $table->foreignId('scanned_rfq_attachment_id')->nullable()->constrained('procurement_attachments')->nullOnDelete();
            }
            if (!Schema::hasColumn('quotations', 'recorded_by_user_id')) {
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('quotations', 'recorded_by_employee_id')) {
                $table->foreignId('recorded_by_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('quotations', 'remarks')) {
                $table->text('remarks')->nullable();
            }
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            if (!Schema::hasColumn('quotation_items', 'is_awarded')) {
                $table->boolean('is_awarded')->default(false);
            }
            if (!Schema::hasColumn('quotation_items', 'override_reason')) {
                $table->text('override_reason')->nullable();
            }
        });

        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'aoc_number')) {
                $table->string('aoc_number')->nullable()->unique();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_canvass_date')) {
                $table->date('aoc_canvass_date')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_delivery_period')) {
                $table->string('aoc_delivery_period')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_warranty')) {
                $table->string('aoc_warranty')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_price_validity')) {
                $table->string('aoc_price_validity')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_terms_of_payment')) {
                $table->string('aoc_terms_of_payment')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_override_justification')) {
                $table->text('aoc_override_justification')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_signed_at')) {
                $table->timestamp('aoc_signed_at')->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'aoc_signed_by_id')) {
                $table->foreignId('aoc_signed_by_id')->nullable()->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('procurement_folders', 'rfq_status')) {
                $table->string('rfq_status', 50)->nullable();
            }
            if (!Schema::hasColumn('procurement_folders', 'returned_to_procurement_at')) {
                $table->timestamp('returned_to_procurement_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('aoc_signed_by_id');
            $table->dropColumn([
                'aoc_number',
                'aoc_canvass_date',
                'aoc_delivery_period',
                'aoc_warranty',
                'aoc_price_validity',
                'aoc_terms_of_payment',
                'aoc_override_justification',
                'aoc_signed_at',
                'rfq_status',
                'returned_to_procurement_at',
            ]);
        });

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->dropColumn(['is_awarded', 'override_reason']);
        });

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('scanned_rfq_attachment_id');
            $table->dropConstrainedForeignId('recorded_by_user_id');
            $table->dropConstrainedForeignId('recorded_by_employee_id');
            $table->dropColumn(['terms_of_payment', 'price_validity_text', 'remarks']);
        });

        Schema::dropIfExists('supplier_logs');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by_id');
            $table->dropConstrainedForeignId('updated_by_id');
            $table->dropColumn([
                'email',
                'philhealth_employer_number',
                'business_permit_path',
                'omnibus_sworn_statement_path',
                'itr_tax_clearance_path',
                'philgeps_certificate_path',
                'philhealth_contribution_cert_path',
                'is_active',
            ]);
        });
    }
};
