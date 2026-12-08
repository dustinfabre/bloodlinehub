<script setup lang="ts">
// Record a flight's results: who was basketed, the order they came home, their arrival times and speed, or the
// places the organizer published (one-loft)
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import RaceBirdPicker from '@/components/races/RaceBirdPicker.vue';
import WinningDialog from '@/components/races/WinningDialog.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/billing';
import {
    ENTRY_STATUS_LABELS,
    formatSpeed,
    formatWeekday,
    isTime,
    ordinal,
    speedFrom,
    today,
} from '@/lib/races';
import { index as racesIndex, show as racesShow } from '@/routes/races';
import { results as flightResults } from '@/routes/races/flights';
import { store as resultsStore } from '@/routes/races/flights/results';
import { destroy as winningsDestroy } from '@/routes/races/winnings';
import { type BreadcrumbItem } from '@/types';
import type {
    Flight,
    FlightOutcome,
    FlightResult,
    LoftBird,
    Option,
    RaceBird,
    RaceDetails,
    RaceKindOption,
    Winning,
} from '@/types/races';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Trash2, Undo2 } from 'lucide-vue-next';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    watch,
} from 'vue';

type RecordBird = RaceBird & { result: FlightResult | null };

const props = defineProps<{
    race: RaceDetails;
    kind: RaceKindOption;
    raceTypes: Option[];
    flight: Flight;
    // Birds still in the race, and any bird already in this flight's results
    birds: RecordBird[];
    // Who was basketed last time (club races and tosses)
    lastBasket: number[];
    winnings: Winning[];
    missingAfterDays: number;
    candidates?: LoftBird[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Races', href: racesIndex().url },
    { title: props.race.name, href: racesShow({ race: props.race.id }).url },
    {
        title: props.flight.name,
        href: flightResults({ race: props.race.id, flight: props.flight.id })
            .url,
    },
]);

const { success, error } = useToast();

const word = computed(() => props.kind.flight_word.toLowerCase());
const label = (bird: RecordBird) =>
    `${bird.name || 'Unnamed'} - ${bird.ring_number || bird.personal_number || '—'}`;
const details = (bird: RecordBird) =>
    [bird.bloodline, bird.color].filter(Boolean).join(' • ');

// "06:30" and "06:30:00" sort the same
const clock = (time: string) => (time.length === 5 ? `${time}:00` : time);

// ---- The release ----

const release = reactive({
    flown_on: props.flight.flown_on ?? today(),
    release_point: props.flight.release_point ?? '',
    distance: props.flight.distance
        ? String(Number(props.flight.distance))
        : '',
    distance_unit: props.flight.distance_unit,
    release_time: props.flight.release_time ?? '',
    birds_released: props.flight.birds_released
        ? String(props.flight.birds_released)
        : props.race.field_size
          ? String(props.race.field_size)
          : '',
});

const canWorkOutSpeed = computed(
    () => !!release.release_time && Number(release.distance) > 0,
);

// ---- Each bird's result ----

interface Row {
    outcome: FlightOutcome | null;
    arrival_time: string;
    arrived_on: string;
    position: string;
    // Typed in (or published); left empty, it is worked out from the arrival time
    speed: string;
    notes: string | null;
}

const rowFrom = (result: FlightResult | null): Row => ({
    outcome: result?.outcome ?? null,
    arrival_time: result?.arrival_time ?? '',
    arrived_on: result?.arrived_on ?? '',
    position: result?.position ? String(result.position) : '',
    // A speed saved from an arrival time is worked out again, so a changed time or release changes it
    speed:
        result?.speed !== null &&
        result?.speed !== undefined &&
        !(result.arrival_time && canWorkOutSpeed.value)
            ? String(Math.round(result.speed * 100) / 100)
            : '',
    notes: result?.notes ?? null,
});

const rows = reactive<Record<number, Row>>({});
const addRows = () =>
    props.birds.forEach((bird) => (rows[bird.id] ??= rowFrom(bird.result)));
