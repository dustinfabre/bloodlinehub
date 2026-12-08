<?php

namespace App\Enums;

/**
 * Where a bird stands in one race. Flying and Missing birds are still in the race; the rest have left it.
 */
enum RaceEntryStatus: string
{
    case Flying = 'flying';
    case Missing = 'missing';
    case Lost = 'lost';
    case Dead = 'dead';
    case Withdrawn = 'withdrawn';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Flying => 'Flying',
            self::Missing => 'Missing',
            self::Lost => 'Lost / flyaway',
            self::Dead => 'Dead',
            self::Withdrawn => 'Withdrawn',
            self::Finished => 'Finished',
        };
    }

    /**
     * Still in the race: flies the next flight (a missing bird may still come back).
     */
    public function inRace(): bool
    {
        return $this === self::Flying || $this === self::Missing;
    }

    /**
     * The loft status this race status gives the bird, if any: lost and missing birds are missing, dead ones deceased.
     */
    public function pigeonStatus(): ?string
    {
        return match ($this) {
            self::Missing, self::Lost => 'missing',
            self::Dead => 'deceased',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }

    /**
     * @return list<array{value: string, label: string, in_race: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status) => [
            'value' => $status->value,
            'label' => $status->label(),
            'in_race' => $status->inRace(),
        ], self::cases());
    }
}
