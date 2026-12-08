<?php

namespace App\Services\Races;

use App\Enums\FlightOutcome;
use App\Enums\RaceEntryStatus;
use App\Enums\RaceKind;
use App\Enums\RaceType;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceResult;
use App\Services\Merits\MeritSuggester;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out what a race's results say: each bird's record, the standings, which birds to offer as missing, and what
 * needs recording. Works on races loaded with relations().
 *
 * Standings follow the race kind:
 *  - One-loft: overall position, then best place, then flights home. Places are the organizer's, of the whole field.
 *  - Derby, club and training: birds timed in more flights first, then average speed, then times first home. Only the
 *    user's own birds are recorded, so places in the club field are not used.
 * Clocked flights (home, no speed) and late birds don't count toward the average speed.
 */
class RaceSheet
{
    // Club, derby and training: a bird not home this many days after a flight is offered as missing
    public const MISSING_AFTER_DAYS = 2;

    // One-loft: a bird with no result in this many recorded flights in a row is offered as missing
    public const MISSING_AFTER_FLIGHTS = 2;

    // Flights flown longer ago than this are not asked about under "Needs you"
    public const RECENT_DAYS = 14;

    /**
     * Relations to load on a race before using this class.
     *
     * @return array<int|string, mixed>
     */
    public static function relations(): array
    {
        return [
            'organizer:id,kind,name',
            'flights.results',
            'entries' => fn ($query) => $query->orderBy('id'),
            'entries.pigeon' => fn ($query) => $query
                ->select([...Pigeon::SEARCH_COLUMNS, 'status'])
                ->with(Pigeon::SEARCH_RELATIONS),
            'winnings',
        ];
    }

    public function load(Race $race): Race
    {
        return $race->load(self::relations());
    }

    /**
     * Short flight names for column headings: the name when it is short, else "T3", "HS1", "Final", "L2", "R5",
     * or the date in a training log.
     *
     * @return array<int, string> flight id => label
     */
    public function shortLabels(Race $race): array
    {
        $counts = [];
        $labels = [];
        $finals = $race->flights->filter(fn (RaceFlight $flight) => $flight->type === RaceType::Final)->count();

        foreach ($race->flights as $flight) {
            $type = $flight->type ?? RaceType::Regular;
            $counts[$type->value] = ($counts[$type->value] ?? 0) + 1;
            $n = $counts[$type->value];

            $labels[$flight->id] = match (true) {
                mb_strlen($flight->name) <= 6 => $flight->name,
                $race->kind === RaceKind::Training && $flight->flown_on !== null => $flight->flown_on->format('M j'),
                $type === RaceType::Training => "T{$n}",
                $type === RaceType::HotSpot => "HS{$n}",
                $type === RaceType::Final => $finals > 1 ? "F{$n}" : 'Final',
                $race->kind === RaceKind::Derby => "L{$n}",
                default => "R{$n}",
            };
        }

        return $labels;
    }

    /**
     * Results recorded: at least one bird has an outcome. A flight with birds basketed but no outcomes is not.
     */
    public function recorded(RaceFlight $flight): bool
    {
        return $flight->results->contains(fn (RaceResult $result) => $result->outcome !== null);
    }

    /**
     * The first flight in order without results recorded.
     */
    public function nextFlight(Race $race): ?RaceFlight
    {
        return $race->flights->first(fn (RaceFlight $flight) => ! $this->recorded($flight));
    }

