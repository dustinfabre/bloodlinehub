<?php

namespace App\Http\Controllers;

use App\Enums\OrganizerKind;
use App\Enums\RaceEntryStatus;
use App\Enums\RaceKind;
use App\Enums\RaceType;
use App\Models\Pigeon;
use App\Models\Race;
use App\Models\RaceEntry;
use App\Models\RaceFlight;
use App\Models\RaceOrganizer;
use App\Models\RaceResult;
use App\Models\RaceWinning;
use App\Services\Merits\MeritSuggester;
use App\Services\Races\RaceEntries;
use App\Services\Races\RaceSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Races: one-loft races, club seasons, derbies and training logs, in one place.
 */
class RaceController extends Controller
{
    // Links on one race (Facebook group, results page, loft profile, ...)
    public const MAX_LINKS = 10;

    public function __construct(private RaceSheet $sheet) {}

    /**
     * The hub: every race as a card, and what needs updating.
     */
    public function index(Request $request): Response
    {
        $races = Race::where('user_id', $request->user()->id)
            ->with(RaceSheet::relations())
            ->orderByRaw("case status when 'active' then 0 else 1 end")
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();

        $kind = $request->query('kind');

        return Inertia::render('races/Index', [
            'races' => $races->map(fn (Race $race) => $this->sheet->card($race))->values(),
            'needsYou' => $this->sheet->needsYou($races),
            'kind' => in_array($kind, ['one_loft', 'club', 'derby'], true) ? $kind : 'all',
        ]);
    }

    public function create(Request $request): Response
    {
        $kind = RaceKind::tryFrom((string) $request->query('kind')) ?? RaceKind::OneLoft;

        return Inertia::render('races/Create', [
            'kinds' => RaceKind::options(),
            'kind' => $kind->value,
            'organizers' => $this->organizers($request),
            // In the standard pigeon search format (see CLAUDE.md)
            'pigeons' => RaceEntries::loftBirds($request->user()->id),
        ]);
    }

    public function store(Request $request, RaceEntries $entries): RedirectResponse
    {
        $userId = $request->user()->id;
        $kind = RaceKind::tryFrom((string) $request->input('kind'));
        $this->normalizeLinks($request);

        $validated = $request->validate([
            'kind' => ['required', Rule::enum(RaceKind::class)],
            ...$this->detailRules($request, $kind),
            'pigeon_ids' => ['nullable', 'array', 'max:1000'],
            'pigeon_ids.*' => ['integer', Rule::exists('pigeons', 'id')->where('user_id', $userId)],
            'hotspots' => ['nullable', 'integer', 'min:0', 'max:20'],
            'final' => ['boolean'],
            'laps' => ['nullable', 'array', 'max:30'],
            'laps.*.release_point' => ['nullable', 'string', 'max:255'],
            'laps.*.distance' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'distance_unit' => ['nullable', 'in:km,mi'],
        ]);

        $race = DB::transaction(function () use ($request, $validated, $kind, $entries) {
            $race = Race::create([
                ...$this->details($request, $validated, $kind),
                'user_id' => $request->user()->id,
                'kind' => $kind,
                'status' => 'active',
            ]);

            $unit = $validated['distance_unit'] ?? 'km';
            $sequence = 0;

            if ($kind === RaceKind::OneLoft) {
                for ($i = 1; $i <= (int) ($validated['hotspots'] ?? 0); $i++) {
                    $race->flights()->create(['name' => "Hotspot {$i}", 'type' => RaceType::HotSpot, 'sequence' => ++$sequence, 'distance_unit' => $unit]);
                }

                if ($validated['final'] ?? false) {
                    $race->flights()->create(['name' => 'Final', 'type' => RaceType::Final, 'sequence' => ++$sequence, 'distance_unit' => $unit]);
                }
            }

            if ($kind === RaceKind::Derby) {
                foreach (array_values($validated['laps'] ?? []) as $i => $lap) {
                    $race->flights()->create([
                        'name' => 'Lap '.($i + 1),
                        'type' => RaceType::Regular,
                        'sequence' => ++$sequence,
                        'release_point' => $lap['release_point'] ?? null,
                        'distance' => $lap['distance'] ?? null,
                        'distance_unit' => $unit,
                    ]);
                }
            }

            $entries->enter($race, array_map('intval', $validated['pigeon_ids'] ?? []));

            return $race;
        });

        return redirect()->route('races.show', $race)->with('success', "{$kind->label()} created.");
    }

