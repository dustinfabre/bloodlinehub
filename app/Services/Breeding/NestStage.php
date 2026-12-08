<?php

namespace App\Services\Breeding;

use App\Models\Clutch;
use App\Models\Pairing;
use Illuminate\Support\Carbon;

/**
 * Where a pair's nest is in the round, from its latest clutch: waiting for eggs, sitting eggs (due or overdue to
 * hatch), or feeding youngsters (to ring, then to wean). Used by Home and the breeding board.
 */
final class NestStage
{
    // Eggs usually hatch on day 17 or 18 after laying
    public const HATCH_DUE_DAY = 17;

    // No hatch by day 22: the eggs are likely clear
    public const CLEAR_AFTER_DAY = 22;

    // Youngsters are ringed from about day 5 ...
    public const RING_FROM_DAY = 5;

    // ... and weaned at about four weeks
    public const WEAN_FROM_DAY = 28;

    public const EMPTY = 'empty';

    public const SITTING = 'sitting';

    public const FEEDING = 'feeding';

    private function __construct(
        public readonly string $stage,
        // Days since the eggs were laid (sitting) or hatched (feeding); null when that date was not recorded
        public readonly ?int $day,
        // The clutch the stage comes from: the open one, or the last one closed when the nest is empty
        public readonly ?Clutch $clutch,
        // Youngsters of this clutch entered as pigeons
        public readonly int $ringed,
    ) {}

    /**
     * Needs the pairing's latestClutch loaded, with offspring_count (see Pairing::latestClutch()).
     */
    public static function of(Pairing $pairing, ?Carbon $today = null): self
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $clutch = $pairing->latestClutch;

        if (! $clutch || $clutch->status !== 'pending') {
            return new self(self::EMPTY, null, $clutch, 0);
        }

        $ringed = (int) ($clutch->offspring_count ?? $clutch->offspring()->count());

        if (! $clutch->hatched_date) {
            return new self(self::SITTING, self::daysSince($clutch->eggs_laid_date, $today), $clutch, $ringed);
        }

        return new self(self::FEEDING, self::daysSince($clutch->hatched_date, $today), $clutch, $ringed);
    }

    // Sitting and close to hatching
    public function hatchDue(): bool
    {
        return $this->stage === self::SITTING && $this->day !== null
            && $this->day >= self::HATCH_DUE_DAY && $this->day < self::CLEAR_AFTER_DAY;
    }

    // Sitting well past hatching: the eggs are likely clear
    public function overdue(): bool
    {
        return $this->stage === self::SITTING && $this->day !== null && $this->day >= self::CLEAR_AFTER_DAY;
    }

    // Hatched, old enough to ring, and none entered yet
    public function ringDue(): bool
    {
        return $this->stage === self::FEEDING && $this->ringed === 0
            && $this->day !== null && $this->day >= self::RING_FROM_DAY;
    }

    public function weanDue(): bool
    {
        return $this->stage === self::FEEDING && $this->day !== null && $this->day >= self::WEAN_FROM_DAY;
    }

    /**
     * What the nest needs from the user now, if anything: hatch, clear, ring or wean. Home lists these under
     * "Needs you", and the breeding board puts them first.
     */
    public function task(): ?string
    {
        return match (true) {
            $this->hatchDue() => 'hatch',
            $this->overdue() => 'clear',
            $this->ringDue() => 'ring',
            $this->weanDue() => 'wean',
            default => null,
        };
    }

    /**
     * @return array{stage: string, day: ?int, ringed: int, clutch: ?array{id: int, clutch_number: int, eggs_laid_date: ?string, hatched_date: ?string, status: string}}
     */
    public function toArray(): array
    {
        return [
            'stage' => $this->stage,
            'day' => $this->day,
            'ringed' => $this->ringed,
            'clutch' => $this->clutch ? [
                'id' => $this->clutch->id,
                'clutch_number' => $this->clutch->clutch_number,
                'eggs_laid_date' => $this->clutch->eggs_laid_date?->toDateString(),
                'hatched_date' => $this->clutch->hatched_date?->toDateString(),
                'status' => $this->clutch->status,
            ] : null,
        ];
    }

    private static function daysSince(?Carbon $date, Carbon $today): ?int
    {
        return $date ? (int) round($date->copy()->startOfDay()->diffInDays($today)) : null;
    }
}
