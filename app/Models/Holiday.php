<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Holiday extends Model
{
    public const TYPES = [
        'REGULAR' => 'Regular Holiday',
        'SPECIAL_NON_WORKING' => 'Special Non-Working Holiday',
    ];

    protected $fillable = [
        'date',
        'name',
        'type',
        'created_by_id',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    /**
     * Lightweight in-memory cache of holiday date strings ('Y-m-d' => true) for working-day calculations.
     *
     * @var array<string, bool>|null
     */
    protected static ?array $cachedDateSet = null;

    protected static function booted(): void
    {
        static::saved(fn () => self::clearCache());
        static::deleted(fn () => self::clearCache());
    }

    public static function clearCache(): void
    {
        self::$cachedDateSet = null;
    }

    /**
     * @return array<string, bool>
     */
    public static function holidayDatesSet(): array
    {
        if (self::$cachedDateSet !== null) {
            return self::$cachedDateSet;
        }

        if (!Schema::hasTable('holidays')) {
            return self::$cachedDateSet = [];
        }

        $dates = self::query()
            ->pluck('date')
            ->map(fn ($d) => $d instanceof \Carbon\CarbonInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
            ->filter()
            ->all();

        return self::$cachedDateSet = array_fill_keys($dates, true);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? 'Holiday';
    }
}
