<script setup lang="ts">
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import PremiumBadge from '@/components/PremiumBadge.vue';
import { useNestActions } from '@/composables/useNestActions';
import { usePigeonFinder } from '@/composables/usePigeonFinder';
import AppLayout from '@/layouts/AppLayout.vue';
import { PIGEON_STATUSES, statusStyle } from '@/lib/pigeon-status';
import { formatDay, parseDay } from '@/lib/races';
import { dashboard } from '@/routes';
import { create as loftCheckCreate } from '@/routes/loft-checks';
import {
    create as pairingCreate,
    index as pairingIndex,
    show as pairingShow,
} from '@/routes/pairings';
import { index as pedigreeImports } from '@/routes/pedigree-imports';
import {
    create as pigeonCreate,
    index as pigeonIndex,
    show as pigeonShow,
} from '@/routes/pigeons';
import { show as raceShow } from '@/routes/races';
import { results as flightResults } from '@/routes/races/flights';
import type { AppPageProps, BreadcrumbItem } from '@/types';
import type {
    HomeLastCheck,
    HomeLoft,
    HomeSeason,
    HomeTask,
    NestTask,
    RecentPigeon,
} from '@/types/dashboard';
import { Head, Link, usePage } from '@inertiajs/vue3';
import type { LucideIcon } from 'lucide-vue-next';
import {
    Bird,
    Check,
    CircleDot,
    Egg,
    Flag,
    Plus,
    ScanLine,
    Search,
    Sprout,
    TriangleAlert,
} from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{
    today: string;
    needsYou: HomeTask[];
    loft: HomeLoft;
    season: HomeSeason;
    lastCheck: HomeLastCheck | null;
    recentPigeons: RecentPigeon[];
}>();

const page = usePage<AppPageProps>();
const { openFinder } = usePigeonFinder();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Home', href: dashboard().url },
];

const todayLabel = computed(() =>
    parseDay(props.today).toLocaleDateString('en-US', {
        weekday: 'long',
        month: 'long',
        day: 'numeric',
    }),
);

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

// ---- Needs you ----

type Tone = 'gold' | 'blue' | 'red' | 'purple' | 'green' | 'neutral';

const TONES: Record<Tone, { tag: string; icon: string }> = {
    gold: {
        tag: 'bg-amber-100 text-amber-900 dark:bg-amber-400/15 dark:text-amber-200',
        icon: 'bg-amber-50 text-amber-700 dark:bg-amber-400/10 dark:text-amber-300',
    },
    blue: {
        tag: 'bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300',
        icon: 'bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300',
    },
    red: {
        tag: 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300',
        icon: 'bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-300',
    },
    purple: {
        tag: 'bg-purple-100 text-purple-700 dark:bg-purple-500/15 dark:text-purple-300',
        icon: 'bg-purple-50 text-purple-700 dark:bg-purple-500/10 dark:text-purple-300',
    },
    green: {
        tag: 'bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-300',
        icon: 'bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-300',
    },
    neutral: {
        tag: 'bg-muted text-foreground',
        icon: 'bg-muted text-foreground',
    },
};

interface TaskAction {
    label: string;
    href?: string;
    run?: () => void;
}

interface TaskCard {
    key: string;
    tag: string;
    tone: Tone;
    icon: LucideIcon;
    title: string;
    detail: string;
    primary: TaskAction;
    secondary?: TaskAction;
}

// Saved from Home, staying on Home, each with an Undo
const { busy, hatchedToday, markClear, markWeaned, ringHref } =
    useNestActions();

const openPair = (task: NestTask): TaskAction => ({
    label: 'Open pair',
    href: pairingShow(task.pairing.id).url,
});

