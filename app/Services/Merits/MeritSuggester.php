<?php

namespace App\Services\Merits;

use App\Enums\FlightOutcome;
use App\Enums\MeritLevel;
use App\Enums\MeritType;
use App\Enums\RaceKind;
use App\Enums\RaceType;
use App\Models\Pigeon;
use App\Models\PigeonMerit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Suggests merits from what the loft already records: race results (one-loft races, club seasons and derbies) and
 * the merits of a bird's offspring. Nothing is added automatically; the breeder adds or dismisses each suggestion.
 *
 * Rules (the same for every loft):
 *  - Race Winner: 1st in a regular race.
 *  - Final Race Winner / Hot Spot Winner: top 10 in a flight marked as the final / a hot spot.
 *  - Prize Winner: in the top 20% of the birds released (from the flight, or else the race's field), once per race.
 *  - Overall Winner: overall position 1–10 recorded on the race entry.
 *  - Superset Winner: home in race time in every lap of a completed race (two laps or more).
 *  - Finisher: home in race time in some laps of a completed race, but not all.
 *  - Breeder of Winners: two or more children or grandchildren hold a winning merit.
 * Training tosses never count, and neither do late birds. The merit level follows the race kind (OLR, Club, Derby).
 * Suggestions point at their race ("race:12") or flight ("flight:40").
 */
class MeritSuggester
{
    public const TOP_PLACES = 10;

    public const PRIZE_SHARE = 0.2;

    public const MIN_LAPS = 2;

    public const BREEDER_MIN_WINNERS = 2;

    /**
     * Open suggestions for these loft birds (already checked to belong to $userId), keyed by pigeon id.
     *
     * @param  array<int, int>  $pigeonIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function forPigeons(int $userId, array $pigeonIds): array
    {
        $pigeonIds = array_values(array_unique(array_map('intval', $pigeonIds)));

        if (! $pigeonIds) {
            return [];
        }

        $found = [];

        $sources = [
            $this->racing($pigeonIds)['suggestions'],
            $this->breeding($userId, $pigeonIds),
        ];

        foreach ($sources as $suggestions) {
            foreach ($suggestions as $pigeonId => $list) {
                $found[$pigeonId] = [...$found[$pigeonId] ?? [], ...$list];
            }
        }

        return $this->open($found);
    }

    /**
     * One race's standings: laps home, best position and overall position for each entry, with its open
     * suggestions from this race.
     *
     * @return array<int, array{laps: int, clocked: int, best: ?int, overall_position: ?int, suggestions: list<array<string, mixed>>}>
     */
    public function season(int $raceId): array
    {
        $entries = $this->ownersRows(DB::table('race_entries as entry')->join('races as race', 'race.id', '=', 'entry.race_id'), 'entry')
            ->where('entry.race_id', $raceId)
            ->pluck('entry.overall_position', 'entry.pigeon_id');

        if ($entries->isEmpty()) {
            return [];
        }

        $racing = $this->racing($entries->keys()->map(fn ($id) => (int) $id)->all(), $raceId);
        $open = $this->open($racing['suggestions']);
        $laps = $racing['laps'][$raceId] ?? 0;

        return $entries->mapWithKeys(function ($overall, $pigeonId) use ($racing, $open, $laps, $raceId) {
            $stats = $racing['stats'][$pigeonId][$raceId] ?? ['clocked' => 0, 'best' => null];

            return [(int) $pigeonId => [
                'laps' => $laps,
                'clocked' => $stats['clocked'],
                'best' => $stats['best'],
                'overall_position' => $overall !== null ? (int) $overall : null,
                'suggestions' => $open[$pigeonId] ?? [],
            ]];
        })->all();
    }

    /**
     * Suggestions from race results, plus per-race stats.
     *
     * @param  list<int>  $pigeonIds
     * @return array{suggestions: array<int, list<array>>, stats: array<int, array<int, array{clocked: int, best: ?int}>>, laps: array<int, int>}
     */
    private function racing(array $pigeonIds, ?int $raceId = null): array
    {
        $rows = $this->ownersRows(
            DB::table('race_results as result')
                ->join('race_flights as flight', 'flight.id', '=', 'result.race_flight_id')
                ->join('races as race', 'race.id', '=', 'flight.race_id'),
            'result',
        )
            ->whereIn('result.pigeon_id', $pigeonIds)
            ->where('race.status', '!=', 'cancelled')
            ->when($raceId, fn ($query) => $query->where('race.id', $raceId))
            ->orderByRaw('flight.flown_on is null')
            ->orderBy('flight.flown_on')
            ->orderBy('flight.sequence')
            ->orderBy('flight.id')
            ->get([
                'result.pigeon_id', 'result.position', 'result.outcome',
                'flight.id as flight_id', 'flight.name as flight_name', 'flight.release_point', 'flight.type', 'flight.birds_released',
                'race.id as race_id', 'race.name as race_name', 'race.kind', 'race.year', 'race.status as race_status', 'race.field_size',
            ]);

        $overall = $this->ownersRows(DB::table('race_entries as entry')->join('races as race', 'race.id', '=', 'entry.race_id'), 'entry')
            ->whereIn('entry.pigeon_id', $pigeonIds)
            ->whereNotNull('entry.overall_position')
            ->where('race.status', '!=', 'cancelled')
            ->when($raceId, fn ($query) => $query->where('race.id', $raceId))
            ->get(['entry.pigeon_id', 'entry.overall_position', 'race.id as race_id', 'race.name as race_name', 'race.kind', 'race.year']);

        $laps = $this->laps($rows->pluck('race_id')->merge($raceId ? [$raceId] : [])->unique()->all());

        $suggestions = [];
        $stats = [];

        foreach ($rows->groupBy('pigeon_id') as $pigeonId => $pigeonRows) {
            $pigeonId = (int) $pigeonId;

            foreach ($pigeonRows->groupBy('race_id') as $raceKey => $raceRows) {
                $race = $raceRows->first();
                $level = (RaceKind::tryFrom((string) $race->kind) ?? RaceKind::Club)->meritLevel();
                $year = (int) $race->year ?: null;
                $prizes = [];
                $clockedLaps = [];
                $best = null;

                foreach ($raceRows as $row) {
                    $type = RaceType::tryFrom((string) $row->type) ?? RaceType::Regular;

                    if (! $type->countsForMerits() || ! self::clocked($row)) {
                        continue;
                    }

                    $clockedLaps[$row->flight_id] = true;
                    $position = $row->position !== null ? (int) $row->position : null;

                    if ($position === null) {
                        continue;
                    }

                    $field = $row->birds_released ?: $row->field_size;
                    $best = $best === null ? $position : min($best, $position);
                    $place = self::place($position, $field);
                    $flight = self::flightLabel($row, $type);
                    $source = "flight:{$row->flight_id}";

                    $flightMerit = match (true) {
                        $type === RaceType::Final && $position <= self::TOP_PLACES => [MeritType::FinalRaceWinner, "{$place} in the final"],
                        $type === RaceType::HotSpot && $position <= self::TOP_PLACES => [MeritType::HotSpotWinner, "{$place} in the hot spot"],
                        $type === RaceType::Regular && $position === 1 => [MeritType::RaceWinner, $place],
                        default => null,
                    };

                    if ($flightMerit) {
                        [$meritType, $what] = $flightMerit;
                        $suggestions[$pigeonId][] = $this->suggestion(
                            $pigeonId, $meritType, $level, $year,
                            "{$what} · {$flight} · {$race->race_name}",
                            $source,
                            ucfirst("{$what}, {$flight}"),
                        );

                        continue;
                    }

                    if ($field && $position <= (int) ceil($field * self::PRIZE_SHARE)) {
                        $prizes[] = "{$flight} ({$place})";
                    }
                }

                $stats[$pigeonId][(int) $raceKey] = ['clocked' => count($clockedLaps), 'best' => $best];

                if ($prizes) {
                    $times = count($prizes) === 1 ? 'once' : count($prizes).'×';
                    $suggestions[$pigeonId][] = $this->suggestion(
                        $pigeonId, MeritType::PrizeWinner, $level, $year,
                        "In the prizes {$times} · {$race->race_name}",
                        "race:{$race->race_id}",
                        'Top 20% in '.implode(', ', $prizes),
                    );
                }

                // A series is only judged once the race is over
                $total = $laps[(int) $raceKey] ?? 0;
                $clocked = count($clockedLaps);

                if ($race->race_status === 'completed' && $total >= self::MIN_LAPS && $clocked > 0) {
                    $superset = $clocked >= $total;
                    $suggestions[$pigeonId][] = $this->suggestion(
                        $pigeonId, $superset ? MeritType::Superset : MeritType::Finisher, $level, $year,
                        "Clocked {$clocked}/{$total} laps · {$race->race_name}",
                        "race:{$race->race_id}",
                        $superset ? "Clocked in all {$total} laps" : "Clocked in {$clocked} of {$total} laps",
                    );
                }
            }
        }

        foreach ($overall as $row) {
            $position = (int) $row->overall_position;

            if ($position < 1 || $position > self::TOP_PLACES) {
                continue;
            }

            $place = self::ordinal($position);
            $level = (RaceKind::tryFrom((string) $row->kind) ?? RaceKind::Club)->meritLevel();
            $suggestions[(int) $row->pigeon_id][] = $this->suggestion(
                (int) $row->pigeon_id, MeritType::OverallWinner, $level, (int) $row->year ?: null,
                "{$place} overall · {$row->race_name}",
                "race:{$row->race_id}",
                "{$place} in the overall standings",
            );
        }

        return ['suggestions' => $suggestions, 'stats' => $stats, 'laps' => $laps];
    }

    /**
     * Laps per race: flights that count for merits and have results recorded (flights not flown yet, or only
     * basketed, don't count).
     *
     * @param  array<int, int>  $raceIds
     * @return array<int, int>
     */
    private function laps(array $raceIds): array
    {
        if (! $raceIds) {
            return [];
        }

        return DB::table('race_flights as flight')
            ->join('races as race', 'race.id', '=', 'flight.race_id')
            ->whereIn('flight.race_id', $raceIds)
            ->where('flight.type', '!=', RaceType::Training->value)
            ->whereExists(fn ($query) => $query
                ->select(DB::raw(1))
                ->from('race_results as result')
                ->join('pigeons as bird', 'bird.id', '=', 'result.pigeon_id')
                ->whereColumn('result.race_flight_id', 'flight.id')
                ->whereNotNull('result.outcome')
                ->whereColumn('bird.user_id', 'race.user_id'))
            ->groupBy('flight.race_id')
            ->selectRaw('flight.race_id as race_id, count(*) as laps')
            ->pluck('laps', 'race_id')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * Limit race rows (entries or results, aliased $alias, joined to "race") to birds owned by the race's owner.
     */
    private function ownersRows(\Illuminate\Database\Query\Builder $query, string $alias): \Illuminate\Database\Query\Builder
    {
        return $query
            ->join('pigeons as bird', 'bird.id', '=', "{$alias}.pigeon_id")
            ->whereColumn('bird.user_id', 'race.user_id');
    }

    /**
     * Breeder of Winners: two or more children or grandchildren in the loft hold a winning merit.
     *
     * @param  list<int>  $pigeonIds
     * @return array<int, list<array>>
     */
    private function breeding(int $userId, array $pigeonIds): array
    {
        $children = $this->childrenOf($userId, $pigeonIds);
        $grandchildren = $this->childrenOf($userId, $children->pluck('id')->all());

        $winners = PigeonMerit::query()
            ->whereIn('pigeon_id', $children->pluck('id')->merge($grandchildren->pluck('id'))->unique())
            ->whereIn('type', array_map(fn (MeritType $type) => $type->value, MeritType::winners()))
            ->distinct()
            ->pluck('pigeon_id')
            ->flip();

        $suggestions = [];

        foreach ($pigeonIds as $pigeonId) {
            $ownChildren = $children->filter(fn ($child) => (int) $child->sire_id === $pigeonId || (int) $child->dam_id === $pigeonId);
            $childIds = $ownChildren->pluck('id')->flip();
            $ownGrandchildren = $grandchildren
                ->filter(fn ($grandchild) => isset($childIds[$grandchild->sire_id]) || isset($childIds[$grandchild->dam_id]))
                ->reject(fn ($grandchild) => isset($childIds[$grandchild->id]));

            $winningChildren = $ownChildren->filter(fn ($child) => isset($winners[$child->id]))->count();
            $winningGrandchildren = $ownGrandchildren->filter(fn ($grandchild) => isset($winners[$grandchild->id]))->count();

            if ($winningChildren + $winningGrandchildren < self::BREEDER_MIN_WINNERS) {
                continue;
            }

            $detail = implode(', ', array_filter([
                $winningChildren ? 'Parent of '.$winningChildren.' '.Str::plural('winner', $winningChildren) : null,
                $winningGrandchildren ? ($winningChildren ? 'grandparent of ' : 'Grandparent of ').$winningGrandchildren.' '.Str::plural('winner', $winningGrandchildren) : null,
            ]));

            $suggestions[$pigeonId][] = $this->suggestion(
                $pigeonId, MeritType::BreederOfWinners, null, null, $detail, 'offspring', $detail,
            );
        }

        return $suggestions;
    }

    /**
     * @param  array<int, int>  $parentIds
     * @return Collection<int, Pigeon>
     */
    private function childrenOf(int $userId, array $parentIds): Collection
    {
        if (! $parentIds) {
            return collect();
        }

        return Pigeon::query()
            ->where('user_id', $userId)
            ->where(fn ($query) => $query->whereIn('sire_id', $parentIds)->orWhereIn('dam_id', $parentIds))
            ->get(['id', 'sire_id', 'dam_id']);
    }

    /**
     * Drop suggestions the bird already holds or the breeder dismissed, and sort the rest by significance.
     *
     * @param  array<int, list<array>>  $found
     * @return array<int, list<array>>
     */
    private function open(array $found): array
    {
        $found = array_filter($found);

        if (! $found) {
            return [];
        }

        $ids = array_keys($found);
        $merits = PigeonMerit::whereIn('pigeon_id', $ids)->get(['pigeon_id', 'type', 'level', 'year', 'source'])->groupBy('pigeon_id');
        $dismissed = DB::table('merit_suggestion_dismissals')
            ->whereIn('pigeon_id', $ids)
            ->get(['pigeon_id', 'suggestion'])
            ->groupBy('pigeon_id')
            ->map(fn ($rows) => $rows->pluck('suggestion')->flip());

        $open = [];

        foreach ($found as $pigeonId => $list) {
            $held = $merits->get($pigeonId, collect());
            $skip = $dismissed->get($pigeonId, collect());
            $seen = [];

            foreach ($list as $suggestion) {
                if (isset($seen[$suggestion['key']]) || $skip->has($suggestion['suggestion'])) {
                    continue;
                }
                $seen[$suggestion['key']] = true;

                $merit = $suggestion['merit'];
                $alreadyHeld = $held->contains(fn (PigeonMerit $existing) => $existing->type->value === $merit['type'] && (
                    $existing->source === $suggestion['source']
                    // Entered by hand before suggestions existed: same merit, level and year
                    || ($existing->source === null && $existing->level?->value === $merit['level'] && $existing->year === $merit['year'])
                    // A bird is a Breeder of Winners once, however many winners it has
                    || $existing->type === MeritType::BreederOfWinners
                ));

                if (! $alreadyHeld) {
                    $open[$pigeonId][] = $suggestion;
                }
            }

            if (isset($open[$pigeonId])) {
                usort($open[$pigeonId], fn ($a, $b) => [MeritType::from($b['merit']['type'])->weight(), $b['merit']['year'] ?? 0]
                    <=> [MeritType::from($a['merit']['type'])->weight(), $a['merit']['year'] ?? 0]);
            }
        }

        return $open;
    }

    private function suggestion(int $pigeonId, MeritType $type, ?MeritLevel $level, ?int $year, string $detail, string $source, string $reason): array
    {
        $suggestion = $type->value.':'.$source;

        return [
            'key' => $pigeonId.':'.$suggestion,
            'suggestion' => $suggestion,
            'pigeon_id' => $pigeonId,
            'source' => $source,
            'reason' => $reason,
            'merit' => PigeonMerit::summarize($type, $level, $year, Str::limit($detail, 250)),
        ];
    }

    /**
     * Home in race time. Basketed birds with no result yet, late birds and birds not home don't count.
     */
    public static function clocked(object $row): bool
    {
        return $row->outcome === FlightOutcome::Home->value;
    }

    /**
     * "Lap 3, Tarlac". A flight simply named after its type ("Final", "Hot Spot") is left to the merit's own wording.
     */
    private static function flightLabel(object $row, RaceType $type): string
    {
        $name = strtolower(str_replace('-', ' ', $row->flight_name));
        $point = $row->release_point && ! str_contains($name, strtolower($row->release_point))
            ? $row->release_point
            : null;
        $namedForType = ($type === RaceType::Final && str_contains($name, 'final'))
            || ($type === RaceType::HotSpot && (str_contains($name, 'hot spot') || str_contains($name, 'hotspot')));

        return implode(', ', array_filter([$namedForType && $point ? null : $row->flight_name, $point]));
    }

    private static function place(int $position, mixed $birdsReleased): string
    {
        return self::ordinal($position).($birdsReleased ? ' of '.number_format((int) $birdsReleased) : '');
    }

    public static function ordinal(int $number): string
    {
        $suffix = in_array($number % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$number % 10] ?? 'th');

        return $number.$suffix;
    }
}
