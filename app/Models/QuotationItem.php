<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'quotation_id',
        'pr_item_id',
        'is_not_available',
        'unit_price',
        'total_price',
        'is_awarded',
        'override_reason',
    ];

    protected $casts = [
        'is_not_available' => 'boolean',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
        'is_awarded' => 'boolean',
    ];

    public function isQuoted(): bool
    {
        return !$this->is_not_available && $this->unit_price !== null && (float) $this->unit_price > 0;
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'quotation_id');
    }

    public function prItem(): BelongsTo
    {
        return $this->belongsTo(PrItem::class, 'pr_item_id');
    }
}