const toCard = (task: HomeTask, index: number): TaskCard => {
    switch (task.type) {
        case 'hatch': {
            const key = `hatch-${task.clutch.id}`;
            return {
                key,
                tag: 'Hatch due',
                tone: 'gold',
                icon: Egg,
                title: `${task.pairing.name} should hatch ${(task.day ?? 0) <= 17 ? 'today or tomorrow' : 'now'}`,
                detail: `Eggs laid ${plural(task.day ?? 0, 'day')} ago (${formatDay(task.clutch.eggs_laid_date)})`,
                primary: {
                    label: 'Hatched today',
                    run: () =>
                        hatchedToday(
                            task.pairing.id,
                            task.clutch,
                            props.today,
                            task.pairing.name,
                        ),
                },
                secondary: openPair(task),
            };
        }
        case 'clear': {
            const key = `clear-${task.clutch.id}`;
            return {
                key,
                tag: 'Overdue',
                tone: 'red',
                icon: TriangleAlert,
                title: `${task.pairing.name} · ${plural(task.day ?? 0, 'day')}, no hatch`,
                detail: 'The eggs are likely clear',
                primary: {
                    label: 'Mark clear',
                    run: () =>
                        markClear(
                            task.pairing.id,
                            task.clutch,
                            task.pairing.name,
                        ),
                },
                secondary: openPair(task),
            };
        }
        case 'ring':
            return {
                key: `ring-${task.clutch.id}`,
                tag: 'Ring now',
                tone: 'blue',
                icon: CircleDot,
                title: `Youngsters of ${task.pairing.name} to ring`,
                detail: `Hatched ${plural(task.day ?? 0, 'day')} ago (${formatDay(task.clutch.hatched_date)})`,
                primary: {
                    label: 'Ring them',
                    href: ringHref(task.pairing, task.clutch),
                },
                secondary: openPair(task),
            };
        case 'wean': {
            const key = `wean-${task.clutch.id}`;
            return {
                key,
                tag: 'Wean',
                tone: 'green',
                icon: Sprout,
                title: `${task.pairing.name}’s youngsters are ready to wean`,
                detail: [
                    `${plural(task.day ?? 0, 'day')} old`,
                    task.ringed ? `${task.ringed} ringed` : 'none ringed yet',
                ].join(' · '),
                primary: {
                    label: 'Weaned',
                    run: () =>
                        markWeaned(
                            task.pairing.id,
                            task.clutch,
                            task.pairing.name,
                        ),
                },
                secondary: openPair(task),
            };
        }
        case 'birds_missing': {
            const shown = task.pigeons.map((bird) => bird.label).join(', ');
            const more = task.count - task.pigeons.length;
            return {
                key: 'birds-missing',
                tag: `${task.count} missing`,
                tone: 'purple',
                icon: Bird,
                title: `${plural(task.count, 'bird')} not seen${task.since ? ` since ${formatDay(task.since)}` : ''}`,
                detail: more > 0 ? `${shown} and ${more} more` : shown,
                primary: {
                    label: 'Count again',
                    href: loftCheckCreate().url,
                },
                secondary: {
                    label: 'Review',
                    href: pigeonIndex({ query: { status: 'missing' } }).url,
                },
            };
        }
        case 'missing':
            return {
                key: `race-missing-${task.race.id}-${index}`,
                tag: `${task.pigeons.length} not home`,
                tone: 'purple',
                icon: Bird,
                title: `${plural(task.pigeons.length, 'bird')} not home from ${task.race.name}${task.flight ? ` · ${task.flight.name}` : ''}`,
                detail: task.pigeons.map((bird) => bird.label).join(', '),
                primary: {
                    label: 'Review',
                    href: raceShow({ race: task.race.id }).url,
                },
            };
        case 'no_results':
            return {
                key: `no-results-${task.flight.id}`,
                tag: 'No results',
                tone: 'neutral',
                icon: Flag,
                title: `${task.race.name} · ${task.flight.name} has no results`,
                detail: [
                    `Flown ${formatDay(task.flight.flown_on)}`,
                    task.birds
                        ? plural(task.birds, 'bird')
                        : 'pick the birds you basketed',
                ].join(' · '),
                primary: {
                    label: 'Record',
                    href: flightResults({
                        race: task.race.id,
                        flight: task.flight.id,
                    }).url,
                },
            };
    }
};

const cards = computed(() => props.needsYou.map(toCard));

// ---- In the loft now ----

const statusTiles = computed(() =>
    PIGEON_STATUSES.filter((status) => !status.gone).map((status) => ({
        value: status.value,
        label: status.label,
        dot: status.dotClass,
        count: props.loft.statuses[status.value] ?? 0,
    })),
);

// ---- Breeding season ----

