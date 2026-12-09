<script setup lang="ts">
// The races hub: every one-loft race, club season, derby and training log as a card, and what needs updating
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, KIND_TAGS, kindTagClass, parseDay } from '@/lib/races';
import {
    create as racesCreate,
    index as racesIndex,
    show as racesShow,
    training as racesTraining,
} from '@/routes/races';
import {
    snooze as entriesSnooze,
    status as entriesStatus,
} from '@/routes/races/entries';
import { results as flightResults } from '@/routes/races/flights';
import { index as organizersIndex } from '@/routes/races/organizers';
import { type BreadcrumbItem } from '@/types';
import type { NeedsYouItem, RaceCard, RaceKind } from '@/types/races';
import { Head, Link, router } from '@inertiajs/vue3';
import { Flag, Plus, Search, Trophy } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type Tab = 'all' | 'one_loft' | 'club' | 'derby';

const props = defineProps<{
    races: RaceCard[];
    needsYou: NeedsYouItem[];
    kind: Tab;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Races', href: racesIndex().url },
];

const { success } = useToast();

const tab = ref<Tab>(props.kind);
const search = ref('');
const activeOnly = ref(true);

// Club seasons and training logs share a tab
const tabOf = (kind: RaceKind): Exclude<Tab, 'all'> =>
    kind === 'training' ? 'club' : kind;

const TABS: { value: Tab; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'one_loft', label: 'One-loft' },
    { value: 'club', label: 'Club & training' },
    { value: 'derby', label: 'Derby' },
];

const counted = computed(() =>
    props.races.filter((race) => !activeOnly.value || race.status === 'active'),
);

const count = (value: Tab) =>
    value === 'all'
        ? counted.value.length
        : counted.value.filter((race) => tabOf(race.kind) === value).length;

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return counted.value.filter(
        (race) =>
            (tab.value === 'all' || tabOf(race.kind) === tab.value) &&
            (!q ||
                [race.name, race.organizer ?? '', race.search].some((text) =>
                    text.toLowerCase().includes(q),
                )),
    );
});

const finishedHidden = computed(
    () =>
        props.races.length > 0 &&
        activeOnly.value &&
        props.races.every((race) => race.status !== 'active'),
);

const STEP_STYLES = {
    done: 'bg-primary text-primary-foreground',
    due: 'bg-secondary text-secondary-foreground ring-1 ring-gold',
    planned: 'bg-muted text-muted-foreground',
};

// At most 8 chips: the first 7 and "+N"
const steps = (race: RaceCard) =>
    race.steps.length <= 8
        ? race.steps
        : [
              ...race.steps.slice(0, 7),
              {
                  label: `+${race.steps.length - 7}`,
                  name: `${race.steps.length - 7} more`,
                  state: 'planned' as const,
              },
          ];

const subtitle = (race: RaceCard) => {
    const organizer =
        race.organizer ?? (race.kind === 'training' ? 'Your own tosses' : null);
    const since = race.starts_on
        ? parseDay(race.starts_on).toLocaleDateString('en-US', {
              month: 'short',
              year: 'numeric',
          })
        : null;
    return [
        organizer,
        race.kind === 'derby'
            ? 'ranked by average speed'
            : since
              ? `since ${since}`
              : null,
    ]
        .filter(Boolean)
        .join(' · ');
};

const ctaHref = (race: RaceCard) =>
    race.cta.flight_id
        ? flightResults({ race: race.id, flight: race.cta.flight_id }).url
        : racesShow(
              { race: race.id },
              {
                  query:
                      race.status === 'active'
                          ? { add: 'flight' }
                          : { tab: 'standings' },
              },
          ).url;

// A toss today, in this training log or else the latest one (started on first use)
const recordTraining = (raceId?: number) =>
    router.post(racesTraining().url, raceId ? { race_id: raceId } : {});

// ---- Needs you ----

const busy = ref<string | null>(null);

