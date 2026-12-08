<script setup lang="ts">
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import MeritBadge from '@/components/MeritBadge.vue';
import PigeonMerits from '@/components/PigeonMerits.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import PigeonStatusMenu from '@/components/PigeonStatusMenu.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/AppLayout.vue';
import { byImportance } from '@/lib/merits';
import {
    isAncestorRelation,
    relationHint,
    relationTitle,
} from '@/lib/pedigree';
import { statusStyle } from '@/lib/pigeon-status';
import { KIND_TAGS, formatSpeed, kindTagClass, ordinal } from '@/lib/races';
import { index as lineageIndex } from '@/routes/lineage';
import { store as locationPigeonsStore } from '@/routes/locations/pigeons';
import { show as loftCheckShow } from '@/routes/loft-checks';
import { index as pairingAnalysisIndex } from '@/routes/pairing-analysis';
import { show as pairingShow } from '@/routes/pairings';
import {
    editPedigree,
    destroy as pigeonDestroy,
    edit as pigeonEdit,
    index as pigeonIndex,
    pedigree as pigeonPedigree,
    show as pigeonShow,
    printPedigree,
} from '@/routes/pigeons';
import { show as raceShow, index as racesIndex } from '@/routes/races';
import type { BreadcrumbItem } from '@/types';
import type {
    GoldenPairInfo,
    Merit,
    MeritLevelOption,
    MeritSuggestion,
    MeritTypeOption,
} from '@/types/lineage';
import { formatCheckDate, formatDay } from '@/types/loft-check';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import { pigeonLabel, sexLabel, type LocationOption } from '@/types/pigeons';
import type { RaceKind } from '@/types/races';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Bird,
    ChevronRight,
    Ellipsis,
    Eye,
    FlaskConical,
    GitFork,
    Lock,
    MapPin,
    Network,
    Pencil,
    Printer,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

interface ParentSummary {
    id: number;
    name: string | null;
    ring_number: string | null;
    personal_number: string | null;
    color: string | null;
    remarks: string | null;
    notes: string | null;
}

interface Pigeon {
    id: number;
    name: string | null;
    gender: string | null;
    hatch_date: string | null;
    status: string;
    // When the bird got its current status, if recorded
    status_since: string | null;
    ring_number: string | null;
    personal_number: string | null;
    color: string | null;
    bloodline: string | null;
    remarks: string | null;
    notes: string | null;
    photo_url: string | null;
    // Every photo, the main one first
    photos: string[];
    pedigree_images: string[] | null;
    // Image URL => chart position of the relative it shows; the rest are certificates
    pedigree_image_relations: Record<string, string>;
    // The ones shown on the pedigree
    pedigree_images_public: string[];
    bred_by: string | null;
    // Both parents are the user's birds
    bred_in_loft: boolean;
    sire: ParentSummary | null;
    dam: ParentSummary | null;
    sire_name: string | null;
    sire_ring_number: string | null;
    sire_color: string | null;
    sire_notes: string | null;
    dam_name: string | null;
    dam_ring_number: string | null;
    dam_color: string | null;
    dam_notes: string | null;
    pedigree: {
        serial: string;
        is_public: boolean;
        visibility: 'private' | 'password' | 'public';
    } | null;
    merits: Merit[];
    location_id: number | null;
    location: LocationOption | null;
}

interface StatusChange {
    id: number;
    from_status: string | null;
    to_status: string;
    changed_at: string;
    // The loft check that made the change
    loft_check: { id: number; label: string } | null;
}

interface Child {
    id: number;
    name: string | null;
    ring_number: string | null;
    personal_number: string | null;
    gender: string | null;
    hatch_date: string | null;
    status: string;
    color: string | null;
    // The child's other parent; id is null when it is an external bird
    mate: {
        side: 'sire' | 'dam';
        id: number | null;
        name: string | null;
        ring_number: string | null;
        personal_number: string | null;
    } | null;
}

interface RaceRow {
    id: number;
    name: string;
    kind: RaceKind;
    status: string;
    starts_on: string | null;
    flown: number;
    clocked: number;
    best: number | null;
    best_speed: number | null;
}

const props = defineProps<{
    pigeon: Pigeon;
    children: Child[];
    meritTypes: MeritTypeOption[];
    meritLevels: MeritLevelOption[];
    meritSuggestions: MeritSuggestion[];
    // Golden Pair status of this bird's parents (null unless both are in the loft)
    parentPair: GoldenPairInfo | null;
    // Status changes, most recent first: when the bird went missing, came back, etc.
    statusHistory: StatusChange[];
    locations: LocationOption[];
    races: RaceRow[];
    // The breeding pair the bird is in now
    pair: {
        id: number;
        name: string;
        mate: { id: number; label: string } | null;
    } | null;
}>();