const nestTotal = computed(
    () => props.season.sitting + props.season.feeding + props.season.empty,
);

const nestBar = computed(() =>
    [
        {
            key: 'sitting',
            label: 'sitting',
            count: props.season.sitting,
            swatch: 'bg-gold',
        },
        {
            key: 'feeding',
            label: 'feeding',
            count: props.season.feeding,
            swatch: 'bg-[#8fa3bd]',
        },
        {
            key: 'empty',
            label: 'empty',
            count: props.season.empty,
            swatch: 'bg-[#3a4c66] ring-1 ring-[#8fa3bd]/70 ring-inset',
        },
    ].filter((part) => part.count > 0),
);

// ---- Last loft check ----

const checkPercent = computed(() => {
    const check = props.lastCheck;
    if (!check || !check.expected_count) return null;
    return Math.round((check.present_count / check.expected_count) * 100);
});

// ---- Added lately ----

const addedWhen = (createdAt: string) => {
    const day = new Date(createdAt);
    const today = parseDay(props.today);
    const yesterday = new Date(today);
    yesterday.setDate(today.getDate() - 1);
    const sameDay = (a: Date, b: Date) => a.toDateString() === b.toDateString();
    if (sameDay(day, today)) return 'Today';
    if (sameDay(day, yesterday)) return 'Yesterday';
    return formatDay(createdAt);
};
</script>