    /**
     * Each entered bird's record in this race, keyed by pigeon id.
     *
     * @return array<int, array{flown: int, home: int, late: int, not_home: int, timed: int, avg_speed: ?float, first_home: int, best: ?array{position: int, of: ?int, flight_id: int}, avg_field_pct: ?float, furthest_km: ?float, won: float}>
     */
    public function stats(Race $race): array
    {
        $won = $race->winnings->groupBy('pigeon_id')->map(fn (Collection $rows) => (float) $rows->sum('amount'));
        $results = $race->flights->mapWithKeys(fn (RaceFlight $flight) => [$flight->id => $flight->results->keyBy('pigeon_id')]);
        $stats = [];

        foreach ($race->entries as $entry) {
            $record = [
                'flown' => 0, 'home' => 0, 'late' => 0, 'not_home' => 0, 'timed' => 0, 'avg_speed' => null,
                'first_home' => 0, 'best' => null, 'avg_field_pct' => null, 'furthest_km' => null,
                'won' => (float) ($won[$entry->pigeon_id] ?? 0),
            ];
            $speeds = [];
            $shares = [];
            $bestRace = null;
            $bestAny = null;

            foreach ($race->flights as $flight) {
                $result = $results[$flight->id][$entry->pigeon_id] ?? null;

                if (! $result?->outcome) {
                    continue;
                }

                $record['flown']++;

                if ($result->outcome === FlightOutcome::Late) {
                    $record['late']++;

                    continue;
                }

                if ($result->outcome === FlightOutcome::NotHome) {
                    $record['not_home']++;

                    continue;
                }

                $record['home']++;

                if ($result->speed !== null) {
                    $speeds[] = (float) $result->speed;
                }

                if ($result->home_order === 1) {
                    $record['first_home']++;
                }

                if ($km = self::km($flight)) {
                    $record['furthest_km'] = max($record['furthest_km'] ?? 0, $km);
                }

                if ($result->position) {
                    $field = $flight->birds_released ?: $race->field_size;
                    $place = ['position' => $result->position, 'of' => $field, 'flight_id' => $flight->id];

                    if ($flight->type !== RaceType::Training && (! $bestRace || $result->position < $bestRace['position'])) {
                        $bestRace = $place;
                    }

                    if (! $bestAny || $result->position < $bestAny['position']) {
                        $bestAny = $place;
                    }

                    if ($field) {
                        $shares[] = $result->position / $field;
                    }
                }
            }

            $record['timed'] = count($speeds);
            $record['avg_speed'] = $speeds ? round(array_sum($speeds) / count($speeds), 2) : null;
            // A place in a race beats a place in a training toss
            $record['best'] = $bestRace ?? $bestAny;
            $record['avg_field_pct'] = $shares ? round(array_sum($shares) / count($shares) * 100, 1) : null;

            $stats[$entry->pigeon_id] = $record;
        }

        return $stats;
    }

    /**
     * Pigeon ids in standings order (see the class comment).
     *
     * @param  array<int, array<string, mixed>>  $stats
     * @return list<int>
     */
    public function ranked(Race $race, array $stats): array
    {
        $entries = $race->entries->keyBy('pigeon_id');
        $ids = array_keys($stats);

        usort($ids, function (int $a, int $b) use ($race, $stats, $entries) {
            $x = $stats[$a];
            $y = $stats[$b];

            if ($race->kind === RaceKind::OneLoft) {
                return [$entries[$a]->overall_position ?? PHP_INT_MAX, $x['best']['position'] ?? PHP_INT_MAX, -$x['home']]
                    <=> [$entries[$b]->overall_position ?? PHP_INT_MAX, $y['best']['position'] ?? PHP_INT_MAX, -$y['home']];
            }

            return [-$x['timed'], -($x['avg_speed'] ?? 0), -$x['first_home'], -$x['home']]
                <=> [-$y['timed'], -($y['avg_speed'] ?? 0), -$y['first_home'], -$y['home']];
        });

        return $ids;
    }

    /**
     * Counts for the race header and cards.
     *
     * @param  array<int, array<string, mixed>>  $stats
     * @return array{entered: int, in_race: int, statuses: array<string, int>, won: float, best: ?array{pigeon_id: int, position: int, of: ?int, flight_id: int}, flights: int, recorded: int}
     */
    public function summary(Race $race, array $stats): array
    {
        $statuses = array_fill_keys(RaceEntryStatus::values(), 0);

        foreach ($race->entries as $entry) {
            $statuses[$entry->status->value]++;
        }

        $best = null;

        foreach ($stats as $pigeonId => $record) {
            if ($record['best'] && (! $best || $record['best']['position'] < $best['position'])) {
                $best = ['pigeon_id' => $pigeonId, ...$record['best']];
            }
        }

        return [
            'entered' => $race->entries->count(),
            'in_race' => $statuses[RaceEntryStatus::Flying->value] + $statuses[RaceEntryStatus::Missing->value],
            'statuses' => $statuses,
            'won' => (float) $race->winnings->sum('amount'),
            'best' => $best,
            'flights' => $race->flights->count(),
            'recorded' => $race->flights->filter(fn (RaceFlight $flight) => $this->recorded($flight))->count(),
        ];
    }

