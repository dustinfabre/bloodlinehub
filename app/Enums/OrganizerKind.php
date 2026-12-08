<?php

namespace App\Enums;

/**
 * Who runs a race: a club, or a one-loft race organizer.
 */
enum OrganizerKind: string
{
    case Club = 'club';
    case OneLoft = 'one_loft';

    public function label(): string
    {
        return match ($this) {
            self::Club => 'Club',
            self::OneLoft => 'One-loft organizer',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()], self::cases());
    }
}
