<?php

namespace App\Models;

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Services\TransmittalService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class ProcurementFolder extends Model
{
    use HasUuids;

    /**
     * Allow saving partial/work-in-progress PR drafts without triggering synchronous PDF compilation.
     */
    public static bool $skipAutoDocumentGeneration = false;

    public const REQUEST_TYPES = [
        'STANDARD_PROCUREMENT' => [
            'label' => 'Standard Procurement',
            'short' => 'Standard Procurement',
            'description' => 'Follows the standard process: Canvass, Abstract of Canvass (AOC), PO/JO, Delivery, Inspection & Acceptance Report (IAR), then Payment.',
            'badge' => 'bg-blue-50 text-[#001e40] border border-blue-200',
            'requires_po' => true,
        ],
        'KALIWAAN' => [
            'label' => 'Kaliwaan (Urgent)',
            'short' => 'Kaliwaan',
            'description' => 'Urgent payment-before-delivery process: PR to PO/JO to Disbursement Voucher (DV) for early check release, followed by Delivery and IAR.',
            'badge' => 'bg-amber-50 text-amber-800 border border-amber-300',
            'requires_po' => true,
        ],
        'REIMBURSEMENT_PETTY_CASH' => [
            'label' => 'Reimbursement / Petty Cash',
            'short' => 'Reimbursement / Petty Cash',
            'description' => 'No PO/JO required. Once approved, the PR is returned to the requesting office / end-user for reimbursement or petty cash processing.',
            'badge' => 'bg-teal-50 text-teal-800 border border-teal-200',
            'requires_po' => false,
        ],
        'CASH_ADVANCE' => [
            'label' => 'Cash Advance',
            'short' => 'Cash Advance',
            'description' => 'No PO/JO required. Once approved, the requesting office / end-user processes payment directly via cash advance.',
            'badge' => 'bg-purple-50 text-purple-800 border border-purple-200',
            'requires_po' => false,
        ],
    ];

    /**
     * @return array<string, string>
     */
    public static function requestTypeOptions(): array
    {
        return collect(self::REQUEST_TYPES)
            ->map(fn (array $meta) => $meta['label'])
            ->all();
    }

    protected static function booted()
    {
        static::saving(function ($folder) {
            if ($folder->status === 'ROUTING') {
                if (empty($folder->recommended_signed_at)) {
                    $folder->current_signatory_id = $folder->recommended_by_id;
                } elseif (empty($folder->budget_signed_at)) {
                    $folder->current_signatory_id = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
                } elseif (empty($folder->approved_signed_at)) {
                    $folder->current_signatory_id = $folder->approved_by_id;
                } else {
                    $folder->current_signatory_id = null;
                }
            } elseif (in_array($folder->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true)) {
                // Keep the AOC reviewer assigned by TransmittalService
            } elseif ($folder->status === 'DRAFT') {
                $creator = User::find($folder->created_by_id ?? auth()->id());
                $folder->current_signatory_id = $creator?->employee_id ?? $folder->current_signatory_id;
            } else {
                $folder->current_signatory_id = null;
            }
        });

        static::updated(function ($folder) {
            if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])) {
                $disk = Storage::disk('public');
                if ($folder->pdf_attachment_path && $disk->exists($folder->pdf_attachment_path)) {
                    $disk->delete($folder->pdf_attachment_path);
                    $folder->quietly()->update(['pdf_attachment_path' => null]);
                }

                $identifier = $folder->pr_number ?: $folder->tracking_number;
                if ($identifier) {
                    $dynamicPath = "pr/{$identifier}.pdf";
                    if ($disk->exists($dynamicPath)) {
                        $disk->delete($dynamicPath);
                    }
                }
            }
        });

        static::saved(function ($folder) {
            if (in_array($folder->status, ['ROUTING', 'AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true)) {
                $targetId = $folder->current_signatory_id;
                $docLabel = in_array($folder->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true)
                    ? 'Abstract of Canvass (AOC)'
                    : 'Purchase Request';

                if ($targetId) {
                    $pendingTask = ApprovalTask::where([
                        'document_type' => get_class($folder),
                        'document_id' => $folder->id,
                        'status' => 'PENDING',
                    ])->first();

                    if ($pendingTask) {
                        if ($pendingTask->target_employee_id !== $targetId || $pendingTask->document_label !== $docLabel) {
                            $pendingTask->update(['status' => 'BYPASSED']);

                            ApprovalTask::create([
                                'target_employee_id' => $targetId,
                                'document_type' => get_class($folder),
                                'document_id' => $folder->id,
                                'tracking_number' => $folder->pr_number ?: $folder->tracking_number,
                                'document_label' => $docLabel,
                                'originating_office' => $folder->requesting_unit ?? 'Unknown',
                                'status' => 'PENDING',
                            ]);
                        }
                    } else {
                        ApprovalTask::create([
                            'target_employee_id' => $targetId,
                            'document_type' => get_class($folder),
                            'document_id' => $folder->id,
                            'tracking_number' => $folder->pr_number ?: $folder->tracking_number,
                            'document_label' => $docLabel,
                            'originating_office' => $folder->requesting_unit ?? 'Unknown',
                            'status' => 'PENDING',
                        ]);
                    }
                }
            } else {
                $taskStatus = in_array($folder->status, ['APPROVED', 'SUBMITTED_TO_GSU', 'RECOMMENDED_SIGNED', 'BUDGET_SIGNED', 'AOC_GSU_SIGNED', 'AOC_APPROVED', 'AWARDED'], true)
                    ? 'SIGNED'
                    : 'REJECTED';

                if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'], true)) {
                    $taskStatus = 'REJECTED';
                }

                ApprovalTask::where([
                    'document_type' => get_class($folder),
                    'document_id' => $folder->id,
                    'status' => 'PENDING',
                ])->update(['status' => $taskStatus]);
            }
        });

        static::created(function ($folder) {
            if (self::$skipAutoDocumentGeneration) {
                return;
            }

            \Illuminate\Support\Facades\DB::afterCommit(function () use ($folder) {
                GenerateProcurementDocumentsJob::dispatchSync($folder);
            });
        });
    }

    public function attachments()
    {
        return $this->hasMany(ProcurementAttachment::class, 'procurement_folder_id');
    }

    protected $fillable = [
        // Legacy columns (retained for backward compat)
        'tracking_number',
        'rfq_control_no',
        'status',
        'revision_no',
        'cancellation_reason',
        'cancelled_at',
        'cancelled_by_id',
        'pre_cancellation_status',
        'cancellation_requested_at',
        'cancellation_requested_by_id',
        'cloned_from_folder_id',
        'overall_purpose',
        'requesting_unit',
        'google_form_id',
        'google_sheet_id',
        'geps_posting_from',
        'geps_posting_to',
        'submission_due_date',
        'requested_by_id',
        'requested_by_designation',
        'requested_signed_at',
        'approved_by_id',
        'approved_by_designation',
        'approved_signed_at',
        'recommended_by_id',
        'recommended_by_designation',
        'recommended_signed_at',
        // Distribution-First fields
        'pr_number',
        'project_title',
        'procurement_method',
        'office_id',
        'created_by_id',
        'pdf_attachment_path',
        'current_signatory_id',
        'gsu_accepted_at',
        'gsu_accepted_by_id',
        'gsu_checklist',
        'creator_checklist',
        'philgeps_reference_number',
        'philgeps_posted_at',
        'philgeps_award_reference_number',
        'philgeps_awarded_at',
        'philgeps_awarded_by_id',
        'philgeps_cancelled_at',
        'philgeps_cancellation_ref',
        'gsu_received_at',
        'gsu_received_by_id',
        'cu_received_at',
        'cu_received_by_id',
        'cu_stamped_at',
        'cu_stamped_by_id',
        'budget_signed_at',
        'budget_signed_by_id',
        'budget_ppa_code',
        'budget_code',
        'budget_cob_year',
        'budget_remarks',
        'procurement_category',
        'request_type',
        'event_start_date',
        'event_end_date',
        'event_dates',
        'aoc_number',
        'aoc_canvass_date',
        'aoc_delivery_period',
        'aoc_warranty',
        'aoc_price_validity',
        'aoc_terms_of_payment',
        'aoc_override_justification',
        'aoc_signed_at',
        'aoc_signed_by_id',
        'aoc_gsu_signed_at',
        'aoc_gsu_signed_by_id',
        'aoc_ass_signed_at',
        'aoc_ass_signed_by_id',
        'aoc_returned_to_procurement_at',
        'apr_number',
        'apr_ps_no',
        'apr_agency_acct_code',
        'apr_date',
        'apr_total_amount',
        'apr_is_urgent',
        'apr_actions',
        'apr_other_action',
        'apr_created_at',
        'apr_created_by_id',
        'apr_msd_signed_at',
        'apr_msd_signed_by_id',
        'apr_budget_signed_at',
        'apr_budget_signed_by_id',
        'apr_rvp_signed_at',
        'apr_rvp_signed_by_id',
        'apr_status',
        'apr_current_signatory_id',
        'rfq_status',
        'returned_to_procurement_at',
    ];

    protected $casts = [
        'geps_posting_from' => 'date',
        'geps_posting_to' => 'date',
        'submission_due_date' => 'date',
        'requested_signed_at' => 'datetime',
        'recommended_signed_at' => 'datetime',
        'approved_signed_at' => 'datetime',
        'gsu_accepted_at' => 'datetime',
        'gsu_checklist' => 'array',
        'creator_checklist' => 'array',
        'gsu_received_at' => 'datetime',
        'cu_received_at' => 'datetime',
        'cu_stamped_at' => 'datetime',
        'budget_signed_at' => 'datetime',
        'event_start_date' => 'date',
        'event_end_date' => 'date',
        'event_dates' => 'array',
        'aoc_canvass_date' => 'date',
        'aoc_signed_at' => 'datetime',
        'aoc_gsu_signed_at' => 'datetime',
        'aoc_ass_signed_at' => 'datetime',
        'aoc_returned_to_procurement_at' => 'datetime',
        'apr_date' => 'date',
        'apr_total_amount' => 'decimal:2',
        'apr_is_urgent' => 'boolean',
        'apr_actions' => 'array',
        'apr_created_at' => 'datetime',
        'apr_msd_signed_at' => 'datetime',
        'apr_budget_signed_at' => 'datetime',
        'apr_rvp_signed_at' => 'datetime',
        'returned_to_procurement_at' => 'datetime',
        'philgeps_posted_at' => 'datetime',
        'philgeps_awarded_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'cancellation_requested_at' => 'datetime',
        'philgeps_cancelled_at' => 'datetime',
    ];

    public const PHILGEPS_THRESHOLD = 50000.00;

    public const CAPEX_UNIT_THRESHOLD = 50000.00;

    /**
     * Resolve the Small Value Procurement code (SVP1–SVP4) for this folder's selected category.
     */
    public function getSvpCodeAttribute(): ?string
    {
        $selected = trim((string) ($this->procurement_category ?? ''));
        if ($selected === '') {
            return null;
        }

        $definition = ProcurementCategory::findSvpDefinition($selected);
        if ($definition) {
            return $definition['svp_code'];
        }

        return ProcurementCategory::where('name', $selected)->value('svp_code');
    }

    /**
     * Resolve the official CM 2026-0001 SVP document checklist for this folder's selected category.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSvpChecklistAttribute(): array
    {
        $selected = trim((string) ($this->procurement_category ?? ''));
        if ($selected === '') {
            return [];
        }

        $category = ProcurementCategory::svpOnly()
            ->where('name', $selected)
            ->first();

        if ($category && is_array($category->checklist_items) && !empty($category->checklist_items)) {
            return $category->checklist_items;
        }

        $definition = ProcurementCategory::findSvpDefinition($selected);

        return $definition['checklist_items'] ?? [];
    }

    /**
     * Normalize an array of date strings into sorted, unique YYYY-MM-DD strings.
     *
     * @param  array<int, mixed>  $dates
     * @return array<int, string>
     */
    public static function normalizeEventDates(array $dates): array
    {
        $normalized = [];

        foreach ($dates as $date) {
            if (!is_string($date) && !is_numeric($date)) {
                continue;
            }
            $value = trim((string) $date);
            if ($value === '') {
                continue;
            }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                try {
                    $parsed = Carbon::createFromFormat('Y-m-d', $value);
                    if ($parsed && $parsed->format('Y-m-d') === $value) {
                        $normalized[$value] = $value;
                    }
                } catch (\Throwable) {
                    // Ignore malformed dates
                }
            }
        }

        ksort($normalized);

        return array_values($normalized);
    }

    /**
     * Resolve all scheduled event dates (sorted unique YYYY-MM-DD strings),
     * falling back to expanding event_start_date..event_end_date for legacy folders.
     *
     * @return array<int, string>
     */
    public function getResolvedEventDatesAttribute(): array
    {
        $stored = is_array($this->event_dates) ? self::normalizeEventDates($this->event_dates) : [];
        if (!empty($stored)) {
            return $stored;
        }

        if (!$this->event_start_date) {
            return [];
        }

        $start = $this->event_start_date->copy()->startOfDay();
        $end = ($this->event_end_date ?? $this->event_start_date)->copy()->startOfDay();
        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $expanded = [];
        $cursor = $start->copy();
        while ($cursor->lte($end) && count($expanded) < 366) {
            $expanded[] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $expanded;
    }

    /**
     * Format a list of YYYY-MM-DD event dates cleanly into ranges and individual dates.
     * Examples:
     *  - ['2026-12-15'] => "Dec 15, 2026"
     *  - ['2026-12-15', '2026-12-16', '2026-12-17'] => "Dec 15–17, 2026"
     *  - ['2026-12-15', '2026-12-18', '2026-12-22'] => "Dec 15, Dec 18, Dec 22, 2026"
     *
     * @param  array<int, string>  $dates
     */
    public static function formatEventDatesList(array $dates): string
    {
        $sorted = self::normalizeEventDates($dates);
        if (empty($sorted)) {
            return '—';
        }

        // Group consecutive days into runs
        $runs = [];
        $currentRun = [];
        foreach ($sorted as $dateStr) {
            $carbon = Carbon::createFromFormat('Y-m-d', $dateStr);
            if (empty($currentRun)) {
                $currentRun = [$carbon];

                continue;
            }

            $prev = end($currentRun);
            if ($prev->copy()->addDay()->isSameDay($carbon)) {
                $currentRun[] = $carbon;
            } else {
                $runs[] = $currentRun;
                $currentRun = [$carbon];
            }
        }
        if (!empty($currentRun)) {
            $runs[] = $currentRun;
        }

        $years = array_unique(array_map(fn ($d) => substr($d, 0, 4), $sorted));
        $singleYear = count($years) === 1;

        $parts = array_map(function (array $run) use ($singleYear): string {
            $first = $run[0];
            $last = end($run);

            if ($first->isSameDay($last)) {
                return $singleYear ? $first->format('M d') : $first->format('M d, Y');
            }

            if ($first->year === $last->year && $first->month === $last->month) {
                $range = $first->format('M d') . '–' . $last->format('d');

                return $singleYear ? $range : ($range . ', ' . $first->format('Y'));
            }

            if ($singleYear) {
                return $first->format('M d') . ' – ' . $last->format('M d');
            }

            return $first->format('M d, Y') . ' – ' . $last->format('M d, Y');
        }, $runs);

        $formatted = implode(', ', $parts);

        return $singleYear ? ($formatted . ', ' . $years[0]) : $formatted;
    }

    public function getFormattedEventDatesAttribute(): string
    {
        return self::formatEventDatesList($this->resolved_event_dates);
    }

    /**
     * Whether items in this PR should display CapEx / Semi-Ex expenditure sub-categories (SVP3 & SVP4).
     */
    public function usesExpenditureSubCategory(): bool
    {
        return in_array($this->svp_code, ['SVP3', 'SVP4'], true);
    }

    /**
     * Total estimated PR amount across all line items.
     */
    public function getTotalAmountAttribute(): float
    {
        $items = $this->relationLoaded('prItems') ? $this->prItems : $this->prItems()->get();

        return (float) $items->sum(function (PrItem $item): float {
            if ($item->estimated_total_cost !== null && (float) $item->estimated_total_cost > 0) {
                return (float) $item->estimated_total_cost;
            }

            $unitCost = (float) ($item->estimated_unit_cost ?? $item->unit_cost ?? 0.0);

            return (float) ($item->total_qty ?? 0) * $unitCost;
        });
    }

    /**
     * Mandatory MPhilGEPS posting applies when total PR amount is strictly greater than ₱50,000.00.
     */
    public function requiresPhilgepsPosting(): bool
    {
        return $this->total_amount >= self::PHILGEPS_THRESHOLD;
    }

    public function hasPhilgepsAwardNotice(): bool
    {
        return trim((string) ($this->philgeps_award_reference_number ?? '')) !== '';
    }

    public function isPhilgepsAwardReadyForOrder(): bool
    {
        if (!$this->requiresPhilgepsPosting()) {
            return true;
        }

        return $this->hasPhilgepsAwardNotice();
    }

    public function philgepsAwardedBy()
    {
        return $this->belongsTo(Employee::class, 'philgeps_awarded_by_id');
    }

    public function prItems()
    {
        return $this->hasMany(PrItem::class, 'folder_id');
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class, 'folder_id');
    }

    public function distributionPlans()
    {
        return $this->hasMany(DistributionPlan::class, 'folder_id');
    }

    public function purchaseOrder()
    {
        return $this->hasOne(PurchaseOrder::class, 'folder_id')->orderByDesc('created_at');
    }

    public function purchaseOrders()
    {
        return $this->hasMany(PurchaseOrder::class, 'folder_id')->orderByLatestOrderNumber();
    }

    public function inspectionAcceptanceReports()
    {
        return $this->hasMany(InspectionAcceptanceReport::class, 'folder_id')->latest('created_at');
    }

    /**
     * Food / Catering procurements skip IAR and Delivery Receipt (DR) — only Sales Invoice is required.
     */
    public function isFoodCategory(): bool
    {
        $category = mb_strtolower(trim((string) ($this->procurement_category ?? '')));
        if ($category === '') {
            return false;
        }

        foreach (['catering', 'food', 'meal', 'snack', 'refreshment'] as $keyword) {
            if (str_contains($category, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Group awarded items on this PR by winning supplier (one supplier = one PO or JO).
     *
     * @return Collection<string, array{supplier: Supplier, items: Collection, total: float, existing_order: ?PurchaseOrder}>
     */
    public function winningSupplierAwards(): Collection
    {
        $this->loadMissing(['prItems', 'quotations.supplier', 'quotations.items', 'purchaseOrders']);

        $grouped = [];
        $ordersBySupplier = $this->purchaseOrders
            ->filter(fn ($po) => $po->isIssued())
            ->keyBy('supplier_id');

        foreach ($this->prItems as $prItem) {
            foreach ($this->quotations as $quotation) {
                if (!$quotation->isActive()) {
                    continue;
                }
                $awardedQi = $quotation->items->first(
                    fn ($qi) => (string) $qi->pr_item_id === (string) $prItem->id && $qi->is_awarded
                );

                if (!$awardedQi || !$quotation->supplier) {
                    continue;
                }

                $supId = (string) $quotation->supplier_id;
                if (!isset($grouped[$supId])) {
                    $grouped[$supId] = [
                        'supplier' => $quotation->supplier,
                        'items' => collect(),
                        'total' => 0.0,
                        'existing_order' => $ordersBySupplier->get($supId),
                    ];
                }

                $grouped[$supId]['items']->push([
                    'pr_item' => $prItem,
                    'quotation_item' => $awardedQi,
                ]);
                $grouped[$supId]['total'] += (float) $awardedQi->total_price;
                break;
            }
        }

        return collect($grouped);
    }

    public function requestedBy()
    {
        return $this->belongsTo(Employee::class, 'requested_by_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(Employee::class, 'approved_by_id');
    }

    public function recommendedBy()
    {
        return $this->belongsTo(Employee::class, 'recommended_by_id');
    }

    public function currentSignatory()
    {
        return $this->belongsTo(Employee::class, 'current_signatory_id');
    }

    public function budgetSignedBy()
    {
        return $this->belongsTo(Employee::class, 'budget_signed_by_id');
    }

    public function cuReceivedBy()
    {
        return $this->belongsTo(Employee::class, 'cu_received_by_id');
    }

    public function gsuReceivedBy()
    {
        return $this->belongsTo(Employee::class, 'gsu_received_by_id');
    }

    public function transmittalLogs()
    {
        return $this->hasMany(TransmittalLog::class, 'procurement_folder_id')->latest('logged_at');
    }

    public function cuStampedBy()
    {
        return $this->belongsTo(Employee::class, 'cu_stamped_by_id');
    }

    public function transmittals()
    {
        return $this->belongsToMany(Transmittal::class, 'transmittal_items', 'procurement_folder_id', 'transmittal_id')
            ->withPivot(['item_remarks', 'received_at', 'received_by_id', 'receive_status'])
            ->withTimestamps()
            ->orderByDesc('transmittals.forwarded_at')
            ->orderByDesc('transmittal_items.id');
    }

    public function office()
    {
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function aocSignedBy()
    {
        return $this->belongsTo(Employee::class, 'aoc_signed_by_id');
    }

    public function aocGsuSignedBy()
    {
        return $this->belongsTo(Employee::class, 'aoc_gsu_signed_by_id');
    }

    public function aocAssSignedBy()
    {
        return $this->belongsTo(Employee::class, 'aoc_ass_signed_by_id');
    }

    public function aprCreatedBy()
    {
        return $this->belongsTo(Employee::class, 'apr_created_by_id');
    }

    public function aprMsdSignedBy()
    {
        return $this->belongsTo(Employee::class, 'apr_msd_signed_by_id');
    }

    public function aprBudgetSignedBy()
    {
        return $this->belongsTo(Employee::class, 'apr_budget_signed_by_id');
    }

    public function aprRvpSignedBy()
    {
        return $this->belongsTo(Employee::class, 'apr_rvp_signed_by_id');
    }

    public function isCommonUseSuppliesCategory(): bool
    {
        $category = mb_strtolower((string) ($this->procurement_category ?? $this->procurement_method ?? ''));
        $svpCode = strtoupper((string) ($this->svp_code ?? ''));

        return $svpCode === 'SVP4'
            || str_contains($category, 'common-use')
            || str_contains($category, 'common use');
    }

    public function canUserManageApr(?User $user): bool
    {
        if (!$user || !$this->isCommonUseSuppliesCategory()) {
            return false;
        }

        return $user->hasAnyRole(['System Admin', 'Procurement Officer']) || $user->isRegionalCanvasser();
    }

    public function aprQuotedPrItems(): Collection
    {
        $this->loadMissing('prItems');

        return $this->prItems->filter(fn ($item) => (bool) $item->is_apr_quoted)->values();
    }

    public function nonAprPrItems(): Collection
    {
        $this->loadMissing('prItems');

        if (!$this->apr_created_at) {
            return $this->prItems->values();
        }

        return $this->prItems->reject(fn ($item) => (bool) $item->is_apr_quoted)->values();
    }

    public static function generateNextAprNumber(): string
    {
        $year2 = substr(now()->format('y'), -2);
        $month2 = now()->format('m');
        $likePattern = $year2 . '__APR-%';

        $maxSeq = self::where('apr_number', 'like', $likePattern)
            ->get()
            ->map(function ($folder) {
                $parts = explode('-', (string) $folder->apr_number);
                $seq = end($parts);

                return is_numeric($seq) ? (int) $seq : 0;
            })
            ->max() ?? 0;

        return $year2 . $month2 . 'APR-' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }

    public function applyAprSignature(int $employeeId): void
    {
        if ((int) $this->apr_current_signatory_id !== $employeeId) {
            throw new \Exception('Security Exception: You are not the active signatory for this Agency Procurement Request.');
        }

        $now = now();
        $nextTaskTarget = null;

        if ($this->apr_status === 'FOR_MSD_REVIEW') {
            $nextTarget = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
            $this->update([
                'apr_msd_signed_at' => $now,
                'apr_msd_signed_by_id' => $employeeId,
                'apr_status' => 'FOR_BUDGET_REVIEW',
                'apr_current_signatory_id' => $nextTarget,
            ]);
            $nextTaskTarget = $nextTarget;

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'APR_MSD_SIGNED',
                'actor_id' => $employeeId,
                'remarks' => "APR ({$this->apr_number}) certified by MSD Head. Forwarded to Budget Officer.",
                'created_at' => $now,
            ]);
        } elseif ($this->apr_status === 'FOR_BUDGET_REVIEW') {
            $nextTarget = SignatoryRegistry::getActiveSignatoryFor('RVP');
            $this->update([
                'apr_budget_signed_at' => $now,
                'apr_budget_signed_by_id' => $employeeId,
                'apr_status' => 'FOR_RVP_REVIEW',
                'apr_current_signatory_id' => $nextTarget,
            ]);
            $nextTaskTarget = $nextTarget;

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'APR_BUDGET_SIGNED',
                'actor_id' => $employeeId,
                'remarks' => "APR ({$this->apr_number}) funds certified available by Budget Officer. Forwarded to RVP.",
                'created_at' => $now,
            ]);
        } elseif ($this->apr_status === 'FOR_RVP_REVIEW') {
            $this->update([
                'apr_rvp_signed_at' => $now,
                'apr_rvp_signed_by_id' => $employeeId,
                'apr_status' => 'APPROVED',
                'apr_current_signatory_id' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'APR_RVP_APPROVED',
                'actor_id' => $employeeId,
                'remarks' => "APR ({$this->apr_number}) approved by RVP (Kaliwaan / Urgent PS-DBM).",
                'created_at' => $now,
            ]);
        } else {
            throw new \RuntimeException('This Agency Procurement Request is not awaiting signature.');
        }

        if ($nextTaskTarget) {
            ApprovalTask::create([
                'target_employee_id' => $nextTaskTarget,
                'document_type' => self::class,
                'document_id' => $this->id,
                'tracking_number' => $this->apr_number ?: ($this->pr_number ?: $this->tracking_number),
                'document_label' => 'Agency Procurement Request (APR)',
                'originating_office' => $this->requesting_unit ?? 'PRO X',
                'received_at' => $now,
                'received_by_employee_id' => $nextTaskTarget,
                'status' => 'PENDING',
            ]);
        }

        $fresh = $this->fresh([
            'office.parent',
            'prItems',
            'aprCreatedBy',
            'aprMsdSignedBy',
            'aprBudgetSignedBy',
            'aprRvpSignedBy',
        ]);

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $fresh->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $aprPath = "{$folderDir}/generated/APR_{$fresh->id}.pdf";
        Pdf::view('pdf.templates.agency-procurement-request', [
            'folder' => $fresh,
            'isBlank' => false,
        ])->format('a4')->save($disk->path($aprPath));

        $fresh->attachments()->updateOrCreate(
            ['attachment_type' => 'SYSTEM_APR'],
            [
                'file_path' => $aprPath,
                'original_name' => "APR_{$fresh->apr_number}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($aprPath) ? $disk->size($aprPath) : 0,
                'uploaded_by_employee_id' => $employeeId,
            ]
        );
    }

    /**
     * Checks the category's configured order_document_type (PO vs JO),
     * falling back to Repairs and Maintenance (SVP2) => JO when unset.
     */
    public function isJobOrderCategory(): bool
    {
        if (!empty($this->procurement_category)) {
            $configuredType = ProcurementCategory::where('name', $this->procurement_category)
                ->value('order_document_type');

            if (in_array(strtoupper((string) $configuredType), ['JO', 'PO'], true)) {
                return strtoupper((string) $configuredType) === 'JO';
            }
        }

        $category = mb_strtolower((string) ($this->procurement_category ?? $this->procurement_method ?? ''));
        $svpCode = strtoupper((string) ($this->svp_code ?? ''));

        return str_contains($category, 'repairs and maintenance') || $svpCode === 'SVP2';
    }

    public function getOrderDocumentTypeAttribute(): string
    {
        return $this->isJobOrderCategory() ? 'JO' : 'PO';
    }

    public function isFromLhio(): bool
    {
        return $this->office?->governing_lhio !== null;
    }

    public function getOriginGroupLabelAttribute(): string
    {
        $lhio = $this->office?->governing_lhio;

        return $lhio ? $lhio->name : 'Regional Office';
    }

    public function canUserManageCanvass(?User $user): bool
    {
        if (!$user || !$this->requiresPoJo()) {
            return false;
        }

        if ((int) $this->created_by_id === (int) $user->id) {
            return true;
        }

        if ($user->hasAnyRole(['System Admin', 'Procurement Officer', 'Regional Canvasser', 'Canvasser'])) {
            return true;
        }

        if ($user->employee_id) {
            return SignatoryRegistry::where('position_code', 'OFFICIAL_CANVASSER')
                ->get()
                ->contains(fn ($slot) => (int) $slot->getActiveSignatoryId() === (int) $user->employee_id);
        }

        return false;
    }

    public function canUserFinalizeAoc(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->canBuildAoc();
    }

    /**
     * Pending AOCs cannot be finalized until the underlying Purchase Request has been approved
     * and requires a PO/JO (Standard Procurement or Kaliwaan).
     */
    public function isPrApprovedForAoc(): bool
    {
        if (!$this->requiresPoJo()) {
            return false;
        }

        if (!is_null($this->approved_signed_at)) {
            return true;
        }

        return in_array($this->status, [
            'APPROVED',
            'AWAITING_RFQS',
            'FOR_CANVASSING',
            'FOR_AOC',
            'AOC_FOR_GSU_TRANSMITTAL',
            'AOC_FOR_GSU_REVIEW',
            'AOC_GSU_SIGNED',
            'AOC_FOR_ASS_REVIEW',
            'AOC_APPROVED',
            'AWARDED',
            'PO_RELEASED',
        ], true);
    }

    /**
     * Enforce Receive-First Policy for AOC creation: the Regional Canvasser must physically
     * receive the Approved PR via Transmittal (GSU_TO_REGIONAL_CANVASSER) before creating an AOC.
     */
    public function isReceivedByRegionalCanvasser(): bool
    {
        if (!is_null($this->aoc_signed_at)) {
            return true;
        }

        if ($this->relationLoaded('transmittals')) {
            return $this->transmittals->contains(function (Transmittal $trm) {
                if ($trm->stage !== 'GSU_TO_REGIONAL_CANVASSER') {
                    return false;
                }

                return !is_null($trm->pivot?->received_at)
                    || ($trm->pivot?->receive_status === 'RECEIVED')
                    || $trm->isFullyReceived();
            });
        }

        return $this->transmittals()
            ->where('transmittals.stage', 'GSU_TO_REGIONAL_CANVASSER')
            ->where(function ($q) {
                $q->whereNotNull('transmittal_items.received_at')
                    ->orWhere('transmittal_items.receive_status', 'RECEIVED')
                    ->orWhereNotNull('transmittals.received_at');
            })
            ->exists();
    }

    public static function generateNextAocNumber(): string
    {
        $datePrefix = 'AOC-' . now()->format('m-d-Y');
        if (!self::where('aoc_number', $datePrefix)->exists()) {
            return $datePrefix;
        }

        $seq = 2;
        while (self::where('aoc_number', "{$datePrefix}-{$seq}")->exists()) {
            $seq++;
        }

        return "{$datePrefix}-{$seq}";
    }

    public function getEndUserNameAttribute(): string
    {
        return $this->requestedBy?->fullname
            ?? $this->creator?->employee?->fullname
            ?? $this->creator?->name
            ?? '—';
    }

    public function getOfficeDisplayLabelAttribute(): string
    {
        if ($this->office) {
            return $this->office->acronym ?: $this->office->name;
        }

        return $this->requesting_unit ?: '—';
    }

    public function canUserPrintRfq(?User $user): bool
    {
        if (!$user || !$this->requiresPoJo()) {
            return false;
        }

        if ((int) $this->created_by_id === (int) $user->id) {
            return true;
        }

        if ($user->hasAnyRole(['Procurement Officer', 'Regional Canvasser', 'Canvasser'])) {
            return true;
        }

        if ($user->employee_id) {
            return SignatoryRegistry::where('position_code', 'OFFICIAL_CANVASSER')
                ->get()
                ->contains(fn ($slot) => (int) $slot->getActiveSignatoryId() === (int) $user->employee_id);
        }

        return false;
    }

    public function getStatusLabelAttribute(): string
    {
        if ($this->status === 'ROUTING') {
            if (empty($this->recommended_signed_at)) {
                return 'For Recommending Review';
            } elseif (empty($this->budget_signed_at)) {
                return 'For Budget Officer Sign';
            } else {
                return 'For Final Approval';
            }
        }

        $statuses = [
            'DRAFT' => 'Draft',
            'CREATOR_SIGNED' => 'For Transmittal (Recommender)',
            'RECOMMENDED_SIGNED' => 'For Transmittal (GSU)',
            'SUBMITTED_TO_GSU' => 'For GSU Head Review',
            'READY_FOR_TRANSMITTAL' => 'For Transmittal (CU)',
            'FOR_CU_RECEIVING' => 'For CU Admin Receipt',
            'CU_PROCESSING' => 'For CU Admin Stamping',
            'CU_STAMPED' => 'For Transmittal (Budget)',
            'BUDGET_SIGNED' => 'For Transmittal (Approver)',
            'RETURNED_FOR_EDIT' => 'Returned for Edit',
            'RETURNED_FOR_COMPLIANCE' => 'Returned for Compliance',
            'APPROVED' => 'Approved PR',
            'FOR_PAYMENT_PROCESSING' => 'For Payment Processing',
            'AWAITING_RFQS' => 'Awaiting RFQs',
            'FOR_CANVASSING' => 'For Regional Canvass',
            'FOR_AOC' => 'For AOC Creation',
            'AOC_FOR_GSU_TRANSMITTAL' => 'For Transmittal (AOC → GSU)',
            'AOC_FOR_GSU_REVIEW' => 'For GSU Head AOC Review',
            'AOC_GSU_SIGNED' => 'For Transmittal (AOC → ASS)',
            'AOC_FOR_ASS_REVIEW' => 'For ASS Head AOC Approval',
            'AOC_APPROVED' => 'For Return to Procurement',
            'RFQ' => 'For Canvassing (RFQ)',
            'RFQ_SENT' => 'RFQ Issued',
            'AWARDED' => 'Awarded (Ready for ' . $this->order_document_type . ')',
            'PO_RELEASED' => $this->order_document_type === 'JO' ? 'JO Released' : 'PO Released',
            'CANCELLED' => 'Cancelled',
            'CANCELLED_BY_USER' => 'Cancelled by Creator',
            'PO_CANCELLED' => 'PO / JO Cancelled',
            'PENDING_CANCELLATION' => 'Pending Cancellation',
        ];

        return $statuses[$this->status] ?? str_replace('_', ' ', $this->status);
    }

    public function getStatusSubtextAttribute(): ?string
    {
        if (in_array($this->status, ['CANCELLED', 'CANCELLED_BY_USER'], true)) {
            return null;
        }

        if ($this->status === 'ROUTING') {
            $name = $this->currentSignatory?->fullname;
            if (empty($this->recommended_signed_at)) {
                $office = $this->currentSignatory?->office_division ?: $this->office_display_label;
            } elseif (empty($this->budget_signed_at)) {
                $office = 'Budget Unit';
            } else {
                $office = $this->currentSignatory?->office_division ?: 'Approving Office';
            }

            if ($name && $office && $office !== '—') {
                return "{$name} · {$office}";
            }

            return $name ?: ($office !== '—' ? $office : null);
        }

        return match ($this->status) {
            'DRAFT', 'CREATOR_SIGNED', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE' => $this->office_display_label !== '—' ? $this->office_display_label : null,
            'RECOMMENDED_SIGNED' => $this->recommendedBy?->office_division ?: ($this->office_display_label !== '—' ? $this->office_display_label : 'Recommending Office'),
            'SUBMITTED_TO_GSU', 'READY_FOR_TRANSMITTAL', 'AWAITING_RFQS', 'AWARDED', 'PO_RELEASED' => 'GSU (Procurement)',
            'FOR_CU_RECEIVING', 'CU_PROCESSING', 'CU_STAMPED' => 'Comptrollership Unit',
            'BUDGET_SIGNED' => 'Budget Unit (CU)',
            'FOR_CANVASSING', 'FOR_AOC', 'AOC_FOR_GSU_TRANSMITTAL', 'RFQ', 'RFQ_SENT' => 'GSU — Regional Canvasser',
            'AOC_FOR_GSU_REVIEW' => ($this->currentSignatory?->fullname ? "{$this->currentSignatory->fullname} · GSU" : 'GSU Head'),
            'AOC_GSU_SIGNED' => 'General Services Unit (GSU)',
            'AOC_FOR_ASS_REVIEW' => ($this->currentSignatory?->fullname ? "{$this->currentSignatory->fullname} · ASS" : 'Administrative Services Section'),
            'AOC_APPROVED' => 'Administrative Services Section (ASS)',
            'APPROVED' => !is_null($this->returned_to_procurement_at)
                ? ($this->requiresPoJo() ? 'GSU (Procurement)' : ($this->creator?->employee?->fullname ?? $this->office_display_label))
                : ($this->approvedBy?->fullname ? "{$this->approvedBy->fullname} · " . ($this->approvedBy->office_division ?: 'Approving Office') : ($this->approvedBy?->office_division ?: 'Approving Office')),
            'FOR_PAYMENT_PROCESSING' => $this->creator?->employee?->fullname
                ? "{$this->creator->employee->fullname} · {$this->office_display_label}"
                : $this->office_display_label,
            default => $this->office_display_label !== '—' ? $this->office_display_label : null,
        };
    }

    /**
     * Working-day aging metadata (on officer's desk or pending receipt) for this folder.
     *
     * @return array<string, mixed>|null
     */
    public function getDeskAgingAttribute(): ?array
    {
        return \App\Services\DocumentAgingService::forFolder($this);
    }

    /**
     * Build compact, document-color-coded status badges with rich tooltip details.
     * Supports multiple concurrent badges when 2+ major tracks are active (e.g. PR + early RFQs,
     * PR/Canvass + parallel PS-DBM APR, or AOC + PO/JO).
     *
     * @return array<int, array{doc: string, label: string, icon: string, tone: string, tooltip_title: string, tooltip_detail: ?string, tooltip_meta: ?string}>
     */
    public function getStatusBadgesAttribute(): array
    {
        $badges = [];
        $status = (string) ($this->status ?? 'DRAFT');
        $subtext = $this->status_subtext;
        $orderType = $this->order_document_type; // 'PO' or 'JO'

        $rfqCount = isset($this->quotations_count)
            ? (int) $this->quotations_count
            : ($this->relationLoaded('quotations') ? $this->quotations->count() : null);

        $poCount = isset($this->purchase_orders_count)
            ? (int) $this->purchase_orders_count
            : ($this->relationLoaded('purchaseOrders') ? $this->purchaseOrders->count() : null);

        $poNumbers = $this->relationLoaded('purchaseOrders')
            ? $this->purchaseOrders->pluck('po_number')->filter()->implode(', ')
            : null;

        // 1. Primary lifecycle badge (PR, RFQ, AOC, or PO/JO)
        if ($status === 'ROUTING') {
            if (empty($this->recommended_signed_at)) {
                $badges[] = [
                    'doc' => 'PR',
                    'label' => 'Recommender',
                    'icon' => 'rate_review',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Recommending Review',
                    'tooltip_detail' => $subtext ? "Active Signatory: {$subtext}" : 'Awaiting Recommending Officer review and signature.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ];
            } elseif (empty($this->budget_signed_at)) {
                $badges[] = [
                    'doc' => 'PR',
                    'label' => 'Budget',
                    'icon' => 'fact_check',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Budget Officer Sign',
                    'tooltip_detail' => $subtext ? "Active Signatory: {$subtext}" : 'Awaiting Budget Officer verification and signature.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ];
            } else {
                $badges[] = [
                    'doc' => 'PR',
                    'label' => 'Approver',
                    'icon' => 'approval',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Final Approval',
                    'tooltip_detail' => $subtext ? "Active Signatory: {$subtext}" : 'Awaiting Approving Officer final signature.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ];
            }
        } elseif ($status === 'SUBMITTED_TO_GSU') {
            $received = !is_null($this->gsu_received_at);
            $badges[] = [
                'doc' => 'PR',
                'label' => $received ? 'GSU Review' : 'Rec. → GSU',
                'icon' => $received ? 'rate_review' : 'inbox',
                'tone' => $received ? 'blue' : 'amber',
                'tooltip_title' => $received ? 'PR — For GSU Head Review' : 'PR — Pending Receipt (GSU)',
                'tooltip_detail' => $received
                    ? 'Received by GSU (Procurement). Awaiting checklist verification and official PR numbering.'
                    : 'Forwarded to GSU (Procurement). Pending physical receipt on Transmittals page.',
                'tooltip_meta' => $received
                    ? 'Received ' . $this->gsu_received_at->format('M d, Y h:i A')
                    : ($this->pr_number ?: $this->tracking_number),
            ];
        } elseif ($status === 'APPROVED') {
            $returned = !is_null($this->returned_to_procurement_at);
            if (!$this->requiresPoJo()) {
                $badges[] = [
                    'doc' => 'PR',
                    'label' => $returned ? 'Payment' : 'Appr. → User',
                    'icon' => $returned ? 'payments' : 'check_circle',
                    'tone' => 'emerald',
                    'tooltip_title' => $returned
                        ? 'PR — Returned to Creator for Payment Processing'
                        : 'PR — Approved (For Return to Creator)',
                    'tooltip_detail' => $this->request_type_label . ' does not require RFQ/AOC. ' . ($subtext ? "Parked with: {$subtext}" : 'Return to End-User/Creator for payment processing.'),
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ];
            } else {
                $badges[] = [
                    'doc' => 'PR',
                    'label' => $returned ? 'Approved' : 'Appr. → GSU',
                    'icon' => 'check_circle',
                    'tone' => 'emerald',
                    'tooltip_title' => $returned ? 'PR — Approved (At GSU Procurement)' : 'PR — Approved (For Return to GSU)',
                    'tooltip_detail' => $subtext ? "Currently parked with: {$subtext}" : 'Purchase Request approved.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ];
            }
        } elseif ($status === 'FOR_PAYMENT_PROCESSING') {
            $badges[] = [
                'doc' => 'PR',
                'label' => 'Payment',
                'icon' => 'payments',
                'tone' => 'emerald',
                'tooltip_title' => 'PR — Returned to Creator for Payment Processing',
                'tooltip_detail' => $this->request_type_label . ' approved and received by End-User/Creator for payment processing.',
                'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
            ];
        } elseif (in_array($status, ['AWAITING_RFQS', 'FOR_CANVASSING', 'RFQ', 'RFQ_SENT'], true)) {
            $rfqMeta = $rfqCount !== null
                ? ($this->isFromLhio() ? "{$rfqCount} / 3 RFQs recorded" : "{$rfqCount} RFQ(s) recorded")
                : ($this->pr_number ?: $this->tracking_number);

            $badges[] = match ($status) {
                'AWAITING_RFQS' => [
                    'doc' => 'RFQ',
                    'label' => 'Awaiting',
                    'icon' => 'pending_actions',
                    'tone' => 'amber',
                    'tooltip_title' => 'RFQ — Awaiting Quotations',
                    'tooltip_detail' => 'Approved PR parked at GSU (Procurement) awaiting at least 3 LHIO supplier RFQs.',
                    'tooltip_meta' => $rfqMeta,
                ],
                default => [
                    'doc' => 'RFQ',
                    'label' => 'Canvassing',
                    'icon' => 'gavel',
                    'tone' => 'amber',
                    'tooltip_title' => 'RFQ — ' . $this->status_label,
                    'tooltip_detail' => $subtext ? "Parked at: {$subtext}" : 'Active supplier canvassing.',
                    'tooltip_meta' => $rfqMeta,
                ],
            };
        } elseif (in_array($status, ['FOR_AOC', 'AOC_FOR_GSU_TRANSMITTAL', 'AOC_FOR_GSU_REVIEW', 'AOC_GSU_SIGNED', 'AOC_FOR_ASS_REVIEW', 'AOC_APPROVED', 'AWARDED'], true)) {
            $aocMeta = $this->aoc_number ?: ($this->pr_number ?: $this->tracking_number);
            $badges[] = match ($status) {
                'FOR_AOC' => [
                    'doc' => 'AOC',
                    'label' => 'Builder',
                    'icon' => 'gavel',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — For Abstract of Canvass Creation',
                    'tooltip_detail' => 'Parked at: GSU — Regional Canvasser. Ready to select winning bid(s) and sign AOC.',
                    'tooltip_meta' => $aocMeta,
                ],
                'AOC_FOR_GSU_TRANSMITTAL' => [
                    'doc' => 'AOC',
                    'label' => 'Canv. → GSU',
                    'icon' => 'send',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — For Transmittal to GSU Head',
                    'tooltip_detail' => 'Signed by Regional Canvasser. Ready to forward to GSU Head for recommendation.',
                    'tooltip_meta' => $aocMeta,
                ],
                'AOC_FOR_GSU_REVIEW' => [
                    'doc' => 'AOC',
                    'label' => 'GSU Review',
                    'icon' => 'rate_review',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — For GSU Head Review',
                    'tooltip_detail' => $subtext ? "Active Signatory: {$subtext}" : 'Awaiting GSU Head recommending signature on AOC.',
                    'tooltip_meta' => $aocMeta,
                ],
                'AOC_GSU_SIGNED' => [
                    'doc' => 'AOC',
                    'label' => 'GSU → ASS',
                    'icon' => 'send',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — For Transmittal to ASS Head',
                    'tooltip_detail' => 'Recommended by GSU Head. Ready to forward to ASS Head for final approval.',
                    'tooltip_meta' => $aocMeta,
                ],
                'AOC_FOR_ASS_REVIEW' => [
                    'doc' => 'AOC',
                    'label' => 'ASS Approval',
                    'icon' => 'approval',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — For ASS Head Approval',
                    'tooltip_detail' => $subtext ? "Active Signatory: {$subtext}" : 'Awaiting ASS Head final approval on AOC.',
                    'tooltip_meta' => $aocMeta,
                ],
                'AOC_APPROVED' => [
                    'doc' => 'AOC',
                    'label' => 'ASS → GSU',
                    'icon' => 'send',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — Approved (For Return to GSU)',
                    'tooltip_detail' => 'Approved by ASS Head. Ready to return to Procurement Officer for ' . $orderType . ' generation.',
                    'tooltip_meta' => $aocMeta,
                ],
                default => [
                    'doc' => 'AOC',
                    'label' => 'Awarded',
                    'icon' => 'verified',
                    'tone' => 'purple',
                    'tooltip_title' => 'AOC — Awarded (Ready for ' . $orderType . ')',
                    'tooltip_detail' => 'Returned to GSU (Procurement). Ready to generate ' . ($orderType === 'JO' ? 'Job Order' : 'Purchase Order') . '.',
                    'tooltip_meta' => $aocMeta,
                ],
            };
        } elseif ($status === 'PO_RELEASED') {
            $countLabel = ($poCount !== null && $poCount > 1) ? "{$poCount} Released" : 'Released';
            $badges[] = [
                'doc' => $orderType,
                'label' => $countLabel,
                'icon' => $orderType === 'JO' ? 'build' : 'receipt_long',
                'tone' => 'emerald',
                'tooltip_title' => ($orderType === 'JO' ? 'Job Order' : 'Purchase Order') . ' — Released',
                'tooltip_detail' => 'Generated and released by GSU (Procurement).',
                'tooltip_meta' => $poNumbers ?: ($this->pr_number ?: $this->tracking_number),
            ];
        } else {
            $badges[] = match ($status) {
                'DRAFT' => [
                    'doc' => 'PR',
                    'label' => 'Draft',
                    'icon' => 'draft',
                    'tone' => 'slate',
                    'tooltip_title' => 'PR — Draft',
                    'tooltip_detail' => $subtext ? "Originating Office: {$subtext}" : 'Saved as draft; not yet submitted.',
                    'tooltip_meta' => $this->tracking_number,
                ],
                'CREATOR_SIGNED' => [
                    'doc' => 'PR',
                    'label' => 'User → Rec.',
                    'icon' => 'send',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Transmittal to Recommender',
                    'tooltip_detail' => $subtext ? "Parked at: {$subtext}. Ready to forward via Transmittal." : 'Ready to forward to Recommending Officer.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'RECOMMENDED_SIGNED' => [
                    'doc' => 'PR',
                    'label' => 'Rec. → GSU',
                    'icon' => 'send',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Transmittal to GSU',
                    'tooltip_detail' => $subtext ? "Parked at: {$subtext}. Ready to forward to GSU Procurement." : 'Recommended and ready to forward to GSU.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'READY_FOR_TRANSMITTAL' => [
                    'doc' => 'PR',
                    'label' => 'GSU → CU',
                    'icon' => 'send',
                    'tone' => 'blue',
                    'tooltip_title' => 'PR — For Transmittal to CU',
                    'tooltip_detail' => 'GSU verified & PR numbered. Ready to forward to Comptrollership Unit (CU).',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'FOR_CU_RECEIVING' => [
                    'doc' => 'PR',
                    'label' => 'CU Inbox',
                    'icon' => 'inbox',
                    'tone' => 'amber',
                    'tooltip_title' => 'PR — Pending Receipt (CU Admin)',
                    'tooltip_detail' => 'Forwarded to Comptrollership Unit. Pending Receipt on Transmittals page.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'CU_PROCESSING' => [
                    'doc' => 'PR',
                    'label' => 'CU Stamp',
                    'icon' => 'approval',
                    'tone' => 'cyan',
                    'tooltip_title' => 'PR — For CU Admin Stamping',
                    'tooltip_detail' => 'Received by Comptrollership Unit. Awaiting account code stamping.',
                    'tooltip_meta' => $this->cu_received_at
                        ? 'Received ' . $this->cu_received_at->format('M d, Y h:i A')
                        : ($this->pr_number ?: $this->tracking_number),
                ],
                'CU_STAMPED' => [
                    'doc' => 'PR',
                    'label' => 'CU → Budget',
                    'icon' => 'send',
                    'tone' => 'teal',
                    'tooltip_title' => 'PR — For Transmittal to Budget Officer',
                    'tooltip_detail' => 'Stamped by CU Admin Officer. Ready to forward to Budget Officer.',
                    'tooltip_meta' => $this->cu_stamped_at
                        ? 'Stamped ' . $this->cu_stamped_at->format('M d, Y h:i A')
                        : ($this->pr_number ?: $this->tracking_number),
                ],
                'BUDGET_SIGNED' => [
                    'doc' => 'PR',
                    'label' => 'Budget → Appr.',
                    'icon' => 'send',
                    'tone' => 'indigo',
                    'tooltip_title' => 'PR — For Transmittal to Approver',
                    'tooltip_detail' => 'Budget certified and signed. Ready to forward to Approving Officer.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'RETURNED_FOR_EDIT' => [
                    'doc' => 'PR',
                    'label' => 'Returned',
                    'icon' => 'assignment_return',
                    'tone' => 'amber',
                    'tooltip_title' => 'PR — Returned for Edit',
                    'tooltip_detail' => $subtext ? "Returned to: {$subtext}" : 'Returned to creator for corrections.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'RETURNED_FOR_COMPLIANCE' => [
                    'doc' => 'PR',
                    'label' => 'Compliance',
                    'icon' => 'assignment_return',
                    'tone' => 'amber',
                    'tooltip_title' => 'PR — Returned for Compliance',
                    'tooltip_detail' => $subtext ? "Returned to: {$subtext}" : 'Returned to creator for missing compliance documents.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'PENDING_CANCELLATION' => [
                    'doc' => 'PR',
                    'label' => 'Cancel Req.',
                    'icon' => 'pending_actions',
                    'tone' => 'amber',
                    'tooltip_title' => 'Pending Cancellation Confirmation',
                    'tooltip_detail' => $this->cancellation_reason
                        ? "Reason: {$this->cancellation_reason}. Awaiting signed Cancellation Notice & GSU confirmation."
                        : 'Awaiting signed Cancellation Notice and confirmation from Procurement Officer / GSU.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED' => [
                    'doc' => $status === 'PO_CANCELLED' ? $orderType : 'PR',
                    'label' => 'Cancelled',
                    'icon' => 'cancel',
                    'tone' => 'red',
                    'tooltip_title' => match ($status) {
                        'CANCELLED_BY_USER' => 'PR — Cancelled by Creator',
                        'PO_CANCELLED' => "{$orderType} — Cancelled",
                        default => 'PR — Cancelled',
                    },
                    'tooltip_detail' => $this->cancellation_reason
                        ? "Reason: {$this->cancellation_reason}"
                        : 'This procurement request has been cancelled and archived.',
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
                default => [
                    'doc' => 'PR',
                    'label' => $this->status_label,
                    'icon' => 'description',
                    'tone' => 'slate',
                    'tooltip_title' => $this->status_label,
                    'tooltip_detail' => $subtext,
                    'tooltip_meta' => $this->pr_number ?: $this->tracking_number,
                ],
            };
        }

        // 2. Concurrent early-RFQ badge (when RFQs are already recorded while PR is still routing/approved)
        $isPreCanvassStatus = !in_array($status, [
            'AWAITING_RFQS',
            'FOR_CANVASSING',
            'FOR_AOC',
            'AOC_FOR_GSU_TRANSMITTAL',
            'AOC_FOR_GSU_REVIEW',
            'AOC_GSU_SIGNED',
            'AOC_FOR_ASS_REVIEW',
            'AOC_APPROVED',
            'AWARDED',
            'PO_RELEASED',
            'RFQ',
            'RFQ_SENT',
            'CANCELLED',
            'CANCELLED_BY_USER',
        ], true);

        if ($isPreCanvassStatus && $rfqCount !== null && $rfqCount > 0) {
            $badges[] = [
                'doc' => 'RFQ',
                'label' => $rfqCount >= 3 ? "{$rfqCount} Ready" : "{$rfqCount}/3",
                'icon' => 'gavel',
                'tone' => 'amber',
                'newline' => true,
                'tooltip_title' => 'Concurrent Canvassing — Early RFQs Recorded',
                'tooltip_detail' => "{$rfqCount} supplier quotation(s) already attached while PR is in progress.",
                'tooltip_meta' => $rfqCount >= 3 ? 'Minimum 3 RFQs satisfied' : 'Needs ' . (3 - $rfqCount) . ' more RFQ(s) for AOC',
            ];
        } elseif (
            $this->requiresPoJo()
            && $this->isPrApprovedForAoc()
            && !in_array($status, [
                'AOC_FOR_GSU_TRANSMITTAL',
                'AOC_FOR_GSU_REVIEW',
                'AOC_GSU_SIGNED',
                'AOC_FOR_ASS_REVIEW',
                'AOC_APPROVED',
                'AWARDED',
                'PO_RELEASED',
                'CANCELLED',
                'CANCELLED_BY_USER',
            ], true)
            && $rfqCount === 0
        ) {
            $badges[] = [
                'doc' => 'RFQ',
                'label' => 'No RFQ',
                'icon' => 'warning',
                'tone' => 'red',
                'newline' => true,
                'tooltip_title' => 'No RFQ Recorded Yet',
                'tooltip_detail' => 'This approved Purchase Request has no supplier RFQ quotations recorded yet.',
                'tooltip_meta' => $this->isFromLhio() ? '0 / 3 RFQs (LHIO minimum)' : '0 RFQs recorded',
            ];
        }

        // 3. Concurrent PS-DBM APR badge (can run alongside regular PR/RFQ/AOC for unquoted items)
        if (!empty($this->apr_status)) {
            $aprMeta = $this->apr_number
                ? ($this->apr_is_urgent ? "{$this->apr_number} · Kaliwaan / Urgent" : $this->apr_number)
                : 'PS-DBM Agency Procurement Request';

            $badges[] = match ($this->apr_status) {
                'FOR_MSD_REVIEW' => [
                    'doc' => 'APR',
                    'label' => 'MSD',
                    'icon' => 'bolt',
                    'tone' => 'rose',
                    'tooltip_title' => 'APR — For MSD Head Review',
                    'tooltip_detail' => 'PS-DBM Agency Procurement Request (Urgent / Kaliwaan) awaiting MSD Head signature.',
                    'tooltip_meta' => $aprMeta,
                ],
                'FOR_BUDGET_REVIEW' => [
                    'doc' => 'APR',
                    'label' => 'Budget',
                    'icon' => 'bolt',
                    'tone' => 'rose',
                    'tooltip_title' => 'APR — For Budget Officer Sign',
                    'tooltip_detail' => 'PS-DBM Agency Procurement Request awaiting Budget Officer funds certification.',
                    'tooltip_meta' => $aprMeta,
                ],
                'FOR_RVP_REVIEW' => [
                    'doc' => 'APR',
                    'label' => 'RVP',
                    'icon' => 'bolt',
                    'tone' => 'rose',
                    'tooltip_title' => 'APR — For RVP Approval',
                    'tooltip_detail' => 'PS-DBM Agency Procurement Request awaiting Regional Vice President final approval.',
                    'tooltip_meta' => $aprMeta,
                ],
                'APPROVED' => [
                    'doc' => 'APR',
                    'label' => 'Approved',
                    'icon' => 'check_circle',
                    'tone' => 'rose',
                    'tooltip_title' => 'APR — Approved (PS-DBM)',
                    'tooltip_detail' => 'Agency Procurement Request approved by RVP (Kaliwaan / Urgent).',
                    'tooltip_meta' => $aprMeta,
                ],
                default => [
                    'doc' => 'APR',
                    'label' => ucwords(strtolower(str_replace('_', ' ', (string) $this->apr_status))),
                    'icon' => 'assignment',
                    'tone' => 'rose',
                    'tooltip_title' => 'Agency Procurement Request (APR)',
                    'tooltip_detail' => 'PS-DBM procurement track active.',
                    'tooltip_meta' => $aprMeta,
                ],
            };
        }

        // 4. Concurrent PO/JO badge if issued POs exist while status is still AWARDED, or if a PO/JO number is RESERVED
        if ($this->relationLoaded('purchaseOrders')) {
            $reservedOrders = $this->purchaseOrders->filter(fn ($po) => $po->isReserved());
            if ($reservedOrders->isNotEmpty()) {
                $resNumbers = $reservedOrders->pluck('po_number')->filter()->implode(', ');
                $firstRes = $reservedOrders->first();
                $resType = strtoupper((string) ($firstRes->order_type ?: $orderType));
                $badges[] = [
                    'doc' => $resType,
                    'label' => "Reserved ({$firstRes->po_number})",
                    'icon' => 'lock_clock',
                    'tone' => 'indigo',
                    'newline' => true,
                    'tooltip_title' => ($resType === 'JO' ? 'Job Order' : 'Purchase Order') . ' Number Reserved',
                    'tooltip_detail' => $firstRes->reservation_reason
                        ? "Reason: {$firstRes->reservation_reason}. Cannot be printed until PR & AOC are approved and issued."
                        : 'Sequential number reserved for imminent event. Cannot be printed until formally issued.',
                    'tooltip_meta' => $resNumbers . ($firstRes->reserved_at ? ' · ' . $firstRes->reserved_at->format('M d, Y') : ''),
                ];
            }
        }

        if ($status === 'AWARDED' && $poCount !== null && $poCount > 0) {
            $issuedCount = $this->relationLoaded('purchaseOrders')
                ? $this->purchaseOrders->filter(fn ($po) => $po->isIssued())->count()
                : $poCount;

            if ($issuedCount > 0) {
                $badges[] = [
                    'doc' => $orderType,
                    'label' => "{$issuedCount} Issued",
                    'icon' => $orderType === 'JO' ? 'build' : 'receipt_long',
                    'tone' => 'emerald',
                    'tooltip_title' => ($orderType === 'JO' ? 'Job Order' : 'Purchase Order') . ' — Issued',
                    'tooltip_detail' => "{$issuedCount} order(s) generated from this awarded AOC.",
                    'tooltip_meta' => $poNumbers ?: null,
                ];
            }
        }

        // 5. Imminent / Past Event Warning badge (event past, today, tomorrow, or <= 3 working days and no reserved/issued PO/JO yet)
        if ($this->requiresPoJo() && !in_array($status, ['DRAFT', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true)) {
            $imminent = $this->imminent_event_warning;
            if ($imminent) {
                $badges[] = $imminent;
            }
        }

        return $badges;
    }

    /**
     * Whether this PR already has an active (RESERVED or ISSUED, non-cancelled) PO/JO.
     */
    public function hasActiveReservedOrIssuedOrder(): bool
    {
        if ($this->relationLoaded('purchaseOrders')) {
            return $this->purchaseOrders->contains(
                fn ($po) => in_array($po->status, ['RESERVED', 'ISSUED'], true) && is_null($po->cancelled_at)
            );
        }

        return $this->purchaseOrders()
            ->whereIn('status', ['RESERVED', 'ISSUED'])
            ->whereNull('cancelled_at')
            ->exists();
    }

    /**
     * Urgency tier for PO/JO-requiring PRs with an event date that still have no reserved/issued PO/JO:
     * - 'past': event start date already passed
     * - 'imminent': event is today or tomorrow
     * - 'soon': event is within 3 working days
     */
    public function getEventUrgencyLevelAttribute(): ?string
    {
        if (!$this->requiresPoJo() || in_array($this->status, ['DRAFT', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true)) {
            return null;
        }

        $dates = $this->resolved_event_dates;
        if (empty($dates) || $this->hasActiveReservedOrIssuedOrder()) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $today = now()->setTimezone($tz)->startOfDay();
        $firstEventDate = \Carbon\Carbon::parse($dates[0], $tz)->startOfDay();

        if ($firstEventDate->lt($today)) {
            return 'past';
        }

        $calendarDays = (int) $today->diffInDays($firstEventDate, false);
        if ($calendarDays <= 1) {
            return 'imminent';
        }

        $workingDaysAway = \App\Services\DocumentAgingService::workingDaysBetween($today, $firstEventDate);
        if ($workingDaysAway <= 3) {
            return 'soon';
        }

        return null;
    }

    /**
     * True when the PR's event is today, tomorrow, or already past with no reserved/issued PO/JO.
     */
    public function getNeedsPoReservationAttribute(): bool
    {
        return in_array($this->event_urgency_level, ['past', 'imminent'], true);
    }

    /**
     * Tailwind row styling classes communicating urgency for unreserved event PRs.
     */
    public function getUrgencyRowClassAttribute(): string
    {
        return match ($this->event_urgency_level) {
            'past' => 'bg-red-100/90 hover:bg-red-100 border-l-4 border-l-[#ba1a1a] shadow-[inset_0_0_0_1px_rgba(186,26,26,0.22)] transition-colors',
            'imminent' => 'bg-red-50/90 hover:bg-red-100/75 border-l-4 border-l-red-500 transition-colors',
            'soon' => 'bg-amber-50/60 hover:bg-amber-50 border-l-4 border-l-amber-400 transition-colors',
            default => 'hover:bg-[#f4f3f8] transition-colors',
        };
    }

    /**
     * Returns an urgent warning badge array when this PR is tied to an event that is past,
     * today, tomorrow, or within 3 working days and still has no reserved or issued PO/JO.
     *
     * @return array{doc: null, label: string, icon: string, tone: string, newline: bool, tooltip_title: string, tooltip_detail: string, tooltip_meta: string}|null
     */
    public function getImminentEventWarningAttribute(): ?array
    {
        $dates = $this->resolved_event_dates;
        if (empty($dates) || $this->hasActiveReservedOrIssuedOrder()) {
            return null;
        }

        $tz = config('app.timezone', 'Asia/Manila');
        $today = now()->setTimezone($tz)->startOfDay();
        $firstEventDate = \Carbon\Carbon::parse($dates[0], $tz)->startOfDay();
        $orderType = $this->order_document_type;

        if ($firstEventDate->lt($today)) {
            $daysPast = max(1, (int) $firstEventDate->diffInDays($today));
            $label = "Event Past ({$daysPast}d) · No {$orderType}";

            return [
                'doc' => null,
                'label' => $label,
                'icon' => 'warning',
                'tone' => 'red',
                'newline' => true,
                'tooltip_title' => "Past Event Alert — Needs {$orderType} Reservation",
                'tooltip_detail' => "Event date ({$firstEventDate->format('M d, Y')}) has already passed with no reserved or issued {$orderType}. Reserve a backdated {$orderType} number or issue the {$orderType} immediately.",
                'tooltip_meta' => $this->formatted_event_dates ?? $firstEventDate->format('M d, Y'),
            ];
        }

        $calendarDays = (int) $today->diffInDays($firstEventDate, false);
        $workingDaysAway = \App\Services\DocumentAgingService::workingDaysBetween($today, $firstEventDate);

        if ($calendarDays > 1 && $workingDaysAway > 3) {
            return null;
        }

        $label = match (true) {
            $calendarDays === 0 => "Event Today · No {$orderType}",
            $calendarDays === 1 => "Event Tomorrow · No {$orderType}",
            default => "Event in {$workingDaysAway} wd · No {$orderType}",
        };

        $tone = $calendarDays <= 1 ? 'red' : 'amber';

        return [
            'doc' => null,
            'label' => $label,
            'icon' => 'warning',
            'tone' => $tone,
            'newline' => true,
            'tooltip_title' => "Imminent Event Alert — {$label}",
            'tooltip_detail' => 'Event starts ' . $firstEventDate->format('M d, Y') . " and still has no reserved or issued {$orderType}. Procurement Officer may reserve a sequential {$orderType} number immediately.",
            'tooltip_meta' => $this->formatted_event_dates ?? $firstEventDate->format('M d, Y'),
        ];
    }

    public function getRequestTypeMetaAttribute(): array
    {
        $key = $this->request_type ?: 'STANDARD_PROCUREMENT';

        return self::REQUEST_TYPES[$key] ?? self::REQUEST_TYPES['STANDARD_PROCUREMENT'];
    }

    public function getRequestTypeLabelAttribute(): string
    {
        return $this->request_type_meta['label'];
    }

    public function getRequestTypeShortAttribute(): string
    {
        return $this->request_type_meta['short'];
    }

    public function getRequestTypeDescriptionAttribute(): string
    {
        return $this->request_type_meta['description'];
    }

    public function getRequestTypeBadgeClassAttribute(): string
    {
        return $this->request_type_meta['badge'];
    }

    public function requiresPoJo(): bool
    {
        return (bool) ($this->request_type_meta['requires_po'] ?? true);
    }

    public function applyAocSignature(int $employeeId): void
    {
        if ((int) $this->current_signatory_id !== $employeeId) {
            throw new \Exception('Security Exception: You are not the active signatory for this Abstract of Canvass.');
        }

        if ($this->status === 'AOC_FOR_GSU_REVIEW') {
            $this->update([
                'aoc_gsu_signed_at' => now(),
                'aoc_gsu_signed_by_id' => $employeeId,
                'status' => 'AOC_GSU_SIGNED',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'AOC_GSU_SIGNED',
                'actor_id' => $employeeId,
                'remarks' => "Abstract of Canvass ({$this->aoc_number}) recommended/signed by GSU Head. Ready to forward to ASS Head via Transmittal.",
                'created_at' => now(),
            ]);
        } elseif ($this->status === 'AOC_FOR_ASS_REVIEW') {
            $this->update([
                'aoc_ass_signed_at' => now(),
                'aoc_ass_signed_by_id' => $employeeId,
                'status' => 'AOC_APPROVED',
                'rfq_status' => 'AOC_APPROVED',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'AOC_ASS_APPROVED',
                'actor_id' => $employeeId,
                'remarks' => "Abstract of Canvass ({$this->aoc_number}) approved by ASS Head. Ready to return to Procurement Officer for {$this->order_document_type} generation.",
                'created_at' => now(),
            ]);
        } else {
            throw new \RuntimeException('This Abstract of Canvass is not currently awaiting GSU Head or ASS Head approval.');
        }

        $freshFolder = $this->fresh([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'aocSignedBy',
            'aocGsuSignedBy',
            'aocAssSignedBy',
        ]);

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $freshFolder->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $aocPath = "{$folderDir}/generated/AOC_{$freshFolder->id}.pdf";
        Pdf::view('pdf.templates.abstract-of-canvass', ['folder' => $freshFolder])
            ->landscape()
            ->save($disk->path($aocPath));

        $freshFolder->attachments()->updateOrCreate(
            ['attachment_type' => 'SYSTEM_AOC'],
            [
                'file_path' => $aocPath,
                'original_name' => "AOC_{$freshFolder->aoc_number}.pdf",
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($aocPath) ? $disk->size($aocPath) : 0,
                'uploaded_by_employee_id' => $employeeId,
            ]
        );

        app(TransmittalService::class)->notifyReadyToForward($freshFolder);

        if ($freshFolder->status === 'AOC_APPROVED' && $freshFolder->requiresPoJo()) {
            app(\App\Services\PoRoutingService::class)->autoGenerateOrdersFromApprovedAoc($freshFolder, $employeeId);
        }
    }

    public function applySignature(int $employeeId): void
    {
        if ($this->current_signatory_id !== $employeeId) {
            throw new \Exception('Security Exception: You are not the active signatory for this document.');
        }

        if (empty($this->recommended_signed_at)) {
            $this->update([
                'recommended_signed_at' => now(),
                'status' => 'RECOMMENDED_SIGNED',
                'gsu_received_at' => null,
                'gsu_received_by_id' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'RECOMMENDED',
                'actor_id' => $employeeId,
                'remarks' => 'PR reviewed and signed by Recommending Officer. Ready to forward to GSU Procurement via Transmittal.',
                'created_at' => now(),
            ]);

            // Re-compile core documents to stamp recommendation signature
            GenerateProcurementDocumentsJob::dispatchSync($this);
            app(TransmittalService::class)->notifyReadyToForward($this->fresh());
        } elseif (empty($this->budget_signed_at)) {
            if (empty($this->cu_stamped_at)) {
                throw new \RuntimeException('This Purchase Request must be stamped with account codes by a CU Admin Officer before the Budget Officer can confirm and sign.');
            }

            $this->update([
                'budget_signed_at' => now(),
                'budget_signed_by_id' => $employeeId,
                'status' => 'BUDGET_SIGNED',
            ]);

            $hasABC = $this->prItems->sum(fn ($item) => (float) ($item->estimated_unit_cost ?? $item->unit_cost ?? 0.0)) > 0.0;
            $signedDocs = $hasABC ? 'Purchase Request (PR) and Approved Budget for the Contract (ABC)' : 'Purchase Request (PR)';

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'BUDGET_VERIFIED',
                'actor_id' => $employeeId,
                'remarks' => "Budget verified and signed on {$signedDocs}. Ready to forward to Approving Officer via Transmittal.",
                'created_at' => now(),
            ]);

            // Re-compile core documents to stamp budget certification signature
            GenerateProcurementDocumentsJob::dispatchSync($this);
            app(TransmittalService::class)->notifyReadyToForward($this->fresh());
        } elseif (empty($this->approved_signed_at)) {
            $this->update([
                'status' => 'APPROVED',
                'approved_signed_at' => now(),
            ]);

            $hasABC = $this->prItems->sum(fn ($item) => (float) ($item->estimated_unit_cost ?? $item->unit_cost ?? 0.0)) > 0.0;
            $rvpSignerId = SignatoryRegistry::getActiveSignatoryFor('RVP');
            $isRvp = ($employeeId === $rvpSignerId);
            $signedDocs = ($hasABC && $isRvp) ? 'Purchase Request (PR) and Approved Budget for the Contract (ABC)' : 'Purchase Request (PR)';

            ProcurementLog::create([
                'procurement_folder_id' => $this->id,
                'action' => 'APPROVED',
                'actor_id' => $employeeId,
                'remarks' => "PR approved via Unified Approval Desk. Digitally signed: {$signedDocs}.",
                'created_at' => now(),
            ]);

            // Re-compile core documents to stamp approval signature
            GenerateProcurementDocumentsJob::dispatchSync($this);
            app(TransmittalService::class)->notifyReadyToForward($this->fresh());
        }
    }

    public function revisions()
    {
        return $this->hasMany(ProcurementRevision::class, 'procurement_folder_id')
            ->orderByDesc('revision_no')
            ->orderByDesc('id');
    }

    public function logs()
    {
        return $this->hasMany(ProcurementLog::class, 'procurement_folder_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Order ProcurementFolders by official PR number (latest YYMM + highest trailing sequence first),
     * placing unnumbered drafts/submissions last ordered by created_at DESC.
     */
    public function scopeOrderByLatestPrNumber($query)
    {
        return $query
            ->orderByRaw("CASE WHEN pr_number IS NULL OR pr_number = '' THEN 1 ELSE 0 END ASC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(pr_number FROM '^([0-9]{2})'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(pr_number FROM '^[0-9]{2}([0-9]{2})'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(pr_number FROM '-([0-9]+)$'), '')::bigint, 0) DESC")
            ->orderByDesc('pr_number')
            ->orderByDesc('created_at');
    }

    /**
     * Order ProcurementFolders by official AOC number (AOC-MM-DD-YYYY[-SEQ] latest to oldest),
     * falling back to PR number ordering.
     */
    public function scopeOrderByLatestAocNumber($query)
    {
        return $query
            ->orderByRaw("CASE WHEN aoc_number IS NULL OR aoc_number = '' THEN 1 ELSE 0 END ASC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(aoc_number FROM '^AOC-[0-9]{2}-[0-9]{2}-([0-9]{4})'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(aoc_number FROM '^AOC-([0-9]{2})-[0-9]{2}-[0-9]{4}'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(aoc_number FROM '^AOC-[0-9]{2}-([0-9]{2})-[0-9]{4}'), '')::bigint, 0) DESC")
            ->orderByRaw("CASE WHEN aoc_number ~ '^AOC-[0-9]{2}-[0-9]{2}-[0-9]{4}-[0-9]+$' THEN SUBSTRING(aoc_number FROM '-([0-9]+)$')::bigint WHEN aoc_number IS NOT NULL AND aoc_number <> '' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('aoc_number')
            ->orderByLatestPrNumber();
    }

    /**
     * Comparable sort key tuple for mixed document numbers (PR, PO, JO, AOC, APR) sorted latest to oldest.
     *
     * @return array{0: int, 1: int, 2: int, 3: int, 4: int, 5: int, 6: string}
     */
    public static function documentNumberSortKey(?string $docNo, ?\Carbon\CarbonInterface $fallbackDate = null): array
    {
        $docNo = trim((string) $docNo);
        $ts = $fallbackDate ? (int) $fallbackDate->getTimestamp() : 0;

        if ($docNo !== '') {
            if (preg_match('/^([0-9]{2})([0-9]{2})(?:PR|P|J|APR)-([0-9]+)$/i', $docNo, $m)) {
                return [1, 2000 + (int) $m[1], (int) $m[2], 0, (int) $m[3], $ts, $docNo];
            }

            if (preg_match('/^AOC-([0-9]{2})-([0-9]{2})-([0-9]{4})(?:-([0-9]+))?$/i', $docNo, $m)) {
                return [1, (int) $m[3], (int) $m[1], (int) $m[2], isset($m[4]) ? (int) $m[4] : 1, $ts, $docNo];
            }

            if (preg_match('/([0-9]{4}).*?-([0-9]+)$/', $docNo, $m)) {
                return [0, (int) $m[1], 0, 0, (int) $m[2], $ts, $docNo];
            }

            if (preg_match('/-([0-9]+)$/', $docNo, $m)) {
                return [0, 0, 0, 0, (int) $m[1], $ts, $docNo];
            }

            return [0, 0, 0, 0, 0, $ts, $docNo];
        }

        return [0, 0, 0, 0, 0, $ts, ''];
    }

    public static function generateNextPrNumber(): string
    {
        $year2 = substr(now()->format('y'), -2); // e.g. "26"
        $month2 = now()->format('m'); // e.g. "01"
        $static = 'PR';

        $likePattern = $year2 . '__' . $static . '-%';

        $maxSeq = self::where('pr_number', 'like', $likePattern)
            ->get()
            ->map(function ($folder) {
                $parts = explode('-', $folder->pr_number);
                $seq = end($parts);

                return is_numeric($seq) ? (int) $seq : 0;
            })
            ->max() ?? 0;

        $nextSeq = $maxSeq + 1;

        return $year2 . $month2 . $static . '-' . str_pad($nextSeq, 3, '0', STR_PAD_LEFT);
    }

    public function cancelAndPurge(string $statusTarget): void
    {
        if (!in_array($statusTarget, ['CANCELLED', 'CANCELLED_BY_USER'])) {
            throw new \InvalidArgumentException('Invalid cancellation status state.');
        }

        \DB::transaction(function () use ($statusTarget) {
            // 1. Update folder status string (Preserves the row for COA sequential auditing)
            $this->update(['status' => $statusTarget]);

            // 2. Loop through items and run the budget rollback using your custom accessor
            foreach ($this->prItems as $item) {
                if ($item->appLineItem) {
                    // Uses your mapped quantity accessor flawlessly
                    $item->appLineItem->decrement(
                        'utilized_budget',
                        ($item->quantity * $item->estimated_unit_cost)
                    );
                }
            }

            // 3. STORAGE PURGE: Destroy heavy file from local storage disk
            $disk = Storage::disk('public');

            if ($this->pdf_attachment_path && $disk->exists($this->pdf_attachment_path)) {
                $disk->delete($this->pdf_attachment_path);
            }

            $identifier = $this->pr_number ?: $this->tracking_number;
            if ($identifier) {
                $dynamicPath = "pr/{$identifier}.pdf";
                if ($disk->exists($dynamicPath)) {
                    $disk->delete($dynamicPath);
                }
            }

            $this->update(['pdf_attachment_path' => null]);
        });
    }

    public function scopeRecentHistoryForAppLine($query, $appLineItemId, $officeId)
    {
        return $query->join('pr_items', 'procurement_folders.id', '=', 'pr_items.folder_id')
            ->leftJoin('app_line_items', 'pr_items.app_line_item_id', '=', 'app_line_items.id')
            ->where('pr_items.app_line_item_id', $appLineItemId)
            ->where('procurement_folders.office_id', $officeId)
            ->whereNotIn('procurement_folders.status', ['CANCELLED', 'CANCELLED_BY_USER'])
            ->select(
                'procurement_folders.id as folder_id',
                'procurement_folders.tracking_number',
                'procurement_folders.pr_number',
                'procurement_folders.status',
                'procurement_folders.overall_purpose',
                \Illuminate\Support\Facades\DB::raw("COALESCE(pr_items.item_description_override, app_line_items.description, 'Unknown Item') as item_desc"),
                'pr_items.total_qty as quantity',
                \Illuminate\Support\Facades\DB::raw('COALESCE(pr_items.estimated_unit_cost, pr_items.unit_cost, 0) as unit_price'),
                'procurement_folders.created_at'
            )
            ->latest('procurement_folders.created_at');
    }
}