const label = computed(() => pigeonLabel(props.pigeon));

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pigeons', href: pigeonIndex().url },
    { title: label.value, href: pigeonShow(props.pigeon.id).url },
];

const subtitle = computed(() =>
    [
        sexLabel(props.pigeon.gender),
        [props.pigeon.bloodline, props.pigeon.color]
            .filter(Boolean)
            .join(' • '),
    ]
        .filter(Boolean)
        .join(' · '),
);

const merits = computed(() => byImportance(props.pigeon.merits));

// Pairing Analysis pre-filled with this bird on its side of the pair
const pairingAnalysisUrl = computed(() => {
    if (props.pigeon.gender === 'male')
        return pairingAnalysisIndex({ query: { sire: props.pigeon.id } }).url;
    if (props.pigeon.gender === 'female')
        return pairingAnalysisIndex({ query: { dam: props.pigeon.id } }).url;
    return pairingAnalysisIndex().url;
});

const familyUrl = computed(
    () => lineageIndex({ query: { pigeon: props.pigeon.id } }).url,
);

// ---- Tabs ----

type Tab = 'overview' | 'family' | 'races' | 'records';
const TABS: { value: Tab; label: string }[] = [
    { value: 'overview', label: 'Overview' },
    { value: 'family', label: 'Family' },
    { value: 'races', label: 'Races' },
    { value: 'records', label: 'Records' },
];

const initialTab = (): Tab => {
    if (typeof window === 'undefined') return 'overview';
    const tab = new URLSearchParams(window.location.search).get('tab');
    return TABS.some((option) => option.value === tab)
        ? (tab as Tab)
        : 'overview';
};
const tab = ref<Tab>(initialTab());

// Keep the tab in the address, so Back and a refresh come back to it
watch(tab, (value) => {
    const url = new URL(window.location.href);
    if (value === 'overview') url.searchParams.delete('tab');
    else url.searchParams.set('tab', value);
    window.history.replaceState(window.history.state, '', url);
});

// ---- Overview ----

interface ParentRow {
    key: 'S' | 'D';
    id: number | null;
    line1: string;
    line2: string;
    notes: string[];
}

const parentRow = (side: 'sire' | 'dam'): ParentRow | null => {
    const linked = props.pigeon[side];
    const key = side === 'sire' ? 'S' : 'D';
    if (linked) {
        return {
            key,
            id: linked.id,
            line1: `${linked.name || 'Unnamed'} - ${linked.ring_number || linked.personal_number || '—'}`,
            line2: linked.color ?? '',
            notes: [
                linked.remarks,
                linked.notes,
                props.pigeon[`${side}_notes`],
            ].filter((note): note is string => !!note),
        };
    }
    const name = props.pigeon[`${side}_name`];
    const ring = props.pigeon[`${side}_ring_number`];
    const color = props.pigeon[`${side}_color`];
    const remarks = props.pigeon[`${side}_notes`];
    if (!name && !ring && !color && !remarks) return null;
    return {
        key,
        id: null,
        line1: `${name || 'Unnamed'} - ${ring || '—'}`,
        line2: [color, 'from outside, not in your loft']
            .filter(Boolean)
            .join(' · '),
        notes: remarks ? [remarks] : [],
    };
};

const parents = computed(() =>
    [parentRow('sire'), parentRow('dam')].filter(
        (row): row is ParentRow => row !== null,
    ),
);

const details = computed(() =>
    [
        {
            key: 'Hatched',
            value: props.pigeon.hatch_date
                ? formatDay(props.pigeon.hatch_date)
                : 'Not recorded',
        },
        {
            key: 'Section',
            value: props.pigeon.location?.name ?? 'No section',
        },
        {
            key: 'Bred by',
            value: props.pigeon.bred_in_loft
                ? 'Your loft'
                : props.pigeon.bred_by || '—',
        },
        {
            key: 'Personal number',
            value: props.pigeon.personal_number || '—',
        },
    ].filter(Boolean),
);

const VISIBILITY = {
    public: 'Public',
    password: 'Password',
    private: 'Private',
} as const;

// ---- Family ----

