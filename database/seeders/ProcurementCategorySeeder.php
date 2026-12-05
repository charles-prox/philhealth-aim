<?php

namespace Database\Seeders;

use App\Models\ProcurementCategory;
use Illuminate\Database\Seeder;

class ProcurementCategorySeeder extends Seeder
{
    public function run(): void
    {
        $definitions = ProcurementCategory::svpDefinitions();
        $validNames = array_column($definitions, 'name');

        // Keep ONLY the official individual Small Value Procurement categories (SVP1–SVP4)
        ProcurementCategory::whereNull('svp_code')
            ->orWhereNotIn('name', $validNames)
            ->delete();

        foreach ($definitions as $definition) {
            ProcurementCategory::updateOrCreate(
                ['name' => $definition['name']],
                [
                    'svp_code' => $definition['svp_code'],
                    'mode_of_procurement' => $definition['mode_of_procurement'],
                    'uacs_code' => $definition['uacs_code'],
                    'budget_class' => $definition['budget_class'],
                    'tracking_type' => $definition['tracking_type'],
                    'audit_requirement' => $definition['audit_requirement'],
                    'checklist_items' => $definition['checklist_items'],
                ]
            );
        }
    }
}
