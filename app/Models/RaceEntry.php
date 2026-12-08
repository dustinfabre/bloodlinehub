<?php

namespace App\Models;

use App\Enums\RaceEntryStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bird entered in a race, with where it stands in that race.
 */
class RaceEntry extends Model
{
    protected $fillable = [
        'race_id',
        'pigeon_id',
        'entry_number',
        'status',
        'status_on',
        'status_note',
        'missing_snoozed_until',
        'overall_position',
        'notes',
    ];

    protected $casts = [
        'status' => RaceEntryStatus::class,
        'status_on' => 'date:Y-m-d',
        'missing_snoozed_until' => 'date:Y-m-d',
        'overall_position' => 'integer',
    ];

    public function race(): BelongsTo
    {
        return $this->belongsTo(Race::class);
    }

    public function pigeon(): BelongsTo
    {
        return $this->belongsTo(Pigeon::class);
    }
}