addRows();
watch(() => props.birds, addRows);

// Birds home in race time, in the order they came home (tapped)
const order = ref<number[]>(
    props.birds
        .filter((bird) => bird.result?.outcome === 'home')
        .sort(
            (a, b) =>
                (a.result?.home_order ?? Infinity) -
                (b.result?.home_order ?? Infinity),
        )
        .map((bird) => bird.id),
);

// ---- Who flies ----

const saved = props.birds.filter((bird) => bird.result).map((bird) => bird.id);
const inRace = (bird: RecordBird) =>
    bird.entry.status === 'flying' || bird.entry.status === 'missing';
const fromLastTime =
    props.kind.baskets && !saved.length
        ? props.birds
              .filter(
                  (bird) => inRace(bird) && props.lastBasket.includes(bird.id),
              )
              .map((bird) => bird.id)
        : [];

// Club races and tosses fly the birds basketed; the other races fly every bird still in them
const basket = ref<number[]>(
    saved.length
        ? saved
        : fromLastTime.length
          ? fromLastTime
          : props.birds.filter(inRace).map((bird) => bird.id),
);
const sameAsLastTime = fromLastTime.length > 0;

// Picking the birds first: a club race or toss with nothing basketed yet and no team from last time
const picking = ref(props.kind.baskets && !saved.length && !sameAsLastTime);

const basketBirds = computed(() =>
    props.birds.filter((bird) => basket.value.includes(bird.id)),
);

const toggleBasket = (id: number) => {
    if (basket.value.includes(id)) {
        basket.value = basket.value.filter((other) => other !== id);
        setOutcome(id, null);
    } else {
        basket.value = [...basket.value, id];
    }
};

const allBasketed = computed(
    () =>
        props.birds.length > 0 &&
        props.birds.every((bird) => basket.value.includes(bird.id)),
);
const toggleAll = () => {
    if (allBasketed.value) {
        basket.value.forEach((id) => setOutcome(id, null));
        basket.value = [];
    } else {
        basket.value = props.birds.map((bird) => bird.id);
    }
};

const showAddBirds = ref(false);
// Birds added to the team while basketing fly this time too
const added = (ids: number[]) =>
    (basket.value = [...new Set([...basket.value, ...ids])]);

// ---- How the results are known ----

type Mode = 'order' | 'times' | 'published';
const mode = ref<Mode>(
    props.kind.published
        ? 'published'
        : props.birds.some((bird) => bird.result?.arrival_time)
          ? 'times'
          : 'order',
);

const setOutcome = (id: number, outcome: FlightOutcome | null) => {
    const row = rows[id];
    if (!row) return;
    row.outcome = outcome;
    order.value = order.value.filter((other) => other !== id);
    if (outcome === 'home') order.value.push(id);
    if (outcome === 'late' && !row.arrived_on) row.arrived_on = today();
};

const tap = (id: number) =>
    setOutcome(id, rows[id].outcome === 'home' ? null : 'home');

const undo = () => {
    const last = order.value[order.value.length - 1];
    if (last !== undefined) setOutcome(last, null);
};

// Timed birds home in race time, ranked by arrival time
const timeRanks = computed(() => {
    const timed = order.value.filter(
        (id) => basket.value.includes(id) && isTime(rows[id].arrival_time),
    );
    timed.sort((a, b) =>
        clock(rows[a].arrival_time).localeCompare(clock(rows[b].arrival_time)),
    );
    return new Map(timed.map((id, index) => [id, index + 1]));
});

const homeOrder = (id: number): number | null => {
    if (rows[id]?.outcome !== 'home') return null;
    if (mode.value === 'times') return timeRanks.value.get(id) ?? null;
    if (mode.value === 'order') return order.value.indexOf(id) + 1 || null;
    return null;
};

