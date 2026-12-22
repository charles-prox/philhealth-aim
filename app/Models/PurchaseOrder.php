<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use NumberFormatter;

class PurchaseOrder extends Model
{
    use HasUuids;

    protected $fillable = [
        'folder_id',
        'po_number',
        'order_type',
        'po_date',
        'purpose',
        'items_json',
        'pre_checklist',
        'philgeps_award_reference_number',
        'status',
        'routing_status',
        'obligation_number',
        'budget_cob_year',
        'budget_code',
        'budget_ppa_code',
        'budget_remarks',
        'cu_received_at',
        'cu_received_by_id',
        'cu_stamped_at',
        'cu_stamped_by_id',
        'budget_signed_at',
        'budget_signed_by_id',
        'msd_signed_at',
        'msd_signed_by_id',
        'rvp_signed_at',
        'rvp_signed_by_id',
        'returned_to_procurement_at',
        'current_signatory_id',
        'cancelled_at',
        'cancelled_by_id',
        'cancellation_reason',
        'reserved_at',
        'reserved_by_id',
        'reservation_reason',
        'forwarded_to_canvasser_at',
        'canvasser_received_at',
        'canvasser_received_by_id',
        'served_to_supplier_at',
        'served_by_id',
        'supplier_received_at',
        'supplier_receiver_name',
        'delivery_max_days',
        'delivery_due_date',
        'delivery_alert_sent_at',
        'delivery_status',
        'dr_number',
        'dr_date',
        'dr_file_path',
        'si_number',
        'si_date',
        'si_file_path',
        'delivered_at',
        'delivery_recorded_by_id',
        'supplier_id',
        'total_amount',
        'mode_of_procurement',
        'delivery_period',
        'term_of_payment',
        'remarks',
        'generated_by_id',
        'pdf_path',
    ];

    protected $casts = [
        'po_date' => 'date',
        'items_json' => 'array',
        'pre_checklist' => 'array',
        'cu_received_at' => 'datetime',
        'cu_stamped_at' => 'datetime',
        'budget_signed_at' => 'datetime',
        'msd_signed_at' => 'datetime',
        'rvp_signed_at' => 'datetime',
        'returned_to_procurement_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'reserved_at' => 'datetime',
        'forwarded_to_canvasser_at' => 'datetime',
        'canvasser_received_at' => 'datetime',
        'served_to_supplier_at' => 'datetime',
        'supplier_received_at' => 'date',
        'delivery_max_days' => 'integer',
        'delivery_due_date' => 'date',
        'delivery_alert_sent_at' => 'datetime',
        'dr_date' => 'date',
        'si_date' => 'date',
        'delivered_at' => 'datetime',
    ];

    public function isCancelled(): bool
    {
        return strtoupper((string) ($this->status ?? 'ISSUED')) === 'CANCELLED' || !is_null($this->cancelled_at);
    }

    public function isReserved(): bool
    {
        return strtoupper((string) ($this->status ?? 'ISSUED')) === 'RESERVED' && !$this->isCancelled();
    }

    public function isIssued(): bool
    {
        return !$this->isCancelled() && !$this->isReserved();
    }

    public function reservedBy()
    {
        return $this->belongsTo(Employee::class, 'reserved_by_id');
    }

