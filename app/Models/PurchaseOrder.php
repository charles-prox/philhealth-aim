<?php

namespace App\Models;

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
        'status',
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

    public static function generateNextOrderNumber(string $orderType = 'PO'): string
    {
        $year2 = substr(now()->format('y'), -2);
        $month2 = now()->format('m');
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
