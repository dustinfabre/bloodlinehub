<?php

namespace App\Enums;

/**
 * What kind of race a race is. All kinds share one shape (entered birds, flights, a result per bird per flight); the
 * kind decides who flies each flight, how birds are ranked and when a bird is offered as missing.
 */
enum RaceKind: string
{
    case OneLoft = 'one_loft';
    case Club = 'club';
    case Derby = 'derby';
    case Training = 'training';

    public function label(): string
    {
        return match ($this) {
            self::OneLoft => 'One-loft race',
            self::Club => 'Club season',
            self::Derby => 'Derby',
            self::Training => 'Training log',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OneLoft => 'Birds live at the organizer’s loft. You copy their results.',
            self::Club => 'Your club’s races. Birds fly home, you clock them.',
            self::Derby => 'Laps that get longer. Fastest average speed wins.',
            self::Training => 'Your own tosses, no club.',
        };
    }

    /**
     * "Flight" or "Lap".
     */
    public function flightWord(): string
    {
        return $this === self::Derby ? 'Lap' : 'Flight';
    }

    /**
     * Club races and training tosses fly the birds you basket that day; one-loft races and derbies fly every bird
     * still in the race.
     */
    public function basketsEachFlight(): bool
    {
        return $this === self::Club || $this === self::Training;
    }

    /**
     * One-loft results come from the organizer, as a place in the whole field.
     */
    public function publishedResults(): bool
    {
        return $this === self::OneLoft;
    }

    public function organizerKind(): ?OrganizerKind
    {
        return match ($this) {
            self::OneLoft => OrganizerKind::OneLoft,
            self::Club, self::Derby => OrganizerKind::Club,
            self::Training => null,
        };
    }

    public function meritLevel(): MeritLevel
    {
        return match ($this) {
            self::OneLoft => MeritLevel::Olr,
            self::Derby => MeritLevel::Derby,
            self::Club, self::Training => MeritLevel::Club,
        };
    }

    public function missingRule(): string
    {
        return $this === self::OneLoft
            ? 'Offer "missing" when a bird has no result in 2 flights in a row'
            : 'Offer "missing" after 2 days not home';
    }

    /**
     * The flight type a new flight starts with.
     */
    public function defaultFlightType(): RaceType
    {
        return match ($this) {
            self::OneLoft, self::Training => RaceType::Training,
            self::Club, self::Derby => RaceType::Regular,
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string, flight_word: string, baskets: bool, published: bool, organizer_kind: ?string, missing_rule: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => [
            'value' => $kind->value,
            'label' => $kind->label(),
            'description' => $kind->description(),
            'flight_word' => $kind->flightWord(),
            'baskets' => $kind->basketsEachFlight(),
            'published' => $kind->publishedResults(),
            'organizer_kind' => $kind->organizerKind()?->value,
            'missing_rule' => $kind->missingRule(),
        ], self::cases());
    }
}