    /**
     * Flying birds to offer as missing, keyed by pigeon id. Nothing is marked missing without the user confirming.
     *  - One-loft: no result in the last two recorded flights.
     *  - Club, derby, training: not home in their latest flight, flown two days ago or more.
     *
     * @return array<int, array{flight_id: int, since: ?string, reason: string}>
     */
    public function missingOffers(Race $race, ?Carbon $today = null): array
    {
        if (! $race->suggest_missing || ! $race->isActive()) {
            return [];
        }

        $today ??= Carbon::today();
        $labels = $this->shortLabels($race);
        $recorded = $race->flights->filter(fn (RaceFlight $flight) => $this->recorded($flight))->values();
        $offers = [];

        foreach ($race->entries as $entry) {
            if ($entry->status !== RaceEntryStatus::Flying || ($entry->missing_snoozed_until && $entry->missing_snoozed_until->gt($today))) {
                continue;
            }

            if ($race->kind === RaceKind::OneLoft) {
                $last = $recorded->slice(-self::MISSING_AFTER_FLIGHTS)->values();

                if ($last->count() < self::MISSING_AFTER_FLIGHTS) {
                    continue;
                }

                $missed = $last->every(function (RaceFlight $flight) use ($entry) {
                    $result = $flight->results->firstWhere('pigeon_id', $entry->pigeon_id);

                    return ! $result || $result->outcome === FlightOutcome::NotHome;
                });

                if ($missed) {
                    $offers[$entry->pigeon_id] = [
                        'flight_id' => $last->last()->id,
                        'since' => $last->first()->flown_on?->toDateString(),
                        'reason' => 'No result in '.$last->map(fn (RaceFlight $flight) => $labels[$flight->id])->join(', ', ' or '),
                    ];
                }

                continue;
            }

            $latest = null;

            foreach ($recorded as $flight) {
                $result = $flight->results->firstWhere('pigeon_id', $entry->pigeon_id);

                if ($result?->outcome) {
                    $latest = [$flight, $result];
                }
            }

            if (! $latest) {
                continue;
            }

            [$flight, $result] = $latest;

            if ($result->outcome === FlightOutcome::NotHome && $flight->flown_on && $flight->flown_on->lte($today->copy()->subDays(self::MISSING_AFTER_DAYS))) {
                $offers[$entry->pigeon_id] = [
                    'flight_id' => $flight->id,
                    'since' => $flight->flown_on->toDateString(),
                    'reason' => "Not home since {$flight->name}",
                ];
            }
        }

        return $offers;
    }

