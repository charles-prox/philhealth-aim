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
        'supplier_id',
        'total_amount',
        'mode_of_procurement',
        'delivery_period',
        'term_of_payment',
        'remarks',
        'generated_by_id',
        'pdf_path',
    ];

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
        $prefix = strtoupper($orderType) === 'JO'
            ? now()->format('ym') . 'JO-'
            : now()->format('ym') . 'P-';

        $latest = self::where('po_number', 'like', $prefix . '%')
            ->orderByDesc('po_number')
            ->value('po_number');

        $nextSeq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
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
