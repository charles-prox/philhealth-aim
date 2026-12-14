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
        return $this->total_amount > self::PHILGEPS_THRESHOLD;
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
        return $this->hasMany(PurchaseOrder::class, 'folder_id')->orderBy('po_number');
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
        $ordersBySupplier = $this->purchaseOrders->keyBy('supplier_id');

        foreach ($this->prItems as $prItem) {
            foreach ($this->quotations as $quotation) {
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
            ->withPivot('item_remarks')
            ->withTimestamps()
            ->orderByDesc('transmittals.forwarded_at');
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
        if (!$user) {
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
     * Pending AOCs cannot be finalized until the underlying Purchase Request has been approved.
     */
    public function isPrApprovedForAoc(): bool
    {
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
        if (!$user) {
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
                ? 'GSU (Procurement)'
                : ($this->approvedBy?->office_division ?: 'Approving Office'),
            default => $this->office_display_label !== '—' ? $this->office_display_label : null,
        };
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

    public function logs()
    {
        return $this->hasMany(ProcurementLog::class, 'procurement_folder_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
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
