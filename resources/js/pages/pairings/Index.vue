<script setup lang="ts">
// The breeding board: walk the nest boxes. Every pair together, where its nest is in the round, and the one step
// to tap next (eggs laid, hatched, ring, wean), the nests that need the user first.
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import { useNestActions } from '@/composables/useNestActions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, parseDay } from '@/lib/races';
import { index as locationsIndex } from '@/routes/locations';
import {
    create as pairingsCreate,
    index as pairingsIndex,
    show as pairingsShow,
} from '@/routes/pairings';
import type { BreadcrumbItem } from '@/types';
import type {
    BoardBird,
    BoardPair,
    BoardStage,
    StageCounts,
} from '@/types/breeding';
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';
import { ChevronRight, LoaderCircle, Plus, Search, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const props = defineProps<{
    today: string;
    pairings: Paginated<BoardPair>;
    // Locations marked as breeding locations, one tab each
    breedingLocations: { id: number; name: string; pairings_count: number }[];
    // Pairs under the current filters across every location
    allCount: number;
    stageCounts: StageCounts;
    latestClutches: Record<number, number | null>;
    filters: {
        search?: string;
        per_page?: number | string;
        status: 'active' | 'inactive';
        stage: BoardStage | null;
        location: number | null;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Breeding', href: pairingsIndex().url },
];

// Hatch, ring and wean days, as on the server (NestStage)
const HATCH_DUE_DAY = 17;
const CLEAR_AFTER_DAY = 22;
const RING_FROM_DAY = 5;
const WEAN_FROM_DAY = 28;

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

const season = computed(() => parseDay(props.today).getFullYear());

// ---- Location, stage and search: each reloads the board ----

const search = ref(props.filters.search ?? '');
const searchOpen = ref(!!props.filters.search);

const visit = (changes: {
    location?: number | null;
    stage?: BoardStage | null;
    search?: string;
}) => {
    const next = {
        location: props.filters.location,
        stage: props.filters.stage,
        search: search.value.trim(),
        ...changes,
    };
    router.get(
        pairingsIndex().url,
        {
            location: next.location || undefined,
            stage: next.stage || undefined,
            search: next.search || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

// Typed searches reload after a pause; one already applied (or just cleared by a button) doesn't reload again
watch(
    search,
    useDebounceFn(() => {
        if (search.value.trim() !== (props.filters.search ?? '')) visit({});
    }, 300),
);

const closeSearch = () => {
    searchOpen.value = false;
    if (search.value) {
        search.value = '';
        visit({ search: '' });
    }
};

const locationTabs = computed(() => [
    { id: null as number | null, label: 'All', count: props.allCount },
    ...props.breedingLocations.map((location) => ({
        id: location.id as number | null,
        label: location.name,
        count: location.pairings_count,
    })),
]);

const stageChips = computed(() => [
    {
        key: 'needs' as const,
        label: 'Needs you',
        count: props.stageCounts.needs,
    },
    {
        key: 'sitting' as const,
        label: 'Sitting',
        count: props.stageCounts.sitting,
    },
    {
        key: 'feeding' as const,
        label: 'Feeding',
        count: props.stageCounts.feeding,
    },
    { key: 'empty' as const, label: 'Empty', count: props.stageCounts.empty },
    { key: 'ended' as const, label: 'Ended', count: props.stageCounts.ended },
]);

const pickStage = (stage: BoardStage) =>
    visit({ stage: props.filters.stage === stage ? null : stage });

// A pair created from a location tab is bred there, and its sire and dam are moved there
const createHref = computed(
    () =>
        pairingsCreate({
            query: { location: props.filters.location ?? undefined },
        }).url,
);

// ---- The board: one page at a time, "Show more" adds the next under it ----

const rows = ref<BoardPair[]>([...props.pairings.data]);
let appending = false;
const loadingMore = ref(false);

watch(
    () => props.pairings,
    (page) => {
        if (appending) {
            const seen = new Set(rows.value.map((row) => row.id));
            rows.value = [
                ...rows.value,
                ...page.data.filter((row) => !seen.has(row.id)),
            ];
        } else {
            rows.value = [...page.data];
        }
        appending = false;
    },
);

const hasMore = computed(
    () => props.pairings.current_page < props.pairings.last_page,
);

const loadMore = () => {
    appending = true;
    router.get(
        pairingsIndex().url,
        {
            location: props.filters.location || undefined,
            stage: props.filters.stage || undefined,
            search: props.filters.search || undefined,
            page: props.pairings.current_page + 1,
        },
        {
            only: ['pairings'],
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            onStart: () => (loadingMore.value = true),
            onFinish: () => (loadingMore.value = false),
        },
    );
};

// ---- One card per pair ----

const { busy, eggsLaid, hatchedToday, markClear, markWeaned, ringHref } =
    useNestActions();

const birdLabel = (bird: BoardBird | null) =>
    bird
        ? [bird.name, bird.ring_number].filter(Boolean).join(' ') || 'Unnamed'
        : '?';

const addDays = (day: string, days: number) => {
    const date = parseDay(day);
    date.setDate(date.getDate() + days);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

type Tone = 'muted' | 'sitting' | 'overdue' | 'feeding';

const DAY_BOX: Record<Tone, string> = {
    muted: 'bg-muted text-muted-foreground',
    sitting:
        'bg-amber-50 text-amber-900 dark:bg-amber-400/15 dark:text-amber-200',
    overdue: 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300',
    feeding: 'bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300',
};

const EDGE: Record<string, string> = {
    hatch: 'border-amber-400 dark:border-amber-400/70',
    clear: 'border-red-300 dark:border-red-500/60',
    ring: 'border-blue-300 dark:border-blue-500/60',
    wean: 'border-green-300 dark:border-green-500/60',
};

const STEPS = ['Eggs', 'Hatch', 'Ring', 'Wean'] as const;

interface CardAction {
    key: string;
    label: string;
    danger?: boolean;
    href?: string;
    run?: () => void;
}

interface Card {
    pair: BoardPair;
    href: string;
    birds: string;
    dayLabel: string;
    day: string;
    tone: Tone;
    edge: string;
    state: string;
    // 0 eggs, 1 hatch, 2 ring, 3 wean: the step the nest is at
    step: number;
    action: CardAction | null;
    wait: string;
}

const toCard = (pair: BoardPair): Card => {
    const nest = pair.nest!;
    const clutch = nest.clutch;
    const base = {
        pair,
        href: pairingsShow(pair.id).url,
        birds: `${birdLabel(pair.sire)} × ${birdLabel(pair.dam)}`,
        edge: nest.task ? EDGE[nest.task] : '',
        wait: '',
        action: null,
    };

    if (nest.stage === 'empty' || !clutch) {
        return {
            ...base,
            dayLabel: 'NEST',
            day: '–',
            tone: 'muted',
            state: pair.rounds
                ? `Empty · ${plural(pair.rounds, 'round')} so far`
                : 'No eggs yet',
            step: 0,
            action: {
                key: `eggs-${pair.id}`,
                label: 'Eggs laid today',
                run: () =>
                    eggsLaid(
                        `eggs-${pair.id}`,
                        pair.id,
                        props.today,
                        `${pair.name}: eggs laid today`,
                        (page) =>
                            (
                                page.props.latestClutches as Record<
                                    number,
                                    number | null
                                >
                            )?.[pair.id],
                    ),
            },
        };
    }

    if (nest.stage === 'sitting') {
        const laid = clutch.eggs_laid_date;
        const overdue = nest.day !== null && nest.day >= CLEAR_AFTER_DAY;
        const due = nest.day !== null && nest.day >= HATCH_DUE_DAY;
        const card: Card = {
            ...base,
            dayLabel: 'DAY',
            day: nest.day === null ? '?' : String(nest.day),
            tone: overdue ? 'overdue' : 'sitting',
            state: laid
                ? `Eggs since ${formatDay(laid)}${overdue ? ` · past day ${CLEAR_AFTER_DAY}` : due ? ' · due now' : ''}`
                : 'Sitting · lay date not recorded',
            step: 1,
        };
        if (overdue) {
            card.action = {
                key: `clear-${clutch.id}`,
                label: 'Mark eggs clear',
                danger: true,
                run: () => markClear(pair.id, clutch, pair.name),
            };
        } else if (due) {
            card.action = {
                key: `hatch-${clutch.id}`,
                label: 'Hatched today',
                run: () =>
                    hatchedToday(pair.id, clutch, props.today, pair.name),
            };
        } else {
            card.wait = laid
                ? `Hatch due ${formatDay(addDays(laid, HATCH_DUE_DAY))} · nothing to do`
                : 'Open the pair to record the lay date';
        }
        return card;
    }

    // Feeding youngsters
    const hatched = clutch.hatched_date;
    const card: Card = {
        ...base,
        dayLabel: 'AGE',
        day: nest.day === null ? '?' : String(nest.day),
        tone: 'feeding',
        state: [
            nest.ringed
                ? `${plural(nest.ringed, 'youngster')} ringed`
                : 'Not ringed yet',
            hatched ? `hatched ${formatDay(hatched)}` : '',
        ]
            .filter(Boolean)
            .join(' · '),
        step: nest.ringed ? 3 : 2,
    };
    if (nest.task === 'wean') {
        card.action = {
            key: `wean-${clutch.id}`,
            label: 'Weaned',
            run: () => markWeaned(pair.id, clutch, pair.name),
        };
    } else if (!nest.ringed) {
        card.action = {
            key: `ring-${clutch.id}`,
            label: 'Ring youngsters',
            href: ringHref(
                {
                    id: pair.id,
                    sire_id: pair.sire?.id,
                    dam_id: pair.dam?.id,
                },
                clutch,
            ),
        };
        if (nest.day !== null && nest.day < RING_FROM_DAY)
            card.wait = `Rings go on from day ${RING_FROM_DAY}`;
    } else {
        const left = nest.day === null ? null : WEAN_FROM_DAY - nest.day;
        card.wait =
            left === null
                ? 'Weaning at about four weeks'
                : `Weaning in ${plural(left, 'day')}`;
    }
    return card;
};

const cards = computed(() =>
    rows.value.filter((pair) => pair.nest).map(toCard),
);
const ended = computed(() => rows.value.filter((pair) => !pair.nest));

const emptyMessage = computed(() => {
    if (props.filters.search)
        return `No pair matches “${props.filters.search}”.`;
    switch (props.filters.stage) {
        case 'needs':
            return 'No nest needs you right now.';
        case 'sitting':
            return 'No pair is sitting eggs.';
        case 'feeding':
            return 'No pair is feeding youngsters.';
        case 'empty':
            return 'Every nest has eggs or youngsters.';
        case 'ended':
            return 'No pair has ended yet.';
        default:
            return null;
    }
});
</script>

<template>
    <Head title="Breeding" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-3 px-3 pt-4 pb-6 sm:px-4 md:px-6 md:pt-6"
        >
            <!-- Header -->
            <div class="flex items-center justify-between gap-3 px-1">
                <div class="flex min-w-0 flex-col">
                    <h1 class="text-[26px] leading-8 font-bold">Breeding</h1>
                    <span class="text-[13px] text-muted-foreground">
                        {{ plural(stageCounts.together, 'pair') }} together ·
                        {{ season }} season
                    </span>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button
                        type="button"
                        class="flex size-11 items-center justify-center rounded-[10px] border bg-card hover:bg-accent"
                        :aria-expanded="searchOpen"
                        aria-label="Find a pair"
                        @click="
                            searchOpen ? closeSearch() : (searchOpen = true)
                        "
                    >
                        <X v-if="searchOpen" class="size-4.5" />
                        <Search v-else class="size-4.5" />
                    </button>
                    <Link
                        :href="createHref"
                        class="flex h-11 items-center gap-1.5 rounded-[10px] border bg-card px-3.5 text-sm font-bold hover:bg-accent"
                    >
                        <Plus class="size-4" aria-hidden="true" />
                        New pair
                    </Link>
                </div>
            </div>

            <label
                v-if="searchOpen"
                class="flex h-12 items-center gap-2 rounded-xl border bg-card px-3 focus-within:ring-2 focus-within:ring-ring"
            >
                <Search
                    class="size-4.5 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    v-model="search"
                    type="search"
                    autofocus
                    autocomplete="off"
                    placeholder="Pair name, or ring or name of a bird"
                    aria-label="Find a pair"
                    class="h-full min-w-0 flex-1 bg-transparent text-base outline-none"
                />
            </label>

            <!-- Breeding location -->
            <div
                v-if="breedingLocations.length"
                class="-mx-3 overflow-x-auto px-3 sm:mx-0 sm:px-0"
            >
                <div
                    role="tablist"
                    aria-label="Breeding location"
                    class="flex min-w-max gap-1 rounded-xl bg-muted p-1 sm:min-w-0"
                >
                    <button
                        v-for="tab in locationTabs"
                        :key="tab.id ?? 'all'"
                        type="button"
                        role="tab"
                        :aria-selected="filters.location === tab.id"
                        class="h-10 flex-1 rounded-[9px] px-3 text-[13px] whitespace-nowrap"
                        :class="
                            filters.location === tab.id
                                ? 'bg-card font-bold shadow-xs'
                                : 'font-semibold text-muted-foreground hover:text-foreground'
                        "
                        @click="visit({ location: tab.id })"
                    >
                        {{ tab.label }} {{ tab.count }}
                    </button>
                </div>
            </div>
            <p v-else class="px-1 text-[13px] text-muted-foreground">
                Breed in more than one loft or section? Mark them as breeding
                locations on
                <Link
                    :href="locationsIndex().url"
                    class="font-semibold underline underline-offset-2 hover:text-foreground"
                    >Locations</Link
                >
                to give each its own tab here.
            </p>

            <!-- Stage -->
            <div
                class="-mx-3 flex gap-1.5 overflow-x-auto px-3 pb-0.5 sm:mx-0 sm:px-0"
                role="group"
                aria-label="Show nests"
            >
                <button
                    v-for="chip in stageChips"
                    :key="chip.key"
                    type="button"
                    :aria-pressed="filters.stage === chip.key"
                    class="flex h-9 flex-none items-center gap-1.5 rounded-full border px-3 text-[13px] font-semibold"
                    :class="
                        filters.stage === chip.key
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'bg-card hover:bg-accent'
                    "
                    @click="pickStage(chip.key)"
                >
                    {{ chip.label }}
                    <span
                        :class="
                            filters.stage === chip.key
                                ? 'opacity-80'
                                : chip.key === 'needs' && chip.count
                                  ? 'font-bold text-amber-700 dark:text-amber-300'
                                  : 'text-muted-foreground'
                        "
                        >{{ chip.count }}</span
                    >
                </button>
            </div>

            <!-- Nests -->
            <div
                v-if="cards.length"
                class="grid gap-2.5 pt-1 md:grid-cols-2 xl:grid-cols-3"
            >
                <article
                    v-for="card in cards"
                    :key="card.pair.id"
                    class="flex flex-col gap-2.5 rounded-2xl border bg-card p-3"
                    :class="card.edge"
                >
                    <div class="flex items-start gap-2.5">
                        <div
                            class="flex size-13 flex-none flex-col items-center justify-center rounded-xl"
                            :class="DAY_BOX[card.tone]"
                        >
                            <span
                                class="text-[10px] font-bold tracking-[0.05em]"
                                >{{ card.dayLabel }}</span
                            >
                            <span class="text-xl leading-[22px] font-bold">{{
                                card.day
                            }}</span>
                        </div>
                        <Link
                            :href="card.href"
                            class="flex min-w-0 flex-1 flex-col gap-0.5"
                        >
                            <span class="flex flex-wrap items-center gap-1.5">
                                <b class="text-base">{{ card.pair.name }}</b>
                                <GoldenPairBadge
                                    v-if="card.pair.golden_pair?.golden"
                                    :winners="
                                        card.pair.golden_pair.winner_count
                                    "
                                    :offspring="card.pair.golden_pair.offspring"
                                />
                            </span>
                            <span class="truncate text-[13px]">{{
                                card.birds
                            }}</span>
                            <span class="text-xs text-muted-foreground">
                                {{ card.state
                                }}<template
                                    v-if="
                                        card.pair.breeding_location &&
                                        !filters.location &&
                                        breedingLocations.length > 1
                                    "
                                >
                                    · {{ card.pair.breeding_location.name }}
                                </template>
                            </span>
                        </Link>
                    </div>

                    <div
                        class="grid grid-cols-4 gap-1"
                        :aria-label="`Stage: ${STEPS[card.step]}`"
                    >
                        <div
                            v-for="(label, index) in STEPS"
                            :key="label"
                            class="flex flex-col gap-1"
                            aria-hidden="true"
                        >
                            <span
                                class="h-1.5 rounded-full"
                                :class="
                                    index < card.step
                                        ? 'bg-foreground/80'
                                        : index === card.step
                                          ? 'bg-gold'
                                          : 'bg-muted'
                                "
                            />
                            <span
                                class="text-[11px]"
                                :class="
                                    index === card.step
                                        ? 'font-bold'
                                        : index < card.step
                                          ? 'font-medium'
                                          : 'font-medium text-muted-foreground'
                                "
                                >{{ label }}</span
                            >
                        </div>
                    </div>

                    <p
                        v-if="card.action && card.wait"
                        class="-mb-1 text-xs text-muted-foreground"
                    >
                        {{ card.wait }}
                    </p>
                    <div class="flex gap-2">
                        <template v-if="card.action">
                            <Link
                                v-if="card.action.href"
                                :href="card.action.href"
                                class="flex h-12 flex-1 items-center justify-center rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90"
                                >{{ card.action.label }}</Link
                            >
                            <button
                                v-else
                                type="button"
                                class="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl text-[15px] font-bold disabled:opacity-60"
                                :class="
                                    card.action.danger
                                        ? 'bg-destructive text-white hover:bg-destructive/90'
                                        : 'bg-primary text-primary-foreground hover:bg-primary/90'
                                "
                                :disabled="busy !== null"
                                @click="card.action.run?.()"
                            >
                                <LoaderCircle
                                    v-if="busy === card.action.key"
                                    class="size-4 animate-spin"
                                    aria-hidden="true"
                                />
                                {{ card.action.label }}
                            </button>
                        </template>
                        <span
                            v-else
                            class="flex h-12 flex-1 items-center text-sm text-muted-foreground"
                            >{{ card.wait }}</span
                        >
                        <Link
                            :href="card.href"
                            :aria-label="`Open ${card.pair.name}`"
                            class="flex size-12 flex-none items-center justify-center rounded-xl border hover:bg-accent"
                        >
                            <ChevronRight class="size-4.5" />
                        </Link>
                    </div>
                </article>
            </div>

            <!-- Ended pairs -->
            <div
                v-if="ended.length"
                class="overflow-hidden rounded-2xl border bg-card"
            >
                <Link
                    v-for="pair in ended"
                    :key="pair.id"
                    :href="pairingsShow(pair.id).url"
                    class="flex min-h-15 items-center gap-3 border-t px-3.5 py-2.5 first:border-t-0 hover:bg-accent/60"
                >
                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="flex flex-wrap items-center gap-1.5">
                            <b class="text-[15px]">{{ pair.name }}</b>
                            <GoldenPairBadge
                                v-if="pair.golden_pair?.golden"
                                :winners="pair.golden_pair.winner_count"
                                :offspring="pair.golden_pair.offspring"
                            />
                        </span>
                        <span class="truncate text-[13px]"
                            >{{ birdLabel(pair.sire) }} ×
                            {{ birdLabel(pair.dam) }}</span
                        >
                        <span class="text-xs text-muted-foreground">
                            {{
                                [
                                    pair.ended_at
                                        ? `Ended ${formatDay(pair.ended_at)}`
                                        : 'Ended',
                                    plural(pair.rounds, 'round'),
                                    plural(pair.offspring_count, 'youngster'),
                                ].join(' · ')
                            }}
                        </span>
                    </span>
                    <ChevronRight
                        class="size-4.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                </Link>
            </div>

            <button
                v-if="hasMore"
                type="button"
                class="flex h-12 items-center justify-center gap-2 rounded-xl border bg-card text-sm font-bold hover:bg-accent disabled:opacity-60"
                :disabled="loadingMore"
                @click="loadMore"
            >
                <LoaderCircle
                    v-if="loadingMore"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                Show more ({{ pairings.total - rows.length }} left)
            </button>

            <!-- Nothing to show -->
            <div
                v-if="!rows.length"
                class="flex flex-col items-center gap-3 rounded-2xl border border-dashed px-4 py-12 text-center"
            >
                <template v-if="emptyMessage">
                    <p class="text-[15px] font-semibold">{{ emptyMessage }}</p>
                    <button
                        type="button"
                        class="text-sm font-semibold underline underline-offset-2"
                        @click="
                            search = '';
                            visit({ stage: null, search: '' });
                        "
                    >
                        Show every pair
                    </button>
                </template>
                <template v-else>
                    <p class="text-[15px] font-semibold">No pairs together</p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        Put a cock and a hen together to start a round. Each
                        pair gets a card here: tap eggs laid, hatched, ring and
                        wean as you walk the boxes.
                    </p>
                    <Link
                        :href="createHref"
                        class="flex h-11 items-center rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >New pair</Link
                    >
                </template>
            </div>
        </div>
    </AppLayout>
</template>
