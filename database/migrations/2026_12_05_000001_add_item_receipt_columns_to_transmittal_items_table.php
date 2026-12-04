<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transmittal_items', function (Blueprint $table) {
            if (!Schema::hasColumn('transmittal_items', 'received_at')) {
                $table->timestamp('received_at')->nullable()->after('item_remarks');
            }
            if (!Schema::hasColumn('transmittal_items', 'received_by_id')) {
                $table->unsignedBigInteger('received_by_id')->nullable()->after('received_at');
            }
            if (!Schema::hasColumn('transmittal_items', 'receive_status')) {
                $table->string('receive_status', 30)->default('PENDING')->after('received_by_id');
            }
        });

        // Backfill already-received transmittals so their items reflect RECEIVED
        $receivedTransmittals = DB::table('transmittals')
            ->whereNotNull('received_at')
            ->get(['id', 'received_at', 'received_by_id']);

        foreach ($receivedTransmittals as $trm) {
            DB::table('transmittal_items')
                ->where('transmittal_id', $trm->id)
                ->whereNull('received_at')
                ->update([
                    'received_at' => $trm->received_at,
                    'received_by_id' => $trm->received_by_id,
                    'receive_status' => 'RECEIVED',
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('transmittal_items', function (Blueprint $table) {
            $table->dropColumn(['received_at', 'received_by_id', 'receive_status']);
        });
    }
};
