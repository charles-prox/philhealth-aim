<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InspectionAcceptanceReport extends Model
{
    use HasUuids;

    protected $fillable = [
        'purchase_order_id',
        'folder_id',
        'iar_number',
        'iar_date',
        'dr_number',
        'dr_date',
        'si_number',
        'si_date',
        'acceptance_type',
        'partial_remarks',
        'inspection_verified',
        'inspection_date',
        'inspection_remarks',
        'acceptance_date',
        'acceptance_remarks',
        'end_user_complied',
        'end_user_date',
        'end_user_remarks',
        'quality_rating',
        'items_json',
        'generated_by_id',
        'pdf_path',
    ];

    protected $casts = [
        'iar_date' => 'date',
        'dr_date' => 'date',
        'si_date' => 'date',
        'inspection_verified' => 'boolean',
        'inspection_date' => 'date',
        'acceptance_date' => 'date',
        'end_user_complied' => 'boolean',
        'end_user_date' => 'date',
        'quality_rating' => 'integer',
        'items_json' => 'array',
    ];

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'folder_id');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'generated_by_id');
    }

    /**
     * Generates the next sequential IAR number in PhilHealth format: XXX-YYYY (e.g. 001-2026).
     */
    public static function generateNextIarNumber(?int $year = null): string
    {
        $year = $year ?? (int) now('Asia/Manila')->format('Y');
        $suffix = '-' . $year;

        $maxSeq = self::where('iar_number', 'like', '%' . $suffix)
            ->get(['iar_number'])
            ->map(function (self $iar) {
                $parts = explode('-', (string) $iar->iar_number);
                $seq = $parts[0] ?? '0';

                return is_numeric($seq) ? (int) $seq : 0;
            })
            ->max() ?? 0;

        return str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT) . $suffix;
    }
}
