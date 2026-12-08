<?php

namespace App\Http\Controllers;

use App\Models\Clutch;
use App\Models\Pigeon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Ring a nest: enter the youngsters of a hatched clutch in one go. Each gets the clutch's parents (the biological
 * ones when the eggs were fostered), its hatch date and the parents' bloodlines; the user only types the rings.
 */
class NestYoungstersController extends Controller
{
    // Shown in the nest picker on the Add page
    public const PICKER_LIMIT = 30;

    public function store(Request $request): RedirectResponse
    {
        $userId = $request->user()->id;

        $validated = $request->validate([
            'clutch_id' => ['required', 'integer'],
            'youngsters' => ['required', 'array', 'min:1', 'max:12'],
            'youngsters.*.ring_number' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'youngsters.*.gender' => ['nullable', 'in:male,female'],
            'location_id' => ['nullable', 'integer', Rule::exists('locations', 'id')->where('user_id', $userId)],
            'next' => ['boolean'],
        ], [
            'youngsters.*.ring_number.required' => 'Type a ring number for each youngster.',
            'youngsters.*.ring_number.distinct' => 'Two youngsters have the same ring number.',
        ]);

        $clutch = Clutch::with([
            'pairing.sire.bloodlines',
            'pairing.dam.bloodlines',
            'biologicalParents.sire.bloodlines',
            'biologicalParents.dam.bloodlines',
        ])->find($validated['clutch_id']);

        abort_unless($clutch && $clutch->pairing?->user_id === $userId, 404);

        $parents = $clutch->is_fostered && $clutch->biologicalParents ? $clutch->biologicalParents : $clutch->pairing;
        $sire = $parents->sire;
        $dam = $parents->dam;

        // The parents' lines, the sire's main line first
        $lines = $this->parentLines($sire, $dam);

        DB::transaction(function () use ($validated, $userId, $clutch, $sire, $dam, $lines) {
            foreach ($validated['youngsters'] as $youngster) {
                $pigeon = Pigeon::create([
                    'user_id' => $userId,
                    'ring_number' => strtoupper(trim($youngster['ring_number'])),
                    'gender' => $youngster['gender'] ?? null,
                    'status' => 'stock',
                    'hatch_date' => $clutch->hatched_date,
                    'sire_id' => $sire?->id,
                    'dam_id' => $dam?->id,
                    'clutch_id' => $clutch->id,
                    'location_id' => $validated['location_id'] ?? null,
                    'bloodline' => $lines->first()?->name,
                ]);

                if ($lines->isNotEmpty()) {
                    $pigeon->bloodlines()->sync($lines->values()->mapWithKeys(fn ($line, $index) => [
                        $line->id => ['is_primary' => $index === 0],
                    ])->all());
                }
            }
        });

        $count = count($validated['youngsters']);
        $message = "{$count} youngster".($count === 1 ? '' : 's').' of '.$clutch->pairing->displayName().' ringed.';

        return $request->boolean('next')
            ? redirect()->route('pigeons.create', ['mode' => 'nest'])->with('success', $message)
            : redirect()->route('pairings.show', $clutch->pairing)->with('success', $message);
    }

    /**
     * Hatched nests to ring, for the picker: clutches still open with a hatch date, those with no youngster entered
     * first. Includes $include (a clutch the user came from) even when it is not open any more.
     *
     * @return list<array<string, mixed>>
     */
    public static function pickerNests(int $userId, ?int $include = null): array
    {
        return Clutch::query()
            ->whereHas('pairing', fn ($query) => $query->where('user_id', $userId))
            ->where(fn ($query) => $query
                ->where(fn ($open) => $open->where('status', 'pending')->whereNotNull('hatched_date'))
                ->when($include, fn ($query) => $query->orWhere('id', $include)))
            ->with([
                'pairing:id,user_id,pair_name,sire_id,dam_id',
                'pairing.sire:id,name,ring_number',
                'pairing.dam:id,name,ring_number',
                'biologicalParents:id,sire_id,dam_id',
                'biologicalParents.sire:id,name,ring_number',
                'biologicalParents.dam:id,name,ring_number',
            ])
            ->withCount('offspring')
            ->orderBy('offspring_count')
            ->orderByDesc('hatched_date')
            ->orderByDesc('id')
            ->limit(self::PICKER_LIMIT)
            ->get()
            ->map(function (Clutch $clutch) {
                $parents = $clutch->is_fostered && $clutch->biologicalParents ? $clutch->biologicalParents : $clutch->pairing;
                $bird = fn (?Pigeon $pigeon) => $pigeon ? [
                    'id' => $pigeon->id,
                    'name' => $pigeon->name,
                    'ring_number' => $pigeon->ring_number,
                ] : null;

                return [
                    'clutch_id' => $clutch->id,
                    'clutch_number' => $clutch->clutch_number,
                    'pairing_id' => $clutch->pairing_id,
                    'name' => $clutch->pairing->displayName(),
                    'sire' => $bird($parents->sire),
                    'dam' => $bird($parents->dam),
                    'fostered' => (bool) $clutch->is_fostered,
                    'hatched_date' => $clutch->hatched_date?->toDateString(),
                    'ringed' => (int) $clutch->offspring_count,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The next ring after the one the user entered last ("26-06560" → "26-06561"), as a starting suggestion.
     */
    public static function nextRing(int $userId): ?string
    {
        $last = Pigeon::where('user_id', $userId)
            ->whereNotNull('ring_number')
            ->latest()
            ->latest('id')
            ->value('ring_number');

        return self::increment($last);
    }

    public static function increment(?string $ring): ?string
    {
        if (! $ring || ! preg_match('/^(.*?)(\d+)(\D*)$/', $ring, $parts)) {
            return null;
        }

        return $parts[1].str_pad((string) ((int) $parts[2] + 1), strlen($parts[2]), '0', STR_PAD_LEFT).$parts[3];
    }

    /**
     * @return Collection<int, \App\Models\Bloodline>
     */
    private function parentLines(?Pigeon $sire, ?Pigeon $dam): Collection
    {
        $primaryFirst = fn (?Pigeon $bird) => $bird
            ? $bird->bloodlines->sortByDesc(fn ($line) => (bool) $line->pivot->is_primary)->values()
            : collect();

        return $primaryFirst($sire)->concat($primaryFirst($dam))->unique('id')->values();
    }
}
