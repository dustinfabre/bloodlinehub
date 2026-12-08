import type { PigeonSearchItem } from '@/types/pigeon-search';
import type { NeedsYouItem as RaceNeedsYouItem } from '@/types/races';

// The clutch a nest's stage comes from (NestStage::toArray() on the server)
export interface NestClutch {
    id: number;
    clutch_number: number;
    eggs_laid_date: string | null;
    hatched_date: string | null;
    status: 'pending' | 'successful' | 'unsuccessful';
}

// A nest to act on: eggs due to hatch, eggs long overdue (likely clear), youngsters to ring or to wean
export interface NestTask {
    type: 'hatch' | 'clear' | 'ring' | 'wean';
    pairing: { id: number; name: string; sire_id: number; dam_id: number };
    stage: 'empty' | 'sitting' | 'feeding';
    // Days since the eggs were laid (hatch, clear) or hatched (ring, wean)
    day: number | null;
    ringed: number;
    clutch: NestClutch;
}

// Loft birds marked missing in the last two weeks
export interface MissingBirdsTask {
    type: 'birds_missing';
    count: number;
    since: string | null;
    pigeons: { id: number; label: string }[];
}

export type HomeTask = NestTask | MissingBirdsTask | RaceNeedsYouItem;

export interface HomeLoft {
    total: number;
    // In-loft statuses, in display order
    statuses: Record<string, number>;
    missing: number;
    cocks: number;
    hens: number;
    unsexed: number;
}

export interface HomeSeason {
    pairs: number;
    sitting: number;
    feeding: number;
    empty: number;
    youngsters: number;
}

export interface HomeLastCheck {
    id: number;
    label: string;
    created_at: string;
    expected_count: number;
    present_count: number;
    missing_count: number;
}

export type RecentPigeon = PigeonSearchItem & {
    status: string | null;
    created_at: string;
};