const switchMode = (next: Mode) => {
    // Going back to the order, birds with times keep the order of their times
    if (next === 'order' && mode.value === 'times') {
        const timed = [...timeRanks.value.keys()];
        order.value = [
            ...timed,
            ...order.value.filter((id) => !timeRanks.value.has(id)),
        ];
    }
    mode.value = next;
};

const setTime = (id: number, value: string) => {
    const row = rows[id];
    row.arrival_time = value;
    if (row.outcome === 'late') return;
    if (isTime(value) && row.outcome !== 'home') setOutcome(id, 'home');
    else if (!value && row.outcome === 'home' && !row.speed)
        setOutcome(id, null);
};

// One-loft: a place or speed means the bird was home
const setPublished = (
    id: number,
    field: 'position' | 'speed',
    value: string,
) => {
    const row = rows[id];
    row[field] = value;
    if (row.outcome === 'late') return;
    if ((row.position || row.speed) && row.outcome !== 'home')
        setOutcome(id, 'home');
    else if (!row.position && !row.speed && row.outcome === 'home')
        setOutcome(id, null);
};

const outcomeLabel = (id: number) => {
    const place = homeOrder(id);
    return place ? `Home · ${ordinal(place)}` : 'Home';
};

const outcomeClass = (outcome: FlightOutcome | null) =>
    ({
        home: 'bg-secondary text-secondary-foreground',
        late: 'bg-muted text-foreground',
        not_home:
            'bg-orange-100 text-orange-800 dark:bg-orange-500/15 dark:text-orange-200',
        none: 'bg-orange-50 text-orange-800 dark:bg-orange-500/10 dark:text-orange-200',
    })[outcome ?? 'none'];

const hint = computed(() => {
    if (mode.value === 'published')
        return 'Type each bird’s place and speed from the organizer’s results.';
    if (mode.value === 'times')
        return 'Type each arrival time. Order and speed fill in.';
    return 'Tap the circle as each bird lands. First tap = 1st home.';
});

// ---- So far ----

const counts = computed(() => {
    const birds = basketBirds.value;
    return {
        home: birds.filter((bird) => rows[bird.id]?.outcome === 'home').length,
        late: birds.filter((bird) => rows[bird.id]?.outcome === 'late').length,
        notHome: birds.filter((bird) => rows[bird.id]?.outcome === 'not_home')
            .length,
        waiting: birds.filter((bird) => !rows[bird.id]?.outcome).length,
        basketed: birds.length,
    };
});

// ---- Prizes and pools ----

const showWinning = ref(false);
const winningBirds = computed(() =>
    basketBirds.value.map((bird) => ({ id: bird.id, label: label(bird) })),
);
const winner = (winning: Winning) => {
    const bird = props.birds.find((other) => other.id === winning.pigeon_id);
    return bird ? label(bird) : 'Bird no longer entered';
};

const deleteWinning = (winning: Winning) =>
    router.delete(
        winningsDestroy({ race: props.race.id, winning: winning.id }).url,
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => success('Win removed.'),
        },
    );

// ---- Saving ----

// Number inputs give numbers (v-model casts them), text inputs strings; empty is null
const number = (value: string | number | null | undefined) =>
    value === null ||
    value === undefined ||
    String(value).trim() === '' ||
    Number.isNaN(Number(value))
        ? null
        : Number(value);
const time = (value: string) => (isTime(value) ? value : null);

const resultFor = (id: number) => {
    const row = rows[id];
    const base = { pigeon_id: id, outcome: row.outcome, notes: row.notes };

    if (row.outcome === 'late')
        return {
            ...base,
            arrived_on: row.arrived_on || null,
            arrival_time: time(row.arrival_time),
        };
    if (row.outcome !== 'home') return base;
    if (mode.value === 'published')
        return {
            ...base,
            position: number(row.position),
            speed: number(row.speed),
        };

    return {
        ...base,
        home_order: homeOrder(id),
        arrival_time: time(row.arrival_time),
        speed: number(row.speed),
    };
};

const saving = ref<'final' | 'draft' | null>(null);
const dirty = ref(false);
watch([rows, order, basket, release], () => (dirty.value = true), {
    deep: true,
});

