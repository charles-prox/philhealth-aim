<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    use HasUuids;

    protected $fillable = [
        'folder_id',
        'supplier_id',
        'is_winning_bid',
        'bid_status',
        'refusal_reason',
        'refusal_letter_attachment_id',
        'delivery_period',
        'warranty_terms',
        'price_validity_to',
        'price_validity_text',
        'terms_of_payment',
        'scanned_rfq_attachment_id',
        'recorded_by_user_id',
        'recorded_by_employee_id',
        'remarks',
    ];

    protected $casts = [
        'price_validity_to' => 'date',
        'is_winning_bid' => 'boolean',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'folder_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class, 'quotation_id');
    }

    public function scannedRfqAttachment(): BelongsTo
    {
        return $this->belongsTo(ProcurementAttachment::class, 'scanned_rfq_attachment_id');
    }

    public function recordedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function recordedByEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by_employee_id');
    }

    public function isActive(): bool
    {
        return strtoupper((string) ($this->bid_status ?? 'ACTIVE')) === 'ACTIVE';
    }

    public function getTotalBidAmountAttribute(): float
    {
        return (float) $this->items
            ->filter(fn (QuotationItem $item) => $item->isQuoted())
            ->sum(fn (QuotationItem $item) => (float) $item->total_price);
    }
}
