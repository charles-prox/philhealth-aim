<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierIncident extends Model
{
    protected $fillable = [
        'supplier_id',
        'procurement_folder_id',
        'purchase_order_id',
        'incident_type',
        'remarks',
        'letter_attachment_id',
        'recorded_by_id',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'procurement_folder_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function letterAttachment(): BelongsTo
    {
        return $this->belongsTo(ProcurementAttachment::class, 'letter_attachment_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'recorded_by_id');
    }
}
