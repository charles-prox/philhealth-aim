<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransmittalItem extends Model
{
    protected $fillable = [
        'transmittal_id',
        'procurement_folder_id',
        'purchase_order_id',
        'document_type',
        'item_stage',
        'item_remarks',
        'received_at',
        'received_by_id',
        'receive_status',
    ];

    protected $casts = [
        'received_at' => 'datetime',
    ];

    public function transmittal(): BelongsTo
    {
        return $this->belongsTo(Transmittal::class, 'transmittal_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'procurement_folder_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'received_by_id');
    }

    public function isReceived(): bool
    {
        return !is_null($this->received_at) || $this->receive_status === 'RECEIVED';
    }

    /**
     * Resolve display document type ('PR', 'AOC', 'PO', 'JO').
     */
    public function getResolvedDocumentTypeAttribute(): string
    {
        $explicit = strtoupper(trim((string) ($this->document_type ?? '')));
        if (in_array($explicit, ['PR', 'AOC', 'PO', 'JO'], true)) {
            return $explicit;
        }

        if ($this->purchase_order_id && $this->purchaseOrder) {
            return strtoupper((string) ($this->purchaseOrder->order_type ?: 'PO')) === 'JO' ? 'JO' : 'PO';
        }

        $stage = strtoupper((string) ($this->item_stage ?: $this->transmittal?->stage ?: ''));
        if (str_starts_with($stage, 'AOC_')) {
            return 'AOC';
        }

        return 'PR';
    }

    /**
     * Resolve display reference number (PO/JO no., AOC no., or PR/Tracking no.).
     */
    public function getDocumentReferenceAttribute(): string
    {
        if ($this->purchase_order_id && $this->purchaseOrder) {
            return (string) ($this->purchaseOrder->po_number ?: 'PENDING PO/JO');
        }

        if ($this->resolved_document_type === 'AOC' && $this->folder?->aoc_number) {
            return (string) $this->folder->aoc_number;
        }

        return (string) ($this->folder?->pr_number ?: $this->folder?->tracking_number ?: '—');
    }

    /**
     * Resolve document monetary total (PO/JO total_amount or PR estimated_total_cost).
     */
    public function getDocumentAmountAttribute(): float
    {
        if ($this->purchase_order_id && $this->purchaseOrder) {
            return (float) $this->purchaseOrder->total_amount;
        }

        return (float) ($this->folder?->prItems->sum('estimated_total_cost') ?? 0);
    }
}