// A youngster in the standard pigeon format, with this bird and its mate as the parents
const childItem = (child: Child): PigeonSearchItem => {
    const me = {
        ring_number: props.pigeon.ring_number,
        name: props.pigeon.name,
    };
    const mate = child.mate
        ? {
              ring_number: child.mate.ring_number ?? child.mate.personal_number,
              name: child.mate.name,
          }
        : null;
    const iAmSire = child.mate
        ? child.mate.side === 'dam'
        : props.pigeon.gender !== 'female';
    return {
        id: child.id,
        name: child.name,
        ring_number: child.ring_number,
        personal_number: child.personal_number,
        gender: child.gender,
        color: child.color,
        bloodline: null,
        sire: iAmSire ? me : mate,
        dam: iAmSire ? mate : me,
    };
};

const youngsterCounts = computed(() => ({
    total: props.children.length,
    cocks: props.children.filter((child) => child.gender === 'male').length,
    hens: props.children.filter((child) => child.gender === 'female').length,
}));

// ---- Records: photos of relatives and certificates ----

const isPublic = (url: string) =>
    (props.pigeon.pedigree_images_public ?? []).includes(url);

const relativePhotos = computed(() => {
    const relations = props.pigeon.pedigree_image_relations ?? {};
    // Ancestors generation by generation (father's side first), then other relatives
    const order = (relation: string) =>
        isAncestorRelation(relation)
            ? `${relation.length}:${relation.replace(/S/g, '0').replace(/D/g, '1')}`
            : `9:${relation}`;
    return (props.pigeon.pedigree_images ?? [])
        .filter((url) => relations[url])
        .map((url) => ({
            url,
            position: relations[url],
            title: relationTitle(relations[url]),
            hint: relationHint(relations[url]),
            public: isPublic(url),
        }))
        .sort((a, b) => order(a.position).localeCompare(order(b.position)));
});

const certificates = computed(() =>
    (props.pigeon.pedigree_images ?? []).filter(
        (url) => !props.pigeon.pedigree_image_relations?.[url],
    ),
);

// ---- Move to a section ----

const moving = ref(false);

const moveTo = (location: LocationOption) => {
    moving.value = true;
    router.post(
        locationPigeonsStore({ location: location.id }).url,
        { pigeon_ids: [props.pigeon.id] },
        {
            preserveScroll: true,
            onSuccess: () =>
                toast.success(`${label.value} moved to ${location.name}`),
            onError: (errors) =>
                toast.error(errors.pigeon_ids ?? 'The bird could not move'),
            onFinish: () => (moving.value = false),
        },
    );
};

// ---- Delete: type the ring to confirm ----

const showDelete = ref(false);
const deleteInput = ref('');
const deleting = ref(false);

const deleteRing = computed(
    () =>
        props.pigeon.ring_number ||
        props.pigeon.personal_number ||
        `#${props.pigeon.id}`,
);
const canDelete = computed(
    () =>
        deleteInput.value.trim().toUpperCase() ===
        deleteRing.value.toUpperCase(),
);

const openDelete = () => {
    deleteInput.value = '';
    showDelete.value = true;
};

const confirmDelete = () => {
    if (!canDelete.value) return;
    deleting.value = true;
    router.delete(pigeonDestroy(props.pigeon.id).url, {
        onSuccess: () => toast.success(`${label.value} deleted`),
        onFinish: () => (deleting.value = false),
    });
};

const SHORTCUT =
    'flex min-h-16 flex-col items-center justify-center gap-1.5 rounded-xl border bg-card px-1 text-xs font-semibold hover:bg-accent';
</script>

