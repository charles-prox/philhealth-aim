<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use HasUuids;

    public const DOCUMENT_FIELDS = [
        'business_permit_path' => 'Business Permit',
        'omnibus_sworn_statement_path' => 'Omnibus Sworn Statement',
        'itr_tax_clearance_path' => 'Income Tax Return (ITR) or Tax Clearance',
        'philgeps_certificate_path' => 'PhilGEPS Certificate or Profile',
        'philhealth_contribution_cert_path' => 'PhilHealth Contribution Certificate',
    ];

    protected $fillable = [
        'name',
        'address',
        'contact_person',
        'contact_number',
        'email',
        'philgeps_number',
        'philhealth_employer_number',
        'business_permit_path',
        'omnibus_sworn_statement_path',
        'itr_tax_clearance_path',
        'philgeps_certificate_path',
        'philhealth_contribution_cert_path',
        'is_active',
        'created_by_id',
        'updated_by_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'supplier_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SupplierLog::class, 'supplier_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    public function incidents()
    {
        return $this->hasMany(SupplierIncident::class, 'supplier_id')->latest('created_at');
    }

    /**
     * Summary count of uploaded PDF compliance documents out of 5.
     */
    public function getUploadedDocumentsCountAttribute(): int
    {
        $count = 0;
        foreach (array_keys(self::DOCUMENT_FIELDS) as $column) {
            if (!empty($this->{$column})) {
                $count++;
            }
        }

        return $count;
    }
}
