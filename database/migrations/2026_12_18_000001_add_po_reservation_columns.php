<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE purchase_orders ALTER COLUMN supplier_id DROP NOT NULL');
        } else {
            Schema::table('purchase_orders', function (Blueprint $table) {
                $table->string('supplier_id')->nullable()->change();
            });
        }

        Schema::table('purchase_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('purchase_orders', 'reserved_at')) {
                $table->timestamp('reserved_at')->nullable()->after('cancellation_reason');
            }
            if (!Schema::hasColumn('purchase_orders', 'reserved_by_id')) {
                $table->unsignedBigInteger('reserved_by_id')->nullable()->after('reserved_at');
            }
            if (!Schema::hasColumn('purchase_orders', 'reservation_reason')) {
                $table->text('reservation_reason')->nullable()->after('reserved_by_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table) {
            foreach (['reserved_at', 'reserved_by_id', 'reservation_reason'] as $col) {
                if (Schema::hasColumn('purchase_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
