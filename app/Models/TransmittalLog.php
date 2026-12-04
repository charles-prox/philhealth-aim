<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransmittalLog extends Model
{
    protected $fillable = [
        'transmittal_id',
        'procurement_folder_id',
        'action',
        'actor_employee_id',
        'actor_user_id',
        'from_office',
        'to_office',
        'to_employee_id',
        'remarks',
        'logged_at',
    ];

    protected $casts = [
        'logged_at' => 'datetime',
    ];

    public function transmittal(): BelongsTo
    {
        return $this->belongsTo(Transmittal::class, 'transmittal_id');
    }

    public function folder(): BelongsTo
    {
        return $this->belongsTo(ProcurementFolder::class, 'procurement_folder_id');
    }

    public function actorEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'actor_employee_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function toEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }
}
