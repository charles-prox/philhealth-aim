<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcurementLog extends Model
{
    public $timestamps = false; // only use created_at

    protected static function booted(): void
    {
        static::creating(function (self $log) {
            $log->created_at ??= now();
        });
    }

    protected $fillable = [
        'procurement_folder_id',
        'action',
        'actor_id',
        'remarks',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function folder()
    {
        return $this->belongsTo(ProcurementFolder::class, 'procurement_folder_id');
    }

    public function actor()
    {
        return $this->belongsTo(Employee::class, 'actor_id');
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            'CREATED', 'DRAFT_CREATED', 'COMPILED' => 'PR Created',
            'SIGNED_BY_CREATOR' => 'Signed by Creator',
            'RECOMMENDED' => 'Signed by Recommending Officer',
            'BUDGET_VERIFIED' => 'Signed by Budget Officer',
            'APPROVED' => 'Approved & Signed',
            'GSU_VERIFIED' => 'Checklist Verified & Numbered (GSU)',
            'CU_STAMPED' => 'Checked & Stamped (CU Admin Officer)',
            'DOCUMENT_RECEIVED' => 'Document Received',
            'GSU_RECEIVED' => 'Received by GSU',
            'CU_RECEIVED' => 'Received by CU Admin Officer',
            'CANVASSER_RECEIVED' => 'Received by Regional Canvasser',
            'RETURNED_TO_CREATOR' => 'Returned to Creator for Payment',
            'FORWARDED_TO_RECOMMENDING' => 'Forwarded to Recommending Officer',
            'FORWARDED_TO_GSU' => 'Forwarded to GSU',
            'TRANSMITTED_TO_CU' => 'Forwarded to CU Admin Officer',
            'TRANSMITTED_TO_BUDGET' => 'Forwarded to Budget Officer',
            'FORWARDED_TO_APPROVING' => 'Forwarded to Approving Officer',
            'TRANSMITTED' => 'Forwarded via Transmittal',
            'AWAITING_RFQS' => 'Marked Awaiting RFQs',
            'RFQ_RECORDED' => 'RFQ Bid Recorded',
            'FORWARDED_TO_CANVASSER' => 'Forwarded to Regional Canvasser',
            'AOC_FINALIZED' => 'Abstract of Canvass Finalized & Signed',
            'PHILGEPS_AWARDED' => 'MPhilGEPS Award Notice Recorded',
            'PR_REVISED' => 'PR Revised (Version Archived)',
            'EVENT_POSTPONED' => 'Event Postponed / Rescheduled',
            'PR_CANCELLED' => 'Purchase Request Cancelled',
            'PO_CANCELLED' => 'PO / JO Cancelled',
            'CANCELLATION_REQUESTED' => 'Cancellation Requested (Pending Confirmation)',
            'CANCELLATION_WITHDRAWN' => 'Cancellation Request Withdrawn',
            'CLONED_FROM_CANCELLED' => 'Cloned as New PR from Cancelled PR',
            'RECALLED_FOR_EDIT' => 'Recalled to Draft for Edit',
            'RETURNED_FOR_REVISION' => 'Returned for PR Revision',
            'PO_NUMBER_RESERVED' => 'PO / JO Number Reserved',
            'PO_FORWARDED_TO_CANVASSER' => 'PO / JO Forwarded to Canvasser',
            'PO_RECEIVED_BY_CANVASSER' => 'PO / JO Received by Canvasser',
            'PO_SERVED_TO_SUPPLIER' => 'PO / JO Served & Received by Supplier',
            'DELIVERY_RECORDED' => 'Delivery Recorded (DR / Sales Invoice)',
            'IAR_GENERATED' => 'Inspection & Acceptance Report (IAR) Generated',
            'SUPPLIER_REFUSED_FALLBACK' => 'Supplier Refused PO — Promoted 2nd Lowest Bidder',
            'SUPPLIER_REFUSED_RECANVASS' => 'Supplier Refused PO — Returned for Re-Canvass',
            'REJECTED' => 'Returned / Rejected',
            'RESUBMITTED' => 'Resubmitted',
            default => ucwords(strtolower(str_replace('_', ' ', (string) $this->action))),
        };
    }
}
