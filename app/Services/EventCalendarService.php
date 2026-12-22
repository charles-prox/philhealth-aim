<?php

namespace App\Services;

use App\Models\ProcurementFolder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EventCalendarService
{
    public const STATUS_META = [
        'pending' => [
            'label' => 'Pending',
            'dot' => 'bg-amber-500',
            'pill' => 'bg-amber-50 border-amber-300 text-amber-900 hover:bg-amber-100',
            'badge' => 'bg-amber-50 text-amber-800 border border-amber-200',
            'card_bg' => 'bg-amber-50',
            'card_icon' => 'text-amber-700',
            'icon' => 'schedule',
        ],
        'processing' => [
            'label' => 'Processing',
            'dot' => 'bg-blue-600',
            'pill' => 'bg-blue-50 border-blue-300 text-blue-900 hover:bg-blue-100',
            'badge' => 'bg-blue-50 text-blue-800 border border-blue-200',
            'card_bg' => 'bg-blue-50',
            'card_icon' => 'text-blue-700',
            'icon' => 'sync',
        ],
        'approved' => [
            'label' => 'Approved',
            'dot' => 'bg-emerald-600',
            'pill' => 'bg-emerald-50 border-emerald-300 text-emerald-900 hover:bg-emerald-100',
            'badge' => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            'card_bg' => 'bg-emerald-50',
            'card_icon' => 'text-emerald-700',
            'icon' => 'check_circle',
        ],
        'cancelled' => [
            'label' => 'Cancelled',
            'dot' => 'bg-[#ba1a1a]',
            'pill' => 'bg-red-50 border-red-300 text-[#93000a] hover:bg-red-100 line-through decoration-[#ba1a1a]/60',
            'badge' => 'bg-red-50 text-[#ba1a1a] border border-red-200',
            'card_bg' => 'bg-[#ffdad6]/70',
            'card_icon' => 'text-[#ba1a1a]',
            'icon' => 'cancel',
        ],
    ];

    /**
     * Map any raw ProcurementFolder workflow status into one of the 4 calendar status buckets.
     */
    public static function resolveStatusGroup(?string $status): string
    {
        return match (strtoupper((string) $status)) {
            'APPROVED', 'AWARDED', 'PO_RELEASED' => 'approved',
            'ROUTING', 'PR_PRINTED', 'RFQ_SENT', 'RECOMMENDED_SIGNED', 'READY_FOR_TRANSMITTAL', 'FOR_CU_RECEIVING', 'CU_PROCESSING', 'CU_STAMPED', 'BUDGET_SIGNED' => 'processing',
            'CANCELLED', 'CANCELLED_BY_USER', 'REJECTED' => 'cancelled',
            default => 'pending', // DRAFT, SUBMITTED_TO_GSU, RETURNED_FOR_EDIT, RETURNED_FOR_COMPLIANCE
        };
    }

    /**
     * Fetch all submitted, PR-numbered event-linked PR folders overlapping the given month grid window.
     */
    public function getMonthEvents(
        User $user,
        int $year,
        int $month,
        string $statusFilter = 'all',
        string $search = '',
        ?string $officeFilter = null
    ): Collection {
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $gridStart = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SATURDAY);

        $query = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems', 'purchaseOrders'])
            ->whereNotNull('event_start_date')
            ->whereNotNull('pr_number')
            ->where('pr_number', '<>', '')
            ->where('status', '<>', 'DRAFT')
            ->where(function ($q) use ($gridStart, $gridEnd) {
                $q->whereDate('event_start_date', '<=', $gridEnd->toDateString())
                    ->where(function ($sub) use ($gridStart) {
                        $sub->whereDate('event_end_date', '>=', $gridStart->toDateString())
                            ->orWhere(function ($single) use ($gridStart) {
                                $single->whereNull('event_end_date')
                                    ->whereDate('event_start_date', '>=', $gridStart->toDateString());
                            });
                    });
            });

        $this->applyUserScope($query, $user, $officeFilter);

        if ($search !== '') {
            $needle = strtolower(trim($search));
            $query->where(function ($q) use ($needle) {
                $q->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(overall_purpose, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(requesting_unit, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(procurement_category, \'\'))'), 'like', "%{$needle}%");
            });
        }

        $folders = $query->orderBy('event_start_date')->orderBy('created_at')->get();

        $gridStartStr = $gridStart->toDateString();
        $gridEndStr = $gridEnd->toDateString();

        $folders = $folders->filter(function (ProcurementFolder $folder) use ($gridStartStr, $gridEndStr, $statusFilter) {
            if ($statusFilter === 'needs_po') {
                if (!$folder->needs_po_reservation) {
                    return false;
                }
            } elseif ($statusFilter !== 'all' && self::resolveStatusGroup($folder->status) !== $statusFilter) {
                return false;
            }

            foreach ($folder->resolved_event_dates as $dateStr) {
                if ($dateStr >= $gridStartStr && $dateStr <= $gridEndStr) {
                    return true;
                }
            }

            return false;
        })->values();

        return $folders->map(fn (ProcurementFolder $folder) => $this->formatEvent($folder));
    }

    /**
     * Fetch active, submitted PRs whose event date is tomorrow or already past
     * and still lack any reserved or issued PO/JO (ordered latest-to-oldest PR number).
     */
    public function getPrsNeedingPoReservation(User $user, ?string $officeFilter = null, string $search = ''): Collection
    {
        $cutoffDate = now('Asia/Manila')->addDay()->toDateString();

        $query = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems', 'purchaseOrders'])
            ->whereNotNull('event_start_date')
            ->whereNotNull('pr_number')
            ->where('pr_number', '<>', '')
            ->whereDate('event_start_date', '<=', $cutoffDate)
            ->whereNotIn('status', [
                'DRAFT',
                'PO_RELEASED',
                'CANCELLED',
                'CANCELLED_BY_USER',
                'PO_CANCELLED',
                'FOR_PAYMENT_PROCESSING',
            ])
            ->where(function ($q) {
                $q->whereNull('request_type')
                    ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
            })
            ->whereDoesntHave('purchaseOrders', function ($po) {
                $po->whereIn('status', ['RESERVED', 'ISSUED'])
                    ->whereNull('cancelled_at');
            });

        $this->applyUserScope($query, $user, $officeFilter);

        if ($search !== '') {
            $needle = strtolower(trim($search));
            $query->where(function ($q) use ($needle) {
                $q->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(overall_purpose, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(requesting_unit, \'\'))'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(procurement_category, \'\'))'), 'like', "%{$needle}%");
            });
        }

        return $query->orderByLatestPrNumber()
            ->get()
            ->filter(fn (ProcurementFolder $f) => $f->needs_po_reservation)
            ->values()
            ->map(fn (ProcurementFolder $f) => $this->formatEvent($f));
    }

    /**
     * Build the 6-week (or 5-week) calendar grid matrix with plotted events per day.
     */
    public function buildCalendarGrid(int $year, int $month, Collection $events): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $cursor = $monthStart->copy()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $monthEnd->copy()->endOfWeek(Carbon::SATURDAY);
        $todayStr = now()->toDateString();

        $days = [];
        while ($cursor->lte($gridEnd)) {
            $dateStr = $cursor->toDateString();
            $dayEvents = $events->filter(function (array $event) use ($dateStr) {
                if (!empty($event['event_dates'])) {
                    return in_array($dateStr, $event['event_dates'], true);
                }

                return $dateStr >= $event['start_date'] && $dateStr <= $event['end_date'];
            })->values()->all();

            $days[] = [
                'date' => $dateStr,
                'day' => $cursor->day,
                'in_month' => $cursor->month === $month,
                'is_today' => $dateStr === $todayStr,
                'events' => $dayEvents,
            ];

            $cursor->addDay();
        }

        return $days;
    }

    /**
     * Count submitted, PR-numbered event-linked PRs by status bucket for the active month.
     */
    public function getMonthStatusCounts(User $user, int $year, int $month, ?string $officeFilter = null): array
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $query = ProcurementFolder::query()
            ->whereNotNull('event_start_date')
            ->whereNotNull('pr_number')
            ->where('pr_number', '<>', '')
            ->where('status', '<>', 'DRAFT')
            ->whereDate('event_start_date', '<=', $monthEnd->toDateString())
            ->where(function ($sub) use ($monthStart) {
                $sub->whereDate('event_end_date', '>=', $monthStart->toDateString())
                    ->orWhere(function ($single) use ($monthStart) {
                        $single->whereNull('event_end_date')
                            ->whereDate('event_start_date', '>=', $monthStart->toDateString());
                    });
            });

        $this->applyUserScope($query, $user, $officeFilter);

        $counts = [
            'all' => 0,
            'pending' => 0,
            'processing' => 0,
            'approved' => 0,
            'cancelled' => 0,
        ];

        $monthStartStr = $monthStart->toDateString();
        $monthEndStr = $monthEnd->toDateString();

        foreach ($query->get(['id', 'status', 'event_start_date', 'event_end_date', 'event_dates']) as $folder) {
            $hasDateInMonth = false;
            foreach ($folder->resolved_event_dates as $dateStr) {
                if ($dateStr >= $monthStartStr && $dateStr <= $monthEndStr) {
                    $hasDateInMonth = true;
                    break;
                }
            }
            if (!$hasDateInMonth) {
                continue;
            }

            $group = self::resolveStatusGroup($folder->status);
            $counts[$group]++;
            $counts['all']++;
        }

        return $counts;
    }

    /**
     * Load a single PR event detail payload (scoped to user access).
     */
    public function getEventDetail(User $user, string $folderId): ?array
    {
        $query = ProcurementFolder::with(['office', 'requestedBy', 'creator.employee', 'prItems.appLineItem', 'purchaseOrders'])
            ->where('id', $folderId)
            ->whereNotNull('pr_number')
            ->where('pr_number', '<>', '')
            ->where('status', '<>', 'DRAFT');

        $this->applyUserScope($query, $user, $user->canFilterByAllOffices() ? 'all' : null);

        $folder = $query->first();

        return $folder ? $this->formatEvent($folder, includeItems: true) : null;
    }

    private function applyUserScope($query, User $user, ?string $officeFilter = null): void
    {
        if ($user->canFilterByAllOffices()) {
            if ($officeFilter !== null && $officeFilter !== '' && $officeFilter !== 'all') {
                $query->where('office_id', (int) $officeFilter);
            }

            return;
        }

        // Document Custodians & Office Heads without cross-office access are scoped strictly to their office/own PRs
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
    }

    private function formatEvent(ProcurementFolder $folder, bool $includeItems = false): array
    {
        $resolvedDates = $folder->resolved_event_dates;
        $start = $resolvedDates[0] ?? $folder->event_start_date?->toDateString();
        $end = (!empty($resolvedDates) ? end($resolvedDates) : ($folder->event_end_date ?? $folder->event_start_date)?->toDateString());
        $group = self::resolveStatusGroup($folder->status);
        $meta = self::STATUS_META[$group];

        $creatorName = $folder->creator?->employee?->fullname
            ?? $folder->requestedBy?->fullname
            ?? $folder->creator?->name
            ?? '—';

        $data = [
            'id' => $folder->id,
            'reference' => $folder->pr_number,
            'tracking_number' => $folder->tracking_number,
            'pr_number' => $folder->pr_number,
            'status' => $folder->status,
            'status_label' => $folder->status_label,
            'status_subtext' => $folder->status_subtext,
            'status_group' => $group,
            'status_group_label' => $meta['label'],
            'pill_class' => $meta['pill'],
            'badge_class' => $meta['badge'],
            'dot_class' => $meta['dot'],
            'start_date' => $start,
            'end_date' => $end,
            'event_dates' => $resolvedDates,
            'is_multi_day' => count($resolvedDates) > 1,
            'date_range_label' => $folder->formatted_event_dates,
            'purpose' => trim((string) ($folder->overall_purpose ?: $folder->project_title ?: 'Event Procurement Request')),
            'category' => $folder->procurement_category ?: 'Uncategorized',
            'office' => $folder->office?->acronym ?? $folder->requesting_unit ?? '—',
            'office_full' => $folder->office?->name ?? $folder->requesting_unit ?? '—',
            'creator' => $creatorName,
            'total_cost' => (float) $folder->prItems->sum('estimated_total_cost'),
            'item_count' => $folder->prItems->count(),
            'can_sign_draft' => in_array($folder->status, ['DRAFT', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'], true),
            'order_document_type' => $folder->order_document_type,
            'requires_po_jo' => $folder->requiresPoJo(),
            'has_active_order' => $folder->hasActiveReservedOrIssuedOrder(),
            'reserved_po_number' => $folder->purchaseOrders->first(fn ($po) => $po->isReserved())?->po_number,
            'issued_po_numbers' => $folder->purchaseOrders->filter(fn ($po) => $po->isIssued())->pluck('po_number')->values()->all(),
            'event_urgency_level' => $folder->event_urgency_level,
            'needs_po_reservation' => $folder->needs_po_reservation,
            'can_reserve_order' => $folder->requiresPoJo()
                && !in_array($folder->status, ['DRAFT', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true)
                && !$folder->hasActiveReservedOrIssuedOrder(),
            'imminent_warning_label' => $folder->imminent_event_warning['label'] ?? null,
        ];

        if ($includeItems) {
            $data['items'] = $folder->prItems->map(fn ($item) => [
                'description' => $item->item_description ?? $item->appLineItem?->project_title ?? 'Line Item',
                'qty' => $item->total_qty,
                'unit' => $item->unit ?? 'unit',
                'total_cost' => (float) $item->estimated_total_cost,
            ])->values()->all();
        }

        return $data;
    }
}