const save = (final: boolean) => {
    const birds = basketBirds.value
        // Saving so far, a race that flies every bird keeps only the birds with a result
        .filter(
            (bird) =>
                props.kind.baskets ||
                final ||
                rows[bird.id].outcome !== null ||
                bird.result,
        )
        .map((bird) => resultFor(bird.id));

    saving.value = final ? 'final' : 'draft';
    router.post(
        resultsStore({ race: props.race.id, flight: props.flight.id }).url,
        {
            final,
            flown_on: release.flown_on || null,
            release_point: release.release_point || null,
            distance: number(release.distance),
            distance_unit: release.distance_unit,
            release_time: time(release.release_time),
            ...(props.kind.published
                ? { birds_released: number(release.birds_released) }
                : {}),
            birds,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                dirty.value = false;
                if (final) {
                    success('Results saved.');
                } else {
                    picking.value = false;
                    success(
                        counts.value.home + counts.value.late
                            ? 'Saved so far.'
                            : 'Basket saved. Record the results when the birds are home.',
                    );
                }
            },
            onError: (errors) =>
                error(
                    Object.values(errors)[0] ?? 'Could not save the results.',
                ),
            onFinish: () => (saving.value = null),
        },
    );
};

// Unsaved arrivals are easy to lose: ask before leaving the page
let stopLeaving: (() => void) | null = null;
const beforeUnload = (event: BeforeUnloadEvent) => {
    if (dirty.value && !saving.value) event.preventDefault();
};

onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    stopLeaving = router.on('before', (event) => {
        const visit = event.detail.visit;
        if (
            !dirty.value ||
            saving.value ||
            visit.method !== 'get' ||
            visit.only.length
        )
            return;
        if (!window.confirm('Leave without saving these results?'))
            event.preventDefault();
    });
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    stopLeaving?.();
});

const subline = computed(() => {
    if (!props.kind.baskets)
        return `${basketBirds.value.length} birds in the race`;
    const basketed = `${basketBirds.value.length} bird${basketBirds.value.length === 1 ? '' : 's'} basketed`;
    return sameAsLastTime && !picking.value
        ? `${basketed} · same birds as last time`
        : basketed;
});

