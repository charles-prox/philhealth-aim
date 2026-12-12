<?php

namespace App\Services;

use App\Models\ApprovalTask;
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
        $dashboardMode = $this->resolveDashboardMode($user);
        $canFilterOffices = $user->canFilterByAllOffices();
        $showEndUserColumn = $user->isOfficerViewer();
        $user->loadMissing('office');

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

        $actionCounts = app(TransmittalService::class)->getUserActionCounts($user);
        $actionableTransmittals = [
            'incoming' => $actionCounts['incoming'],
            'forward' => $actionCounts['forward'],
            'total' => $actionCounts['incoming'] + $actionCounts['forward'],
        ];
        $userOfficeName = $user->office?->name
            ?: ($user->employee?->office_division ?: 'Unassigned Office');
        $userRoleLabel = $user->getRoleNames()->first() ?? 'User';

        // Personal & per-office Officer metrics
        $myPendingTasks = collect();
        $myPendingTasksCount = 0;
        $mySignedCount = 0;
        if ($user->employee_id) {
            $pendingBase = ApprovalTask::where('target_employee_id', $user->employee_id)
                ->where('status', 'PENDING');
            $myPendingTasksCount = (clone $pendingBase)->count();
            $myPendingTasks = (clone $pendingBase)
                ->with(['document.office', 'document.requestedBy'])
                ->orderBy('created_at', 'asc')
                ->orderBy('id', 'asc')
                ->limit(5)
                ->get();

            $mySignedCount = ApprovalTask::where('target_employee_id', $user->employee_id)
                ->where('status', 'SIGNED')
                ->count();
        }

        $gsuPendingCount = $user->hasRole('Procurement Officer')
            ? ProcurementFolder::where('status', 'SUBMITTED_TO_GSU')->count()
            : 0;
        $cuPendingCount = $user->hasRole('CU Admin Officer')
            ? ProcurementFolder::where('status', 'CU_PROCESSING')->count()
            : 0;

        $officeScopedBase = ProcurementFolder::query()
            ->when(
                $user->office_id,
                fn ($q) => $q->where('office_id', $user->office_id),
                fn ($q) => $q->where('created_by_id', $user->id)
            );

        $myOfficeActivePrCount = (clone $officeScopedBase)
            ->whereNotIn('status', ['PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER'])
            ->count();

        $myOfficeRecentFolders = (clone $officeScopedBase)
            ->with(['office', 'requestedBy', 'creator.employee', 'prItems'])
            ->orderByDesc('created_at')
            ->limit(6)
            ->get();

        // Personal & per-office Admin Designate metrics
        $designatePersonalQuery = ProcurementFolder::query()->where(function ($q) use ($user) {
            $q->where('created_by_id', $user->id);
            if ($user->employee_id) {
                $q->orWhere('requested_by_id', $user->employee_id);
            }
        });

        $myDraftCount = (clone $designatePersonalQuery)->where('status', 'DRAFT')->count();
        $myReturnedCount = (clone $designatePersonalQuery)
            ->whereIn('status', ['RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'])
            ->count();
        $myApprovedCount = (clone $designatePersonalQuery)
            ->whereIn('status', ['APPROVED', 'PO_RELEASED'])
            ->count();
        $myInProgressCount = (clone $designatePersonalQuery)
            ->whereNotIn('status', ['DRAFT', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE', 'APPROVED', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER'])
            ->count();

        $officeRecentFolders = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems'])
            ->where(function ($q) use ($user) {
                $q->where('created_by_id', $user->id);
                if ($user->employee_id) {
                    $q->orWhere('requested_by_id', $user->employee_id);
                }
                if ($user->office_id) {
                    $q->orWhere(function ($sub) use ($user) {
                        $sub->where('office_id', $user->office_id)
                            ->where('status', '!=', 'DRAFT');
                    });
                }
            })
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        return [
            'dashboardMode' => $dashboardMode,
            'userOfficeName' => $userOfficeName,
            'userRoleLabel' => $userRoleLabel,
            'actionableTransmittals' => $actionableTransmittals,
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
            // Officer personal & office-scoped view data
            'myPendingTasks' => $myPendingTasks,
            'myPendingTasksCount' => $myPendingTasksCount,
            'gsuPendingCount' => $gsuPendingCount,
            'cuPendingCount' => $cuPendingCount,
            'mySignedCount' => $mySignedCount,
            'myOfficeActivePrCount' => $myOfficeActivePrCount,
            'myOfficeRecentFolders' => $myOfficeRecentFolders,
            // Admin Designate personal & office-scoped view data
            'myDraftCount' => $myDraftCount,
            'myReturnedCount' => $myReturnedCount,
            'myApprovedCount' => $myApprovedCount,
            'myInProgressCount' => $myInProgressCount,
            'officeRecentFolders' => $officeRecentFolders,
        ];
    }

    public function resolveDashboardMode(User $user): string
    {
        if ($user->hasRole('System Admin')) {
            return 'admin';
        }

        if ($user->isOfficerViewer()) {
            return 'officer';
        }

        return 'designate';
    }
}
