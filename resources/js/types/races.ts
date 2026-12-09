import type { PigeonSearchItem } from '@/types/pigeon-search';

// Races: one-loft races, club seasons, derbies and training logs (see app/Services/Races/RaceSheet.php)

export type RaceKind = 'one_loft' | 'club' | 'derby' | 'training';
export type RaceStatus = 'active' | 'completed' | 'cancelled';
export type EntryStatus =
    | 'flying'
    | 'missing'
    | 'lost'
    | 'dead'
    | 'withdrawn'
    | 'finished';
export type FlightOutcome = 'home' | 'late' | 'not_home';
export type FlightType = 'regular' | 'training' | 'hot_spot' | 'final';

// RaceKind::options()
export interface RaceKindOption {
    value: RaceKind;
    label: string;
    description: string;
    // "Flight" or "Lap"
    flight_word: string;
    // Club races and tosses fly the birds basketed that day; the others fly every bird still in the race
    baskets: boolean;
    // One-loft results come from the organizer, as a place in the whole field
    published: boolean;
    organizer_kind: 'club' | 'one_loft' | null;
    missing_rule: string;
}

export interface Option {
    value: string;
    label: string;
    description?: string;
}

export interface EntryStatusOption {
    value: EntryStatus;
    label: string;
    in_race: boolean;
}

export interface Organizer {
    id: number;
    kind: 'club' | 'one_loft';
    name: string;
}

export interface RaceDetails {
    id: number;
    kind: RaceKind;
    name: string;
    year: number | null;
    status: RaceStatus;
    field_size: number | null;
    entry_fee: string | null;
    suggest_missing: boolean;
    notes: string | null;
    race_organizer_id: number | null;
    starts_on: string | null;
    ends_on: string | null;
    links: RaceLink[];
    organizer: Organizer | null;
}

// A link on a race: its Facebook group, the race's results page, the user's loft profile, ...
export interface RaceLink {
    label: string | null;
    url: string;
}

export interface Flight {
    id: number;
    sequence: number;
    type: FlightType;
    name: string;
    release_point: string | null;
    distance: string | null;
    distance_unit: 'km' | 'mi';
    birds_released: number | null;
    weather: string | null;
    wind: string | null;
    notes: string | null;
    flown_on: string | null;
    release_time: string | null;
    // "T3", "HS1", "Final", "L2", "R5", or the date in a training log
    short: string;
}

export interface SheetFlight extends Flight {
    // Recorded: at least one bird has a result. Basketed: birds picked, no results yet.
    state: 'recorded' | 'basketed' | 'planned';
    basketed: number;
}

export interface FlightResult {
    // null: basketed, no result yet
    outcome: FlightOutcome | null;
    position: number | null;
    home_order: number | null;
    notes: string | null;
    arrival_time: string | null;
    arrived_on: string | null;
    speed: number | null;
}

export interface Entry {
    entry_number: string | null;
    status: EntryStatus;
    status_note: string | null;
    overall_position: number | null;
    notes: string | null;
    status_on: string | null;
}

// A bird in a race: the standard pigeon search details, its loft status and its race entry
export interface RaceBird extends PigeonSearchItem {
    status: string;
    entry: Entry;
}

export interface BirdStats {
    flown: number;
    home: number;
    late: number;
    not_home: number;
    timed: number;
    avg_speed: number | null;
    first_home: number;
    best: { position: number; of: number | null; flight_id: number } | null;
    avg_field_pct: number | null;
    furthest_km: number | null;
    won: number;
}

export interface MissingOffer {
    flight_id: number;
    since: string | null;
    reason: string;
}

export interface SheetBird extends RaceBird {
    // Keyed by flight id (an empty list when the bird has no results)
    results: Record<number, FlightResult> | [];
    stats: BirdStats;
    missing_offer: MissingOffer | null;
}

export interface Winning {
    id: number;
    race_flight_id: number | null;
    pigeon_id: number;
    label: string | null;
    place: number | null;
    amount: string;
}

export interface RaceSummary {
    entered: number;
    in_race: number;
    statuses: Record<EntryStatus, number>;
    won: number;
    best: {
        pigeon_id: number;
        position: number;
        of: number | null;
        flight_id: number;
    } | null;
    flights: number;
    recorded: number;
}

// A race card on the hub (RaceSheet::card)
export interface RaceCard {
    id: number;
    kind: RaceKind;
    name: string;
    status: RaceStatus;
    organizer: string | null;
    starts_on: string | null;
    state: string;
    steps: { label: string; name: string; state: 'done' | 'due' | 'planned' }[];
    stats: { value: string; label: string }[];
    leader: { label: string; text: string } | null;
    cta: { label: string; flight_id: number | null };
    search: string;
}

interface NeedsYouRace {
    id: number;
    name: string;
    kind: RaceKind;
}

interface NeedsYouFlight {
    id: number;
    name: string;
    short: string;
    flown_on: string | null;
}

// Something to update across the active races (RaceSheet::needsYou)
export type NeedsYouItem =
    | {
          type: 'missing';
          race: NeedsYouRace;
          flight: NeedsYouFlight | null;
          pigeons: { id: number; label: string; reason: string }[];
      }
    | {
          type: 'no_results';
          race: NeedsYouRace;
          flight: NeedsYouFlight;
          birds: number;
      };

// A loft bird that can be entered, in the standard pigeon search format
export type LoftBird = PigeonSearchItem & { status: string };