    public function folder()
    {
        return $this->belongsTo(ProcurementFolder::class, 'folder_id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function generatedBy()
    {
        return $this->belongsTo(Employee::class, 'generated_by_id');
    }

    public function canvasserReceivedBy()
    {
        return $this->belongsTo(Employee::class, 'canvasser_received_by_id');
    }

    public function servedBy()
    {
        return $this->belongsTo(Employee::class, 'served_by_id');
    }

    public function deliveryRecordedBy()
    {
        return $this->belongsTo(Employee::class, 'delivery_recorded_by_id');
    }

    public function inspectionAcceptanceReports()
    {
        return $this->hasMany(InspectionAcceptanceReport::class, 'purchase_order_id')->latest('created_at');
    }

    public function latestIar()
    {
        return $this->hasOne(InspectionAcceptanceReport::class, 'purchase_order_id')->orderByDesc('created_at');
    }

    public function cuReceivedBy()
    {
        return $this->belongsTo(Employee::class, 'cu_received_by_id');
    }

    public function cuStampedBy()
    {
        return $this->belongsTo(Employee::class, 'cu_stamped_by_id');
    }

    public function budgetSignedBy()
    {
        return $this->belongsTo(Employee::class, 'budget_signed_by_id');
    }

    public function msdSignedBy()
    {
        return $this->belongsTo(Employee::class, 'msd_signed_by_id');
    }

    public function rvpSignedBy()
    {
        return $this->belongsTo(Employee::class, 'rvp_signed_by_id');
    }

    public function currentSignatory()
    {
        return $this->belongsTo(Employee::class, 'current_signatory_id');
    }

    public function transmittalItems()
    {
        return $this->hasMany(TransmittalItem::class, 'purchase_order_id');
    }

    public function attachments()
    {
        return $this->hasMany(ProcurementAttachment::class, 'procurement_folder_id', 'folder_id');
    }

    public function logs()
    {
        return $this->hasMany(ProcurementLog::class, 'procurement_folder_id', 'folder_id');
    }

    public function isPoApprovedForDelivery(): bool
    {
        return $this->isIssued() && in_array($this->routing_status, ['PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT'], true);
    }

    public function isPendingFinalization(): bool
    {
        return $this->isIssued() && in_array($this->routing_status, ['PO_PENDING_FINALIZE', 'PO_RETURNED_FOR_EDIT'], true);
    }

    public function getRoutingStatusLabelAttribute(): string
    {
        if ($this->isCancelled()) {
            return 'PO / JO Cancelled';
        }
        if ($this->isReserved()) {
            return "Reserved ({$this->po_number})";
        }

        return match ($this->routing_status) {
            'PO_PENDING_FINALIZE' => 'Auto-Generated · Review & Finalize',
            'PO_CREATED' => 'Finalized · Forward to CU',
            'PO_FOR_CU_RECEIVING' => 'For CU Receipt',
            'PO_CU_PROCESSING' => 'CU Obligation Stamping',
            'PO_CU_STAMPED' => 'CU Stamped · Forward to Budget',
            'PO_BUDGET_REVIEW' => 'For Budget Officer Review',
            'PO_BUDGET_SIGNED' => 'Budget Signed · Forward to MSD',
            'PO_MSD_REVIEW' => 'For MSD Head Review',
            'PO_MSD_SIGNED' => 'MSD Signed · Forward to RVP',
            'PO_RVP_REVIEW' => 'For RVP Final Approval',
            'PO_APPROVED' => 'RVP Approved · Return to GSU',
            'PO_RETURNED_TO_PROCUREMENT' => 'Approved PO · With Procurement',
            'PO_RETURNED_FOR_EDIT' => 'Returned for Major Revision (Edit PO/JO)',
            default => str_replace('_', ' ', (string) ($this->routing_status ?: 'PO_CREATED')),
        };
    }

    /**
     * @return array{doc: string, label: string, icon: string, tone: string, tooltip: string, newline: bool}
     */
    public function getRoutingStatusBadgeAttribute(): array
    {
        $docType = strtoupper((string) ($this->order_type ?: 'PO'));
        $tone = match ($this->routing_status) {
            'PO_APPROVED', 'PO_RETURNED_TO_PROCUREMENT' => 'emerald',
            'PO_CU_STAMPED', 'PO_BUDGET_SIGNED', 'PO_MSD_SIGNED' => 'teal',
            'PO_CREATED' => 'blue',
            'RESERVED' => 'indigo',
            'PO_RETURNED_FOR_EDIT', 'CANCELLED' => 'red',
            default => 'amber', // includes PO_PENDING_FINALIZE & review stages
        };

        $tooltip = $this->obligation_number
            ? "{$docType} {$this->po_number} · Obligation No.: {$this->obligation_number}"
            : "{$docType} {$this->po_number}";

        return [
            'doc' => $docType,
            'label' => $this->routing_status_label,
            'icon' => $this->isPoApprovedForDelivery() ? 'verified_user' : 'receipt_long',
            'tone' => $tone,
            'tooltip' => $tooltip,
            'newline' => false,
        ];
    }

    public function applyPoSignature(int $actorEmployeeId, ?array $budgetEdits = null): void
    {
        app(\App\Services\PoRoutingService::class)->applySignature($this, $actorEmployeeId, $budgetEdits);
    }

    /**
     * Remaining calendar days until delivery_due_date (negative = overdue).
     */
    public function getDeliveryDaysRemainingAttribute(): ?int
    {
        if (!$this->delivery_due_date || $this->delivery_status === 'DELIVERED') {
            return null;
        }

        $today = now('Asia/Manila')->startOfDay();
        $due = $this->delivery_due_date->copy()->timezone('Asia/Manila')->startOfDay();

        return (int) $today->diffInDays($due, false);
    }

    /**
     * Elapsed calendar days since supplier received the PO.
     */
    public function getDeliveryAgingDaysAttribute(): ?int
    {
        if (!$this->supplier_received_at) {
            return null;
        }

        $end = $this->delivered_at
            ? $this->delivered_at->copy()->timezone('Asia/Manila')->startOfDay()
            : now('Asia/Manila')->startOfDay();

        return max(0, (int) $this->supplier_received_at->copy()->startOfDay()->diffInDays($end, false));
    }

    public function isDeliveryDueSoonOrOverdue(): bool
    {
        if ($this->delivery_status !== 'SERVED_TO_SUPPLIER' || !$this->isIssued()) {
            return false;
        }

        $remaining = $this->delivery_days_remaining;

        return $remaining !== null && $remaining <= 3;
    }

    /**
     * Order PurchaseOrders / JobOrders by official PO/JO number (latest YYMM + highest trailing sequence first).
     */
    public function scopeOrderByLatestOrderNumber($query)
    {
        return $query
            ->orderByRaw("CASE WHEN po_number IS NULL OR po_number = '' THEN 1 ELSE 0 END ASC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(po_number FROM '^([0-9]{2})'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(po_number FROM '^[0-9]{2}([0-9]{2})'), '')::bigint, 0) DESC")
            ->orderByRaw("COALESCE(NULLIF(SUBSTRING(po_number FROM '-([0-9]+)$'), '')::bigint, 0) DESC")
            ->orderByDesc('po_number')
            ->orderByDesc('created_at');
    }

    public static function generateNextOrderNumber(string $orderType = 'PO', ?string $poDate = null): string
    {
        $refDate = $poDate ? Carbon::parse($poDate, 'Asia/Manila') : now('Asia/Manila');
        $year2 = substr($refDate->format('y'), -2);
        $month2 = $refDate->format('m');
        $letter = strtoupper($orderType) === 'JO' ? 'J' : 'P';
        $likePattern = $year2 . '__' . $letter . '-%';

        $maxSeq = self::where('po_number', 'like', $likePattern)
            ->get()
            ->map(function ($po) {
                $parts = explode('-', (string) $po->po_number);
                $seq = end($parts);

                return is_numeric($seq) ? (int) $seq : 0;
            })
            ->max() ?? 0;

        return $year2 . $month2 . $letter . '-' . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Converts the total amount into words for strict PO/JO compliance.
     */
    public function getTotalInWordsAttribute(): string
    {
        $amount = round((float) $this->total_amount, 2);
        $whole = (int) floor($amount);
        $cents = (int) round(($amount - $whole) * 100);

        $formatter = new NumberFormatter('en', NumberFormatter::SPELLOUT);
        $words = strtoupper(str_replace('-', ' ', (string) $formatter->format($whole)));

        if ($cents > 0) {
            return "{$words} PESOS AND " . str_pad((string) $cents, 2, '0', STR_PAD_LEFT) . '/100 ONLY';
        }

        return "{$words} PESOS ONLY";
    }
}
