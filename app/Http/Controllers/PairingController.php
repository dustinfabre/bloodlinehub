<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePairingRequest;
use App\Http\Requests\UpdatePairingRequest;
use App\Models\Location;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Services\Breeding\NestStage;
use App\Services\Merits\GoldenPairs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class PairingController extends Controller
{
    // The breeding board's stage chips; "needs" is every nest with something to do now
    public const BOARD_STAGES = ['needs', 'sitting', 'feeding', 'empty', 'ended'];

    /**     * Get the appropriate case-insensitive LIKE operator for the current database.
     */
    private function likeOperator(): string
    {
        return config('database.default') === 'pgsql' ? 'ilike' : 'like';
    }

    /**
     * The breeding board: every pair together, as the user walks the nest boxes. Each shows where its nest is in
     * the round (from its latest clutch) and the next thing to do, the nests that need the user first. Ended
     * pairs are under their own chip.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = Carbon::today();

        // The stage chip: nests needing the user now, sitting, feeding, empty, or the pairs that have ended
        $stage = in_array($request->query('stage'), self::BOARD_STAGES, true) ? $request->query('stage') : null;
        $status = match (true) {
            $stage === 'ended' => 'inactive',
            $stage !== null => 'active',
            in_array($request->query('status'), ['active', 'inactive'], true) => $request->query('status'),
            default => 'active',
        };

        // Pair name and search; shared by the board and the counts on the location tabs and stage chips
        $applySearch = function ($query) use ($request) {
            if ($request->filled('pair_name')) {
                $query->where('pair_name', $this->likeOperator(), '%'.$request->pair_name.'%');
            }

            // The pair's name, or the name or ring of its cock or hen
            if ($request->filled('search')) {
                $search = '%'.$request->search.'%';
                $likeOp = $this->likeOperator();
                $bird = fn ($q) => $q->where('name', $likeOp, $search)->orWhere('ring_number', $likeOp, $search);
                // Grouped so the OR stays inside the user's own pairings
                $query->where(fn ($query) => $query
                    ->where('pair_name', $likeOp, $search)
                    ->orWhereHas('sire', $bird)
                    ->orWhereHas('dam', $bird));
            }
        };
        $applyFilters = function ($query) use ($applySearch, $status) {
            $query->where('status', $status);
            $applySearch($query);
        };

        // One tab per breeding location, each with its number of pairs under the current filters
        $breedingLocations = Location::where('user_id', $user->id)
            ->where('is_breeding', true)
            ->select('id', 'name')
            ->withCount(['pairings' => $applyFilters])
            ->orderBy('name')
            ->get();
        $allCount = Pairing::where('user_id', $user->id)->where($applyFilters)->count();

        // The tab: pairs bred at one location
        $location = ctype_digit((string) $request->query('location')) ? (int) $request->query('location') : null;
        $atLocation = fn ($query) => $query
            ->where('user_id', $user->id)
            ->when($location, fn ($query) => $query->where('breeding_location_id', $location))
            ->where($applySearch);

        $pairs = Pairing::query()
            ->where($atLocation)
            ->where('status', $status)
            ->with([
                'sire:id,name,ring_number,color',
                'dam:id,name,ring_number,color',
                'breedingLocation:id,name',
                'latestClutch' => fn ($query) => $query->withCount('offspring'),
            ])
            ->withCount(['clutches', 'offspring'])
            ->orderBy('pair_name')
            ->get()
            ->map(fn (Pairing $pairing) => [$pairing, $status === 'active' ? NestStage::of($pairing, $today) : null]);

        // The chips count the pairs together at this location; the stage chip then narrows the board
        $together = $status === 'active'
            ? $pairs
            : Pairing::query()->where($atLocation)->where('status', 'active')
                ->with(['latestClutch' => fn ($query) => $query->withCount('offspring')])
                ->get()
                ->map(fn (Pairing $pairing) => [$pairing, NestStage::of($pairing, $today)]);
        $stageCounts = [
            'together' => $together->count(),
            'needs' => $together->filter(fn ($pair) => $pair[1]->task() !== null)->count(),
            'sitting' => $together->filter(fn ($pair) => $pair[1]->stage === NestStage::SITTING)->count(),
            'feeding' => $together->filter(fn ($pair) => $pair[1]->stage === NestStage::FEEDING)->count(),
            'empty' => $together->filter(fn ($pair) => $pair[1]->stage === NestStage::EMPTY)->count(),
            'ended' => Pairing::query()->where($atLocation)->where('status', 'inactive')->count(),
        ];

        $pairs = match ($stage) {
            'needs' => $pairs->filter(fn ($pair) => $pair[1]->task() !== null),
            'sitting', 'feeding', 'empty' => $pairs->filter(fn ($pair) => $pair[1]->stage === $stage),
            default => $pairs,
        };

        // Nests that need the user first (in Home's order), then the rest by stage, longest in it first
        $rank = fn (?NestStage $nest) => match ($nest?->task()) {
            'hatch' => 0,
            'ring' => 1,
            'clear' => 2,
            'wean' => 3,
            default => match ($nest?->stage) {
                NestStage::FEEDING => 4,
                NestStage::SITTING => 5,
                default => 6,
            },
        };
        $pairs = $status === 'active'
            ? $pairs->sortBy([
                fn ($a, $b) => $rank($a[1]) <=> $rank($b[1]),
                fn ($a, $b) => ($b[1]->day ?? -1) <=> ($a[1]->day ?? -1),
            ])
            : $pairs->sortByDesc(fn ($pair) => $pair[0]->ended_at?->timestamp ?? 0);

        // Only the page sizes the page offers, so one request can't pull every pairing at once. Most lofts fit
        // on one page of the board, so a quick step (which reloads it) doesn't drop pairs added by "Show more"
        $perPage = in_array($request->integer('per_page'), [10, 20, 50, 100], true) ? $request->integer('per_page') : 50;
        $page = max(1, $request->integer('page', 1));
        $onPage = $pairs->values()->forPage($page, $perPage)->values();

        // Golden Pair status of each pair on this page
        $golden = app(GoldenPairs::class)->forPairs($user->id, $onPage->map(fn ($pair) => [$pair[0]->sire_id, $pair[0]->dam_id]));

        $pairings = new LengthAwarePaginator(
            $onPage->map(fn ($pair) => $this->boardItem(
                $pair[0],
                $pair[1],
                $golden[GoldenPairs::key((int) $pair[0]->sire_id, (int) $pair[0]->dam_id)] ?? null,
            )),
            $pairs->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return Inertia::render('pairings/Index', [
            'today' => $today->toDateString(),
            'pairings' => $pairings,
            'breedingLocations' => $breedingLocations,
            'allCount' => $allCount,
            'stageCounts' => $stageCounts,
            // Each pair's latest clutch, so "Eggs laid" can be undone even once its stage chip hides the pair
            'latestClutches' => $together->mapWithKeys(fn ($pair) => [$pair[0]->id => $pair[0]->latestClutch?->id]),
            'filters' => [
                ...$request->only(['pair_name', 'search', 'per_page']),
                'status' => $status,
                'stage' => $stage,
                'location' => $location,
            ],
        ]);
    }

    /**
     * A pair on the breeding board.
     *
     * @param  array<string, mixed>|null  $golden
     * @return array<string, mixed>
     */
    private function boardItem(Pairing $pairing, ?NestStage $nest, ?array $golden): array
    {
        $bird = fn ($pigeon) => $pigeon ? [
            'id' => $pigeon->id,
            'name' => $pigeon->name,
            'ring_number' => $pigeon->ring_number,
            'color' => $pigeon->color,
        ] : null;

        return [
            'id' => $pairing->id,
            'pair_name' => $pairing->pair_name,
            'name' => $pairing->displayName(),
            'status' => $pairing->status,
            'started_at' => $pairing->started_at?->toDateString(),
            'ended_at' => $pairing->ended_at?->toDateString(),
            'sire' => $bird($pairing->sire),
            'dam' => $bird($pairing->dam),
            'breeding_location' => $pairing->breedingLocation ? [
                'id' => $pairing->breedingLocation->id,
                'name' => $pairing->breedingLocation->name,
            ] : null,
            // Clutches recorded for the pair, and youngsters entered from them
            'rounds' => (int) $pairing->clutches_count,
            'offspring_count' => (int) $pairing->offspring_count,
            'nest' => $nest ? [...$nest->toArray(), 'task' => $nest->task()] : null,
            'golden_pair' => $golden,
        ];
    }

    /**
     * Show the form for creating a new pairing.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();

        // Available sires and dams, in the standard pigeon search format (see CLAUDE.md)
        $breeders = fn (string $gender) => Pigeon::where('user_id', $user->id)
            ->where('gender', $gender)
            ->inLoft()
            ->with(Pigeon::SEARCH_RELATIONS)
            ->orderBy('name')
            ->get(Pigeon::SEARCH_COLUMNS)
            ->map->searchSummary();

        $locations = Location::where('user_id', $user->id)
            ->orderByDesc('is_breeding')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'is_breeding']);

        // The breeding location tab the pair is added from; with no tab, the only breeding location if there is one
        $breedingLocations = $locations->where('is_breeding', true);
        $locationId = $locations->firstWhere('id', $request->integer('location'))?->id
            ?? ($breedingLocations->count() === 1 ? $breedingLocations->first()->id : null);

        return Inertia::render('pairings/Create', [
            'sires' => $breeders('male'),
            'dams' => $breeders('female'),
            'locations' => $locations,
            // Pre-selected birds, e.g. from Pairing Analysis, and location
            'prefill' => [
                'sire_id' => $request->integer('sire_id') ?: null,
                'dam_id' => $request->integer('dam_id') ?: null,
                'breeding_location_id' => $locationId,
            ],
        ]);
    }

    /**
     * Store a newly created pairing.
     */
    public function store(StorePairingRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Check for previous pairings of the same pigeons to determine clutch number
        $previousPairings = Pairing::where('user_id', $user->id)
            ->where('sire_id', $request->sire_id)
            ->where('dam_id', $request->dam_id)
            ->count();

        $clutchNumber = $previousPairings + 1;

        // Create the pairing
        $pairing = Pairing::create([
            'user_id' => $user->id,
            'sire_id' => $request->sire_id,
            'dam_id' => $request->dam_id,
            'pair_name' => $request->pair_name ?? "Pair #{$clutchNumber}",
            'status' => 'active',
            'current_clutch_number' => $clutchNumber,
            'breeding_location_id' => $request->breeding_location_id ?: null,
            'started_at' => now(),
        ]);

        // Update pigeon statuses to 'breeding' and move to breeding location
        $pigeonUpdate = ['status' => 'breeding'];
        if ($request->breeding_location_id) {
            $pigeonUpdate['location_id'] = $request->breeding_location_id;
        }
        Pigeon::where('user_id', $user->id)
            ->whereIn('id', [$request->sire_id, $request->dam_id])
            ->update($pigeonUpdate);

        return redirect()->route('pairings.show', $pairing)
            ->with('success', 'Pairing created successfully.');
    }

    /**
     * Display the specified pairing.
     */
    public function show(Request $request, Pairing $pairing): Response
    {
        // Ensure user owns this pairing
        if ($pairing->user_id !== $request->user()->id) {
            abort(403);
        }

        $pairing->load([
            'sire',
            'dam',
            'breedingLocation',
            'latestClutch' => fn ($query) => $query->withCount('offspring'),
            'offspring' => function ($query) {
                $query->with('location:id,name,type')
                    ->orderBy('hatch_date', 'desc')
                    ->orderBy('created_at', 'desc');
            },
            'clutches' => function ($query) {
                $query->with(['biologicalParents.sire', 'biologicalParents.dam', 'successLocation:id,name'])
                    ->orderBy('clutch_number');
            },
            'fosterClutches' => function ($query) {
                $query->with(['pairing.sire', 'pairing.dam'])
                    ->orderBy('clutch_number');
            },
        ]);

        // Get all user's active pairings for foster selection
        $activePairings = Pairing::where('user_id', $request->user()->id)
            ->where('status', 'active')
            ->where('id', '!=', $pairing->id)
            ->with(['sire', 'dam'])
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'pair_name' => $p->pair_name,
                    'sire_name' => $p->sire->name ?? $p->sire->ring_number,
                    'dam_name' => $p->dam->name ?? $p->dam->ring_number,
                ];
            });

        // Where the nest is in the round, while the pair is together
        $nest = $pairing->isActive() ? NestStage::of($pairing) : null;

        return Inertia::render('pairings/Show', [
            'today' => Carbon::today()->toDateString(),
            'pairing' => $pairing,
            'nest' => $nest ? [...$nest->toArray(), 'task' => $nest->task()] : null,
            'goldenPair' => app(GoldenPairs::class)->forPair($request->user()->id, $pairing->sire_id, $pairing->dam_id),
            'activePairings' => $activePairings,
            'locations' => Location::where('user_id', $request->user()->id)->orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }

    /**
     * Show the form for editing the specified pairing.
     */
    public function edit(Request $request, Pairing $pairing): Response
    {
        // Ensure user owns this pairing
        if ($pairing->user_id !== $request->user()->id) {
            abort(403);
        }

        $user = $request->user();

        // Birds in the loft, plus this pair's own sire and dam even if they have since gone
        $sires = Pigeon::where('user_id', $user->id)
            ->where('gender', 'male')
            ->where(fn ($q) => $q->inLoft()->orWhere('id', $pairing->sire_id))
            ->select('id', 'name', 'ring_number', 'bloodline')
            ->orderBy('name')
            ->get();

        $dams = Pigeon::where('user_id', $user->id)
            ->where('gender', 'female')
            ->where(fn ($q) => $q->inLoft()->orWhere('id', $pairing->dam_id))
            ->select('id', 'name', 'ring_number', 'bloodline')
            ->orderBy('name')
            ->get();

        return Inertia::render('pairings/Edit', [
            'pairing' => $pairing,
            'sires' => $sires,
            'dams' => $dams,
            'locations' => Location::where('user_id', $user->id)
                ->orderByDesc('is_breeding')
                ->orderBy('name')
                ->get(['id', 'name', 'type', 'is_breeding']),
        ]);
    }

    /**
     * Update the specified pairing.
     */
    public function update(UpdatePairingRequest $request, Pairing $pairing): RedirectResponse
    {
        // Ensure user owns this pairing
        if ($pairing->user_id !== $request->user()->id) {
            abort(403);
        }

        $pairing->update($request->validated());

        // An active pair moved to another breeding location takes its sire and dam with it
        if ($pairing->isActive() && $pairing->breeding_location_id && $pairing->wasChanged('breeding_location_id')) {
            Pigeon::where('user_id', $pairing->user_id)
                ->whereIn('id', [$pairing->sire_id, $pairing->dam_id])
                ->update(['location_id' => $pairing->breeding_location_id]);
        }

        return redirect()->route('pairings.show', $pairing)
            ->with('success', 'Pairing updated successfully.');
    }

    /**
     * Remove the specified pairing.
     */
    public function destroy(Request $request, Pairing $pairing): RedirectResponse
    {
        // Ensure user owns this pairing
        if ($pairing->user_id !== $request->user()->id) {
            abort(403);
        }

        // If active, update pigeon statuses back to 'stock'
        if ($pairing->isActive()) {
            Pigeon::where('user_id', $pairing->user_id)
                ->whereIn('id', [$pairing->sire_id, $pairing->dam_id])
                ->update(['status' => 'stock']);
        }

        $pairing->delete();

        return redirect()->route('pairings.index')
            ->with('success', 'Pairing deleted successfully.');
    }

    /**
     * End an active pairing session.
     */
    public function endSession(Request $request, Pairing $pairing): RedirectResponse
    {
        // Ensure user owns this pairing
        if ($pairing->user_id !== $request->user()->id) {
            abort(403);
        }

        if (! $pairing->isActive()) {
            return back()->withErrors(['status' => 'This pairing is already inactive.']);
        }

        // End the pairing
        $pairing->end();

        // Update pigeon statuses back to 'stock'
        Pigeon::where('user_id', $pairing->user_id)
            ->whereIn('id', [$pairing->sire_id, $pairing->dam_id])
            ->update(['status' => 'stock']);

        return redirect()->route('pairings.show', $pairing)
            ->with('success', 'Pairing session ended successfully.');
    }
}