    public function show(Request $request, Race $race, RaceEntries $entries): Response
    {
        $this->authorizeRace($request, $race);
        $this->sheet->load($race);

        $stats = $this->sheet->stats($race);
        $offers = $this->sheet->missingOffers($race);
        $labels = $this->sheet->shortLabels($race);
        $next = $this->sheet->nextFlight($race);

        return Inertia::render('races/Show', [
            'race' => $this->raceData($race),
            'kinds' => RaceKind::options(),
            'raceTypes' => RaceType::options(),
            'entryStatuses' => RaceEntryStatus::options(),
            'flights' => $race->flights->map(fn (RaceFlight $flight) => [
                ...$this->flightData($flight),
                'short' => $labels[$flight->id],
                'state' => $this->sheet->recorded($flight) ? 'recorded' : ($flight->results->isNotEmpty() ? 'basketed' : 'planned'),
                'basketed' => $flight->results->count(),
            ])->values(),
            'entries' => $race->entries->map(fn (RaceEntry $entry) => [
                ...$this->birdData($entry),
                'results' => $race->flights
                    ->mapWithKeys(fn (RaceFlight $flight) => [$flight->id => $flight->results->firstWhere('pigeon_id', $entry->pigeon_id)])
                    ->filter()
                    ->map(fn (RaceResult $result) => $this->resultData($result)),
                'stats' => $stats[$entry->pigeon_id],
                'missing_offer' => $offers[$entry->pigeon_id] ?? null,
            ])->values(),
            'winnings' => $race->winnings->sortBy('id')->map(fn (RaceWinning $winning) => $winning->only(['id', 'race_flight_id', 'pigeon_id', 'label', 'place', 'amount']))->values(),
            'summary' => $this->sheet->summary($race, $stats),
            'ranking' => $this->sheet->ranked($race, $stats),
            'nextFlightId' => $next?->id,
            'standings' => app(MeritSuggester::class)->season($race->id),
            // Birds in the loft not entered yet, for "Add birds". Loaded when the picker opens.
            'candidates' => Inertia::optional(fn () => $entries->candidates($race)),
        ]);
    }

    public function edit(Request $request, Race $race): Response
    {
        $this->authorizeRace($request, $race);
        $race->load('organizer:id,kind,name');

        return Inertia::render('races/Edit', [
            'race' => $this->raceData($race),
            'kinds' => RaceKind::options(),
            'organizers' => $this->organizers($request),
        ]);
    }

    public function update(Request $request, Race $race): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        // A club season, derby and training log can be turned into one another; a one-loft race stays one
        $kinds = $race->kind === RaceKind::OneLoft ? [RaceKind::OneLoft] : [RaceKind::Club, RaceKind::Derby, RaceKind::Training];
        $kind = RaceKind::tryFrom((string) $request->input('kind')) ?? $race->kind;
        $this->normalizeLinks($request);

        $validated = $request->validate([
            'kind' => ['nullable', Rule::in(array_map(fn (RaceKind $kind) => $kind->value, $kinds))],
            ...$this->detailRules($request, $kind),
            'status' => ['required', Rule::in(Race::STATUSES)],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);

        $race->update([
            ...$this->details($request, $validated, $kind),
            'kind' => $kind,
            'status' => $validated['status'],
            'ends_on' => $validated['ends_on'] ?? null,
        ]);

        return redirect()->route('races.show', $race)->with('success', 'Race updated.');
    }

