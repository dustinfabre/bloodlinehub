<?php

namespace App\Services\Races;

use App\Enums\RaceEntryStatus;
use App\Enums\RaceKind;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Services\Pedigree\GoneBirdPedigrees;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Entering birds in a race and changing where they stand in it. A bird's race status and its loft status move
 * together: lost or missing in a race makes the bird missing, dead makes it deceased, and a bird that comes back
 * (flying again) is racing again.
 */
class RaceEntries
{
    /**
     * The user's birds still in the loft, in the standard pigeon search format (see CLAUDE.md) with their status.
     *
     * @param  list<int>  $except  pigeon ids to leave out
     * @return Collection<int, array<string, mixed>>
     */
    public static function loftBirds(int $userId, array $except = []): Collection
    {
        return Pigeon::where('user_id', $userId)
            ->inLoft()
            ->when($except, fn ($query) => $query->whereNotIn('id', $except))
            ->with(Pigeon::SEARCH_RELATIONS)
            ->orderBy('ring_number')
            ->orderBy('personal_number')
            ->get([...Pigeon::SEARCH_COLUMNS, 'status'])
            ->map(fn (Pigeon $pigeon) => [...$pigeon->searchSummary(), 'status' => $pigeon->status]);
    }

    /**
     * Birds in the loft not entered in the race yet, for "Add birds".
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function candidates(Race $race): Collection
    {
        return self::loftBirds($race->user_id, $race->entries()->pluck('pigeon_id')->all());
    }

    /**
     * Enter the user's birds (already checked to be theirs). Birds entered in a one-loft race move to the
     * organizer's loft, unless they are already at a one-loft location.
     *
     * @param  list<int>  $pigeonIds
     * @return int birds newly entered
     */
    public function enter(Race $race, array $pigeonIds): int
    {
        $already = $race->entries()->pluck('pigeon_id')->all();
        $new = array_values(array_diff(array_unique($pigeonIds), $already));

        foreach ($new as $pigeonId) {
            $race->entries()->create(['pigeon_id' => $pigeonId, 'status' => RaceEntryStatus::Flying]);
        }

        if ($new && $race->kind === RaceKind::OneLoft && ($loft = $race->organizer?->loftLocation())) {
            Pigeon::whereIn('id', $new)
                ->where('user_id', $race->user_id)
                ->where(fn ($query) => $query
                    ->whereNull('location_id')
                    ->orWhereHas('location', fn ($location) => $location->where('type', '!=', 'olr')))
                ->update(['location_id' => $loft->id]);
        }

        return count($new);
    }

    /**
     * Change entries' status. Prompts to hide public pedigrees of birds that are now gone.
     *
     * @param  iterable<RaceEntry>  $entries  with pigeon loaded
     * @param  ?string  $on  the day it happened; today when the status changes and no day is given
     * @param  ?string  $note  null keeps the note while the status stays the same; '' clears it
     */
    public function setStatus(iterable $entries, RaceEntryStatus $status, ?string $on = null, ?string $note = null): void
    {
        $changed = [];

        foreach ($entries as $entry) {
            $before = $entry->status;
            $same = $before === $status;

            $entry->update([
                'status' => $status,
                'status_on' => $on ?? ($same ? $entry->status_on : Carbon::today()),
                'status_note' => $note === null ? ($same ? $entry->status_note : null) : ($note ?: null),
                'missing_snoozed_until' => null,
            ]);

            if ($this->syncPigeon($entry->pigeon, $before, $status)) {
                $changed[] = $entry->pigeon_id;
            }
        }

        GoneBirdPedigrees::promptFor($changed);
    }

    /**
     * @return bool whether the pigeon's status changed
     */
    private function syncPigeon(?Pigeon $pigeon, RaceEntryStatus $before, RaceEntryStatus $after): bool
    {
        if (! $pigeon) {
            return false;
        }

        $target = $after->pigeonStatus();

        // Back in the race (or finished it) after this race had the bird down as gone
        if ($target === null && $before->pigeonStatus() !== null && $pigeon->status === $before->pigeonStatus()) {
            $target = 'racing';
        }

        if ($target === null || $pigeon->status === $target) {
            return false;
        }

        $pigeon->update(['status' => $target]);

        return true;
    }
}
