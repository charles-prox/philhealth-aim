<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('procurement_category_requests');

        Schema::table('procurement_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_categories', 'svp_code')) {
                $table->string('svp_code', 20)->nullable()->unique()->after('id');
            }

            if (!Schema::hasColumn('procurement_categories', 'mode_of_procurement')) {
                $table->string('mode_of_procurement', 120)
                    ->default('Small Value Procurement (Section 34)')
                    ->after('name');
            }

            if (!Schema::hasColumn('procurement_categories', 'checklist_items')) {
                $table->json('checklist_items')->nullable()->after('audit_requirement');
            }

            $table->string('uacs_code', 12)->nullable()->change();
            $table->string('budget_class')->nullable()->change();
            $table->string('tracking_type')->nullable()->change();
            $table->string('audit_requirement')->nullable()->change();
        });

        // Map legacy catering PR category records to SVP1 if present
        if (Schema::hasTable('procurement_folders')) {
            DB::table('procurement_folders')
                ->where('procurement_category', 'Catering & Meals for Internal Meetings')
                ->update([
                    'procurement_category' => 'Catering Services, Training Providers, Marketing & Promotional Items - Customized, Give-Away and Leasehold Improvements',
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('procurement_categories', function (Blueprint $table) {
            $dropCols = array_filter(
                ['svp_code', 'mode_of_procurement', 'checklist_items'],
                fn (string $col) => Schema::hasColumn('procurement_categories', $col)
            );

            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
