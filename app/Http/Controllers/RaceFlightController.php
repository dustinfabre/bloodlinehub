<?php

namespace App\Http\Controllers;

use App\Enums\FlightOutcome;
use App\Enums\RaceEntryStatus;
use App\Enums\RaceKind;
use App\Enums\RaceType;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceWinning;
use App\Services\Races\RaceEntries;
use App\Services\Races\RaceSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A race's flights (trainings, races, hotspots, finals, laps) and recording their results.
 */
class RaceFlightController extends Controller
{
    private const TIME = 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

    public function __construct(private RaceSheet $sheet) {}

    public function store(Request $request, Race $race): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        $validated = $request->validate($this->rules());

        $flight = $race->flights()->create([
            ...$this->flightColumns($validated),
            'sequence' => (int) RaceFlight::where('race_id', $race->id)->max('sequence') + 1,
        ]);

        // Club races and tosses start with picking the birds basketed
        if ($race->kind->basketsEachFlight()) {
            return redirect()->route('races.flights.results', [$race, $flight]);
        }

        return back()->with('success', "{$race->kind->flightWord()} added.");
    }

    public function update(Request $request, Race $race, RaceFlight $flight): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        $flight->update($this->flightColumns($request->validate($this->rules())));

        return back()->with('success', "{$race->kind->flightWord()} updated.");
    }

    public function destroy(Request $request, Race $race, RaceFlight $flight): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        $flight->delete();

        return redirect()->route('races.show', $race)->with('success', "{$race->kind->flightWord()} deleted.");
    }

    /**
     * Record a flight's results: who was basketed, who came home in what order, at what time or speed.
     */
    public function results(Request $request, Race $race, RaceFlight $flight, RaceEntries $entries): Response
    {
        $this->authorizeRace($request, $race);
        $this->sheet->load($race);

        $flight = $race->flights->firstWhere('id', $flight->id);
        $results = $flight->results->keyBy('pigeon_id');
        $labels = $this->sheet->shortLabels($race);

        // Birds still in the race, and any bird already in this flight's results
        $birds = $race->entries
            ->filter(fn (RaceEntry $entry) => $entry->status->inRace() || $results->has($entry->pigeon_id))
            ->map(fn (RaceEntry $entry) => [
                ...RaceController::birdData($entry),
                'result' => $results->has($entry->pigeon_id) ? RaceController::resultData($results[$entry->pigeon_id]) : null,
            ])
            ->values();

        // The birds basketed last time, offered again for a new club race or toss
        $previous = $race->flights
            ->takeUntil(fn (RaceFlight $other) => $other->id === $flight->id)
            ->filter(fn (RaceFlight $other) => $other->results->isNotEmpty())
            ->last();

        return Inertia::render('races/Record', [
            'race' => RaceController::raceData($race),
            'kind' => collect(RaceKind::options())->firstWhere('value', $race->kind->value),
            'raceTypes' => RaceType::options(),
            'flight' => [...RaceController::flightData($flight), 'short' => $labels[$flight->id]],
            'birds' => $birds,
            'lastBasket' => $previous?->results->pluck('pigeon_id')->values() ?? [],
            'winnings' => $race->winnings
                ->where('race_flight_id', $flight->id)
                ->sortBy('id')
                ->map(fn (RaceWinning $winning) => $winning->only(['id', 'race_flight_id', 'pigeon_id', 'label', 'place', 'amount']))
                ->values(),
            'missingAfterDays' => RaceSheet::MISSING_AFTER_DAYS,
            // Birds in the loft not entered yet, to add to a club team or training log while basketing. Loaded when
            // the picker opens.
            'candidates' => Inertia::optional(fn () => $entries->candidates($race)),
        ]);
    }

    /**
     * Save the flight's results. With "final", basketed birds given no result are saved as Not home; without it
     * (saving the basket, or results so far) they stay basketed.
     */
    public function saveResults(Request $request, Race $race, RaceFlight $flight, RaceEntries $entries): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        $validated = $request->validate([
            'flown_on' => ['nullable', 'date'],
            'release_point' => ['nullable', 'string', 'max:255'],
            'distance' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'distance_unit' => ['nullable', 'in:km,mi'],
            'release_time' => ['nullable', self::TIME],
            'birds_released' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'final' => ['boolean'],
            'birds' => ['present', 'array', 'max:1000'],
            'birds.*.pigeon_id' => ['required', 'integer', 'distinct'],
            'birds.*.outcome' => ['nullable', Rule::enum(FlightOutcome::class)],
            'birds.*.position' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'birds.*.home_order' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'birds.*.arrival_time' => ['nullable', self::TIME],
            'birds.*.arrived_on' => ['nullable', 'date'],
            'birds.*.speed' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'birds.*.notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $entered = $race->entries()->pluck('pigeon_id')->flip();
        $birds = collect($validated['birds']);

        if ($birds->contains(fn ($bird) => ! isset($entered[$bird['pigeon_id']]))) {
            throw ValidationException::withMessages(['birds' => 'Only birds entered in this race can be in its results.']);
        }

        $final = (bool) ($validated['final'] ?? false);

        DB::transaction(function () use ($flight, $validated, $birds, $final) {
            // Release details sent (even empty) replace the flight's; details not sent stay as they are
            $release = collect($validated)->only(['flown_on', 'release_point', 'distance', 'release_time', 'birds_released'])->all();

            if (array_key_exists('release_time', $release)) {
                $release['release_time'] = $release['release_time'] !== null ? self::seconds($release['release_time']) : null;
            }

            $flight->update([
                ...$release,
                'distance_unit' => $validated['distance_unit'] ?? $flight->distance_unit,
            ]);

            // Birds taken out of the basket
            $flight->results()->whereNotIn('pigeon_id', $birds->pluck('pigeon_id'))->delete();

            $rows = $birds->map(fn (array $bird) => $this->resultColumns($flight, $bird, $final));

            // Birds home in race time are numbered in the order they came home: as given (tapped in order), else by
            // arrival time when every one of them has one
            $home = $rows->filter(fn ($row) => $row['outcome'] === FlightOutcome::Home->value);

            if ($home->isNotEmpty() && $home->every(fn ($row) => $row['home_order'] === null && $row['arrival_time'] !== null)) {
                $order = $home->sortBy('arrival_time')->keys()->values()->flip();
                $rows = $rows->map(fn ($row, $key) => isset($order[$key]) ? [...$row, 'home_order' => $order[$key] + 1] : $row);
            }

            foreach ($rows as $row) {
                $flight->results()->updateOrCreate(['pigeon_id' => $row['pigeon_id']], $row);
            }
        });

        // A missing bird that came home is flying again
        $back = $birds
            ->filter(fn ($bird) => in_array($bird['outcome'] ?? null, [FlightOutcome::Home->value, FlightOutcome::Late->value], true))
            ->pluck('pigeon_id');

        if ($back->isNotEmpty()) {
            $returned = $race->entries()->whereIn('pigeon_id', $back)->where('status', RaceEntryStatus::Missing)->with('pigeon')->get();
            $entries->setStatus($returned, RaceEntryStatus::Flying, null, 'Came back');
        }

        if (! $final) {
            return back()->with('success', $birds->isEmpty() ? 'Saved.' : 'Saved. Record the results when the birds are home.');
        }

        return redirect()->route('races.show', $race)->with('success', 'Results saved.');
    }

    /**
     * @return array<string, mixed>
     */
    private function resultColumns(RaceFlight $flight, array $bird, bool $final): array
    {
        $outcome = $bird['outcome'] ?? null;

        if ($outcome === null && $final) {
            $outcome = FlightOutcome::NotHome->value;
        }

        $row = [
            'pigeon_id' => (int) $bird['pigeon_id'],
            'outcome' => $outcome,
            'position' => null,
            'home_order' => null,
            'arrival_time' => null,
            'arrived_on' => null,
            'speed' => null,
            'notes' => $bird['notes'] ?? null,
        ];

        if ($outcome === FlightOutcome::Late->value) {
            return [
                ...$row,
                'arrival_time' => isset($bird['arrival_time']) ? self::seconds($bird['arrival_time']) : null,
                'arrived_on' => $bird['arrived_on'] ?? null,
            ];
        }

        if ($outcome !== FlightOutcome::Home->value) {
            return $row;
        }

        $arrival = isset($bird['arrival_time']) ? self::seconds($bird['arrival_time']) : null;
        $speed = $bird['speed'] ?? null;

        if ($speed === null && $arrival !== null) {
            $speed = $this->speed($flight, $arrival);
        }

        return [
            ...$row,
            'position' => $bird['position'] ?? null,
            'home_order' => $bird['home_order'] ?? null,
            'arrival_time' => $arrival,
            'speed' => $speed !== null ? round((float) $speed, 4) : null,
        ];
    }

    /**
     * Metres per minute from the release, when the flight's distance and release time are known.
     */
    private function speed(RaceFlight $flight, string $arrival): ?float
    {
        $metres = $flight->distanceInMetres();

        if (! $metres || ! $flight->release_time) {
            return null;
        }

        $minutes = (Carbon::createFromFormat('H:i:s', $arrival)->getTimestamp()
            - Carbon::createFromFormat('H:i:s', self::seconds((string) $flight->release_time))->getTimestamp()) / 60;

        return $minutes > 0 ? $metres / $minutes : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(RaceType::class)],
            'flown_on' => ['nullable', 'date'],
            'release_point' => ['nullable', 'string', 'max:255'],
            'distance' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'distance_unit' => ['nullable', 'in:km,mi'],
            'release_time' => ['nullable', self::TIME],
            'birds_released' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'weather' => ['nullable', 'string', 'max:255'],
            'wind' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function flightColumns(array $validated): array
    {
        return [
            ...$validated,
            'distance_unit' => $validated['distance_unit'] ?? 'km',
            'release_time' => isset($validated['release_time']) ? self::seconds($validated['release_time']) : null,
        ];
    }

    /**
     * "06:30" => "06:30:00"
     */
    private static function seconds(string $time): string
    {
        return strlen($time) === 5 ? "{$time}:00" : substr($time, 0, 8);
    }

    private function authorizeRace(Request $request, Race $race): void
    {
        abort_if($race->user_id !== $request->user()->id, 403);
    }
}
