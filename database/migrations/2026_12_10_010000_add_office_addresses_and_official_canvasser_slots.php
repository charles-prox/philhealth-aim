<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            if (!Schema::hasColumn('offices', 'address')) {
                $table->string('address', 255)->nullable()->after('acronym');
            }
            if (!Schema::hasColumn('offices', 'city_address')) {
                $table->string('city_address', 150)->nullable()->after('address');
            }
            if (!Schema::hasColumn('offices', 'province')) {
                $table->string('province', 150)->nullable()->after('city_address');
            }
        });

        // Seed default PhilHealth Regional Office X address on ORVP if not yet set
        $orvp = DB::table('offices')->where('acronym', 'ORVP')->first();
        if ($orvp && empty($orvp->address)) {
            DB::table('offices')->where('id', $orvp->id)->update([
                'address' => '8F Gateway Tower 2, Limketkai Center, C.M. Recto Avenue',
                'city_address' => 'Cagayan de Oro City',
                'province' => 'Misamis Oriental',
                'updated_at' => now(),
            ]);
        }

        // Seed Official Canvasser signatory slot for Regional Office X (office_id = null)
        $hasRegionalCanvasser = DB::table('signatory_registry')
            ->where('position_code', 'OFFICIAL_CANVASSER')
            ->whereNull('office_id')
            ->exists();

        if (!$hasRegionalCanvasser) {
            DB::table('signatory_registry')->insert([
                'position_code' => 'OFFICIAL_CANVASSER',
                'position_title' => 'Official Canvasser — PhilHealth Regional Office X',
                'office_id' => null,
                'primary_employee_id' => null,
                'oic_primary_employee_id' => null,
                'oic_secondary_employee_id' => null,
                'active_holder' => 'PRIMARY',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Seed Official Canvasser signatory slot for each LHIO
        $lhios = DB::table('offices')
            ->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(acronym, '')) LIKE 'lhio%'")
                    ->orWhereRaw("LOWER(COALESCE(name, '')) LIKE '%local health insurance office%'");
            })
            ->orderBy('name')
            ->get(['id', 'name']);

        foreach ($lhios as $lhio) {
            $exists = DB::table('signatory_registry')
                ->where('position_code', 'OFFICIAL_CANVASSER')
                ->where('office_id', $lhio->id)
                ->exists();

            if (!$exists) {
                DB::table('signatory_registry')->insert([
                    'position_code' => 'OFFICIAL_CANVASSER',
                    'position_title' => "Official Canvasser — {$lhio->name}",
                    'office_id' => $lhio->id,
                    'primary_employee_id' => null,
                    'oic_primary_employee_id' => null,
                    'oic_secondary_employee_id' => null,
                    'active_holder' => 'PRIMARY',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('signatory_registry')
            ->where('position_code', 'OFFICIAL_CANVASSER')
            ->delete();

        Schema::table('offices', function (Blueprint $table) {
            $dropCols = array_values(array_filter(
                ['address', 'city_address', 'province'],
                fn ($col) => Schema::hasColumn('offices', $col)
            ));
            if (!empty($dropCols)) {
                $table->dropColumn($dropCols);
            }
        });
    }
};
