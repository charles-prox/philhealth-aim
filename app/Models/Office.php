<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Office extends Model
{
    protected $fillable = [
        'name',
        'type',
        'acronym',
        'address',
        'city_address',
        'province',
        'parent_id',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'office_division', 'acronym');
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(CobItemDistribution::class);
    }

    // ─── Hierarchy Lineage Resolvers ──────────────────────────────────────────

    /**
     * Resolves the governing DIVISION office (e.g., ORVP, MSD, HCDMD, FOD) by walking up.
     */
    public function getDivisionAttribute(): ?Office
    {
        $current = $this;
        while ($current) {
            if ($current->type === 'DIVISION') {
                return $current;
            }
            $current = $current->parent;
        }

        return null;
    }

    /**
     * Resolves the associated SECTION office (e.g., ASS, FMS, BAS, AQAS, LHIOs) by walking up.
     */
    public function getSectionAttribute(): ?Office
    {
        $current = $this;
        while ($current) {
            if ($current->type === 'SECTION') {
                return $current;
            }
            $current = $current->parent;
        }

        return null;
    }

    /**
     * Returns the office itself if it represents a UNIT (e.g., GSU, HRU, PBCs).
     */
    public function getUnitAttribute(): ?Office
    {
        return $this->type === 'UNIT' ? $this : null;
    }

    /**
     * Determines if this office represents a Local Health Insurance Office (LHIO).
     */
    public function isLhio(): bool
    {
        $acronym = strtolower(trim((string) $this->acronym));
        $name = strtolower(trim((string) $this->name));

        return str_starts_with($acronym, 'lhio')
            || str_contains($name, 'local health insurance office');
    }

    /**
     * Resolves the governing LHIO for this office (self if LHIO, or parent LHIO for PBC units).
     */
    public function getGoverningLhioAttribute(): ?Office
    {
        $current = $this;
        while ($current) {
            if ($current->isLhio()) {
                return $current;
            }
            $current = $current->parent;
        }

        return null;
    }

    /**
     * Resolves the street address, city/municipality, and province for RFQ & document headers.
     * Falls back from self → governing LHIO → Regional Office (ORVP) → PhilHealth Region X default.
     *
     * @return array{address: string, city_address: string, province: string}
     */
    public function resolveAddressParts(): array
    {
        $default = [
            'address' => '8F Gateway Tower 2, Limketkai Center, C.M. Recto Avenue',
            'city_address' => 'Cagayan de Oro City',
            'province' => 'Misamis Oriental',
        ];

        $candidates = array_filter([
            $this,
            $this->governing_lhio,
            self::where('acronym', 'ORVP')->first(),
        ]);

        foreach ($candidates as $candidate) {
            if (filled($candidate->address) || filled($candidate->city_address) || filled($candidate->province)) {
                return [
                    'address' => trim((string) ($candidate->address ?: $default['address'])),
                    'city_address' => trim((string) ($candidate->city_address ?: $default['city_address'])),
                    'province' => trim((string) ($candidate->province ?: $default['province'])),
                ];
            }
        }

        return $default;
    }
}
