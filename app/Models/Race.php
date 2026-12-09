<?php

namespace App\Models;

use App\Enums\RaceKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A one-loft race, club season, derby or training log: the birds entered, the flights flown, and a result per bird
 * per flight.
 */
class Race extends Model
{
    public const STATUSES = ['active', 'completed', 'cancelled'];

    protected $fillable = [
        'user_id',
        'race_organizer_id',
        'kind',
        'name',
        'year',
        'starts_on',
        'ends_on',
        'status',
        'field_size',
        'entry_fee',
        'suggest_missing',
        'notes',
        'links',
    ];

    protected $casts = [
        'kind' => RaceKind::class,
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'year' => 'integer',
        'field_size' => 'integer',
        'entry_fee' => 'decimal:2',
        'suggest_missing' => 'boolean',
        // [{label: ?string, url: string}]
        'links' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(RaceOrganizer::class, 'race_organizer_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RaceEntry::class);
    }

    /**
     * The birds entered. Nested routes use it to resolve {pigeon} only among this race's birds (scoped bindings).
     */
    public function pigeons(): BelongsToMany
    {
        return $this->belongsToMany(Pigeon::class, 'race_entries');
    }

    /**
     * Flights in the order they were (or will be) flown: dated flights by date, then undated ones (trainings before
     * races, hotspots and the final), in the order they were added.
     */
    public function flights(): HasMany
    {
        return $this->hasMany(RaceFlight::class)
            ->orderByRaw('flown_on is null')
            ->orderBy('flown_on')
            ->orderByRaw("case type when 'training' then 0 when 'regular' then 1 when 'hot_spot' then 2 when 'final' then 3 else 4 end")
            ->orderBy('sequence')
            ->orderBy('id');
    }

    public function winnings(): HasMany
    {
        return $this->hasMany(RaceWinning::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
