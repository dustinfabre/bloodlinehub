import { dashboard } from '@/routes';
import { index as lineage } from '@/routes/lineage';
import { index as locations } from '@/routes/locations';
import { index as loftChecks } from '@/routes/loft-checks';
import { index as pairingAnalysis } from '@/routes/pairing-analysis';
import { index as pairings } from '@/routes/pairings';
import { index as pedigreeImports } from '@/routes/pedigree-imports';
import { index as pigeons } from '@/routes/pigeons';
import { index as races } from '@/routes/races';
import { index as sales } from '@/routes/sales';
import type { NavItem } from '@/types';
import {
    Bird,
    ClipboardCheck,
    DollarSign,
    FileUp,
    FlaskConical,
    GitFork,
    Heart,
    House,
    MapPin,
    Trophy,
} from 'lucide-vue-next';

// A page in the menus, with a short line on what it is for (shown on the phone's More screen)
export type NavEntry = NavItem & { hint?: string };

// Pages grouped by the job they are for. The group without a title sits at the top of the sidebar.
export interface NavGroup {
    title: string | null;
    items: NavEntry[];
}

const home: NavEntry = { title: 'Home', href: dashboard(), icon: House };
const pigeonsItem: NavEntry = {
    title: 'Pigeons',
    href: pigeons(),
    icon: Bird,
    hint: 'Every bird, find one by its ring',
};
const breeding: NavEntry = {
    title: 'Breeding',
    href: pairings(),
    icon: Heart,
    hint: 'Pairs, eggs and youngsters',
};

export const navGroups: NavGroup[] = [
    { title: null, items: [home] },
    {
        title: 'Loft',
        items: [
            pigeonsItem,
            {
                title: 'Loft Check',
                href: loftChecks(),
                icon: ClipboardCheck,
                premium: true,
                hint: 'Count a section after training',
            },
            {
                title: 'Locations',
                href: locations(),
                icon: MapPin,
                hint: 'Sections and who sits where',
            },
        ],
    },
    {
        title: 'Breeding',
        items: [
            breeding,
            {
                title: 'Lineage',
                href: lineage(),
                icon: GitFork,
                hint: 'Family, offspring and mates',
            },
            {
                title: 'Pairing Analysis',
                href: pairingAnalysis(),
                icon: FlaskConical,
                premium: true,
                hint: 'Check a pair before you breed',
            },
        ],
    },
    {
        title: 'Compete',
        items: [
            {
                title: 'Races',
                href: races(),
                icon: Trophy,
                hint: 'One-loft, club, derby and training',
            },
            {
                title: 'Sales & Auctions',
                href: sales(),
                icon: DollarSign,
                hint: 'Birds for sale',
            },
        ],
    },
];

export const mainNavItems: NavEntry[] = navGroups.flatMap(
    (group) => group.items,
);

// The phone's bottom bar: Home, Pigeons, the Add button, Breeding and More (see MobileBottomNav)
export const primaryMobileNavItems: NavEntry[] = [home, pigeonsItem, breeding];

// The phone's More screen: every other page, grouped by job, plus pedigree imports
export const moreNavGroups: NavGroup[] = navGroups
    .filter((group) => group.title)
    .map((group) => ({
        ...group,
        items: [
            ...group.items.filter(
                (item) => !primaryMobileNavItems.includes(item),
            ),
            ...(group.title === 'Loft'
                ? [
                      {
                          title: 'Import pedigrees',
                          href: pedigreeImports(),
                          icon: FileUp,
                          hint: 'From sheets or photos',
                      },
                  ]
                : []),
        ],
    }));

export const secondaryMobileNavItems: NavEntry[] = moreNavGroups.flatMap(
    (group) => group.items,
);