    public function destroy(Request $request, Race $race): RedirectResponse
    {
        $this->authorizeRace($request, $race);

        $race->delete();

        return redirect()->route('races.index')->with('success', 'Race deleted.');
    }

    /**
     * "Record a training": a toss today in the given training log, else the latest active one (started on first use).
     */
    public function training(Request $request): RedirectResponse
    {
        $user = $request->user();
        $logs = fn () => Race::where('user_id', $user->id)->where('kind', RaceKind::Training)->where('status', 'active');

        $log = ($request->integer('race_id') ? $logs()->whereKey($request->integer('race_id'))->first() : null)
            ?? $logs()->latest('id')->first()
            ?? Race::create([
                'user_id' => $user->id,
                'kind' => RaceKind::Training,
                'name' => 'Home trainings',
                'year' => Carbon::today()->year,
                'starts_on' => Carbon::today(),
                'status' => 'active',
            ]);

        $today = Carbon::today();
        $flight = $log->flights()->create([
            'name' => 'Training '.$today->format('M j'),
            'type' => RaceType::Training,
            'flown_on' => $today,
            'sequence' => (int) $log->flights()->max('sequence') + 1,
        ]);

        return redirect()->route('races.flights.results', [$log, $flight]);
    }

    /**
     * An old OLR Races or Clubs address (/olr-races/..., /clubs/...), kept for bookmarks. A season, or any page in it,
     * opens the race it was copied into (or the hub when there is none); an OLR's or club's own page opens the
     * organizers; the rest opens the hub.
     */
    public function legacy(Request $request, ?string $path = null): RedirectResponse
    {
        $oneLoft = $request->segment(1) === 'olr-races';
        $kind = $oneLoft ? RaceKind::OneLoft : RaceKind::Club;
        $segments = array_values(array_filter(explode('/', (string) $path), 'strlen'));

        // {olr}/seasons/{season}/...
        if (($segments[1] ?? null) === 'seasons') {
            if (($segments[2] ?? null) === 'create') {
                return redirect()->route('races.create', ['kind' => $kind->value]);
            }

            $race = ctype_digit($segments[2] ?? '')
                ? Race::where('user_id', $request->user()->id)->where('legacy_key', ($oneLoft ? 'olr' : 'club')."_season:{$segments[2]}")->first()
                : null;

            return $race
                ? redirect()->route('races.show', $race)
                : redirect()->route('races.index', ['kind' => $kind->value]);
        }

        if (isset($segments[0]) && (ctype_digit($segments[0]) || $segments[0] === 'create')) {
            return redirect()->route('races.organizers.index');
        }

        return redirect()->route('races.index', ['kind' => $kind->value]);
    }

    /**
     * @return array<string, mixed>
     */
    private function detailRules(Request $request, ?RaceKind $kind): array
    {
        // A one-loft race is run by a one-loft organizer, a club season or derby by a club
        $organizer = Rule::exists('race_organizers', 'id')->where('user_id', $request->user()->id);

        if ($organizerKind = $kind?->organizerKind()) {
            $organizer->where('kind', $organizerKind->value);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'race_organizer_id' => ['nullable', 'integer', $organizer],
            'organizer_name' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'field_size' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'entry_fee' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'suggest_missing' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'links' => ['nullable', 'array', 'max:'.self::MAX_LINKS],
            'links.*.label' => ['nullable', 'string', 'max:60'],
            'links.*.url' => ['required', 'string', 'max:2048', 'url:http,https'],
        ];
    }

    /**
     * Links as typed: rows left empty are dropped, a bare address gets https:// ("facebook.com/groups/x").
     */
    private function normalizeLinks(Request $request): void
    {
        if (! is_array($links = $request->input('links'))) {
            return;
        }

        $request->merge(['links' => collect($links)
            ->map(fn ($link) => is_array($link) ? [
                'label' => trim((string) ($link['label'] ?? '')) ?: null,
                'url' => self::withScheme($link['url'] ?? null),
            ] : $link)
            ->reject(fn ($link) => is_array($link) && $link['label'] === null && $link['url'] === null)
            ->values()
            ->all()]);
    }

