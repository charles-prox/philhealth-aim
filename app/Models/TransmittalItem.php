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
}
