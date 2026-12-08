<?php

namespace App\Services;

use App\Models\CobVersion;
use App\Models\InventoryUnit;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\PropertyAccountability;
use App\Models\PurchaseOrder;
use App\Models\User;

class DashboardService
{
    public function getSnapshot(User $user, ?string $officeFilter = null): array
    {
        $canFilterOffices = $user->canFilterByAllOffices();
        $showEndUserColumn = $user->isOfficerViewer();

        $applyPrScope = function ($query) use ($user, $canFilterOffices, $officeFilter) {
            if ($canFilterOffices) {
                if ($officeFilter && $officeFilter !== 'all') {
                    $query->where('office_id', (int) $officeFilter);
                }

                return;
            }

            if ($user->isDocumentCustodianOnly()) {
                $query->where(function ($q) use ($user) {
                    $q->where('created_by_id', $user->id);
                    if ($user->employee_id) {
                        $q->orWhere('requested_by_id', $user->employee_id);
                    }
                });

                return;
            }

            if ($user->office_id) {
                $query->where('office_id', $user->office_id);
            } else {
                $query->where('created_by_id', $user->id);
            }
        };

        $activePrQuery = ProcurementFolder::whereNotIn('status', ['PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER']);
        $applyPrScope($activePrQuery);
        $activePrCount = $activePrQuery->count();

        $todayPrQuery = ProcurementFolder::whereDate('created_at', today());
        $applyPrScope($todayPrQuery);
        $todayPrCount = $todayPrQuery->count();

        $poCount = PurchaseOrder::count();
        $trackedAssetsCount = InventoryUnit::count();
        $accountabilityCount = PropertyAccountability::count();

        $eventPrQuery = ProcurementFolder::whereNotNull('event_start_date')
            ->whereNotNull('pr_number')
            ->where('pr_number', '<>', '')
            ->where('status', '<>', 'DRAFT')
            ->where(function ($q) {
                $today = today()->toDateString();
                $q->whereDate('event_end_date', '>=', $today)
                    ->orWhere(function ($sub) use ($today) {
                        $sub->whereNull('event_end_date')
                            ->whereDate('event_start_date', '>=', $today);
                    });
            })
            ->whereNotIn('status', ['CANCELLED', 'CANCELLED_BY_USER']);
        $applyPrScope($eventPrQuery);
        $eventPrCount = $eventPrQuery->count();

        $activeCob = CobVersion::where('is_active', true)->first();
        $cobTotal = $activeCob ? (float) $activeCob->cobItems()->where('is_active', true)->sum('recom_amount') : 0.0;
        $cobBalance = $activeCob ? (float) $activeCob->cobItems()->where('is_active', true)->sum('current_balance') : 0.0;
        $cobRemainingPct = $cobTotal > 0 ? (int) round(($cobBalance / $cobTotal) * 100) : 0;

        $recentFoldersQuery = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems']);
        $applyPrScope($recentFoldersQuery);
        $recentFolders = $recentFoldersQuery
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
            'showEndUserColumn' => $showEndUserColumn,
            'canFilterOffices' => $canFilterOffices,
            'officeFilter' => $officeFilter ?: 'all',
            'offices' => $canFilterOffices ? Office::orderBy('name')->get(['id', 'name', 'acronym']) : collect(),
        ];
    }
}
