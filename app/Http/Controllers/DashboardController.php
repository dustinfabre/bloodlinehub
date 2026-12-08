<?php

namespace App\Http\Controllers;

use App\Models\LoftCheck;
use App\Models\Pairing;
use App\Models\Pigeon;
use App\Models\Race;
use App\Services\Breeding\NestStage;
use App\Services\Races\RaceSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Home: what the loft needs today, what is in it, where the breeding season stands, and the last count.
 */
class DashboardController extends Controller
{
    // A bird that went missing this recently still shows on Home
    private const MISSING_RECENT_DAYS = 14;

    public function __construct(private RaceSheet $sheet) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = Carbon::today();

        $pairings = Pairing::where('user_id', $user->id)
            ->active()
            ->with([
                'sire:id,name,ring_number',
                'dam:id,name,ring_number',
                'latestClutch' => fn ($query) => $query->withCount('offspring'),
            ])
            ->get();
        $nests = $pairings->map(fn (Pairing $pairing) => [$pairing, NestStage::of($pairing, $today)]);

        $byStatus = Pigeon::where('user_id', $user->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $byGender = Pigeon::where('user_id', $user->id)
            ->inLoft()
            ->selectRaw("coalesce(nullif(gender, ''), 'none') as sex, count(*) as total")
            ->groupBy('sex')
            ->pluck('total', 'sex')
            ->map(fn ($total) => (int) $total);

        $lastCheck = LoftCheck::where('user_id', $user->id)->latest()->latest('id')->first();

        return Inertia::render('Dashboard', [
            'today' => $today->toDateString(),
            'needsYou' => [
                ...$this->nestTasks($nests),
                ...$this->missingBirds($user->id, $today),
                ...$this->sheet->needsYou(
                    Race::where('user_id', $user->id)->where('status', 'active')->with(RaceSheet::relations())->get(),
                    $today,
                ),
            ],
            'loft' => [
                'total' => collect(Pigeon::IN_LOFT_STATUSES)->sum(fn ($status) => $byStatus[$status] ?? 0),
                'statuses' => collect(Pigeon::IN_LOFT_STATUSES)->mapWithKeys(fn ($status) => [$status => $byStatus[$status] ?? 0]),
                'missing' => $byStatus['missing'] ?? 0,
                'cocks' => $byGender['male'] ?? 0,
                'hens' => $byGender['female'] ?? 0,
                'unsexed' => $byGender->except(['male', 'female'])->sum(),
            ],
            'season' => [
                'pairs' => $pairings->count(),
                'sitting' => $nests->filter(fn ($nest) => $nest[1]->stage === NestStage::SITTING)->count(),
                'feeding' => $nests->filter(fn ($nest) => $nest[1]->stage === NestStage::FEEDING)->count(),
                'empty' => $nests->filter(fn ($nest) => $nest[1]->stage === NestStage::EMPTY)->count(),
                // Youngsters bred this year and entered as pigeons
                'youngsters' => Pigeon::where('user_id', $user->id)
                    ->whereNotNull('clutch_id')
                    ->where(fn ($query) => $query
                        ->whereYear('hatch_date', $today->year)
                        ->orWhere(fn ($undated) => $undated->whereNull('hatch_date')->whereYear('created_at', $today->year)))
                    ->count(),
            ],
            'lastCheck' => $lastCheck ? [
                'id' => $lastCheck->id,
                'label' => $lastCheck->label,
                'created_at' => $lastCheck->created_at->toIso8601String(),
                'expected_count' => $lastCheck->expected_count,
                'present_count' => $lastCheck->present_count,
                'missing_count' => $lastCheck->missing_count,
            ] : null,
            // The standard pigeon search format (see CLAUDE.md); the user's own birds, so notes are fine
            'recentPigeons' => Pigeon::where('user_id', $user->id)
                ->latest()
                ->latest('id')
                ->take(5)
                ->with(Pigeon::SEARCH_RELATIONS)
                ->get([...Pigeon::SEARCH_COLUMNS, 'status', 'created_at'])
                ->map(fn (Pigeon $pigeon) => [
                    ...$pigeon->searchSummary(),
                    'status' => $pigeon->status,
                    'created_at' => $pigeon->created_at->toIso8601String(),
                ]),
        ]);
    }

    /**
     * Nests to act on: eggs due to hatch, eggs long overdue, youngsters to ring and youngsters to wean.
     *
     * @param  Collection<int, array{0: Pairing, 1: NestStage}>  $nests
     * @return list<array<string, mixed>>
     */
    private function nestTasks(Collection $nests): array
    {
        $order = ['hatch' => 0, 'ring' => 1, 'clear' => 2, 'wean' => 3];

        return $nests
            ->map(function (array $nest) {
                [$pairing, $stage] = $nest;

                $type = $stage->task();

                return $type ? [
                    'type' => $type,
                    'pairing' => [
                        'id' => $pairing->id,
                        'name' => $pairing->displayName(),
                        'sire_id' => $pairing->sire_id,
                        'dam_id' => $pairing->dam_id,
                    ],
                    ...$stage->toArray(),
                ] : null;
            })
            ->filter()
            ->sortBy([fn ($a, $b) => $order[$a['type']] <=> $order[$b['type']], fn ($a, $b) => $b['day'] <=> $a['day']])
            ->values()
            ->all();
    }

    /**
     * Birds marked missing lately (by a loft check or by hand), as one item.
     *
     * @return list<array<string, mixed>>
     */
    private function missingBirds(int $userId, Carbon $today): array
    {
        $birds = Pigeon::where('user_id', $userId)
            ->where('status', 'missing')
            ->whereHas('latestStatusChange', fn ($query) => $query
                ->where('to_status', 'missing')
                ->where('changed_at', '>=', $today->copy()->subDays(self::MISSING_RECENT_DAYS)))
            ->with('latestStatusChange')
            ->orderBy('ring_number')
            ->get(['id', 'name', 'ring_number', 'personal_number', 'status']);

        if ($birds->isEmpty()) {
            return [];
        }

        return [[
            'type' => 'birds_missing',
            'count' => $birds->count(),
            'since' => $birds->min(fn (Pigeon $pigeon) => $pigeon->statusSince())?->toDateString(),
            'pigeons' => $birds->take(4)->map(fn (Pigeon $pigeon) => [
                'id' => $pigeon->id,
                'label' => $pigeon->ring_number ?: $pigeon->name ?: $pigeon->personal_number ?: "#{$pigeon->id}",
            ])->values()->all(),
        ]];
    }
}
