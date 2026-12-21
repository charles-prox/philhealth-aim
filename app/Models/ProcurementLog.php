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
            'PO_FORWARDED_TO_CU' => 'PO / JO Forwarded to CU Admin Officer',
            'PO_RECEIVED_BY_CU' => 'PO / JO Received by CU Admin Officer',
            'PO_CU_STAMPED' => 'PO / JO Stamped with Obligation No. by CU',
            'PO_FORWARDED_TO_BUDGET' => 'PO / JO Forwarded to Budget Officer',
            'PO_BUDGET_SIGNED' => 'PO / JO Verified & Signed by Budget Officer',
            'PO_FORWARDED_TO_MSD' => 'PO / JO Forwarded to MSD Head',
            'PO_MSD_SIGNED' => 'PO / JO Signed by MSD Head',
            'PO_FORWARDED_TO_RVP' => 'PO / JO Forwarded to RVP',
            'PO_RVP_APPROVED' => 'PO / JO Approved & Signed by RVP',
            'PO_RETURNED_TO_PROCUREMENT' => 'Approved PO / JO Returned to Procurement Officer',
            'PO_FORWARDED_TO_LHIO' => 'Approved PO / JO Returned to LHIO End-User',
            'PO_RECEIVED_BY_LHIO' => 'Approved PO / JO Received by LHIO End-User',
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
