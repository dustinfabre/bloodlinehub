import type { NestClutch, NestTask } from '@/types/dashboard';
import type { GoldenPairInfo } from '@/types/lineage';

// Where a pair's nest is in the round (NestStage on the server), with what it needs now
export interface NestState {
    stage: 'empty' | 'sitting' | 'feeding';
    // Days since the eggs were laid (sitting) or hatched (feeding)
    day: number | null;
    ringed: number;
    clutch: NestClutch | null;
    task: NestTask['type'] | null;
}

export interface BoardBird {
    id: number;
    name: string | null;
    ring_number: string | null;
    color: string | null;
}

export interface BoardPair {
    id: number;
    pair_name: string | null;
    name: string;
    status: 'active' | 'inactive';
    started_at: string | null;
    ended_at: string | null;
    sire: BoardBird | null;
    dam: BoardBird | null;
    breeding_location: { id: number; name: string } | null;
    rounds: number;
    offspring_count: number;
    // Null for pairs that have ended
    nest: NestState | null;
    golden_pair: GoldenPairInfo | null;
}

export type BoardStage = 'needs' | 'sitting' | 'feeding' | 'empty' | 'ended';

export interface StageCounts {
    together: number;
    needs: number;
    sitting: number;
    feeding: number;
    empty: number;
    ended: number;
}