    /**
     * The bird leading the race, for cards: label and line.
     *
     * @param  array<int, array<string, mixed>>  $stats
     * @return ?array{label: string, text: string}
     */
    public function leader(Race $race, array $stats): ?array
    {
        if (! $stats) {
            return null;
        }

        $labels = $this->shortLabels($race);
        $entries = $race->entries->keyBy('pigeon_id');
        $top = $this->ranked($race, $stats)[0];
        $record = $stats[$top];
        $entry = $entries[$top];
        $bird = self::birdLabel($entry->pigeon);

        if ($race->kind === RaceKind::OneLoft) {
            $label = $race->status === 'completed' ? 'Best finish' : 'Best so far';

            if ($entry->overall_position) {
                return ['label' => $label, 'text' => "{$bird} · ".MeritSuggester::ordinal($entry->overall_position).' overall'];
            }

            if ($record['best']) {
                $best = $record['best'];
                $of = $best['of'] ? ' of '.number_format($best['of']) : '';

                return ['label' => $label, 'text' => "{$bird} · ".MeritSuggester::ordinal($best['position'])."{$of} in ".($labels[$best['flight_id']] ?? '')];
            }

            return null;
        }

        $word = strtolower($race->kind->flightWord());

        if ($record['avg_speed']) {
            return [
                'label' => $race->kind === RaceKind::Derby ? 'Leading bird' : 'Fastest on average',
                'text' => "{$bird} · ".number_format($record['avg_speed'])." m/min average over {$record['timed']} ".($record['timed'] === 1 ? $word : "{$word}s"),
            ];
        }

        if ($record['first_home']) {
            return ['label' => 'First home most often', 'text' => "{$bird} · first in {$record['first_home']} of {$record['flown']}"];
        }

        return null;
    }

    /**
     * What a race card on the hub shows.
     *
     * @return array<string, mixed>
     */
    public function card(Race $race): array
    {
        $stats = $this->stats($race);
        $summary = $this->summary($race, $stats);
        $labels = $this->shortLabels($race);
        $next = $this->nextFlight($race);
        $statuses = $summary['statuses'];
        $count = $race->flights->count();
        $nextIndex = $next ? $race->flights->search(fn (RaceFlight $flight) => $flight->is($next)) + 1 : null;
        $finished = $race->status !== 'active';

        $state = match (true) {
            $race->status === 'completed' => 'Finished',
            $race->status === 'cancelled' => 'Cancelled',
            $race->kind === RaceKind::Training => 'Ongoing',
            $count === 0 => 'No flights yet',
            $race->kind === RaceKind::OneLoft => match ($next?->type) {
                RaceType::Training => 'Trainings',
                RaceType::HotSpot => 'Hotspots',
                RaceType::Final => 'Final',
                null => 'All flights recorded',
                default => 'Races',
            },
            $next !== null => "{$race->kind->flightWord()} {$nextIndex} of {$count}",
            default => $count.' '.strtolower($race->kind->flightWord()).($count === 1 ? '' : 's').' flown',
        };

        $money = fn (float $amount) => $amount > 0 ? self::shortMoney($amount) : '—';

        $cardStats = match ($race->kind) {
            RaceKind::OneLoft => $race->status === 'completed'
                ? [[$summary['entered'], 'Entered'], [$statuses['finished'], 'Finished'], [$statuses['lost'] + $statuses['missing'], 'Lost'], [$money($summary['won']), 'Won']]
                : [[$summary['entered'], 'Entered'], [$summary['in_race'], 'Flying'], [$statuses['lost'] + $statuses['missing'], 'Lost'], [$statuses['dead'], 'Dead']],
            RaceKind::Club => [[$summary['entered'], 'In team'], [$summary['in_race'], 'Flying'], [$statuses['missing'] + $statuses['lost'], 'Missing'], [$money($summary['won']), 'Won']],
            RaceKind::Derby => [[$summary['entered'], 'Entered'], [$summary['in_race'], 'Flying'], [$statuses['missing'] + $statuses['lost'], 'Missing'], [$money($summary['won']), 'Pools won']],
            RaceKind::Training => [[$summary['entered'], 'Birds'], [$summary['recorded'], 'Tosses'], [count($this->missingOffers($race)), 'Not home'], [$money($summary['won']), 'Won']],
        };

        $cta = match (true) {
            $finished => ['label' => 'View standings', 'flight_id' => null],
            $next !== null => ['label' => 'Record '.$labels[$next->id], 'flight_id' => $next->id],
            default => ['label' => $race->kind === RaceKind::Training ? 'Record a toss' : 'Record a '.strtolower($race->kind->flightWord()), 'flight_id' => null],
        };

        return [
            'id' => $race->id,
            'kind' => $race->kind->value,
            'name' => $race->name,
            'status' => $race->status,
            'organizer' => $race->organizer?->name,
            'starts_on' => $race->starts_on?->toDateString(),
            'state' => $state,
            'steps' => $race->flights->map(fn (RaceFlight $flight) => [
                'label' => $labels[$flight->id],
                'name' => $flight->name,
                'state' => $this->recorded($flight) ? 'done' : ($next && $flight->is($next) && ! $finished ? 'due' : 'planned'),
            ])->all(),
            'stats' => array_map(fn ($stat) => ['value' => (string) $stat[0], 'label' => $stat[1]], $cardStats),
            'leader' => $this->leader($race, $stats),
            'cta' => $cta,
            // Lets the hub search find a race by the birds in it
            'search' => $race->entries->map(fn (RaceEntry $entry) => implode(' ', array_filter([
                $entry->pigeon?->name, $entry->pigeon?->ring_number, $entry->pigeon?->personal_number,
            ])))->join(' '),
        ];
    }

