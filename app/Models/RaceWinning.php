<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Prize money or a pool won by a bird, in a flight or for the whole race.
 */
class RaceWinning extends Model
{
    protected $fillable = [
        'race_id',
        'race_flight_id',
        'pigeon_id',
        'label',
        'place',
        'amount',
    ];

    protected $casts = [
        'place' => 'integer',
        'amount' => 'decimal:2',
    ];

    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function flight(): BelongsTo
    {
        return $this->belongsTo(RaceFlight::class, 'race_flight_id');
    }

    public function pigeon(): BelongsTo
    {
        return $this->belongsTo(Pigeon::class);
    }
}
