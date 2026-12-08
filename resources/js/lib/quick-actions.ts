// The quick loft jobs behind the Add button: the phone's bottom bar and the desktop top bar
import { create as loftCheckCreate } from '@/routes/loft-checks';
import {
    create as pairingCreate,
    index as pairingIndex,
} from '@/routes/pairings';
import { create as pigeonCreate } from '@/routes/pigeons';
import { training as racesTraining } from '@/routes/races';
import { router } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';
import {
    Bird,
    CircleDot,
    ClipboardCheck,
    Egg,
    Flag,
    Heart,
    Sun,
} from 'lucide-vue-next';

export type QuickActionGroup = 'birds' | 'nest' | 'loft';

export interface QuickAction {
    key: string;
    title: string;
    hint: string;
    icon: LucideIcon;
    group: QuickActionGroup;
    // A page to open, or else run() for an action that posts
    href?: string;
    run?: () => void;
    premium?: boolean;
}

export const QUICK_ACTION_GROUPS: Record<QuickActionGroup, string> = {
    birds: 'Birds',
    nest: 'Nest boxes',
    loft: 'In the loft',
};

export const quickActions = (): QuickAction[] => [
    {
        key: 'pigeon',
        title: 'A pigeon',
        hint: 'Ring, sex, parents. The rest later.',
        icon: Bird,
        group: 'birds',
        href: pigeonCreate().url,
    },
    {
        key: 'youngsters',
        title: 'Youngsters',
        hint: 'Ring a nest. Parents and date filled in.',
        icon: CircleDot,
        group: 'birds',
        href: pigeonCreate({ query: { mode: 'nest' } }).url,
    },
    {
        key: 'eggs',
        title: 'Eggs laid',
        hint: 'Pick the pair. Today is the date.',
        icon: Egg,
        group: 'nest',
        href: pairingIndex({ query: { stage: 'empty' } }).url,
    },
    {
        key: 'hatched',
        title: 'Hatched',
        hint: 'Mark a clutch hatched',
        icon: Sun,
        group: 'nest',
        href: pairingIndex({ query: { stage: 'sitting' } }).url,
    },
    {
        key: 'pair',
        title: 'New pair',
        hint: 'Put a cock and a hen together',
        icon: Heart,
        group: 'nest',
        href: pairingCreate().url,
    },
    {
        key: 'loft-check',
        title: 'Loft check',
        hint: 'Count a section',
        icon: ClipboardCheck,
        group: 'loft',
        href: loftCheckCreate().url,
        premium: true,
    },
    {
        key: 'training',
        title: 'Training toss',
        hint: 'Record today’s training',
        icon: Flag,
        group: 'loft',
        // Starts a toss today in the latest training log (made on first use)
        run: () => router.post(racesTraining().url, {}),
    },
];
