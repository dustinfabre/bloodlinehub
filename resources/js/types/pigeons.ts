import type { Merit } from '@/types/lineage';
import type { PigeonSearchItem } from '@/types/pigeon-search';

// A parent in the pigeons list: a linked loft bird (with its id), or the outside bird recorded on the pigeon (id null)
export interface ListParent {
    id: number | null;
    ring_number: string | null;
    name: string | null;
}

// A bird in the pigeons list (PigeonController::listItem), shown in the standard pigeon search format
export interface ListPigeon extends PigeonSearchItem {
    status: string;
    // When the bird got its current status, if recorded ("Missing since …")
    status_since: string | null;
    hatch_date: string | null;
    photo_url: string | null;
    location: { id: number; name: string; type: string } | null;
    merits: Merit[];
    bred_by: string | null;
    bred_in_loft: boolean;
    sire: ListParent | null;
    dam: ListParent | null;
}

export interface LocationOption {
    id: number;
    name: string;
    type: string;
}

// "Cock", "Hen", or nothing when the sex is not recorded
export const sexLabel = (gender: string | null | undefined) =>
    gender === 'male' ? 'Cock' : gender === 'female' ? 'Hen' : null;

// "Kleine Dirk", or the ring when the bird has no name
export const pigeonLabel = (pigeon: {
    id: number;
    name?: string | null;
    ring_number?: string | null;
    personal_number?: string | null;
}) =>
    pigeon.name ||
    pigeon.ring_number ||
    pigeon.personal_number ||
    `Pigeon #${pigeon.id}`;

// The year a bird belongs to: its hatch year, else the year in its ring ("BE-2026-…", "26-06553")
export const birdYear = (pigeon: {
    hatch_date?: string | null;
    ring_number?: string | null;
}): number | null => {
    if (pigeon.hatch_date) return Number(pigeon.hatch_date.slice(0, 4));
    const ring = pigeon.ring_number ?? '';
    const full = ring.match(/(?:^|\D)((?:19|20)\d{2})(?:\D|$)/);
    if (full) return Number(full[1]);
    const short = ring.match(/^(\d{2})[-\s/]/);
    if (!short) return null;
    const yy = Number(short[1]);
    const century = yy <= (new Date().getFullYear() % 100) + 1 ? 2000 : 1900;
    return century + yy;
};
