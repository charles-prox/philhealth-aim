<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierLog extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::creating(function (self $log): void {
            $log->created_at ??= now();
        });
    }

    protected $fillable = [
        'supplier_id',
        'actor_user_id',
        'actor_employee_id',
        'action',
        'changes',
        'remarks',
        'created_at',
    ];

    protected $casts = [
        'changes' => 'array',
        'created_at' => 'datetime',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function actorEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_employee_id');
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            'CREATED' => 'Supplier Created',
            'UPDATED' => 'Supplier Updated',
            'DOCUMENT_UPLOADED' => 'Compliance PDF Uploaded',
            'ACTIVATED' => 'Supplier Activated',
            'DEACTIVATED' => 'Supplier Deactivated',
            default => ucwords(strtolower(str_replace('_', ' ', (string) $this->action))),
        };
    }
}
