<?php

namespace App\Services;

use App\Models\CobVersion;
use App\Models\InventoryUnit;
use App\Models\ProcurementFolder;
use App\Models\PropertyAccountability;
use App\Models\PurchaseOrder;

class DashboardService
{
    public function getSnapshot(): array
    {
        $activePrCount = ProcurementFolder::whereNotIn('status', ['PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER'])->count();
        $todayPrCount = ProcurementFolder::whereDate('created_at', today())->count();
        $poCount = PurchaseOrder::count();
        $trackedAssetsCount = InventoryUnit::count();
        $accountabilityCount = PropertyAccountability::count();
        $eventPrCount = ProcurementFolder::whereNotNull('event_start_date')
            ->where(function ($q) {
                $today = today()->toDateString();
                $q->whereDate('event_end_date', '>=', $today)
                    ->orWhere(function ($sub) use ($today) {
                        $sub->whereNull('event_end_date')
                            ->whereDate('event_start_date', '>=', $today);
                    });
            })
            ->whereNotIn('status', ['CANCELLED', 'CANCELLED_BY_USER'])
            ->count();

        $activeCob = CobVersion::where('is_active', true)->first();
        $cobTotal = $activeCob ? (float) $activeCob->cobItems()->where('is_active', true)->sum('recom_amount') : 0.0;
        $cobBalance = $activeCob ? (float) $activeCob->cobItems()->where('is_active', true)->sum('current_balance') : 0.0;
        $cobRemainingPct = $cobTotal > 0 ? (int) round(($cobBalance / $cobTotal) * 100) : 0;

        $recentFolders = ProcurementFolder::with(['office', 'prItems'])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        return [
            'activePrCount' => $activePrCount,
            'todayPrCount' => $todayPrCount,
            'poCount' => $poCount,
            'trackedAssetsCount' => $trackedAssetsCount,
            'accountabilityCount' => $accountabilityCount,
            'eventPrCount' => $eventPrCount,
            'activeCobName' => $activeCob?->version_name,
            'cobTotal' => $cobTotal,
            'cobBalance' => $cobBalance,
            'cobRemainingPct' => $cobRemainingPct,
            'recentFolders' => $recentFolders,
        ];
    }
}
