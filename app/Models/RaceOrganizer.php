<?php

namespace App\Models;

use App\Enums\OrganizerKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A club or a one-loft race organizer. A one-loft organizer has a location: the birds entered in its races are put
 * there.
 */
class RaceOrganizer extends Model
{
    protected $fillable = [
        'user_id',
        'kind',
        'name',
        'location',
        'country',
        'website',
        'description',
    ];

    protected $casts = [
        'kind' => OrganizerKind::class,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function races(): HasMany
    {
        return $this->hasMany(Race::class);
    }

    public function loft(): HasOne
    {
        return $this->hasOne(Location::class);
    }

    /**
     * The organizer's loft location, created on first use. Only one-loft organizers have one.
     */
    public function loftLocation(): ?Location
    {
        if ($this->kind !== OrganizerKind::OneLoft) {
            return null;
        }

        return $this->loft()->first() ?? $this->loft()->create([
            'user_id' => $this->user_id,
            'name' => $this->freeLoftName(),
            'type' => 'olr',
        ]);
    }

    /**
     * Keep the loft location's name in step with the organizer's.
     */
    public function renameLoft(): void
    {
        $loft = $this->loft()->first();

        if ($loft && $loft->name !== $this->name) {
            $loft->update(['name' => $this->freeLoftName()]);
        }
    }

    /**
     * The organizer's name, or "Name (OLR)", "Name (OLR 2)", ... when another of the user's locations has it
     * (location names are unique per user).
     */
    private function freeLoftName(): string
    {
        $taken = Location::where('user_id', $this->user_id)
            ->where(fn ($query) => $query->whereNull('race_organizer_id')->orWhere('race_organizer_id', '!=', $this->id))
            ->pluck('name')
            ->all();

        $base = mb_substr($this->name, 0, 240);
        $name = $this->name;

        for ($n = 1; in_array($name, $taken, true); $n++) {
            $name = $n === 1 ? "{$base} (OLR)" : "{$base} (OLR {$n})";
        }

        return $name;
    }
}