const daysOut = (day: string | null) => {
    if (!day) return 'NOT HOME';
    const days = Math.round(
        (Date.now() - parseDay(day).getTime()) / 86_400_000,
    );
    return days === 1 ? '1 DAY OUT' : `${days} DAYS OUT`;
};

const birds = (n: number) => `${n} bird${n === 1 ? '' : 's'}`;

const markMissing = (
    item: Extract<NeedsYouItem, { type: 'missing' }>,
    key: string,
) => {
    busy.value = key;
    router.patch(
        entriesStatus({ race: item.race.id }).url,
        {
            pigeon_ids: item.pigeons.map((bird) => bird.id),
            status: 'missing',
            status_on: item.flight?.flown_on ?? null,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () =>
                success(`${birds(item.pigeons.length)} marked missing.`),
            onFinish: () => (busy.value = null),
        },
    );
};

const stillWaiting = (
    item: Extract<NeedsYouItem, { type: 'missing' }>,
    key: string,
) => {
    busy.value = key;
    router.post(
        entriesSnooze({ race: item.race.id }).url,
        { pigeon_ids: item.pigeons.map((bird) => bird.id) },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => success('We’ll ask again in 2 days.'),
            onFinish: () => (busy.value = null),
        },
    );
};

const itemKey = (item: NeedsYouItem, index: number) =>
    `${item.type}-${item.race.id}-${item.flight?.id ?? index}`;
</script>

