<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_folders', 'event_dates')) {
                $table->jsonb('event_dates')->nullable()->after('event_end_date');
            }

            if (!Schema::hasColumn('procurement_folders', 'creator_checklist')) {
                $table->jsonb('creator_checklist')->nullable()->after('gsu_checklist');
            }
        });

        // Backfill event_dates for existing event-linked folders
        DB::table('procurement_folders')
            ->whereNotNull('event_start_date')
            ->whereNull('event_dates')
            ->select(['id', 'event_start_date', 'event_end_date'])
            ->orderBy('id')
            ->chunk(200, function ($rows) {
                foreach ($rows as $row) {
                    $start = Carbon::parse($row->event_start_date)->startOfDay();
                    $end = $row->event_end_date ? Carbon::parse($row->event_end_date)->startOfDay() : $start->copy();
                    if ($end->lt($start)) {
                        $end = $start->copy();
                    }

                    $dates = [];
                    $cursor = $start->copy();
                    while ($cursor->lte($end) && count($dates) < 366) {
                        $dates[] = $cursor->toDateString();
                        $cursor->addDay();
                    }

                    DB::table('procurement_folders')
                        ->where('id', $row->id)
                        ->update(['event_dates' => json_encode($dates)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('procurement_folders', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_folders', 'event_dates')) {
                $table->dropColumn('event_dates');
            }

            if (Schema::hasColumn('procurement_folders', 'creator_checklist')) {
                $table->dropColumn('creator_checklist');
            }
        });
    }
};
