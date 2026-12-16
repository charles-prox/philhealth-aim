<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementRevision extends Model
{
    protected $fillable = [
        'procurement_folder_id',
        'revision_no',
        'revision_type',
        'actor_id',
        'reason',
        'changes',
        'archived_pdf_path',
        'notice_attachment_id',
    ];

    protected $casts = [
        'changes' => 'array',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'procurement_folder_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_id');
    }

    public function noticeAttachment(): BelongsTo
    {
        return $this->belongsTo(ProcurementAttachment::class, 'notice_attachment_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->revision_type) {
            'PR_EDIT' => 'PR Revision',
            'EVENT_POSTPONEMENT' => 'Event Postponement / Reschedule',
            'PR_CANCELLATION' => 'PR Cancellation',
            'PO_CANCELLATION' => 'PO/JO Cancellation',
            'SUPPLIER_REFUSAL' => 'Supplier Refusal / Non-Acknowledgement',
            'AMENDED_AOC' => 'Amended AOC (2nd Lowest Bidder)',
            default => ucwords(strtolower(str_replace('_', ' ', (string) $this->revision_type))),
        };
    }
}