    /**
     * Race columns from the validated details; a new organizer name adds the organizer.
     *
     * @return array<string, mixed>
     */
    private function details(Request $request, array $validated, ?RaceKind $kind): array
    {
        $organizerId = $validated['race_organizer_id'] ?? null;
        $name = trim((string) ($validated['organizer_name'] ?? ''));

        if (! $organizerId && $name !== '') {
            $organizerKind = $kind?->organizerKind() ?? OrganizerKind::Club;
            $organizerId = RaceOrganizer::firstOrCreate(
                ['user_id' => $request->user()->id, 'kind' => $organizerKind, 'name' => $name],
            )->id;
        }

        $startsOn = $validated['starts_on'] ?? null;

        return [
            'race_organizer_id' => $organizerId,
            'name' => $validated['name'],
            'starts_on' => $startsOn,
            'year' => $startsOn ? Carbon::parse($startsOn)->year : Carbon::today()->year,
            'field_size' => $validated['field_size'] ?? null,
            'entry_fee' => $validated['entry_fee'] ?? null,
            'suggest_missing' => $validated['suggest_missing'] ?? true,
            'notes' => $validated['notes'] ?? null,
            'links' => array_map(
                fn (array $link) => ['label' => $link['label'] ?? null, 'url' => $link['url']],
                $validated['links'] ?? [],
            ) ?: null,
        ];
    }

    /**
     * @return list<array{id: int, kind: string, name: string}>
     */
    private function organizers(Request $request): array
    {
        return RaceOrganizer::where('user_id', $request->user()->id)
            ->orderBy('name')
            ->get(['id', 'kind', 'name'])
            ->map(fn (RaceOrganizer $organizer) => ['id' => $organizer->id, 'kind' => $organizer->kind->value, 'name' => $organizer->name])
            ->all();
    }

    private function authorizeRace(Request $request, Race $race): void
    {
        abort_if($race->user_id !== $request->user()->id, 403);
    }

    /**
     * @return array<string, mixed>
     */
    public static function raceData(Race $race): array
    {
        return [
            ...$race->only(['id', 'kind', 'name', 'year', 'status', 'field_size', 'entry_fee', 'suggest_missing', 'notes', 'race_organizer_id']),
            'starts_on' => $race->starts_on?->toDateString(),
            'ends_on' => $race->ends_on?->toDateString(),
            'links' => $race->links ?? [],
            'organizer' => $race->organizer ? ['id' => $race->organizer->id, 'kind' => $race->organizer->kind->value, 'name' => $race->organizer->name] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function flightData(RaceFlight $flight): array
    {
        return [
            ...$flight->only(['id', 'sequence', 'type', 'name', 'release_point', 'distance', 'distance_unit', 'birds_released', 'weather', 'wind', 'notes']),
            'flown_on' => $flight->flown_on?->toDateString(),
            'release_time' => $flight->release_time ? substr((string) $flight->release_time, 0, 8) : null,
        ];
    }

    /**
     * A bird in a race: the standard pigeon search details (see CLAUDE.md), its loft status and its race entry.
     *
     * @return array<string, mixed>
     */
    public static function birdData(RaceEntry $entry): array
    {
        return [
            ...$entry->pigeon->searchSummary(),
            'status' => $entry->pigeon->status,
            'entry' => [
                ...$entry->only(['entry_number', 'status', 'status_note', 'overall_position', 'notes']),
                'status_on' => $entry->status_on?->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function resultData(RaceResult $result): array
    {
        return [
            ...$result->only(['outcome', 'position', 'home_order', 'notes']),
            'arrival_time' => $result->arrival_time ? substr((string) $result->arrival_time, 0, 8) : null,
            'arrived_on' => $result->arrived_on?->toDateString(),
            'speed' => $result->speed !== null ? (float) $result->speed : null,
        ];
    }
}
