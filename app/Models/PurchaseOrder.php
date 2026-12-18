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