<template>
    <Head title="Home" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-6xl flex-col gap-6 px-4 pt-5 pb-8 md:px-7 md:pt-7"
        >
            <header class="flex flex-col gap-4">
                <div class="flex flex-col gap-0.5">
                    <p class="text-sm font-medium text-muted-foreground">
                        {{ todayLabel }}
                    </p>
                    <h1
                        class="text-[26px] leading-8 font-bold tracking-tight md:text-3xl md:leading-9"
                    >
                        Today in the loft
                    </h1>
                </div>

                <!-- The phone's way in to any bird (the desktop top bar has its own) -->
                <button
                    type="button"
                    class="flex h-13 items-center gap-2.5 rounded-2xl border bg-card px-3.5 text-left text-[15px] text-muted-foreground shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none md:hidden"
                    @click="openFinder"
                >
                    <Search class="size-5 text-foreground" aria-hidden="true" />
                    <span class="flex-1">Find a bird by ring or name</span>
                </button>
            </header>

            <div
                class="grid items-start gap-6 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)] lg:gap-5"
            >
                <!-- Needs you: phone cards with big buttons, desktop rows -->
                <section
                    aria-labelledby="home-needs"
                    class="flex flex-col gap-2.5 lg:gap-0 lg:overflow-hidden lg:rounded-2xl lg:border lg:bg-card"
                >
                    <div
                        class="flex items-baseline justify-between lg:border-b lg:px-4 lg:py-3.5"
                    >
                        <h2 id="home-needs" class="text-lg font-bold">
                            Needs you
                        </h2>
                        <span
                            v-if="cards.length"
                            class="text-[13px] text-muted-foreground"
                            >{{ cards.length }} open</span
                        >
                    </div>

                    <article
                        v-for="card in cards"
                        :key="card.key"
                        class="flex flex-col gap-2.5 rounded-2xl border bg-card p-3 lg:flex-row lg:items-center lg:gap-3 lg:rounded-none lg:border-0 lg:border-t lg:px-4 lg:py-3 lg:first-of-type:border-t-0"
                    >
                        <div class="flex min-w-0 items-start gap-2.5 lg:flex-1">
                            <span
                                class="flex size-10 shrink-0 items-center justify-center rounded-xl lg:hidden"
                                :class="TONES[card.tone].icon"
                            >
                                <component
                                    :is="card.icon"
                                    class="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <div
                                class="flex min-w-0 flex-1 flex-col gap-0.5 lg:flex-row lg:items-center lg:gap-3"
                            >
                                <span
                                    class="self-start rounded-md px-1.5 py-0.5 text-[11px] font-bold tracking-wide whitespace-nowrap uppercase lg:w-24 lg:shrink-0 lg:self-auto lg:text-center"
                                    :class="TONES[card.tone].tag"
                                    >{{ card.tag }}</span
                                >
                                <div class="min-w-0">
                                    <p
                                        class="text-[15px] leading-5 font-semibold lg:text-sm"
                                    >
                                        {{ card.title }}
                                    </p>
                                    <p
                                        class="truncate text-[13px] leading-[18px] text-muted-foreground"
                                    >
                                        {{ card.detail }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="flex gap-2 lg:shrink-0">
                            <template v-if="card.secondary">
                                <Link
                                    v-if="card.secondary.href"
                                    :href="card.secondary.href"
                                    class="flex h-11 flex-1 items-center justify-center rounded-xl border bg-card px-3 text-sm font-semibold hover:bg-accent lg:h-9 lg:flex-none"
                                    >{{ card.secondary.label }}</Link
                                >
                            </template>
                            <Link
                                v-if="card.primary.href"
                                :href="card.primary.href"
                                class="flex h-11 flex-[1.4] items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-sm font-bold text-primary-foreground hover:bg-primary/90 lg:h-9 lg:flex-none"
                                >{{ card.primary.label }}</Link
                            >
                            <button
                                v-else
                                type="button"
                                class="flex h-11 flex-[1.4] items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-sm font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60 lg:h-9 lg:flex-none"
                                :disabled="busy !== null"
                                @click="card.primary.run?.()"
                            >
                                {{
                                    busy === card.key
                                        ? 'Saving…'
                                        : card.primary.label
                                }}
                            </button>
                        </div>
                    </article>

                    <div
                        v-if="!cards.length"
                        class="flex items-center gap-3 rounded-2xl border bg-card p-4 lg:rounded-none lg:border-0"
                    >
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-green-50 text-green-700 dark:bg-green-500/10 dark:text-green-300"
                        >
                            <Check class="size-5" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="text-[15px] font-semibold">
                                Nothing needs you right now
                            </p>
                            <p class="text-[13px] text-muted-foreground">
                                Hatching, ringing, missing birds and race
                                results show up here.
                            </p>
                        </div>
                    </div>
                </section>

                <div class="flex flex-col gap-6 lg:gap-5">
                    <!-- In the loft now -->
                    <section
                        aria-labelledby="home-loft"
                        class="flex flex-col gap-2.5 lg:rounded-2xl lg:border lg:bg-card lg:p-4"
                    >
                        <div class="flex items-baseline justify-between">
                            <h2 id="home-loft" class="text-lg font-bold">
                                In the loft now
                            </h2>
                            <Link
                                :href="pigeonIndex().url"
                                class="text-sm font-semibold hover:underline"
                                >{{ plural(loft.total, 'bird') }}</Link
                            >
                        </div>
                        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <Link
                                v-for="tile in statusTiles"
                                :key="tile.value"
                                :href="
                                    pigeonIndex({
                                        query: { status: tile.value },
                                    }).url
                                "
                                class="flex min-h-16 flex-col gap-0.5 rounded-xl border bg-card px-3 py-2.5 hover:bg-accent lg:border-border/60"
                            >
                                <span
                                    class="text-[22px] leading-[26px] font-bold tabular-nums"
                                    >{{ tile.count }}</span
                                >
                                <span
                                    class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="tile.dot"
                                    />
                                    {{ tile.label }}
                                </span>
                            </Link>
                        </div>
                        <p
                            class="flex flex-wrap gap-x-2 text-[13px] text-muted-foreground"
                        >
                            <span>{{ plural(loft.cocks, 'cock') }}</span>
                            <span aria-hidden="true">·</span>
                            <span>{{ plural(loft.hens, 'hen') }}</span>
                            <template v-if="loft.unsexed">
                                <span aria-hidden="true">·</span>
                                <span>{{ loft.unsexed }} not sexed</span>
                            </template>
                            <template v-if="loft.missing">
                                <span aria-hidden="true">·</span>
                                <Link
                                    :href="
                                        pigeonIndex({
                                            query: { status: 'missing' },
                                        }).url
                                    "
                                    class="hover:underline"
                                    >{{ loft.missing }} missing</Link
                                >
                            </template>
                        </p>
                    </section>

                    <!-- Breeding season -->
                    <section
                        aria-labelledby="home-season"
                        class="flex flex-col gap-2.5"
                    >
                        <h2
                            id="home-season"
                            class="text-lg font-bold lg:sr-only"
                        >
                            Breeding season
                        </h2>
                        <Link
                            v-if="season.pairs"
                            :href="pairingIndex().url"
                            class="flex flex-col gap-3 rounded-2xl bg-navy p-3.5 text-white ring-1 ring-white/10 hover:bg-navy/95"
                        >
                            <span
                                class="hidden items-baseline justify-between lg:flex"
                            >
                                <span class="text-[17px] font-bold"
                                    >Breeding season</span
                                >
                                <span
                                    class="text-[13px] font-semibold text-gold"
                                    >Nest board ›</span
                                >
                            </span>
                            <span class="grid grid-cols-3 gap-2">
                                <span class="flex flex-col">
                                    <span class="text-[22px] font-bold">{{
                                        season.pairs
                                    }}</span>
                                    <span class="text-xs text-white/75">{{
                                        season.pairs === 1
                                            ? 'pair together'
                                            : 'pairs together'
                                    }}</span>
                                </span>
                                <span class="flex flex-col">
                                    <span class="text-[22px] font-bold">{{
                                        season.sitting
                                    }}</span>
                                    <span class="text-xs text-white/75"
                                        >sitting eggs</span
                                    >
                                </span>
                                <span class="flex flex-col">
                                    <span class="text-[22px] font-bold">{{
                                        season.youngsters
                                    }}</span>
                                    <span class="text-xs text-white/75"
                                        >youngsters this year</span
                                    >
                                </span>
                            </span>
                            <span
                                v-if="nestTotal"
                                class="flex h-2 gap-0.5 overflow-hidden rounded-full"
                                role="img"
                                :aria-label="
                                    nestBar
                                        .map(
                                            (part) =>
                                                `${part.count} ${part.label}`,
                                        )
                                        .join(', ')
                                "
                            >
                                <span
                                    v-for="part in nestBar"
                                    :key="part.key"
                                    :class="part.swatch"
                                    :style="{ flex: part.count }"
                                />
                            </span>
                            <span
                                class="flex flex-wrap items-center gap-x-3.5 gap-y-1 text-xs text-white/75"
                            >
                                <span
                                    v-for="part in nestBar"
                                    :key="part.key"
                                    class="flex items-center gap-1.5"
                                >
                                    <span
                                        class="size-2 rounded-xs"
                                        :class="part.swatch"
                                    />
                                    {{ part.count }} {{ part.label }}
                                </span>
                                <span
                                    class="ml-auto font-semibold text-gold lg:hidden"
                                    >Open ›</span
                                >
                            </span>
                        </Link>
                        <div
                            v-else
                            class="flex items-center gap-3 rounded-2xl border bg-card p-3.5"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="text-[15px] font-semibold">
                                    No pairs together
                                </p>
                                <p class="text-[13px] text-muted-foreground">
                                    Put a cock and a hen together to start a
                                    round.
                                </p>
                            </div>
                            <Link
                                :href="pairingCreate().url"
                                class="flex h-11 shrink-0 items-center rounded-xl bg-secondary px-3.5 text-sm font-bold text-secondary-foreground hover:bg-secondary/80"
                                >New pair</Link
                            >
                        </div>
                    </section>

                    <!-- Last loft check -->
                    <section
                        aria-labelledby="home-check"
                        class="flex flex-col gap-2.5"
                    >
                        <h2
                            id="home-check"
                            class="text-lg font-bold lg:sr-only"
                        >
                            Last loft check
                        </h2>
                        <div
                            class="flex items-center gap-3 rounded-2xl border bg-card p-3"
                        >
                            <template v-if="lastCheck">
                                <div
                                    v-if="checkPercent !== null"
                                    class="flex size-12 shrink-0 items-center justify-center rounded-full"
                                    :style="{
                                        background: `conic-gradient(rgb(21 128 61) 0 ${checkPercent}%, var(--muted) ${checkPercent}% 100%)`,
                                    }"
                                >
                                    <span
                                        class="flex size-[38px] items-center justify-center rounded-full bg-card text-xs font-bold"
                                        >{{ checkPercent }}%</span
                                    >
                                </div>
                                <div
                                    class="flex min-w-0 flex-1 flex-col gap-0.5"
                                >
                                    <span
                                        class="truncate text-[15px] font-semibold"
                                        ><span class="hidden lg:inline"
                                            >Last check · </span
                                        >{{ lastCheck.label }}</span
                                    >
                                    <span
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        {{ formatDay(lastCheck.created_at) }} ·
                                        {{ lastCheck.present_count }} of
                                        {{ lastCheck.expected_count }} seen
                                        <template v-if="lastCheck.missing_count"
                                            >·
                                            {{ lastCheck.missing_count }}
                                            missing</template
                                        >
                                    </span>
                                </div>
                            </template>
                            <div v-else class="min-w-0 flex-1">
                                <p class="text-[15px] font-semibold">
                                    No loft check yet
                                </p>
                                <p class="text-[13px] text-muted-foreground">
                                    Count a section after a toss and see who is
                                    not home.
                                </p>
                            </div>
                            <Link
                                :href="loftCheckCreate().url"
                                class="flex h-11 shrink-0 items-center gap-1.5 rounded-xl bg-secondary px-3.5 text-sm font-bold text-secondary-foreground hover:bg-secondary/80"
                            >
                                Count
                                <PremiumBadge
                                    v-if="!page.props.auth.premium"
                                    icon-only
                                />
                            </Link>
                        </div>
                    </section>
                </div>
            </div>

            <!-- Added lately -->
            <section
                aria-labelledby="home-recent"
                class="flex flex-col gap-2.5"
            >
                <div class="flex items-baseline justify-between">
                    <h2 id="home-recent" class="text-lg font-bold">
                        Added lately
                    </h2>
                    <Link
                        v-if="recentPigeons.length"
                        :href="pigeonIndex().url"
                        class="text-sm font-semibold hover:underline"
                        >All pigeons</Link
                    >
                </div>

                <div
                    v-if="recentPigeons.length"
                    class="grid overflow-hidden rounded-2xl border bg-card lg:grid-cols-[repeat(auto-fit,minmax(280px,1fr))]"
                >
                    <Link
                        v-for="pigeon in recentPigeons"
                        :key="pigeon.id"
                        :href="pigeonShow(pigeon.id).url"
                        class="flex items-start gap-2.5 border-t px-3 py-2.5 first:border-t-0 hover:bg-accent lg:border-t-0 lg:border-r lg:px-4 lg:py-3"
                    >
                        <PigeonSearchResult :pigeon="pigeon" class="flex-1">
                            <template #aside>
                                <span
                                    v-if="pigeon.status"
                                    class="ml-auto shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                    :class="
                                        statusStyle(pigeon.status).className
                                    "
                                    >{{
                                        statusStyle(pigeon.status).label
                                    }}</span
                                >
                            </template>
                        </PigeonSearchResult>
                        <span
                            class="shrink-0 pt-0.5 text-xs text-muted-foreground"
                            >{{ addedWhen(pigeon.created_at) }}</span
                        >
                    </Link>
                </div>

                <div
                    v-else
                    class="flex flex-col items-center rounded-2xl border border-dashed bg-card px-4 py-10 text-center"
                >
                    <span
                        class="flex size-14 items-center justify-center rounded-full bg-secondary"
                    >
                        <Bird class="size-7" aria-hidden="true" />
                    </span>
                    <h3 class="mt-3 text-lg font-semibold">No pigeons yet</h3>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        Add your first pigeon, or upload photos of your pedigree
                        sheets and bring in your birds with all their ancestors
                        at once.
                    </p>
                    <div
                        class="mt-5 flex w-full flex-col gap-2 sm:w-auto sm:flex-row"
                    >
                        <Link
                            :href="pedigreeImports().url"
                            class="flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            <ScanLine class="size-4" aria-hidden="true" />
                            Import pedigree sheets
                        </Link>
                        <Link
                            :href="pigeonCreate().url"
                            class="flex h-11 items-center justify-center gap-2 rounded-xl border bg-card px-4 text-sm font-semibold hover:bg-accent"
                        >
                            <Plus class="size-4" aria-hidden="true" />
                            Add your first pigeon
                        </Link>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
