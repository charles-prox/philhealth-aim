<?php

namespace App\Services;

use App\Models\AccountCode;
use App\Models\BudgetYear;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AccountCodeService
{
    /**
     * Collect all relevant fiscal years for filtering & assignment (COB years + years present in account codes + current/next year).
     *
     * @return array<int, int>
     */
    public function getAvailableYears(): array
    {
        $cobYears = BudgetYear::pluck('fiscal_year')->map(fn ($y) => (int) $y)->all();

        $usedYears = AccountCode::withTrashed()
            ->pluck('active_years')
            ->flatten()
            ->map(fn ($y) => (int) $y)
            ->filter(fn (int $y) => $y >= 2000 && $y <= 2100)
            ->all();

        $currentYear = (int) now()->year;

        return collect(array_merge($cobYears, $usedYears, [$currentYear, $currentYear + 1]))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * Summary KPI counts for the Account Codes header strip.
     *
     * @return array{total: int, active: int, inactive: int, archived: int}
     */
    public function getKpiSnapshot(?int $year = null): array
    {
        $base = AccountCode::query();
        if ($year) {
            $base->forYear($year);
        }

        return [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('is_active', true)->count(),
            'inactive' => (clone $base)->where('is_active', false)->count(),
            'archived' => AccountCode::onlyTrashed()->count(),
        ];
    }

    /**
     * Paginated, filtered account code listing.
     *
     * @param  array{search?: string, year?: string|int|null, group?: string, status?: string}  $filters
     */
    public function listAccounts(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        $status = $filters['status'] ?? 'active';

        $query = match ($status) {
            'archived' => AccountCode::onlyTrashed(),
            'all' => AccountCode::withTrashed(),
            'inactive' => AccountCode::where('is_active', false),
            default => AccountCode::where('is_active', true),
        };

        $year = $filters['year'] ?? null;
        if (!empty($year) && $year !== 'ALL' && is_numeric($year)) {
            $query->forYear((int) $year);
        }

        $group = $filters['group'] ?? 'ALL';
        if (!empty($group) && $group !== 'ALL') {
            $query->where('account_group', $group);
        }

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $query->where(function ($q) use ($needle) {
                $q->where(DB::raw('LOWER(account_code)'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(account_name)'), 'like', "%{$needle}%")
                    ->orWhere(DB::raw('LOWER(COALESCE(description, \'\'))'), 'like', "%{$needle}%");
            });
        }

        return $query->orderBy('account_code', 'asc')->paginate($perPage);
    }

    public function create(array $data): AccountCode
    {
        return AccountCode::create($data);
    }

    public function update(AccountCode $account, array $data): AccountCode
    {
        $account->update($data);

        return $account->fresh();
    }

    public function toggleActive(AccountCode $account): AccountCode
    {
        $account->update([
            'is_active' => !$account->is_active,
        ]);

        return $account->fresh();
    }

    public function softDelete(AccountCode $account): void
    {
        $account->delete();
    }

    public function restore(int $id): AccountCode
    {
        $account = AccountCode::onlyTrashed()->findOrFail($id);
        $account->restore();

        return $account->fresh();
    }

    /**
     * Copy active accounts from a source fiscal year into a target fiscal year
     * without overwriting any existing years assigned to those accounts.
     */
    public function carryOverYear(int $sourceYear, int $targetYear): int
    {
        if ($sourceYear === $targetYear) {
            throw new \InvalidArgumentException('Source year and target year must be different.');
        }

        $accounts = AccountCode::active()->forYear($sourceYear)->get();
        $updatedCount = 0;

        DB::transaction(function () use ($accounts, $targetYear, &$updatedCount) {
            foreach ($accounts as $account) {
                $years = array_map('intval', $account->active_years ?? []);
                if (!in_array($targetYear, $years, true)) {
                    $years[] = $targetYear;
                    $account->update(['active_years' => $years]);
                    $updatedCount++;
                }
            }
        });

        return $updatedCount;
    }
}
