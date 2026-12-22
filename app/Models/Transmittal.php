<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transmittal extends Model
{
    use HasUuids;

    protected $fillable = [
        'transmittal_number',
        'stage',
        'from_office',
        'from_office_id',
        'to_office',
        'to_office_id',
        'to_employee_id',
        'to_role',
        'forwarded_by_id',
        'forwarded_at',
        'received_by_id',
        'received_at',
        'status',
        'remarks',
    ];

    protected $casts = [
        'forwarded_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function forwardedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'forwarded_by_id');
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'received_by_id');
    }

    public function fromOfficeModel(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'from_office_id');
    }

    public function toOfficeModel(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'to_office_id');
    }

    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransmittalItem::class, 'transmittal_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(TransmittalLog::class, 'transmittal_id')->latest('logged_at');
    }

    public function folders(): BelongsToMany
    {
        return $this->belongsToMany(ProcurementFolder::class, 'transmittal_items', 'transmittal_id', 'procurement_folder_id')
            ->withPivot(['item_remarks', 'received_at', 'received_by_id', 'receive_status'])
            ->withTimestamps();
    }

    public function isFullyReceived(): bool
    {
        return !is_null($this->received_at) || $this->status === 'RECEIVED';
    }

    public function isPartiallyReceived(): bool
    {
        return $this->status === 'PARTIALLY_RECEIVED';
    }

    /**
     * Working-day aging badge for an incoming transmittal still awaiting receipt.
     *
     * @return array<string, mixed>|null
     */
    public function getPendingReceiptAgingBadgeAttribute(): ?array
    {
        return \App\Services\DocumentAgingService::forPendingTransmittal($this);
    }

    public function getStageLabelAttribute(): string
    {
        return match ($this->stage) {
            'CREATOR_TO_RECOMMENDING' => 'Requesting Unit → Recommending Officer',
            'RECOMMENDING_TO_GSU' => 'Recommending Officer → GSU Procurement',
            'GSU_TO_CU' => 'GSU Procurement → Comptrollership Unit (CU Admin Officer)',
            'CU_TO_BUDGET' => 'Comptrollership Unit (CU Admin Officer) → Budget Officer',
            'BUDGET_TO_APPROVING' => 'Budget Officer → Approving Officer',
            'APPROVING_TO_GSU' => 'Approving Officer → GSU Procurement Officer',
            'APPROVING_TO_CREATOR' => 'Approving Officer → End-User / Creator (Payment Processing)',
            'GSU_TO_REGIONAL_CANVASSER' => 'GSU Procurement → Regional Office Canvasser',
            'AOC_CANVASSER_TO_GSU_HEAD' => 'Regional Canvasser → GSU Head (AOC + PR + RFQs)',
            'AOC_GSU_HEAD_TO_ASS_HEAD' => 'GSU Head → ASS Head (AOC Approval)',
            'AOC_ASS_HEAD_TO_PROCUREMENT' => 'ASS Head → Procurement Officer (Approved AOC)',
            'PO_TO_CU' => 'Procurement Officer → CU Admin Officer (PO/JO Obligation Stamping)',
            'PO_CU_TO_BUDGET' => 'CU Admin Officer → Budget Officer (PO/JO Budget Verification)',
            'PO_BUDGET_TO_MSD' => 'Budget Officer → MSD Head (PO/JO Recommendation)',
            'PO_MSD_TO_RVP' => 'MSD Head → RVP (PO/JO Final Approval)',
            'PO_RVP_TO_PROCUREMENT' => 'RVP → Procurement Officer (Approved PO/JO)',
            'PO_TO_CANVASSER' => 'Procurement Officer → Canvasser (Non-LHIO PO Serving)',
            'PO_TO_LHIO_END_USER' => 'Procurement Officer → LHIO End-User (LHIO PO Serving)',
            'CUSTOM_MIXED' => 'Custom Mixed Document Transmittal',
            'GENERAL_FORWARD' => 'General Document Transmittal',
            default => str_replace('_', ' ', (string) $this->stage),
        };
    }

    /**
     * Scope transmittals addressed strictly to a given user:
     * - If to_employee_id is set, ONLY that employee sees it.
     * - Else if to_role is set, users holding that role see it.
     * - Else if to_office_id is set, users in that office see it.
     */
    public function scopeIncomingForUser($query, User $user)
    {
        $roleNames = $user->getRoleNames()->all();

        return $query->where(function ($q) use ($user, $roleNames) {
            $hasCondition = false;

            if ($user->employee_id) {
                $q->where('to_employee_id', $user->employee_id);
                $hasCondition = true;
            }

            if (!empty($roleNames)) {
                $method = $hasCondition ? 'orWhere' : 'where';
                $q->{$method}(function ($sub) use ($roleNames) {
                    $sub->whereNull('to_employee_id')
                        ->whereIn('to_role', $roleNames);
                });
                $hasCondition = true;
            }

            if ($user->office_id) {
                $method = $hasCondition ? 'orWhere' : 'where';
                $q->{$method}(function ($sub) use ($user) {
                    $sub->where('to_office_id', $user->office_id)
                        ->whereNull('to_employee_id')
                        ->whereNull('to_role');
                });
                $hasCondition = true;
            }

            if (!$hasCondition) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public static function generateNextNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "TRM-{$year}-";

        $maxSeq = self::where('transmittal_number', 'like', $prefix . '%')
            ->pluck('transmittal_number')
            ->map(function ($num) use ($prefix) {
                $seq = str_replace($prefix, '', $num);

                return is_numeric($seq) ? (int) $seq : 0;
            })
            ->max() ?? 0;

        return $prefix . str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }
}