<template>
    <Head :title="label" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-5xl flex-col gap-4 px-4 pt-4 pb-10 md:px-7 md:pt-6"
        >
            <!-- Who the bird is -->
            <header class="flex items-start gap-3.5">
                <a
                    v-if="pigeon.photos.length"
                    :href="pigeon.photos[0]"
                    target="_blank"
                    class="relative block size-26 shrink-0 overflow-hidden rounded-2xl bg-secondary md:size-32"
                    :aria-label="`Open photo of ${label}`"
                >
                    <img
                        :src="pigeon.photos[0]"
                        :alt="label"
                        class="size-full object-cover"
                    />
                    <span
                        v-if="pigeon.photos.length > 1"
                        class="absolute right-1.5 bottom-1.5 rounded-md bg-navy/80 px-1.5 py-0.5 text-[11px] font-bold text-white"
                        >1/{{ pigeon.photos.length }}</span
                    >
                </a>
                <Link
                    v-else
                    :href="pigeonEdit(pigeon.id).url"
                    class="flex size-26 shrink-0 flex-col items-center justify-center gap-1 rounded-2xl bg-secondary text-[11px] font-semibold text-muted-foreground md:size-32"
                >
                    <Bird class="size-10 opacity-60" aria-hidden="true" />
                    Add photo
                </Link>

                <div class="flex min-w-0 flex-1 flex-col gap-1">
                    <h1
                        class="text-2xl leading-7 font-bold break-words md:text-[28px] md:leading-9"
                    >
                        {{ pigeon.name || 'Unnamed' }}
                    </h1>
                    <p
                        v-if="pigeon.ring_number || pigeon.personal_number"
                        class="text-xl leading-6 font-semibold tracking-wide tabular-nums"
                    >
                        {{ pigeon.ring_number || pigeon.personal_number }}
                    </p>
                    <p
                        v-if="subtitle"
                        class="text-[13px] text-muted-foreground"
                    >
                        {{ subtitle }}
                    </p>
                </div>

                <div class="flex shrink-0 gap-1">
                    <Link
                        :href="pigeonEdit(pigeon.id).url"
                        class="flex h-11 items-center gap-1.5 rounded-lg px-3 text-[15px] font-bold hover:bg-accent md:border md:bg-card md:text-sm"
                    >
                        <Pencil
                            class="hidden size-4 md:block"
                            aria-hidden="true"
                        />
                        Edit
                    </Link>
                    <DropdownMenu>
                        <DropdownMenuTrigger
                            class="flex size-11 items-center justify-center rounded-lg hover:bg-accent md:border md:bg-card"
                            aria-label="More: pedigree, print, delete"
                        >
                            <Ellipsis class="size-5" aria-hidden="true" />
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuItem as-child>
                                <Link :href="editPedigree(pigeon.id).url">
                                    <Network class="size-4" />
                                    Fill in ancestors
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <a
                                    :href="printPedigree(pigeon.id).url"
                                    target="_blank"
                                >
                                    <Printer class="size-4" />
                                    Print pedigree
                                </a>
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem
                                class="text-destructive focus:text-destructive"
                                @select="openDelete"
                            >
                                <Trash2 class="size-4" />
                                Delete pigeon
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>

            <!-- Status (tap to change) and merits -->
            <div class="flex flex-wrap items-center gap-1.5">
                <PigeonStatusMenu
                    :pigeon="pigeon"
                    :label="label"
                    class="h-9 px-3 text-[13px]"
                />
                <span
                    v-if="pigeon.status_since"
                    class="mr-1 text-xs text-muted-foreground"
                    >since {{ formatDay(pigeon.status_since) }}</span
                >
                <MeritBadge
                    v-for="(merit, index) in merits"
                    :key="`${merit.type}-${index}`"
                    :merit="merit"
                />
            </div>

            <!-- The four ways on from a bird -->
            <nav
                aria-label="Shortcuts"
                class="grid grid-cols-4 gap-2 md:max-w-xl"
            >
                <Link :href="pigeonPedigree(pigeon.id).url" :class="SHORTCUT">
                    <Network class="size-5" aria-hidden="true" />
                    Pedigree
                </Link>
                <Link :href="familyUrl" :class="SHORTCUT">
                    <GitFork class="size-5" aria-hidden="true" />
                    Family
                </Link>
                <Link :href="pairingAnalysisUrl" :class="SHORTCUT">
                    <FlaskConical class="size-5" aria-hidden="true" />
                    Test a pair
                </Link>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        :class="SHORTCUT"
                        :disabled="moving || !locations.length"
                        :aria-label="
                            locations.length
                                ? 'Move to another section'
                                : 'Move: add a section on the Locations page first'
                        "
                    >
                        <MapPin class="size-5" aria-hidden="true" />
                        Move
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <DropdownMenuLabel>Move to section</DropdownMenuLabel>
                        <DropdownMenuItem
                            v-for="location in locations"
                            :key="location.id"
                            :disabled="location.id === pigeon.location_id"
                            @select="moveTo(location)"
                        >
                            {{ location.name }}
                            <span
                                v-if="location.id === pigeon.location_id"
                                class="ml-auto text-xs text-muted-foreground"
                                >here now</span
                            >
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </nav>

            <!-- About this bird -->
            <div
                role="tablist"
                aria-label="About this bird"
                class="grid grid-cols-4 gap-1 rounded-xl bg-muted p-1 md:max-w-xl"
            >
                <button
                    v-for="option in TABS"
                    :id="`tab-${option.value}`"
                    :key="option.value"
                    type="button"
                    role="tab"
                    :aria-selected="tab === option.value"
                    :aria-controls="`panel-${option.value}`"
                    class="h-10 rounded-[9px] text-sm transition-colors"
                    :class="
                        tab === option.value
                            ? 'bg-card font-bold shadow-xs'
                            : 'font-semibold text-muted-foreground hover:text-foreground'
                    "
                    @click="tab = option.value"
                >
                    {{ option.label }}
                </button>
            </div>

            <!-- Overview -->
            <div
                v-if="tab === 'overview'"
                id="panel-overview"
                role="tabpanel"
                aria-labelledby="tab-overview"
                class="grid items-start gap-3 lg:grid-cols-2"
            >
                <section
                    aria-labelledby="parents-title"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <div
                        class="flex items-center justify-between gap-2 px-3.5 pt-3 pb-1"
                    >
                        <h2 id="parents-title" class="text-base font-bold">
                            Parents
                        </h2>
                        <GoldenPairBadge
                            v-if="parentPair?.golden"
                            :winners="parentPair.winner_count"
                            :offspring="parentPair.offspring"
                        />
                    </div>
                    <component
                        :is="parent.id ? Link : 'div'"
                        v-for="parent in parents"
                        :key="parent.key"
                        :href="
                            parent.id ? pigeonShow(parent.id).url : undefined
                        "
                        class="flex gap-2.5 border-t px-3.5 py-2.5"
                        :class="{ 'hover:bg-accent/60': parent.id }"
                    >
                        <span
                            class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-navy text-[13px] font-bold text-gold"
                            :aria-label="parent.key === 'S' ? 'Sire' : 'Dam'"
                            >{{ parent.key }}</span
                        >
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="truncate text-sm font-semibold">{{
                                parent.line1
                            }}</span>
                            <span
                                v-if="parent.line2"
                                class="text-xs text-muted-foreground"
                                >{{ parent.line2 }}</span
                            >
                            <span
                                v-for="(note, index) in parent.notes"
                                :key="index"
                                class="line-clamp-2 text-xs text-muted-foreground italic"
                                >{{ note }}</span
                            >
                        </span>
                        <ChevronRight
                            v-if="parent.id"
                            class="mt-1.5 size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </component>
                    <div
                        v-if="!parents.length"
                        class="flex items-center justify-between gap-3 border-t px-3.5 py-3 text-sm text-muted-foreground"
                    >
                        No parents recorded
                        <Link
                            :href="pigeonEdit(pigeon.id).url"
                            class="font-semibold text-foreground hover:underline"
                            >Add parents</Link
                        >
                    </div>
                </section>

                <section
                    aria-labelledby="details-title"
                    class="rounded-2xl border bg-card px-3.5 pt-1 pb-1"
                >
                    <h2
                        id="details-title"
                        class="mt-2.5 mb-1 text-base font-bold"
                    >
                        Details
                    </h2>
                    <dl>
                        <div
                            v-for="(detail, index) in details"
                            :key="detail.key"
                            class="flex justify-between gap-3 py-2 text-sm"
                            :class="{ 'border-t': index > 0 }"
                        >
                            <dt class="text-muted-foreground">
                                {{ detail.key }}
                            </dt>
                            <dd class="text-right font-semibold">
                                {{ detail.value }}
                            </dd>
                        </div>
                        <div
                            v-if="pair"
                            class="flex justify-between gap-3 border-t py-2 text-sm"
                        >
                            <dt class="text-muted-foreground">In pair</dt>
                            <dd class="text-right font-semibold">
                                <Link
                                    :href="pairingShow(pair.id).url"
                                    class="hover:underline"
                                    >{{ pair.name
                                    }}<template v-if="pair.mate">
                                        with {{ pair.mate.label }}</template
                                    ></Link
                                >
                            </dd>
                        </div>
                    </dl>
                </section>

                <section
                    aria-labelledby="notes-title"
                    class="flex flex-col gap-2.5 rounded-2xl border bg-card px-3.5 py-3"
                >
                    <div class="flex items-center justify-between">
                        <h2 id="notes-title" class="text-base font-bold">
                            Notes
                        </h2>
                        <Link
                            :href="pigeonEdit(pigeon.id).url"
                            class="text-[13px] font-semibold hover:underline"
                            >Edit</Link
                        >
                    </div>
                    <div class="flex flex-col gap-0.5">
                        <span
                            class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                            >On the pedigree</span
                        >
                        <p class="text-sm whitespace-pre-wrap">
                            {{ pigeon.remarks || 'No remarks yet.' }}
                        </p>
                    </div>
                    <div
                        class="flex flex-col gap-0.5 rounded-lg bg-muted p-2.5"
                    >
                        <span
                            class="flex items-center gap-1 text-xs font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            <Lock class="size-3" aria-hidden="true" />
                            Private
                        </span>
                        <p class="text-sm whitespace-pre-wrap">
                            {{ pigeon.notes || 'No private notes.' }}
                        </p>
                    </div>
                </section>

                <section
                    aria-labelledby="pedigree-title"
                    class="flex flex-col gap-3 rounded-2xl bg-navy p-3.5 text-white"
                >
                    <div class="flex items-center justify-between gap-2">
                        <h2 id="pedigree-title" class="text-base font-bold">
                            Pedigree
                        </h2>
                        <span
                            v-if="pigeon.pedigree"
                            class="rounded-md px-2 py-0.5 text-xs font-bold uppercase"
                            :class="
                                pigeon.pedigree.visibility === 'private'
                                    ? 'bg-white/15 text-white'
                                    : 'bg-gold text-navy'
                            "
                            >{{ VISIBILITY[pigeon.pedigree.visibility] }}</span
                        >
                    </div>
                    <p class="text-[13px] text-white/75">
                        Five generations, with photos of the bird and its
                        ancestors.<template v-if="pigeon.pedigree">
                            No. {{ pigeon.pedigree.serial }}</template
                        >
                    </p>
                    <div class="grid grid-cols-2 gap-2">
                        <Link
                            :href="pigeonPedigree(pigeon.id).url"
                            class="flex h-11 items-center justify-center rounded-xl bg-white text-sm font-bold text-navy hover:bg-white/90"
                            >Open</Link
                        >
                        <Link
                            :href="editPedigree(pigeon.id).url"
                            class="flex h-11 items-center justify-center rounded-xl border border-white/25 text-sm font-semibold hover:bg-white/10"
                            >Fill in ancestors</Link
                        >
                    </div>
                </section>
            </div>

            <!-- Family -->
            <div
                v-else-if="tab === 'family'"
                id="panel-family"
                role="tabpanel"
                aria-labelledby="tab-family"
                class="flex flex-col gap-3"
            >
                <div class="grid grid-cols-3 gap-2 md:max-w-xl">
                    <div class="flex flex-col rounded-xl border bg-card p-2.5">
                        <span class="text-[22px] font-bold">{{
                            youngsterCounts.total
                        }}</span>
                        <span class="text-xs text-muted-foreground"
                            >youngsters</span
                        >
                    </div>
                    <div class="flex flex-col rounded-xl border bg-card p-2.5">
                        <span class="text-[22px] font-bold">{{
                            youngsterCounts.cocks
                        }}</span>
                        <span class="text-xs text-muted-foreground">cocks</span>
                    </div>
                    <div class="flex flex-col rounded-xl border bg-card p-2.5">
                        <span class="text-[22px] font-bold">{{
                            youngsterCounts.hens
                        }}</span>
                        <span class="text-xs text-muted-foreground">hens</span>
                    </div>
                </div>

                <section
                    aria-labelledby="youngsters-title"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <div
                        class="flex items-baseline justify-between px-3.5 pt-3 pb-2"
                    >
                        <h2 id="youngsters-title" class="text-base font-bold">
                            Youngsters
                        </h2>
                        <Link
                            :href="familyUrl"
                            class="text-[13px] font-semibold hover:underline"
                            >Full family ›</Link
                        >
                    </div>
                    <Link
                        v-for="child in children"
                        :key="child.id"
                        :href="pigeonShow(child.id).url"
                        class="block border-t px-3.5 py-2.5 hover:bg-accent/60"
                    >
                        <PigeonSearchResult :pigeon="childItem(child)">
                            <template #aside>
                                <span class="ml-auto flex shrink-0 gap-1">
                                    <span
                                        v-if="sexLabel(child.gender)"
                                        class="rounded-[5px] bg-muted px-1.5 py-px text-[11px] font-semibold"
                                        >{{ sexLabel(child.gender) }}</span
                                    >
                                    <span
                                        class="rounded-full px-2 py-px text-[11px] font-semibold"
                                        :class="
                                            statusStyle(child.status).className
                                        "
                                        >{{
                                            statusStyle(child.status).label
                                        }}</span
                                    >
                                </span>
                            </template>
                            <div v-if="child.hatch_date">
                                Hatched {{ formatDay(child.hatch_date) }}
                            </div>
                        </PigeonSearchResult>
                    </Link>
                    <p
                        v-if="!children.length"
                        class="border-t px-3.5 py-4 text-sm text-muted-foreground"
                    >
                        No youngsters recorded for this bird yet.
                    </p>
                </section>
            </div>

            <!-- Races -->
            <div
                v-else-if="tab === 'races'"
                id="panel-races"
                role="tabpanel"
                aria-labelledby="tab-races"
                class="flex flex-col gap-2.5"
            >
                <Link
                    v-for="race in races"
                    :key="race.id"
                    :href="raceShow({ race: race.id }).url"
                    class="flex items-center gap-3 rounded-2xl border bg-card px-3.5 py-3 hover:bg-accent/60"
                >
                    <span class="flex min-w-0 flex-1 flex-col gap-1">
                        <span class="flex flex-wrap items-center gap-2">
                            <span class="text-[15px] font-bold">{{
                                race.name
                            }}</span>
                            <span
                                :class="[
                                    kindTagClass,
                                    KIND_TAGS[race.kind]?.className,
                                    'px-1.5 py-0.5 text-[10px]',
                                ]"
                                >{{
                                    KIND_TAGS[race.kind]?.label ?? race.kind
                                }}</span
                            >
                        </span>
                        <span class="text-[13px] text-muted-foreground">
                            <template v-if="race.flown">
                                {{ race.flown }}
                                {{ race.flown === 1 ? 'flight' : 'flights' }} ·
                                {{ race.clocked }} home
                                <template v-if="race.best">
                                    · best {{ ordinal(race.best) }}</template
                                >
                                <template v-if="race.best_speed">
                                    ·
                                    {{ formatSpeed(race.best_speed) }}
                                    m/min</template
                                >
                            </template>
                            <template v-else>Entered, no results yet</template>
                            <template v-if="race.starts_on">
                                · {{ formatDay(race.starts_on) }}</template
                            >
                        </span>
                    </span>
                    <ChevronRight
                        class="size-4 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
                <div
                    v-if="!races.length"
                    class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-8 text-center"
                >
                    <p class="text-sm text-muted-foreground">
                        {{ pigeon.name || 'This bird' }} is not in any race yet.
                    </p>
                    <Link
                        :href="racesIndex().url"
                        class="text-sm font-semibold hover:underline"
                        >Go to Races</Link
                    >
                </div>
            </div>

            <!-- Records: merits, status history, photos and certificates -->
            <div
                v-else
                id="panel-records"
                role="tabpanel"
                aria-labelledby="tab-records"
                class="flex flex-col gap-3"
            >
                <PigeonMerits
                    :pigeon-id="pigeon.id"
                    :merits="pigeon.merits"
                    :merit-types="meritTypes"
                    :merit-levels="meritLevels"
                    :suggestions="meritSuggestions"
                />

                <section
                    aria-labelledby="history-title"
                    class="flex flex-col gap-2 rounded-2xl border bg-card px-3.5 py-3"
                >
                    <h2 id="history-title" class="text-base font-bold">
                        Status history
                    </h2>
                    <ol v-if="statusHistory.length" class="flex flex-col gap-2">
                        <li
                            v-for="change in statusHistory"
                            :key="change.id"
                            class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px]"
                        >
                            <b class="font-semibold">{{
                                formatCheckDate(change.changed_at)
                            }}</b>
                            <span v-if="change.from_status"
                                >{{
                                    statusStyle(change.from_status).label
                                }}
                                →</span
                            >
                            <span
                                class="rounded-full px-2 py-px text-[11px] font-semibold"
                                :class="statusStyle(change.to_status).className"
                                >{{ statusStyle(change.to_status).label }}</span
                            >
                            <Link
                                v-if="change.loft_check"
                                :href="
                                    loftCheckShow({
                                        loftCheck: change.loft_check.id,
                                    }).url
                                "
                                class="text-xs text-muted-foreground hover:underline"
                                >Loft check: {{ change.loft_check.label }}</Link
                            >
                        </li>
                    </ol>
                    <p v-else class="text-[13px] text-muted-foreground">
                        No status changes recorded.
                    </p>
                </section>

                <section
                    aria-labelledby="photos-title"
                    class="flex flex-col gap-3 rounded-2xl border bg-card px-3.5 py-3"
                >
                    <div class="flex items-center justify-between">
                        <h2 id="photos-title" class="text-base font-bold">
                            Photos, certificates, relatives
                        </h2>
                        <Link
                            :href="pigeonEdit(pigeon.id).url"
                            class="text-[13px] font-semibold hover:underline"
                            >Add</Link
                        >
                    </div>
                    <p class="text-[13px] text-muted-foreground">
                        {{ pigeon.photos.length }}
                        {{ pigeon.photos.length === 1 ? 'photo' : 'photos' }} ·
                        {{ certificates.length }}
                        {{
                            certificates.length === 1
                                ? 'certificate'
                                : 'certificates'
                        }}
                        · {{ relativePhotos.length }}
                        {{
                            relativePhotos.length === 1
                                ? 'photo of a relative'
                                : 'photos of relatives'
                        }}
                    </p>

                    <div
                        v-if="pigeon.photos.length"
                        class="grid grid-cols-3 gap-2 sm:grid-cols-4"
                    >
                        <a
                            v-for="(photo, index) in pigeon.photos"
                            :key="photo"
                            :href="photo"
                            target="_blank"
                            class="block overflow-hidden rounded-lg border bg-muted"
                        >
                            <!-- The whole photo, never cropped: birds are often shot upright or in the hand -->
                            <img
                                :src="photo"
                                :alt="`${label} photo ${index + 1}`"
                                loading="lazy"
                                class="aspect-square w-full object-contain"
                            />
                        </a>
                    </div>

                    <div
                        v-if="relativePhotos.length"
                        class="flex flex-col gap-2"
                    >
                        <h3 class="text-sm font-semibold">Relatives</h3>
                        <div class="grid grid-cols-3 gap-3 sm:grid-cols-4">
                            <a
                                v-for="photo in relativePhotos"
                                :key="photo.url"
                                :href="photo.url"
                                target="_blank"
                                class="group block min-w-0"
                            >
                                <div
                                    class="aspect-square overflow-hidden rounded-md border bg-muted"
                                >
                                    <img
                                        :src="photo.url"
                                        :alt="`${label} ${photo.title}`"
                                        loading="lazy"
                                        class="size-full object-cover"
                                    />
                                </div>
                                <p class="mt-1 truncate text-xs font-medium">
                                    {{ photo.title }}
                                </p>
                                <p
                                    v-if="photo.hint"
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ photo.hint }}
                                </p>
                                <p
                                    class="flex items-center gap-1 text-[11px]"
                                    :class="
                                        photo.public
                                            ? 'text-emerald-700 dark:text-emerald-400'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <Eye
                                        v-if="photo.public"
                                        class="size-3 shrink-0"
                                    />
                                    <Lock v-else class="size-3 shrink-0" />
                                    {{
                                        photo.public ? 'On pedigree' : 'Private'
                                    }}
                                </p>
                            </a>
                        </div>
                    </div>

                    <div v-if="certificates.length" class="flex flex-col gap-2">
                        <h3 class="text-sm font-semibold">
                            Certificates &amp; documents
                        </h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div
                                v-for="(image, index) in certificates"
                                :key="image"
                                class="flex flex-col gap-1"
                            >
                                <a
                                    :href="image"
                                    target="_blank"
                                    class="block overflow-hidden rounded-lg border"
                                >
                                    <img
                                        :src="image"
                                        :alt="`${label} certificate ${index + 1}`"
                                        loading="lazy"
                                        class="w-full object-contain"
                                    />
                                </a>
                                <p
                                    class="flex items-center gap-1 text-xs"
                                    :class="
                                        isPublic(image)
                                            ? 'text-emerald-700 dark:text-emerald-400'
                                            : 'text-muted-foreground'
                                    "
                                >
                                    <Eye
                                        v-if="isPublic(image)"
                                        class="size-3.5 shrink-0"
                                    />
                                    <Lock v-else class="size-3.5 shrink-0" />
                                    {{
                                        isPublic(image)
                                            ? 'Shown on the pedigree'
                                            : 'Private, only you see it'
                                    }}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <!-- Delete: type the ring number to confirm -->
        <Dialog v-model:open="showDelete">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        class="flex items-center gap-2 text-destructive"
                    >
                        <AlertTriangle class="size-5" />
                        Delete {{ label }}?
                    </DialogTitle>
                    <DialogDescription class="text-left">
                        This removes <strong>{{ deleteRing }}</strong> with its
                        photos and records. It cannot be undone. To mark a bird
                        that died or went missing, change its status instead.
                    </DialogDescription>
                </DialogHeader>
                <form
                    class="flex flex-col gap-2"
                    @submit.prevent="confirmDelete"
                >
                    <label for="confirm-delete" class="text-sm font-medium"
                        >Type {{ deleteRing }} to confirm</label
                    >
                    <input
                        id="confirm-delete"
                        v-model="deleteInput"
                        autocomplete="off"
                        class="h-11 rounded-lg border bg-background px-3 font-mono uppercase outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                    <DialogFooter class="mt-2 flex-col gap-2 sm:flex-row">
                        <button
                            type="button"
                            class="h-11 rounded-lg border px-4 text-sm font-semibold hover:bg-accent"
                            @click="showDelete = false"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            class="h-11 rounded-lg bg-destructive px-4 text-sm font-bold text-white disabled:opacity-50"
                            :disabled="!canDelete || deleting"
                        >
                            {{ deleting ? 'Deleting…' : 'Delete' }}
                        </button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
