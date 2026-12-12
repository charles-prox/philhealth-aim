<?php

namespace App\Services;

use App\Models\ProcurementCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CategoryManagementService
{
    /**
     * Return individual Small Value Procurement categories grouped by SVP code (SVP1–SVP4).
     *
     * @return Collection<string, Collection<int, ProcurementCategory>>
     */
    public function listGroupedSvpCategories(?string $search = null, string $status = 'all'): Collection
    {
        $query = ProcurementCategory::svpOnly();

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        if (!empty($search)) {
            $needle = mb_strtolower(trim($search));
            $query->where(function ($q) use ($needle) {
                $q->where(DB::raw('LOWER(name)'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(svp_code)'), 'like', "%{$needle}%");
            });
        }

        return $query->get()->groupBy('svp_code');
    }

    /**
     * Count how many Purchase Requests currently use each category name.
     *
     * @return array<string, int>
     */
    public function getUsageCounts(): array
    {
        return DB::table('procurement_folders')
            ->select('procurement_category', DB::raw('COUNT(*) as total'))
            ->whereNotNull('procurement_category')
            ->groupBy('procurement_category')
            ->pluck('total', 'procurement_category')
            ->map(fn ($count) => (int) $count)
            ->all();
    }
}