const inputClass =
    'h-9 rounded-md border border-input bg-background px-2 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <Head :title="`Record ${flight.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex h-full min-w-0 flex-1 flex-col gap-5 p-4 pb-32 sm:p-6 md:pb-6"
        >
            <!-- Header -->
            <header
                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0 space-y-1.5">
                    <Link
                        :href="racesShow({ race: race.id }).url"
                        class="text-sm text-muted-foreground hover:text-foreground"
                        >← {{ race.name }}</Link
                    >
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        Record results · {{ flight.name
                        }}<template v-if="release.flown_on"
                            >, {{ formatWeekday(release.flown_on) }}</template
                        >
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        {{ subline }}
                        <template v-if="kind.baskets && !picking">
                            ·
                            <button
                                type="button"
                                class="font-semibold text-foreground underline-offset-4 hover:underline"
                                @click="picking = true"
                            >
                                change birds
                            </button>
                        </template>
                    </p>
                </div>
                <div
                    v-if="!kind.published && !picking"
                    role="radiogroup"
                    aria-label="How do you know who came home first"
                    class="flex gap-1 self-start rounded-lg bg-muted p-1"
                >
                    <button
                        v-for="option in [
                            { value: 'order' as const, label: 'Arrival order' },
                            {
                                value: 'times' as const,
                                label: 'Arrival times / speed',
                            },
                        ]"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="mode === option.value"
                        class="h-10 rounded-md px-4 text-sm font-semibold"
                        :class="
                            mode === option.value
                                ? 'bg-background text-foreground shadow-sm'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        @click="switchMode(option.value)"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </header>

            <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
                <!-- Picking the birds basketed -->
                <section
                    v-if="picking"
                    aria-labelledby="basket-heading"
                    class="min-w-0 flex-1 overflow-hidden rounded-xl border bg-card"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 bg-muted px-4 py-3"
                    >
                        <div>
                            <h2 id="basket-heading" class="text-sm font-bold">
                                Who’s going?
                            </h2>
                            <p class="text-xs text-muted-foreground">
                                Tick the birds basketed for this {{ word }}.
                            </p>
                        </div>
                        <Button
                            variant="outline"
                            size="sm"
                            @click="showAddBirds = true"
                            ><Plus class="size-4" /> Add birds to the
                            team</Button
                        >
                    </div>
                    <p
                        v-if="!birds.length"
                        class="px-4 py-10 text-center text-sm text-muted-foreground"
                    >
                        No birds in the team yet. Add the birds you fly.
                    </p>
                    <template v-else>
                        <label
                            class="flex cursor-pointer items-center gap-2 border-b px-4 py-2.5 text-sm font-medium"
                        >
                            <Checkbox
                                :model-value="allBasketed"
                                @update:model-value="toggleAll"
                            />
                            All birds ({{ birds.length }})
                        </label>
                        <div class="grid gap-2 p-3 sm:grid-cols-2">
                            <label
                                v-for="bird in birds"
                                :key="bird.id"
                                class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 hover:bg-accent/50"
                                :class="{
                                    'border-primary bg-accent/40':
                                        basket.includes(bird.id),
                                }"
                            >
                                <Checkbox
                                    class="mt-0.5"
                                    :model-value="basket.includes(bird.id)"
                                    @update:model-value="toggleBasket(bird.id)"
                                />
                                <PigeonSearchResult
                                    :pigeon="bird"
                                    class="flex-1"
                                >
                                    <div
                                        v-if="bird.entry.status !== 'flying'"
                                        class="pt-0.5"
                                    >
                                        {{
                                            ENTRY_STATUS_LABELS[
                                                bird.entry.status
                                            ]
                                        }}
                                    </div>
                                </PigeonSearchResult>
                            </label>
                        </div>
                    </template>
                    <div
                        class="flex flex-wrap justify-end gap-2 border-t px-4 py-3"
                    >
                        <Button
                            variant="outline"
                            :disabled="saving !== null"
                            @click="save(false)"
                            >Save basket</Button
                        >
                        <Button
                            :disabled="!basket.length"
                            @click="picking = false"
                            >Record arrivals</Button
                        >
                    </div>
                </section>

                <!-- Recording -->
                <section
                    v-else
                    aria-label="Birds flown"
                    class="min-w-0 flex-1 overflow-hidden rounded-xl border bg-card"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 bg-muted px-4 py-3"
                    >
                        <span class="text-sm font-semibold">{{ hint }}</span>
                        <div
                            v-if="mode === 'order'"
                            class="flex items-center gap-3"
                        >
                            <span class="text-sm text-muted-foreground"
                                >Next to land:
                                <b class="text-foreground">{{
                                    ordinal(order.length + 1)
                                }}</b></span
                            >
                            <Button
                                variant="outline"
                                size="sm"
                                :disabled="!order.length"
                                @click="undo"
                                ><Undo2 class="size-4" /> Undo last</Button
                            >
                        </div>
                    </div>

                    <p
                        v-if="!basketBirds.length"
                        class="px-4 py-10 text-center text-sm text-muted-foreground"
                    >
                        <template v-if="kind.baskets"
                            >No birds basketed.
                            <button
                                type="button"
                                class="font-semibold text-foreground underline"
                                @click="picking = true"
                            >
                                Pick the birds</button
                            >.</template
                        >
                        <template v-else>No birds in the race.</template>
                    </p>

                    <ul v-else>
                        <li
                            v-for="bird in basketBirds"
                            :key="bird.id"
                            class="flex flex-wrap items-center gap-x-3.5 gap-y-2 border-t px-4 py-2 sm:flex-nowrap"
                            :class="{
                                'bg-secondary/30':
                                    rows[bird.id]?.outcome === 'home',
                            }"
                        >
                            <button
                                v-if="mode !== 'published'"
                                type="button"
                                class="flex size-11 flex-none items-center justify-center rounded-full text-base font-bold"
                                :class="
                                    rows[bird.id]?.outcome === 'home'
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border-2 border-dashed border-muted-foreground/40 text-muted-foreground'
                                "
                                :aria-label="
                                    rows[bird.id]?.outcome === 'home'
                                        ? `${label(bird)} is home${homeOrder(bird.id) ? ` ${ordinal(homeOrder(bird.id)!)}` : ''}. Tap to undo.`
                                        : `Tap when ${label(bird)} lands`
                                "
                                @click="tap(bird.id)"
                            >
                                {{
                                    homeOrder(bird.id) ??
                                    (rows[bird.id]?.outcome === 'home'
                                        ? '✓'
                                        : '')
                                }}
                            </button>

                            <div class="min-w-0 flex-1 basis-40">
                                <p class="truncate text-sm font-semibold">
                                    {{ label(bird) }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ details(bird) }}
                                    <template
                                        v-if="bird.entry.status !== 'flying'"
                                    >
                                        ·
                                        {{
                                            ENTRY_STATUS_LABELS[
                                                bird.entry.status
                                            ]
                                        }}</template
                                    >
                                </p>
                            </div>

                            <!-- Arrival time and speed -->
                            <template
                                v-if="
                                    mode === 'times' &&
                                    rows[bird.id]?.outcome !== 'late' &&
                                    rows[bird.id]?.outcome !== 'not_home'
                                "
                            >
                                <label
                                    class="flex flex-col gap-0.5 text-[11px] text-muted-foreground"
                                >
                                    Arrived
                                    <input
                                        type="time"
                                        step="1"
                                        :value="rows[bird.id].arrival_time"
                                        :class="[inputClass, 'w-32']"
                                        @input="
                                            setTime(
                                                bird.id,
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </label>
                                <label
                                    class="flex flex-col gap-0.5 text-[11px] text-muted-foreground"
                                >
                                    Speed m/min
                                    <input
                                        v-model="rows[bird.id].speed"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputmode="decimal"
                                        :placeholder="
                                            formatSpeed(
                                                speedFrom(
                                                    rows[bird.id].arrival_time,
                                                    release.release_time,
                                                    release.distance,
                                                    release.distance_unit,
                                                ),
                                            ) || '—'
                                        "
                                        :class="[
                                            inputClass,
                                            'w-24 text-right font-bold',
                                        ]"
                                    />
                                </label>
                            </template>

                            <!-- Published place and speed -->
                            <template
                                v-else-if="
                                    mode === 'published' &&
                                    rows[bird.id]?.outcome !== 'late' &&
                                    rows[bird.id]?.outcome !== 'not_home'
                                "
                            >
                                <label
                                    class="flex flex-col gap-0.5 text-[11px] text-muted-foreground"
                                >
                                    Place<template
                                        v-if="release.birds_released"
                                    >
                                        of
                                        {{
                                            Number(
                                                release.birds_released,
                                            ).toLocaleString()
                                        }}</template
                                    >
                                    <input
                                        :value="rows[bird.id].position"
                                        type="number"
                                        min="1"
                                        inputmode="numeric"
                                        :class="[
                                            inputClass,
                                            'w-24 text-right font-bold',
                                        ]"
                                        @input="
                                            setPublished(
                                                bird.id,
                                                'position',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </label>
                                <label
                                    class="flex flex-col gap-0.5 text-[11px] text-muted-foreground"
                                >
                                    Speed m/min
                                    <input
                                        :value="rows[bird.id].speed"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputmode="decimal"
                                        :class="[inputClass, 'w-24 text-right']"
                                        @input="
                                            setPublished(
                                                bird.id,
                                                'speed',
                                                (
                                                    $event.target as HTMLInputElement
                                                ).value,
                                            )
                                        "
                                    />
                                </label>
                            </template>

                            <!-- Late: the day it came home -->
                            <label
                                v-if="rows[bird.id]?.outcome === 'late'"
                                class="flex flex-col gap-0.5 text-[11px] text-muted-foreground"
                            >
                                Came home on
                                <input
                                    v-model="rows[bird.id].arrived_on"
                                    type="date"
                                    :class="[inputClass, 'w-36']"
                                />
                            </label>

                            <select
                                :value="rows[bird.id]?.outcome ?? ''"
                                :aria-label="`Result for ${label(bird)}`"
                                class="h-9 w-32 flex-none cursor-pointer rounded-md border-0 px-2 text-xs font-bold"
                                :class="
                                    outcomeClass(rows[bird.id]?.outcome ?? null)
                                "
                                @change="
                                    setOutcome(
                                        bird.id,
                                        (($event.target as HTMLSelectElement)
                                            .value ||
                                            null) as FlightOutcome | null,
                                    )
                                "
                            >
                                <option value="">Not home yet</option>
                                <option value="home">
                                    {{ outcomeLabel(bird.id) }}
                                </option>
                                <option value="late">Late</option>
                                <option value="not_home">Not home</option>
                            </select>
                        </li>
                    </ul>
                </section>

                <!-- Release, so far, prizes, save -->
                <aside class="flex w-full flex-col gap-4 lg:w-96 lg:flex-none">
                    <section
                        aria-labelledby="release-heading"
                        class="space-y-3 rounded-xl border bg-card p-4"
                    >
                        <h2 id="release-heading" class="text-sm font-bold">
                            Release
                            <span class="font-medium text-muted-foreground"
                                >· optional</span
                            >
                        </h2>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="col-span-2 space-y-1">
                                <Label
                                    for="release-point"
                                    class="text-xs text-muted-foreground"
                                    >Release point</Label
                                >
                                <Input
                                    id="release-point"
                                    v-model="release.release_point"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="distance"
                                    class="text-xs text-muted-foreground"
                                    >Distance</Label
                                >
                                <div class="flex gap-1.5">
                                    <Input
                                        id="distance"
                                        v-model="release.distance"
                                        type="number"
                                        min="0"
                                        step="0.001"
                                        inputmode="decimal"
                                        class="min-w-0"
                                    />
                                    <select
                                        v-model="release.distance_unit"
                                        aria-label="Distance unit"
                                        :class="[inputClass, 'w-16']"
                                    >
                                        <option value="km">km</option>
                                        <option value="mi">mi</option>
                                    </select>
                                </div>
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="release-time"
                                    class="text-xs text-muted-foreground"
                                    >Released at</Label
                                >
                                <Input
                                    id="release-time"
                                    v-model="release.release_time"
                                    type="time"
                                    step="1"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label
                                    for="flown-on"
                                    class="text-xs text-muted-foreground"
                                    >Date</Label
                                >
                                <Input
                                    id="flown-on"
                                    v-model="release.flown_on"
                                    type="date"
                                />
                            </div>
                            <div v-if="kind.published" class="space-y-1">
                                <Label
                                    for="birds-released"
                                    class="text-xs text-muted-foreground"
                                    >Birds in this {{ word }}</Label
                                >
                                <Input
                                    id="birds-released"
                                    v-model="release.birds_released"
                                    type="number"
                                    min="1"
                                    inputmode="numeric"
                                />
                            </div>
                        </div>
                        <p
                            v-if="!kind.published"
                            class="text-xs text-muted-foreground"
                        >
                            With the distance and release time, speed is worked
                            out from each arrival time.
                        </p>
                        <p v-else class="text-xs text-muted-foreground">
                            The number of birds in the {{ word }} shows each
                            place as “12/1,840”.
                        </p>
                    </section>

                    <section
                        aria-labelledby="so-far-heading"
                        class="space-y-3 rounded-xl border bg-card p-4"
                    >
                        <h2 id="so-far-heading" class="text-sm font-bold">
                            So far
                        </h2>
                        <div class="grid grid-cols-3 gap-2">
                            <div>
                                <p class="text-2xl font-bold tabular-nums">
                                    {{ counts.home }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Home
                                </p>
                            </div>
                            <div>
                                <p class="text-2xl font-bold tabular-nums">
                                    {{ counts.waiting }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Not home yet
                                </p>
                            </div>
                            <div>
                                <p class="text-2xl font-bold tabular-nums">
                                    {{ counts.basketed }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ kind.baskets ? 'Basketed' : 'Flying' }}
                                </p>
                            </div>
                        </div>
                        <p
                            v-if="counts.late || counts.notHome"
                            class="text-xs text-muted-foreground"
                        >
                            <template v-if="counts.late"
                                >{{ counts.late }} late</template
                            >
                            <template v-if="counts.late && counts.notHome">
                                ·
                            </template>
                            <template v-if="counts.notHome"
                                >{{ counts.notHome }} not home</template
                            >
                        </p>
                        <p
                            v-if="race.suggest_missing"
                            class="border-t pt-2 text-xs text-muted-foreground"
                        >
                            {{ kind.missing_rule }}
                        </p>
                    </section>

                    <section
                        aria-labelledby="prizes-heading"
                        class="space-y-2.5 rounded-xl border bg-card p-4"
                    >
                        <h2 id="prizes-heading" class="text-sm font-bold">
                            Prizes and pools
                        </h2>
                        <div
                            v-for="winning in winnings"
                            :key="winning.id"
                            class="flex items-center justify-between gap-2 rounded-lg bg-secondary/50 px-3 py-2 text-sm"
                        >
                            <span class="min-w-0 truncate">
                                <b>{{ winner(winning) }}</b>
                                <template v-if="winning.label">
                                    · {{ winning.label }}</template
                                >
                                <template v-if="winning.place">
                                    · {{ ordinal(winning.place) }}</template
                                >
                            </span>
                            <span class="flex items-center gap-1">
                                <b class="tabular-nums">{{
                                    formatMoney(winning.amount, 'PHP')
                                }}</b>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    class="text-muted-foreground hover:text-destructive"
                                    aria-label="Remove this win"
                                    @click="deleteWinning(winning)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </span>
                        </div>
                        <Button
                            variant="outline"
                            class="w-full border-dashed border-gold"
                            :disabled="!basketBirds.length"
                            @click="showWinning = true"
                        >
                            <Plus class="size-4" /> Add a win
                        </Button>
                    </section>

                    <!-- Fixed above the bottom navigation on phones, so saving never needs a scroll past every bird -->
                    <div
                        class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 grid grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)] gap-2 border-t bg-background/95 p-3 backdrop-blur md:static md:flex md:flex-col-reverse md:border-0 md:bg-transparent md:p-0"
                    >
                        <Button
                            variant="outline"
                            class="min-h-11 w-full"
                            :disabled="saving !== null"
                            @click="save(false)"
                        >
                            {{ saving === 'draft' ? 'Saving…' : 'Save so far' }}
                        </Button>
                        <Button
                            class="min-h-11 w-full md:h-12 md:text-base"
                            :disabled="saving !== null || picking"
                            @click="save(true)"
                        >
                            {{
                                saving === 'final' ? 'Saving…' : 'Save results'
                            }}
                        </Button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Birds you don’t mark are saved as “Not home”. Use “Save
                        so far” to come back later. Late birds can be added
                        afterwards: they are saved as Late with the day they
                        came home.
                    </p>
                </aside>
            </div>
        </div>

        <RaceBirdPicker
            v-model:open="showAddBirds"
            :race="race"
            :candidates="candidates"
            @added="added"
        />
        <WinningDialog
            v-model:open="showWinning"
            :race-id="race.id"
            :birds="winningBirds"
            :flight-id="flight.id"
        />
    </AppLayout>
</template>