<template>
    <Head title="Races" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <div
                class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
            >
                <div>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        Races
                    </h1>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Every one-loft race, club season and derby your birds
                        fly, in one place.
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex">
                    <!-- Last on phones (a full row under the main actions), first beside them on wider screens -->
                    <Button
                        as-child
                        variant="secondary"
                        class="order-last col-span-2 h-11 border border-gold/50 font-semibold sm:order-first sm:col-span-1"
                    >
                        <Link :href="organizersIndex().url">
                            <Flag class="size-4" />
                            Clubs &amp; organizers
                        </Link>
                    </Button>
                    <Button
                        variant="outline"
                        class="h-11"
                        @click="recordTraining()"
                        >Record a training</Button
                    >
                    <Button as-child class="h-11">
                        <Link :href="racesCreate().url">
                            <Plus class="size-4" />
                            New race
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Needs you -->
            <section
                v-if="needsYou.length"
                aria-labelledby="needs-you"
                class="space-y-3 rounded-xl border bg-card p-4 sm:p-5"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 id="needs-you" class="font-bold">Needs you</h2>
                    <span class="text-sm text-muted-foreground">
                        {{ needsYou.length }}
                        {{ needsYou.length === 1 ? 'thing' : 'things' }} to
                        update
                    </span>
                </div>

                <template
                    v-for="(item, index) in needsYou"
                    :key="itemKey(item, index)"
                >
                    <!-- Birds to confirm as missing -->
                    <div
                        v-if="item.type === 'missing'"
                        class="flex flex-wrap items-center gap-3 rounded-lg p-3"
                        :class="
                            item.race.kind === 'one_loft'
                                ? 'bg-muted'
                                : 'bg-orange-50 dark:bg-orange-500/10'
                        "
                    >
                        <span
                            class="rounded-md px-2 py-1 text-[11px] font-bold tracking-wide"
                            :class="
                                item.race.kind === 'one_loft'
                                    ? 'bg-slate-200 text-slate-700 dark:bg-slate-500/20 dark:text-slate-200'
                                    : 'bg-orange-200/70 text-orange-900 dark:bg-orange-500/25 dark:text-orange-100'
                            "
                        >
                            {{
                                item.race.kind === 'one_loft'
                                    ? 'SKIPPED'
                                    : daysOut(item.flight?.flown_on ?? null)
                            }}
                        </span>
                        <div class="min-w-0 flex-[1_1_20rem] text-sm">
                            <p v-if="item.race.kind === 'one_loft'">
                                <strong>{{
                                    birds(item.pigeons.length)
                                }}</strong>
                                in {{ item.race.name }} had
                                {{
                                    item.pigeons[0].reason
                                        .charAt(0)
                                        .toLowerCase() +
                                    item.pigeons[0].reason.slice(1)
                                }}. Mark them missing?
                            </p>
                            <p v-else>
                                <strong>{{
                                    birds(item.pigeons.length)
                                }}</strong>
                                {{ item.pigeons.length === 1 ? 'is' : 'are' }}
                                not home since
                                {{ item.flight?.name ?? 'the last flight'
                                }}<template v-if="item.flight?.flown_on">
                                    ({{
                                        formatDay(item.flight.flown_on)
                                    }})</template
                                >
                                in {{ item.race.name }}. Mark
                                {{ item.pigeons.length === 1 ? 'it' : 'them' }}
                                missing?
                            </p>
                            <p
                                class="mt-0.5 truncate text-xs text-muted-foreground"
                            >
                                {{
                                    item.pigeons
                                        .map((bird) => bird.label)
                                        .join(', ')
                                }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Button
                                v-if="item.race.kind === 'one_loft'"
                                as-child
                                variant="outline"
                                size="sm"
                                class="h-9"
                            >
                                <Link
                                    :href="
                                        racesShow({ race: item.race.id }).url
                                    "
                                    >Review birds</Link
                                >
                            </Button>
                            <Button
                                v-else
                                variant="outline"
                                size="sm"
                                class="h-9"
                                :disabled="busy !== null"
                                @click="
                                    stillWaiting(item, itemKey(item, index))
                                "
                            >
                                Still waiting
                            </Button>
                            <Button
                                size="sm"
                                class="h-9"
                                :disabled="busy !== null"
                                @click="markMissing(item, itemKey(item, index))"
                                >Mark missing</Button
                            >
                        </div>
                    </div>

                    <!-- A flight flown with no results yet -->
                    <div
                        v-else
                        class="flex flex-wrap items-center gap-3 rounded-lg bg-secondary/60 p-3"
                    >
                        <span
                            class="rounded-md bg-secondary px-2 py-1 text-[11px] font-bold tracking-wide text-secondary-foreground ring-1 ring-gold/60"
                            >NO RESULTS</span
                        >
                        <p class="min-w-0 flex-[1_1_20rem] text-sm">
                            <strong
                                >{{ item.race.name }} ·
                                {{ item.flight.name }}</strong
                            >
                            was flown {{ formatDay(item.flight.flown_on) }}.
                            <template v-if="item.birds"
                                >Add your {{ birds(item.birds) }}’
                                results.</template
                            >
                            <template v-else
                                >Pick the birds you basketed.</template
                            >
                        </p>
                        <Button as-child size="sm" class="h-9">
                            <Link
                                :href="
                                    flightResults({
                                        race: item.race.id,
                                        flight: item.flight.id,
                                    }).url
                                "
                                >Record results</Link
                            >
                        </Button>
                    </div>
                </template>
            </section>

            <!-- Filters -->
            <div
                v-if="races.length"
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div
                    role="tablist"
                    aria-label="Race type"
                    class="flex flex-wrap gap-1 self-start rounded-lg bg-muted p-1"
                >
                    <button
                        v-for="option in TABS"
                        :key="option.value"
                        type="button"
                        role="tab"
                        :aria-selected="tab === option.value"
                        class="h-9 rounded-md px-3 text-sm font-semibold transition-colors"
                        :class="
                            tab === option.value
                                ? 'bg-background text-foreground shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="tab = option.value"
                    >
                        {{ option.label }}
                        <span class="font-medium opacity-70">{{
                            count(option.value)
                        }}</span>
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <div class="relative flex-1 sm:w-64 sm:flex-none">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search races or birds"
                            aria-label="Search races or birds"
                            class="h-10 pl-9"
                        />
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox v-model="activeOnly" />
                        Active only
                    </label>
                </div>
            </div>

            <!-- No races yet -->
            <Card v-if="!races.length">
                <CardContent
                    class="flex flex-col items-center justify-center py-12 text-center"
                >
                    <Trophy class="size-12 text-muted-foreground/60" />
                    <h2 class="mt-4 font-semibold">No races yet</h2>
                    <p class="mt-1 max-w-md text-sm text-muted-foreground">
                        Add a one-loft race, a club season or a derby, enter
                        your birds, and record their results flight by flight.
                        Or keep a log of your own training tosses.
                    </p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <Button variant="outline" @click="recordTraining()"
                            >Record a training</Button
                        >
                        <Button as-child>
                            <Link :href="racesCreate().url">
                                <Plus class="size-4" />
                                New race
                            </Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <p
                v-else-if="!shown.length"
                class="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground"
            >
                <template v-if="finishedHidden"
                    >No active races. Untick <strong>Active only</strong> to see
                    the finished ones.</template
                >
                <template v-else>No races match.</template>
            </p>

            <!-- Race cards -->
            <div
                v-else
                class="grid [grid-template-columns:repeat(auto-fill,minmax(min(20rem,100%),1fr))] gap-4"
            >
                <article
                    v-for="race in shown"
                    :key="race.id"
                    class="flex flex-col gap-3.5 rounded-xl border bg-card p-5"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span
                            :class="[
                                kindTagClass,
                                KIND_TAGS[race.kind].className,
                            ]"
                            >{{ KIND_TAGS[race.kind].label }}</span
                        >
                        <span class="text-sm text-muted-foreground">{{
                            race.state
                        }}</span>
                    </div>
                    <div>
                        <h3 class="text-lg leading-6 font-bold">
                            <Link
                                :href="racesShow({ race: race.id }).url"
                                class="hover:underline"
                                >{{ race.name }}</Link
                            >
                        </h3>
                        <p
                            v-if="subtitle(race)"
                            class="text-sm text-muted-foreground"
                        >
                            {{ subtitle(race) }}
                        </p>
                    </div>
                    <div
                        v-if="race.steps.length"
                        class="flex flex-wrap gap-1"
                        :aria-label="`${race.steps.filter((step) => step.state === 'done').length} of ${race.steps.length} recorded`"
                    >
                        <span
                            v-for="(step, index) in steps(race)"
                            :key="index"
                            :title="step.name"
                            class="rounded px-1.5 py-0.5 text-[11px] font-semibold"
                            :class="STEP_STYLES[step.state]"
                        >
                            {{ step.label }}
                        </span>
                    </div>
                    <div class="grid grid-cols-4 gap-2 border-y py-3">
                        <div
                            v-for="stat in race.stats"
                            :key="stat.label"
                            class="min-w-0"
                        >
                            <p class="text-xl leading-6 font-bold tabular-nums">
                                {{ stat.value }}
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ stat.label }}
                            </p>
                        </div>
                    </div>
                    <div v-if="race.leader" class="text-sm">
                        <p class="text-muted-foreground">
                            {{ race.leader.label }}
                        </p>
                        <p class="font-semibold">{{ race.leader.text }}</p>
                    </div>
                    <div class="mt-auto flex gap-2">
                        <Button
                            v-if="
                                race.kind === 'training' &&
                                !race.cta.flight_id &&
                                race.status === 'active'
                            "
                            class="h-10 flex-1"
                            @click="recordTraining(race.id)"
                        >
                            {{ race.cta.label }}
                        </Button>
                        <Button v-else as-child class="h-10 flex-1">
                            <Link :href="ctaHref(race)">{{
                                race.cta.label
                            }}</Link>
                        </Button>
                        <Button as-child variant="outline" class="h-10">
                            <Link :href="racesShow({ race: race.id }).url"
                                >Open</Link
                            >
                        </Button>
                    </div>
                </article>
            </div>
        </div>
    </AppLayout>
</template>
