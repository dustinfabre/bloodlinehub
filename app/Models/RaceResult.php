<?php

namespace App\Models;

use App\Enums\FlightOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bird in one flight. No outcome: basketed, results not recorded yet.
 */
class RaceResult extends Model
{
    protected $fillable = [
        'race_flight_id',
        'pigeon_id',
        'outcome',
        'position',
        'home_order',
        'arrival_time',
        'arrived_on',
        'speed',
        'notes',
    ];

    protected $casts = [
        'outcome' => FlightOutcome::class,
        'position' => 'integer',
        'home_order' => 'integer',
        'arrived_on' => 'date:Y-m-d',
        'speed' => 'decimal:2',
    ];

    public function flight(): BelongsTo
    {
        return $this->belongsTo(RaceFlight::class, 'race_flight_id');
    }

    public function pigeon(): BelongsTo
    {
        return $this->belongsTo(Pigeon::class);
    }
}
