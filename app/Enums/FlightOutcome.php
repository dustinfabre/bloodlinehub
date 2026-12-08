<?php

namespace App\Enums;

/**
 * How a bird did in one flight. A bird basketed for a flight has no outcome until results are recorded.
 *
 * Home covers every bird home in race time: with a speed, with only a place or arrival order, or just "Clocked".
 */
enum FlightOutcome: string
{
    case Home = 'home';
    case Late = 'late';
    case NotHome = 'not_home';

    public function label(): string
    {
        return match ($this) {
            self::Home => 'Home',
            self::Late => 'Late',
            self::NotHome => 'Not home',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $outcome) => $outcome->value, self::cases());
    }
}
