<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Copies one-loft races and clubs into the new race tables:
 *
 *  - OLR races and clubs become organizers; an OLR's location now points at its organizer.
 *  - OLR seasons become one-loft races. Club seasons become club races, or derbies when "derby" is in the name.
 *  - Season races become flights, club season events become flights with their birds basketed.
 *  - Results keep position, arrival time and speed. "Did not arrive" becomes Not home; a row with no time, place or
 *    speed (added before the race was flown) becomes basketed, with no result yet.
 *  - The old tables only knew one status per bird. A dead or missing bird gets that status in its latest race only.
 *    In a completed race, a bird clocked in the last flight is Finished. Every other bird is Flying.
 *  - Merits added or dismissed from race results keep pointing at the same race or flight.
 *  - Each race remembers the season it came from (legacy_key, "olr_season:12"), so old season addresses open it.
 *
 * Only rows linking a season to its owner's own birds are copied (see FindCrossUserRows). The old tables are left as
 * they are, as a backup.
 */
return new class extends Migration
{
    private const KINDS = [
        'one_loft' => [
            'owners' => 'olr_races', 'owner_fk' => 'olr_race_id',
            'seasons' => 'olr_seasons', 'season_fk' => 'olr_season_id',
            'entries' => 'olr_season_entries',
            'races' => 'olr_season_races', 'race_fk' => 'olr_season_race_id',
            'results' => 'olr_race_results',
            'source' => 'olr',
        ],
        'club' => [
            'owners' => 'clubs', 'owner_fk' => 'club_id',
            'seasons' => 'club_seasons', 'season_fk' => 'club_season_id',
            'entries' => 'club_season_entries',
            'races' => 'club_season_races', 'race_fk' => 'club_season_race_id',
            'results' => 'club_race_results',
            'source' => 'club',
        ],
    ];

    /** @var array<string, string> Old merit source ("olr_race:4") => new source ("flight:9") */
    private array $sources = [];

    public function up(): void
    {
        if (! Schema::hasTable('olr_races') || ! Schema::hasTable('clubs')) {
            return;
        }

        $now = Carbon::now();

        foreach (self::KINDS as $kind => $tables) {
            $this->copyKind($kind, $tables, $now);
        }

        $this->copyClubEvents($now);
        $this->setEntryStatuses();
        $this->numberHomeOrder();
        $this->remapMeritSources();
    }

    /**
     * Migration 2026_12_08_000001 drops the new tables on rollback. Merit sources are not put back.
     */
    public function down(): void
    {
        //
    }

    /** @var array<string, array<int, int>> Old season id => new race id, per kind */
    private array $raceIds = [];

    private function copyKind(string $kind, array $tables, Carbon $now): void
    {
        $organizerIds = [];

        foreach (DB::table($tables['owners'])->orderBy('id')->get() as $owner) {
            $description = $kind === 'one_loft' && ! empty($owner->organizer)
                ? trim("Organizer: {$owner->organizer}\n\n".($owner->description ?? ''))
                : $owner->description;

            $organizerIds[$owner->id] = DB::table('race_organizers')->insertGetId([
                'user_id' => $owner->user_id,
                'kind' => $kind === 'one_loft' ? 'one_loft' : 'club',
                'name' => $owner->name,
                'location' => $owner->location,
                'country' => $owner->country,
                'website' => $owner->website,
                'description' => $description ?: null,
                'created_at' => $owner->created_at ?? $now,
                'updated_at' => $owner->updated_at ?? $now,
            ]);

            if ($kind === 'one_loft') {
                DB::table('locations')->where('olr_race_id', $owner->id)->update(['race_organizer_id' => $organizerIds[$owner->id]]);
            }
        }

        $seasons = DB::table($tables['seasons'].' as season')
            ->join($tables['owners'].' as owner', 'owner.id', '=', 'season.'.$tables['owner_fk'])
            ->orderBy('season.id')
            ->get(['season.*', 'owner.user_id', 'owner.id as owner_id']);

        foreach ($seasons as $season) {
            $raceKind = $kind === 'club' && str_contains(strtolower($season->name), 'derby') ? 'derby' : $kind;

            $raceId = DB::table('races')->insertGetId([
                'user_id' => $season->user_id,
                'race_organizer_id' => $organizerIds[$season->owner_id],
                'kind' => $raceKind,
                'name' => $season->name,
                'year' => $season->year,
                'starts_on' => $season->start_date,
                'ends_on' => $season->end_date,
                'status' => $season->status,
                'suggest_missing' => true,
                'legacy_key' => "{$tables['source']}_season:{$season->id}",
                'created_at' => $season->created_at ?? $now,
                'updated_at' => $season->updated_at ?? $now,
            ]);

            $this->raceIds[$kind][$season->id] = $raceId;
            $this->sources["{$tables['source']}_season:{$season->id}"] = "race:{$raceId}";

            // Entries: only the season owner's own birds
            $entries = DB::table($tables['entries'].' as entry')
                ->join('pigeons as bird', 'bird.id', '=', 'entry.pigeon_id')
                ->where('entry.'.$tables['season_fk'], $season->id)
                ->where('bird.user_id', $season->user_id)
                ->orderBy('entry.id')
                ->get(['entry.*']);

            DB::table('race_entries')->insert($entries->map(fn ($entry) => [
                'race_id' => $raceId,
                'pigeon_id' => $entry->pigeon_id,
                'entry_number' => $entry->entry_number,
                'status' => 'flying',
                'overall_position' => $entry->overall_position,
                'notes' => $entry->notes,
                'created_at' => $entry->created_at ?? $now,
                'updated_at' => $entry->updated_at ?? $now,
            ])->all());

            $flights = DB::table($tables['races'])
                ->where($tables['season_fk'], $season->id)
                ->orderByRaw('race_date is null')
                ->orderBy('race_date')
                ->orderBy('id')
                ->get();

            foreach ($flights->values() as $index => $flight) {
                $flightId = DB::table('race_flights')->insertGetId([
                    'race_id' => $raceId,
                    'sequence' => $index + 1,
                    'type' => $flight->race_type ?: 'regular',
                    'name' => $flight->name,
                    'flown_on' => $flight->race_date,
                    'release_point' => $flight->release_point,
                    'distance' => $flight->distance,
                    'distance_unit' => $flight->distance_unit ?: 'km',
                    'release_time' => $flight->release_time,
                    'birds_released' => $flight->birds_released,
                    'weather' => $flight->weather_conditions,
                    'wind' => $flight->wind_direction,
                    'notes' => $flight->notes,
                    'created_at' => $flight->created_at ?? $now,
                    'updated_at' => $flight->updated_at ?? $now,
                ]);

                $this->sources["{$tables['source']}_race:{$flight->id}"] = "flight:{$flightId}";

                $results = DB::table($tables['results'].' as result')
                    ->join('pigeons as bird', 'bird.id', '=', 'result.pigeon_id')
                    ->where('result.'.$tables['race_fk'], $flight->id)
                    ->where('bird.user_id', $season->user_id)
                    ->orderBy('result.id')
                    ->get(['result.*']);

                DB::table('race_results')->insert($results->map(fn ($result) => [
                    'race_flight_id' => $flightId,
                    'pigeon_id' => $result->pigeon_id,
                    'outcome' => match (true) {
                        (bool) $result->did_not_arrive => 'not_home',
                        $result->arrival_time !== null || $result->position !== null || $result->speed !== null => 'home',
                        default => null,
                    },
                    'position' => $result->did_not_arrive ? null : $result->position,
                    'arrival_time' => $result->did_not_arrive ? null : $result->arrival_time,
                    'speed' => $result->did_not_arrive ? null : $result->speed,
                    'notes' => $result->notes,
                    'created_at' => $result->created_at ?? $now,
                    'updated_at' => $result->updated_at ?? $now,
                ])->all());
            }
        }
    }

    /**
     * A club season event (a named day with the birds entered for it) becomes a flight with those birds basketed.
     */
    private function copyClubEvents(Carbon $now): void
    {
        if (! Schema::hasTable('club_season_events')) {
            return;
        }

        $events = DB::table('club_season_events')->orderBy('event_date')->orderBy('id')->get();

        foreach ($events as $event) {
            $raceId = $this->raceIds['club'][$event->club_season_id] ?? null;

            if (! $raceId) {
                continue;
            }

            $userId = DB::table('races')->where('id', $raceId)->value('user_id');
            $sequence = (int) DB::table('race_flights')->where('race_id', $raceId)->max('sequence') + 1;

            $flightId = DB::table('race_flights')->insertGetId([
                'race_id' => $raceId,
                'sequence' => $sequence,
                'type' => 'regular',
                'name' => $event->name,
                'flown_on' => $event->event_date,
                'notes' => $event->notes,
                'created_at' => $event->created_at ?? $now,
                'updated_at' => $event->updated_at ?? $now,
            ]);

            $birds = DB::table('club_season_event_entries as link')
                ->join('pigeons as bird', 'bird.id', '=', 'link.pigeon_id')
                ->where('link.club_season_event_id', $event->id)
                ->where('bird.user_id', $userId)
                ->get(['link.*']);

            foreach ($birds as $bird) {
                DB::table('race_entries')->insertOrIgnore([
                    'race_id' => $raceId,
                    'pigeon_id' => $bird->pigeon_id,
                    'status' => 'flying',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('race_results')->insert([
                    'race_flight_id' => $flightId,
                    'pigeon_id' => $bird->pigeon_id,
                    'outcome' => null,
                    'notes' => $bird->notes,
                    'created_at' => $bird->created_at ?? $now,
                    'updated_at' => $bird->updated_at ?? $now,
                ]);
            }
        }
    }

    private function setEntryStatuses(): void
    {
        // Dead and missing birds: in their latest race only
        $gone = DB::table('pigeons')->whereIn('status', ['deceased', 'missing'])->pluck('status', 'id');

        if ($gone->isNotEmpty()) {
            $entries = DB::table('race_entries as entry')
                ->join('races as race', 'race.id', '=', 'entry.race_id')
                ->whereIn('entry.pigeon_id', $gone->keys())
                ->selectRaw('entry.id, entry.pigeon_id, race.starts_on, race.id as race_id')
                ->selectSub(
                    DB::table('race_flights')->whereColumn('race_flights.race_id', 'race.id')->selectRaw('max(flown_on)'),
                    'last_flown_on',
                )
                ->get()
                ->groupBy('pigeon_id');

            foreach ($entries as $pigeonId => $list) {
                $latest = $list->sortByDesc(fn ($entry) => [$entry->last_flown_on ?? $entry->starts_on ?? '', $entry->race_id])->first();
                $status = $gone[$pigeonId] === 'deceased' ? 'dead' : 'missing';
                $since = DB::table('pigeon_status_changes')
                    ->where('pigeon_id', $pigeonId)
                    ->where('to_status', $gone[$pigeonId])
                    ->max('changed_at');

                DB::table('race_entries')->where('id', $latest->id)->update([
                    'status' => $status,
                    'status_on' => $since ? Carbon::parse($since)->toDateString() : null,
                ]);
            }
        }

        // Completed races: birds home in the last flight that counts finished the race
        $completed = DB::table('races')->where('status', 'completed')->pluck('id');

        foreach ($completed as $raceId) {
            $lastFlight = DB::table('race_flights')
                ->where('race_id', $raceId)
                ->where('type', '!=', 'training')
                ->whereExists(fn ($query) => $query->select(DB::raw(1))->from('race_results')
                    ->whereColumn('race_results.race_flight_id', 'race_flights.id')
                    ->whereNotNull('race_results.outcome'))
                ->orderByDesc('sequence')
                ->value('id');

            if (! $lastFlight) {
                continue;
            }

            $home = DB::table('race_results')->where('race_flight_id', $lastFlight)->where('outcome', 'home')->pluck('pigeon_id');

            DB::table('race_entries')
                ->where('race_id', $raceId)
                ->where('status', 'flying')
                ->whereIn('pigeon_id', $home)
                ->update(['status' => 'finished']);
        }
    }

    /**
     * Club flights clocked with arrival times: number the birds in the order they came home.
     */
    private function numberHomeOrder(): void
    {
        $flightIds = DB::table('race_flights as flight')
            ->join('races as race', 'race.id', '=', 'flight.race_id')
            ->whereIn('race.kind', ['club', 'derby'])
            ->pluck('flight.id');

        foreach ($flightIds as $flightId) {
            $home = DB::table('race_results')
                ->where('race_flight_id', $flightId)
                ->where('outcome', 'home')
                ->whereNotNull('arrival_time')
                ->orderBy('arrival_time')
                ->orderBy('id')
                ->pluck('id');

            foreach ($home->values() as $index => $id) {
                DB::table('race_results')->where('id', $id)->update(['home_order' => $index + 1]);
            }
        }
    }

    private function remapMeritSources(): void
    {
        if (! $this->sources) {
            return;
        }

        $merits = DB::table('pigeon_merits')
            ->where(fn ($query) => $query->where('source', 'like', 'olr_%')->orWhere('source', 'like', 'club_%'))
            ->get(['id', 'source']);

        foreach ($merits as $merit) {
            if (isset($this->sources[$merit->source])) {
                DB::table('pigeon_merits')->where('id', $merit->id)->update(['source' => $this->sources[$merit->source]]);
            }
        }

        // "finisher:olr_season:12" => "finisher:race:30"
        $dismissals = DB::table('merit_suggestion_dismissals')
            ->where(fn ($query) => $query->where('suggestion', 'like', '%:olr_%')->orWhere('suggestion', 'like', '%:club_%'))
            ->get(['id', 'pigeon_id', 'suggestion']);

        foreach ($dismissals as $dismissal) {
            [$type, $source] = explode(':', $dismissal->suggestion, 2) + [1 => ''];

            if (! isset($this->sources[$source])) {
                continue;
            }

            $suggestion = "{$type}:{$this->sources[$source]}";
            $taken = DB::table('merit_suggestion_dismissals')
                ->where('pigeon_id', $dismissal->pigeon_id)
                ->where('suggestion', $suggestion)
                ->exists();

            $taken
                ? DB::table('merit_suggestion_dismissals')->where('id', $dismissal->id)->delete()
                : DB::table('merit_suggestion_dismissals')->where('id', $dismissal->id)->update(['suggestion' => $suggestion]);
        }
    }
};
