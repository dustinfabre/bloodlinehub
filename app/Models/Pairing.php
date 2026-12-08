<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pairing extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'sire_id',
        'dam_id',
        'pair_name',
        'status',
        'current_clutch_number',
        'started_at',
        'ended_at',
        'breeding_location_id',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
    ];

    /**
     * Get the user that owns the pairing.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the sire (male parent) pigeon.
     */
    public function sire(): BelongsTo
    {
        return $this->belongsTo(Pigeon::class, 'sire_id');
    }

    /**
     * Get the dam (female parent) pigeon.
     */
    public function dam(): BelongsTo
    {
        return $this->belongsTo(Pigeon::class, 'dam_id');
    }

    /**
     * Get all offspring (pigeons) from this pairing through clutches.
     */
    public function offspring(): HasManyThrough
    {
        return $this->hasManyThrough(Pigeon::class, Clutch::class, 'pairing_id', 'clutch_id');
    }

    /**
     * Get all clutches from this pairing.
     */
    public function clutches(): HasMany
    {
        return $this->hasMany(Clutch::class);
    }

    /**
     * The pair's most recent clutch: where its nest is now (see NestStage).
     */
    public function latestClutch(): HasOne
    {
        return $this->hasOne(Clutch::class)->latestOfMany();
    }

    /**
     * "Pair 7", or "26-01187 × 25-02210" when the pair has no name.
     */
    public function displayName(): string
    {
        if ($this->pair_name) {
            return $this->pair_name;
        }

        $label = fn (?Pigeon $bird) => $bird ? ($bird->ring_number ?: $bird->name ?: 'Unknown') : 'Unknown';

        return $label($this->sire).' × '.$label($this->dam);
    }

    /**
     * Get all clutches where this pairing's eggs were fostered by another pair.
     */
    public function fosterClutches(): HasMany
    {
        return $this->hasMany(Clutch::class, 'biological_pairing_id');
    }

    public function breedingLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'breeding_location_id');
    }

    /**
     * Scope to get only active pairings.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope to get only inactive pairings.
     */
    public function scopeInactive($query)
    {
        return $query->where('status', 'inactive');
    }

    /**
     * Check if this pairing is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * End this pairing session.
     */
    public function end(): void
    {
        $this->update([
            'status' => 'inactive',
            'ended_at' => now(),
        ]);
    }
}
