<?php

namespace App\Models;

use App\Enums\RaceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One training, race, hotspot, final or derby lap of a race.
 */
class RaceFlight extends Model
{
    protected $fillable = [
        'race_id',
        'sequence',
        'type',
        'name',
        'flown_on',
        'release_point',
        'distance',
        'distance_unit',
        'release_time',
        'birds_released',
        'weather',
        'wind',
        'notes',
    ];

    protected $casts = [
        'type' => RaceType::class,
        'flown_on' => 'date:Y-m-d',
        'distance' => 'decimal:2',
        'birds_released' => 'integer',
        'sequence' => 'integer',
    ];

    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(RaceResult::class);
    }

    public function winnings(): HasMany
    {
        return $this->hasMany(RaceWinning::class);
    }

    /**
     * Distance in metres, for working out speed from arrival times.
     */
    public function distanceInMetres(): ?float
    {
        if ($this->distance === null || (float) $this->distance <= 0) {
            return null;
        }

        return (float) $this->distance * ($this->distance_unit === 'mi' ? 1609.344 : 1000);
    }
}
