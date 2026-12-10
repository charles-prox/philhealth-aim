<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AccountCode extends Model
{
    use SoftDeletes;

    public const ACCOUNT_GROUPS = [
        'PS' => 'Personnel Services (PS)',
        'MOOE' => 'Maintenance & Other Operating Expenses (MOOE)',
        'BENEFITS' => "Members' Benefits",
        'FINEX' => 'Financial Expenses',
        'CO' => 'Capital Outlay (PPE)',
    ];

    protected $fillable = [
        'account_code',
        'account_name',
        'account_group',
        'active_years',
        'is_active',
        'description',
    ];

    protected $casts = [
        'active_years' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            $model->account_code = strtoupper(trim((string) $model->account_code));
            $model->account_name = trim((string) $model->account_name);

            if (empty($model->account_group) && $model->account_code !== '') {
                $model->account_group = self::inferGroupFromCode($model->account_code);
            }

            $years = collect($model->active_years ?? [])
                ->map(fn ($y) => (int) $y)
                ->filter(fn (int $y) => $y >= 2000 && $y <= 2100)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $model->active_years = $years;
        });
    }

    public static function inferGroupFromCode(string $code): string
    {
        $clean = trim($code);

        return match (true) {
            str_starts_with($clean, '501') => 'PS',
            str_starts_with($clean, '50217') => 'BENEFITS',
            str_starts_with($clean, '502') => 'MOOE',
            str_starts_with($clean, '503') => 'FINEX',
            str_starts_with($clean, '106') => 'CO',
            default => 'MOOE',
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForYear($query, int $year)
    {
        return $query->whereJsonContains('active_years', $year);
    }

    public function getGroupLabelAttribute(): string
    {
        return self::ACCOUNT_GROUPS[$this->account_group] ?? $this->account_group;
    }

    public function getGroupBadgeClassAttribute(): string
    {
        return match ($this->account_group) {
            'PS' => 'bg-violet-50 text-violet-800 border border-violet-200',
            'MOOE' => 'bg-[#d5e3ff] text-[#001b3c] border border-blue-200',
            'BENEFITS' => 'bg-teal-50 text-teal-800 border border-teal-200',
            'FINEX' => 'bg-amber-50 text-amber-800 border border-amber-200',
            'CO' => 'bg-indigo-50 text-indigo-800 border border-indigo-200',
            default => 'bg-slate-100 text-slate-700 border border-slate-200',
        };
    }

    public function isActiveForYear(int $year): bool
    {
        return $this->is_active && in_array($year, array_map('intval', $this->active_years ?? []), true);
    }

    /**
     * Build grouped dropdown options for Budget Officer & CU Admin Officer selection.
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedOptionsForYear(?int $year = null, ?string $currentValue = null): array
    {
        $query = self::active()->orderBy('account_code', 'asc');
        if ($year && $year >= 2000 && $year <= 2100) {
            $query->forYear($year);
        }

        $records = $query->get();
        $grouped = [];

        foreach ($records as $acc) {
            $groupLabel = self::ACCOUNT_GROUPS[$acc->account_group] ?? $acc->account_group;
            $value = "{$acc->account_code} - {$acc->account_name}";
            $grouped[$groupLabel][$value] = "{$acc->account_code} — {$acc->account_name}";
        }

        // Preserve any pre-existing/legacy value so editing an older PR never blanks out
        $trimmedCurrent = trim((string) ($currentValue ?? ''));
        if ($trimmedCurrent !== '') {
            $exists = false;
            foreach ($grouped as $items) {
                if (array_key_exists($trimmedCurrent, $items)) {
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $grouped['Current / Legacy Expense Code'][$trimmedCurrent] = $trimmedCurrent;
            }
        }

        return $grouped;
    }
}