    /**
     * Things to update across the user's active races: birds to confirm as missing, and recent flights with no
     * results yet.
     *
     * @param  Collection<int, Race>  $races  loaded with relations()
     * @return list<array<string, mixed>>
     */
    public function needsYou(Collection $races, ?Carbon $today = null): array
    {
        $today ??= Carbon::today();
        $items = [];

        foreach ($races->filter(fn (Race $race) => $race->isActive()) as $race) {
            $labels = $this->shortLabels($race);
            $raceInfo = ['id' => $race->id, 'name' => $race->name, 'kind' => $race->kind->value];
            $entries = $race->entries->keyBy('pigeon_id');
            $offers = $this->missingOffers($race, $today);

            if ($offers) {
                $flightId = collect($offers)->countBy('flight_id')->sortDesc()->keys()->first();
                $flight = $race->flights->firstWhere('id', $flightId);

                $items[] = [
                    'type' => 'missing',
                    'race' => $raceInfo,
                    'flight' => $flight ? ['id' => $flight->id, 'name' => $flight->name, 'short' => $labels[$flight->id], 'flown_on' => $flight->flown_on?->toDateString()] : null,
                    'pigeons' => collect($offers)->map(fn ($offer, $pigeonId) => [
                        'id' => $pigeonId,
                        'label' => self::birdLabel($entries[$pigeonId]->pigeon),
                        'reason' => $offer['reason'],
                    ])->values()->all(),
                ];
            }

            $inRace = $race->entries->filter(fn (RaceEntry $entry) => $entry->status->inRace())->count();

            foreach ($race->flights as $flight) {
                $due = $flight->flown_on
                    && $flight->flown_on->lte($today)
                    && $flight->flown_on->gte($today->copy()->subDays(self::RECENT_DAYS));

                if (! $due || $this->recorded($flight)) {
                    continue;
                }

                $birds = $race->kind->basketsEachFlight() ? $flight->results->count() : $inRace;

                if ($birds === 0 && ! $race->kind->basketsEachFlight()) {
                    continue;
                }

                $items[] = [
                    'type' => 'no_results',
                    'race' => $raceInfo,
                    'flight' => ['id' => $flight->id, 'name' => $flight->name, 'short' => $labels[$flight->id], 'flown_on' => $flight->flown_on->toDateString()],
                    'birds' => $birds,
                ];
            }
        }

        return $items;
    }

    /**
     * "Blue Bar Hen · 26-04512"
     */
    public static function birdLabel(?Pigeon $pigeon): string
    {
        if (! $pigeon) {
            return 'Unknown bird';
        }

        return ($pigeon->name ?: 'Unnamed').' · '.($pigeon->ring_number ?: $pigeon->personal_number ?: "#{$pigeon->id}");
    }

    public static function km(RaceFlight $flight): ?float
    {
        $metres = $flight->distanceInMetres();

        return $metres ? round($metres / 1000, 1) : null;
    }

    /**
     * "₱4.5k", "₱800"
     */
    public static function shortMoney(float $amount): string
    {
        return $amount >= 1000
            ? '₱'.rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.').'k'
            : '₱'.number_format($amount);
    }
}
