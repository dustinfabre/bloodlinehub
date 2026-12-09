<script setup lang="ts">
// One race: the race sheet (birds × flights), standings, the flights and the money
import SeasonStandings from '@/components/SeasonStandings.vue';
import EntryStatusPopover from '@/components/races/EntryStatusPopover.vue';
import FlightDialog from '@/components/races/FlightDialog.vue';
import RaceBirdPicker from '@/components/races/RaceBirdPicker.vue';
import WinningDialog from '@/components/races/WinningDialog.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatMoney } from '@/lib/billing';
import {
    ENTRY_STATUS_LABELS,
    ENTRY_STATUS_STYLES,
    formatCount,
    formatDay,
    formatDistance,
    formatPlace,
    formatSpeed,
    isFacebook,
    KIND_TAGS,
    kindTagClass,
    linkLabel,
    OUTCOME_CHIPS,
    parseDay,
    resultCell,
    today,
} from '@/lib/races';
import { safeHttpUrl } from '@/lib/utils';
import { show as pigeonShow } from '@/routes/pigeons';
import {
    edit as racesEdit,
    index as racesIndex,
    show as racesShow,
    training as racesTraining,
} from '@/routes/races';
import { update as entriesUpdate } from '@/routes/races/entries';
import {
    results as flightResults,
    destroy as flightsDestroy,
} from '@/routes/races/flights';
import { destroy as winningsDestroy } from '@/routes/races/winnings';
import { type BreadcrumbItem } from '@/types';
import type { SeasonStanding } from '@/types/lineage';
import type {
    EntryStatusOption,
    FlightResult,
    FlightType,
    LoftBird,
    Option,
    RaceDetails,
    RaceKindOption,
    RaceSummary,
    SheetBird,
    SheetFlight,
    Winning,
} from '@/types/races';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ExternalLink,
    Facebook,
    Globe,
    Pencil,
    Plus,
    Trash2,
    Trophy,
} from 'lucide-vue-next';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    race: RaceDetails;
    kinds: RaceKindOption[];
    raceTypes: Option[];
    entryStatuses: EntryStatusOption[];
    flights: SheetFlight[];
    entries: SheetBird[];
    winnings: Winning[];
    summary: RaceSummary;
    // Pigeon ids in standings order
    ranking: number[];
    nextFlightId: number | null;
    standings: Record<number, SeasonStanding> | [];
    candidates?: LoftBird[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Races', href: racesIndex().url },
    { title: props.race.name, href: racesShow({ race: props.race.id }).url },
]);

const { success } = useToast();

const kind = computed(
    () =>
        props.kinds.find((option) => option.value === props.race.kind) ??
        props.kinds[0],
);
const oneLoft = computed(() => props.race.kind === 'one_loft');
const active = computed(() => props.race.status === 'active');
const word = computed(() => kind.value.flight_word);
const nextFlight = computed(
    () =>
        props.flights.find((flight) => flight.id === props.nextFlightId) ??
        null,
);

type Tab = 'sheet' | 'standings' | 'flights' | 'money';
const tab = ref<Tab>('sheet');
const tabs = computed<{ value: Tab; label: string }[]>(() => [
    { value: 'sheet', label: 'Race sheet' },
    { value: 'standings', label: 'Standings' },
    { value: 'flights', label: `${word.value}s (${props.flights.length})` },
    { value: 'money', label: 'Money' },
]);

const showAddBirds = ref(false);
const showFlight = ref(false);
const editingFlight = ref<SheetFlight | null>(null);
const showWinning = ref(false);

const label = (bird: {
    name: string | null;
    ring_number: string | null;
    personal_number?: string | null;
}) =>
    `${bird.name || 'Unnamed'} - ${bird.ring_number || bird.personal_number || '—'}`;

const parents = (bird: SheetBird) =>
    [
        bird.sire && `S: ${bird.sire.ring_number || bird.sire.name}`,
        bird.dam && `D: ${bird.dam.ring_number || bird.dam.name}`,
    ]
        .filter(Boolean)
        .join(' | ');

const inRace = (bird: SheetBird) =>
    bird.entry.status === 'flying' || bird.entry.status === 'missing';

const resultOf = (
    bird: SheetBird,
    flightId: number,
): FlightResult | undefined =>
    (bird.results as Record<number, FlightResult>)[flightId];

const byId = computed(
    () => new Map(props.entries.map((bird) => [bird.id, bird])),
);
const ranked = computed(() =>
    props.ranking
        .map((id) => byId.value.get(id))
        .filter((bird): bird is SheetBird => !!bird),
);

// The race sheet: birds still in the race first, each group in standings order
const sheetRows = computed(() => [
    ...ranked.value.filter(inRace),
    ...ranked.value.filter((bird) => !inRace(bird)),
]);

const flightLabel = (id: number | null | undefined) =>
    props.flights.find((flight) => flight.id === id)?.short ?? '';

const fieldOf = (flight: SheetFlight) =>
    flight.birds_released ?? props.race.field_size;

// Flown (or next) with no results yet for this bird
const due = (flight: SheetFlight) =>
    active.value &&
    (flight.id === props.nextFlightId ||
        (flight.flown_on !== null &&
            parseDay(flight.flown_on) <= parseDay(today())));

type Cell =
    | {
          kind: 'result';
          main: string;
          sub: string;
          chip: keyof typeof OUTCOME_CHIPS | null;
          basketed: boolean;
      }
    | { kind: 'gone' }
    | { kind: 'add' }
    | { kind: 'empty' };

const cellFor = (bird: SheetBird, flight: SheetFlight): Cell => {
    const result = resultOf(bird, flight.id);
    const shown = resultCell(result, fieldOf(flight));
    if (shown)
        return { kind: 'result', ...shown, basketed: result?.outcome === null };
    if (!inRace(bird)) return { kind: 'gone' };
    if (flight.state === 'recorded')
        return kind.value.baskets ? { kind: 'empty' } : { kind: 'gone' };
    if (!kind.value.baskets && due(flight)) return { kind: 'add' };
    return { kind: 'empty' };
};

// ---- Header stats ----

// Flying birds the race offers to mark missing
const offers = computed(
    () =>
        props.entries.filter(
            (bird) => bird.missing_offer && bird.entry.status === 'flying',
        ).length,
);

const bestSpeed = computed(() =>
    props.entries.reduce<number | null>(
        (best, bird) =>
            bird.stats.avg_speed !== null && bird.stats.avg_speed > (best ?? 0)
                ? bird.stats.avg_speed
                : best,
        null,
    ),
);

const tiles = computed(() => {
    const s = props.summary.statuses;
    const unsure = s.missing + offers.value;
    const list: { value: string; label: string; extra?: string }[] = [
        { value: formatCount(props.summary.entered), label: 'Entered' },
        { value: formatCount(s.flying), label: 'Still flying' },
        oneLoft.value
            ? {
                  value: formatCount(s.lost),
                  label: 'Lost',
                  extra: unsure ? `+ ${unsure} unsure` : undefined,
              }
            : {
                  value: formatCount(s.missing + s.lost),
                  label: 'Missing',
                  extra: offers.value ? `+ ${offers.value} unsure` : undefined,
              },
        { value: formatCount(s.dead), label: 'Dead' },
    ];

    const best = props.summary.best;
    if (oneLoft.value) {
        list.push(
            best
                ? {
                      value: formatPlace(best.position, best.of),
                      label: `Best place · ${flightLabel(best.flight_id)}`,
                  }
                : { value: '—', label: 'Best place' },
        );
    } else {
        list.push({
            value:
                bestSpeed.value !== null ? formatSpeed(bestSpeed.value) : '—',
            label: 'Best average m/min',
        });
    }

    list.push({
        value: formatMoney(props.summary.won, 'PHP'),
        label: props.race.kind === 'derby' ? 'Pools won' : 'Prize money',
    });

    return list;
});

const subline = computed(() =>
    [
        props.race.organizer
            ? oneLoft.value
                ? `Organizer: ${props.race.organizer.name}`
                : props.race.organizer.name
            : null,
        oneLoft.value && props.race.field_size
            ? `${formatCount(props.race.field_size)} birds in the race`
            : null,
        props.race.starts_on
            ? `since ${formatDay(props.race.starts_on)}`
            : null,
        props.race.entry_fee && Number(props.race.entry_fee) > 0
            ? `fee ${formatMoney(props.race.entry_fee, 'PHP')} per bird`
            : null,
        props.race.kind === 'derby' ? 'ranked by average speed' : null,
    ]
        .filter(Boolean)
        .join(' · '),
);

// ---- Flights ----

const typeLabel = (type: FlightType) =>
    props.raceTypes.find((option) => option.value === type)?.label ?? type;

const newFlight = computed((): { name: string; type: FlightType } => {
    const count = (type: FlightType) =>
        props.flights.filter((flight) => flight.type === type).length + 1;
    switch (props.race.kind) {
        case 'derby':
            return { name: `Lap ${props.flights.length + 1}`, type: 'regular' };
        case 'club':
            return { name: `Race ${count('regular')}`, type: 'regular' };
        case 'one_loft':
            return { name: `Training ${count('training')}`, type: 'training' };
        default:
            return { name: `Training ${formatDay(today())}`, type: 'training' };
    }
});

const addFlight = () => {
    editingFlight.value = null;
    showFlight.value = true;
};

const editFlight = (flight: SheetFlight) => {
    editingFlight.value = flight;
    showFlight.value = true;
};

const flightToDelete = ref<SheetFlight | null>(null);

const deleteFlight = () => {
    const flight = flightToDelete.value;
    if (!flight) return;
    router.delete(
        flightsDestroy({ race: props.race.id, flight: flight.id }).url,
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                flightToDelete.value = null;
                success(`${flight.name} deleted.`);
            },
        },
    );
};

const recordTraining = () =>
    router.post(racesTraining().url, { race_id: props.race.id });

const flightState = (flight: SheetFlight) => {
    if (flight.state === 'recorded') return 'Results recorded';
    if (flight.state === 'basketed')
        return `${flight.basketed} basketed, no results yet`;
    return flight.flown_on && parseDay(flight.flown_on) <= parseDay(today())
        ? 'No results yet'
        : 'Planned';
};

const flightDetails = (flight: SheetFlight) =>
    [
        flight.flown_on ? formatDay(flight.flown_on) : null,
        flight.release_point,
        formatDistance(flight) || null,
        flight.release_time
            ? `released ${flight.release_time.slice(0, 5)}`
            : null,
        flight.birds_released
            ? `${formatCount(flight.birds_released)} birds`
            : null,
    ]
        .filter(Boolean)
        .join(' · ') || 'No details yet';

const recordLabel = (flight: SheetFlight) => {
    if (flight.state === 'recorded') return 'Edit results';
    return kind.value.baskets && flight.state === 'planned'
        ? 'Basket birds'
        : 'Record results';
};

onMounted(() => {
    const query = new URLSearchParams(window.location.search);
    const asked = query.get('tab');
    if (asked === 'standings' || asked === 'flights' || asked === 'money')
        tab.value = asked;
    if (query.get('add') === 'flight' && active.value) addFlight();
});

// ---- Money ----

const birdOptions = computed(() =>
    props.entries.map((bird) => ({ id: bird.id, label: label(bird) })),
);
const flightOptions = computed(() =>
    props.flights.map((flight) => ({
        id: flight.id,
        label: `${flight.short} · ${flight.name}`,
    })),
);

const winningsByBird = computed(() =>
    props.entries
        .filter((bird) => bird.stats.won > 0)
        .sort((a, b) => b.stats.won - a.stats.won),
);

const winner = (winning: Winning) => {
    const bird = byId.value.get(winning.pigeon_id);
    return bird ? label(bird) : 'Bird no longer entered';
};

const deleteWinning = (winning: Winning) => {
    router.delete(
        winningsDestroy({ race: props.race.id, winning: winning.id }).url,
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => success('Win removed.'),
        },
    );
};

const entryCost = computed(() =>
    props.race.entry_fee && Number(props.race.entry_fee) > 0
        ? Number(props.race.entry_fee) * props.summary.entered
        : null,
);

// ---- Standings ----

const flightsHome = (bird: SheetBird) =>
    `${bird.stats.home} of ${bird.stats.flown}`;

const entryUrl = (pigeonId: number) =>
    entriesUpdate({ race: props.race.id, pigeon: pigeonId }).url;

const standingsMap = computed(() =>
    Array.isArray(props.standings) ? {} : props.standings,
);
</script>

<template>
    <Head :title="race.name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6">
            <!-- Header -->
            <header
                class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0 space-y-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            :class="[
                                kindTagClass,
                                KIND_TAGS[race.kind].className,
                            ]"
                            >{{ KIND_TAGS[race.kind].label }}</span
                        >
                        <span
                            v-if="!active"
                            class="rounded-md bg-muted px-2 py-1 text-[11px] font-bold tracking-wide text-muted-foreground uppercase"
                        >
                            {{
                                race.status === 'completed'
                                    ? 'Finished'
                                    : 'Cancelled'
                            }}
                        </span>
                    </div>
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        {{ race.name }}
                    </h1>
                    <p v-if="subline" class="text-sm text-muted-foreground">
                        {{ subline }}
                    </p>
                    <!-- The race's links: Facebook group, results page, loft profile... -->
                    <ul
                        v-if="race.links.length"
                        aria-label="Links"
                        class="flex flex-wrap gap-2 pt-1"
                    >
                        <li v-for="(link, index) in race.links" :key="index">
                            <a
                                :href="safeHttpUrl(link.url)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex h-9 max-w-72 items-center gap-1.5 rounded-full border bg-card px-3 text-sm font-semibold hover:bg-accent"
                            >
                                <Facebook
                                    v-if="isFacebook(link.url)"
                                    class="size-4 flex-none text-[#1877f2]"
                                    aria-hidden="true"
                                />
                                <Globe
                                    v-else
                                    class="size-4 flex-none text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{
                                    linkLabel(link)
                                }}</span>
                                <ExternalLink
                                    class="size-3.5 flex-none text-muted-foreground"
                                    aria-hidden="true"
                                />
                                <span class="sr-only"
                                    >(opens in a new tab)</span
                                >
                            </a>
                        </li>
                    </ul>
                    <Link
                        v-else-if="race.kind === 'one_loft'"
                        :href="racesEdit({ race: race.id }).url"
                        class="inline-flex items-center gap-1 pt-1 text-sm font-semibold text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
                    >
                        <Plus class="size-3.5" />
                        Add links (Facebook group, results page…)
                    </Link>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        class="h-11"
                        @click="showAddBirds = true"
                        >Add birds</Button
                    >
                    <Button variant="outline" class="h-11" @click="addFlight"
                        >Add {{ word.toLowerCase() }}</Button
                    >
                    <Button v-if="active && nextFlight" as-child class="h-11">
                        <Link
                            :href="
                                flightResults({
                                    race: race.id,
                                    flight: nextFlight.id,
                                }).url
                            "
                            >Record {{ nextFlight.name }}</Link
                        >
                    </Button>
                    <Button
                        v-else-if="active && race.kind === 'training'"
                        class="h-11"
                        @click="recordTraining"
                        >Record a toss</Button
                    >
                    <Button
                        v-else-if="active && kind.baskets"
                        class="h-11"
                        @click="addFlight"
                        >Record a {{ word.toLowerCase() }}</Button
                    >
                    <Button
                        as-child
                        variant="ghost"
                        size="icon"
                        class="size-11"
                        aria-label="Edit race"
                    >
                        <Link :href="racesEdit({ race: race.id }).url"
                            ><Pencil class="size-4"
                        /></Link>
                    </Button>
                </div>
            </header>

            <!-- Stats -->
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                <div
                    v-for="stat in tiles"
                    :key="stat.label"
                    class="rounded-lg border bg-card px-4 py-3"
                >
                    <p class="text-2xl font-bold tabular-nums">
                        {{ stat.value }}
                        <span
                            v-if="stat.extra"
                            class="text-sm font-semibold text-orange-700 dark:text-orange-300"
                            >{{ stat.extra }}</span
                        >
                    </p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ stat.label }}
                    </p>
                </div>
            </div>

            <!-- Tabs -->
            <div
                role="tablist"
                aria-label="Race views"
                class="flex gap-5 overflow-x-auto border-b"
            >
                <button
                    v-for="option in tabs"
                    :key="option.value"
                    type="button"
                    role="tab"
                    :aria-selected="tab === option.value"
                    class="-mb-px border-b-2 px-0.5 py-2.5 text-sm whitespace-nowrap"
                    :class="
                        tab === option.value
                            ? 'border-primary font-bold text-foreground'
                            : 'border-transparent font-semibold text-muted-foreground hover:text-foreground'
                    "
                    @click="tab = option.value"
                >
                    {{ option.label }}
                </button>
            </div>

            <!-- No birds yet -->
            <div
                v-if="
                    !entries.length && (tab === 'sheet' || tab === 'standings')
                "
                class="flex flex-col items-center rounded-xl border border-dashed py-12 text-center"
            >
                <Trophy class="size-10 text-muted-foreground/50" />
                <h2 class="mt-3 font-semibold">No birds entered yet</h2>
                <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                    {{
                        kind.baskets
                            ? 'Add your team, then pick who flies each time.'
                            : 'Add the birds you entered in this race.'
                    }}
                </p>
                <Button class="mt-4" @click="showAddBirds = true"
                    ><Plus class="size-4" /> Add birds</Button
                >
            </div>

            <!-- Race sheet -->
            <template v-else-if="tab === 'sheet'">
                <div class="overflow-x-auto rounded-xl border bg-card">
                    <table
                        class="w-full border-collapse text-sm"
                        :style="{ minWidth: `${22 + flights.length * 5.5}rem` }"
                    >
                        <thead>
                            <tr class="bg-muted text-xs text-muted-foreground">
                                <th
                                    scope="col"
                                    class="sticky left-0 z-10 bg-muted px-3.5 py-2.5 text-left font-semibold"
                                >
                                    Bird
                                </th>
                                <th
                                    scope="col"
                                    class="px-2 py-2.5 text-left font-semibold"
                                >
                                    Status
                                </th>
                                <th
                                    v-for="flight in flights"
                                    :key="flight.id"
                                    scope="col"
                                    class="min-w-20 px-1.5 py-2 text-center font-semibold"
                                    :class="{
                                        'bg-secondary':
                                            flight.id === nextFlightId &&
                                            active,
                                    }"
                                    :title="flight.name"
                                >
                                    <span class="block text-foreground">{{
                                        flight.short
                                    }}</span>
                                    <span
                                        class="block text-[11px] font-medium"
                                        >{{
                                            formatDistance(flight) ||
                                            formatDay(flight.flown_on)
                                        }}</span
                                    >
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="bird in sheetRows"
                                :key="bird.id"
                                class="border-t"
                                :class="{ 'bg-muted/40': !inRace(bird) }"
                            >
                                <th
                                    scope="row"
                                    class="sticky left-0 z-10 max-w-64 min-w-52 bg-card px-3.5 py-2 text-left font-normal"
                                >
                                    <Link
                                        :href="
                                            pigeonShow({ pigeon: bird.id }).url
                                        "
                                        class="block truncate font-semibold hover:underline"
                                        >{{ label(bird) }}</Link
                                    >
                                    <span
                                        v-if="parents(bird)"
                                        class="block truncate text-[11px] text-muted-foreground"
                                        >{{ parents(bird) }}</span
                                    >
                                    <span
                                        v-if="bird.entry.status_note"
                                        class="block truncate text-[11px] text-muted-foreground italic"
                                        >{{ bird.entry.status_note }}</span
                                    >
                                </th>
                                <td class="px-2 py-2">
                                    <EntryStatusPopover
                                        :race="race"
                                        :bird="bird"
                                        :statuses="entryStatuses"
                                        :offer="bird.missing_offer"
                                    />
                                </td>
                                <td
                                    v-for="flight in flights"
                                    :key="flight.id"
                                    class="px-1.5 py-1.5 text-center align-middle"
                                    :class="{
                                        'bg-secondary/40':
                                            flight.id === nextFlightId &&
                                            active,
                                    }"
                                >
                                    <template
                                        v-for="cell in [cellFor(bird, flight)]"
                                        :key="cell.kind"
                                    >
                                        <template v-if="cell.kind === 'result'">
                                            <span
                                                v-if="cell.basketed"
                                                class="text-[11px] text-muted-foreground"
                                                >Basketed</span
                                            >
                                            <span
                                                v-else-if="cell.chip"
                                                class="inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold"
                                                :class="
                                                    OUTCOME_CHIPS[cell.chip]
                                                "
                                                >{{ cell.main }}</span
                                            >
                                            <span
                                                v-else
                                                class="font-bold tabular-nums"
                                                >{{ cell.main }}</span
                                            >
                                            <span
                                                v-if="cell.sub"
                                                class="block text-[11px] text-muted-foreground tabular-nums"
                                                >{{ cell.sub }}</span
                                            >
                                        </template>
                                        <span
                                            v-else-if="cell.kind === 'gone'"
                                            class="text-muted-foreground/60"
                                            >—</span
                                        >
                                        <Link
                                            v-else-if="cell.kind === 'add'"
                                            :href="
                                                flightResults({
                                                    race: race.id,
                                                    flight: flight.id,
                                                }).url
                                            "
                                            class="inline-block rounded px-2.5 py-0.5 text-[11px] font-semibold hover:bg-secondary"
                                            :class="OUTCOME_CHIPS.add"
                                            :aria-label="`Add results for ${flight.name}`"
                                            >Add</Link
                                        >
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p
                        v-if="!flights.length"
                        class="border-t px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        No {{ word.toLowerCase() }}s yet.
                        <button
                            type="button"
                            class="font-semibold text-foreground underline underline-offset-4"
                            @click="addFlight"
                        >
                            Add the first one</button
                        >.
                    </p>
                </div>

                <div
                    class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-muted-foreground"
                >
                    <span
                        ><b class="text-foreground">1,284</b> speed m/min</span
                    >
                    <span v-if="oneLoft"
                        ><b class="text-foreground">12/1,840</b> place of
                        field</span
                    >
                    <span v-else
                        ><b class="text-foreground">1st</b> order home</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><span
                            class="rounded px-1.5 py-0.5 font-semibold"
                            :class="OUTCOME_CHIPS.clocked"
                            >Clocked</span
                        >home, no speed</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><span
                            class="rounded px-1.5 py-0.5 font-semibold"
                            :class="OUTCOME_CHIPS.late"
                            >Late</span
                        >home after race time</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><span
                            class="rounded px-1.5 py-0.5 font-semibold"
                            :class="OUTCOME_CHIPS.not_home"
                            >Not home</span
                        >no result</span
                    >
                    <span v-if="!kind.baskets" class="flex items-center gap-1.5"
                        ><span
                            class="rounded px-1.5 py-0.5 font-semibold"
                            :class="OUTCOME_CHIPS.add"
                            >Add</span
                        >flown, results not entered</span
                    >
                    <span>Click a status to change it.</span>
                </div>
            </template>

            <!-- Standings -->
            <template v-else-if="tab === 'standings'">
                <p class="text-sm text-muted-foreground">
                    <template v-if="oneLoft"
                        >Ranked by overall position, then best place, then
                        flights home. Places are of the whole field.</template
                    >
                    <template v-else
                        >Ranked by average speed (m/min) over the
                        {{ word.toLowerCase() }}s each bird was timed.</template
                    >
                </p>

                <div class="overflow-x-auto rounded-xl border bg-card">
                    <!-- One-loft: places in the whole field -->
                    <table
                        v-if="oneLoft"
                        class="w-full min-w-[48rem] border-collapse text-sm"
                    >
                        <thead>
                            <tr
                                class="bg-muted text-left text-xs text-muted-foreground"
                            >
                                <th
                                    scope="col"
                                    class="w-12 px-3 py-2.5 font-semibold"
                                >
                                    #
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 font-semibold"
                                >
                                    Bird
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 font-semibold"
                                >
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    Overall
                                </th>
                                <th
                                    scope="col"
                                    class="bg-secondary px-3 py-2.5 text-right font-semibold text-foreground"
                                >
                                    Best place
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    Avg place
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    Flights home
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    Furthest
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    Won
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(bird, index) in ranked"
                                :key="bird.id"
                                class="border-t"
                            >
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex size-7 items-center justify-center rounded-full font-bold"
                                        :class="
                                            index === 0
                                                ? 'bg-gold text-navy'
                                                : 'bg-muted'
                                        "
                                        >{{ index + 1 }}</span
                                    >
                                </td>
                                <th
                                    scope="row"
                                    class="px-3 py-2.5 text-left font-normal"
                                >
                                    <Link
                                        :href="
                                            pigeonShow({ pigeon: bird.id }).url
                                        "
                                        class="font-semibold hover:underline"
                                        >{{ label(bird) }}</Link
                                    >
                                </th>
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-block rounded-md px-2 py-0.5 text-xs font-bold"
                                        :class="
                                            ENTRY_STATUS_STYLES[
                                                bird.entry.status
                                            ]
                                        "
                                        >{{
                                            ENTRY_STATUS_LABELS[
                                                bird.entry.status
                                            ]
                                        }}</span
                                    >
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">
                                    {{ bird.entry.overall_position ?? '—' }}
                                </td>
                                <td
                                    class="bg-secondary/40 px-3 py-2.5 text-right"
                                >
                                    <template v-if="bird.stats.best">
                                        <b class="tabular-nums">{{
                                            formatPlace(
                                                bird.stats.best.position,
                                                bird.stats.best.of,
                                            )
                                        }}</b>
                                        <span
                                            class="block text-[11px] text-muted-foreground"
                                            >{{
                                                flightLabel(
                                                    bird.stats.best.flight_id,
                                                )
                                            }}</span
                                        >
                                    </template>
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">
                                    {{
                                        bird.stats.avg_field_pct !== null
                                            ? `top ${Math.max(1, Math.round(bird.stats.avg_field_pct))}%`
                                            : '—'
                                    }}
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">
                                    {{ flightsHome(bird) }}
                                </td>
                                <td class="px-3 py-2.5 text-right tabular-nums">
                                    {{
                                        bird.stats.furthest_km
                                            ? `${formatCount(bird.stats.furthest_km)} km`
                                            : '—'
                                    }}
                                </td>
                                <td
                                    class="px-3 py-2.5 text-right font-semibold tabular-nums"
                                >
                                    {{
                                        bird.stats.won > 0
                                            ? formatMoney(bird.stats.won, 'PHP')
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- Derby, club and training: speed per flight and the average -->
                    <table
                        v-else
                        class="w-full border-collapse text-sm"
                        :style="{ minWidth: `${36 + flights.length * 5.5}rem` }"
                    >
                        <thead>
                            <tr class="bg-muted text-xs text-muted-foreground">
                                <th
                                    scope="col"
                                    class="w-12 px-3 py-2.5 text-left font-semibold"
                                >
                                    #
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-left font-semibold"
                                >
                                    Bird
                                </th>
                                <th
                                    v-for="flight in flights"
                                    :key="flight.id"
                                    scope="col"
                                    class="min-w-20 px-1.5 py-2 text-center font-semibold"
                                    :title="flight.name"
                                >
                                    <span class="block text-foreground">{{
                                        flight.short
                                    }}</span>
                                    <span
                                        class="block text-[11px] font-medium"
                                        >{{
                                            formatDistance(flight) ||
                                            formatDay(flight.flown_on)
                                        }}</span
                                    >
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    {{ word }}s home
                                </th>
                                <th
                                    scope="col"
                                    class="bg-secondary px-3 py-2.5 text-right font-semibold text-foreground"
                                >
                                    Avg speed
                                </th>
                                <th
                                    v-if="race.kind !== 'derby'"
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    First home
                                </th>
                                <th
                                    scope="col"
                                    class="px-3 py-2.5 text-right font-semibold"
                                >
                                    {{
                                        race.kind === 'derby'
                                            ? 'Pools won'
                                            : 'Won'
                                    }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(bird, index) in ranked"
                                :key="bird.id"
                                class="border-t"
                                :class="{
                                    'bg-muted/40':
                                        !inRace(bird) &&
                                        bird.entry.status !== 'finished',
                                }"
                            >
                                <td class="px-3 py-2.5">
                                    <span
                                        class="inline-flex size-7 items-center justify-center rounded-full font-bold"
                                        :class="
                                            index === 0 && bird.stats.timed
                                                ? 'bg-gold text-navy'
                                                : 'bg-muted'
                                        "
                                        >{{ index + 1 }}</span
                                    >
                                </td>
                                <th
                                    scope="row"
                                    class="min-w-48 px-3 py-2.5 text-left font-normal"
                                >
                                    <Link
                                        :href="
                                            pigeonShow({ pigeon: bird.id }).url
                                        "
                                        class="block font-semibold hover:underline"
                                        >{{ label(bird) }}</Link
                                    >
                                    <span
                                        class="block text-[11px] text-muted-foreground"
                                    >
                                        {{
                                            ENTRY_STATUS_LABELS[
                                                bird.entry.status
                                            ]
                                        }}<template
                                            v-if="bird.entry.status_note"
                                        >
                                            ·
                                            {{
                                                bird.entry.status_note
                                            }}</template
                                        >
                                    </span>
                                </th>
                                <td
                                    v-for="flight in flights"
                                    :key="flight.id"
                                    class="px-1.5 py-2 text-center"
                                >
                                    <template
                                        v-for="cell in [
                                            resultCell(
                                                resultOf(bird, flight.id),
                                                null,
                                            ),
                                        ]"
                                        :key="cell?.main ?? 'none'"
                                    >
                                        <template
                                            v-if="
                                                cell &&
                                                resultOf(bird, flight.id)
                                                    ?.outcome
                                            "
                                        >
                                            <span
                                                v-if="cell.chip"
                                                class="inline-block rounded px-1.5 py-0.5 text-[11px] font-semibold"
                                                :class="
                                                    OUTCOME_CHIPS[cell.chip]
                                                "
                                                >{{ cell.main }}</span
                                            >
                                            <span
                                                v-else
                                                class="font-bold tabular-nums"
                                                >{{ cell.main }}</span
                                            >
                                            <span
                                                v-if="cell.sub"
                                                class="block text-[11px] text-muted-foreground"
                                                >{{ cell.sub }}</span
                                            >
                                        </template>
                                    </template>
                                </td>
                                <td
                                    class="px-3 py-2.5 text-right text-muted-foreground tabular-nums"
                                >
                                    {{ flightsHome(bird) }}
                                </td>
                                <td
                                    class="bg-secondary/40 px-3 py-2.5 text-right text-base font-bold tabular-nums"
                                >
                                    {{
                                        bird.stats.avg_speed !== null
                                            ? formatSpeed(bird.stats.avg_speed)
                                            : '—'
                                    }}
                                    <span
                                        v-if="
                                            bird.stats.timed &&
                                            bird.stats.timed < bird.stats.home
                                        "
                                        class="block text-[11px] font-medium text-muted-foreground"
                                    >
                                        {{ bird.stats.timed }} timed
                                    </span>
                                </td>
                                <td
                                    v-if="race.kind !== 'derby'"
                                    class="px-3 py-2.5 text-right tabular-nums"
                                >
                                    {{ bird.stats.first_home || '—' }}
                                </td>
                                <td
                                    class="px-3 py-2.5 text-right font-semibold tabular-nums"
                                >
                                    {{
                                        bird.stats.won > 0
                                            ? formatMoney(bird.stats.won, 'PHP')
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="!oneLoft" class="text-xs text-muted-foreground">
                    Clocked {{ word.toLowerCase() }}s (home, no speed) and late
                    {{ word.toLowerCase() }}s don’t count toward the average. A
                    bird timed on more {{ word.toLowerCase() }}s ranks ahead of
                    one timed on fewer.
                </p>

                <SeasonStandings
                    :entries="entries"
                    :standings="standingsMap"
                    :season-status="race.status"
                    :entry-url="entryUrl"
                    :flight-word="word"
                />
            </template>

            <!-- Flights -->
            <template v-else-if="tab === 'flights'">
                <div class="flex justify-end">
                    <Button @click="addFlight"
                        ><Plus class="size-4" /> Add
                        {{ word.toLowerCase() }}</Button
                    >
                </div>
                <p
                    v-if="!flights.length"
                    class="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground"
                >
                    No {{ word.toLowerCase() }}s yet.
                    <template v-if="kind.baskets"
                        >Add one each time you fly.</template
                    >
                    <template v-else-if="oneLoft"
                        >Add trainings as the organizer posts them.</template
                    >
                </p>
                <ul v-else class="divide-y rounded-xl border bg-card">
                    <li
                        v-for="flight in flights"
                        :key="flight.id"
                        class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
                    >
                        <span
                            class="inline-flex h-7 min-w-12 items-center justify-center self-start rounded px-2 text-xs font-bold sm:self-center"
                            :class="
                                flight.state === 'recorded'
                                    ? 'bg-primary text-primary-foreground'
                                    : flight.id === nextFlightId
                                      ? 'bg-secondary ring-1 ring-gold'
                                      : 'bg-muted text-muted-foreground'
                            "
                            >{{ flight.short }}</span
                        >
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold">
                                {{ flight.name }}
                                <span
                                    class="text-sm font-normal text-muted-foreground"
                                    >· {{ typeLabel(flight.type) }}</span
                                >
                            </p>
                            <p class="text-sm text-muted-foreground">
                                {{ flightDetails(flight) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ flightState(flight) }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <Button
                                as-child
                                size="sm"
                                :variant="
                                    flight.state === 'recorded'
                                        ? 'outline'
                                        : 'default'
                                "
                            >
                                <Link
                                    :href="
                                        flightResults({
                                            race: race.id,
                                            flight: flight.id,
                                        }).url
                                    "
                                    >{{ recordLabel(flight) }}</Link
                                >
                            </Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                :aria-label="`Edit ${flight.name}`"
                                @click="editFlight(flight)"
                                ><Pencil class="size-4"
                            /></Button>
                            <Button
                                size="icon-sm"
                                variant="ghost"
                                class="text-muted-foreground hover:text-destructive"
                                :aria-label="`Delete ${flight.name}`"
                                @click="flightToDelete = flight"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </div>
                    </li>
                </ul>
            </template>

            <!-- Money -->
            <template v-else>
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                >
                    <p class="text-sm text-muted-foreground">
                        <b class="text-foreground">{{
                            formatMoney(summary.won, 'PHP')
                        }}</b>
                        won
                        <template v-if="entryCost !== null">
                            · {{ formatMoney(entryCost, 'PHP') }} in entry fees
                            ({{ summary.entered }} ×
                            {{ formatMoney(race.entry_fee, 'PHP') }})
                        </template>
                    </p>
                    <Button
                        :disabled="!entries.length"
                        @click="showWinning = true"
                        ><Plus class="size-4" /> Add a win</Button
                    >
                </div>

                <p
                    v-if="!winnings.length"
                    class="rounded-xl border border-dashed py-12 text-center text-sm text-muted-foreground"
                >
                    No prize money or pools yet.
                </p>
                <template v-else>
                    <div class="overflow-x-auto rounded-xl border bg-card">
                        <table
                            class="w-full min-w-[36rem] border-collapse text-sm"
                        >
                            <thead>
                                <tr
                                    class="bg-muted text-left text-xs text-muted-foreground"
                                >
                                    <th
                                        scope="col"
                                        class="px-3 py-2.5 font-semibold"
                                    >
                                        Bird
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2.5 font-semibold"
                                    >
                                        Won in
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2.5 font-semibold"
                                    >
                                        What for
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2.5 text-right font-semibold"
                                    >
                                        Place
                                    </th>
                                    <th
                                        scope="col"
                                        class="px-3 py-2.5 text-right font-semibold"
                                    >
                                        Amount
                                    </th>
                                    <th scope="col" class="w-10 px-3 py-2.5">
                                        <span class="sr-only">Remove</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="winning in winnings"
                                    :key="winning.id"
                                    class="border-t"
                                >
                                    <td class="px-3 py-2.5 font-semibold">
                                        {{ winner(winning) }}
                                    </td>
                                    <td class="px-3 py-2.5">
                                        {{
                                            winning.race_flight_id
                                                ? flightLabel(
                                                      winning.race_flight_id,
                                                  )
                                                : 'The race'
                                        }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-muted-foreground"
                                    >
                                        {{ winning.label || '—' }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right tabular-nums"
                                    >
                                        {{ winning.place ?? '—' }}
                                    </td>
                                    <td
                                        class="px-3 py-2.5 text-right font-semibold tabular-nums"
                                    >
                                        {{ formatMoney(winning.amount, 'PHP') }}
                                    </td>
                                    <td class="px-2 py-1.5">
                                        <Button
                                            size="icon-sm"
                                            variant="ghost"
                                            class="text-muted-foreground hover:text-destructive"
                                            aria-label="Remove this win"
                                            @click="deleteWinning(winning)"
                                        >
                                            <Trash2 class="size-4" />
                                        </Button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div
                        v-if="winningsByBird.length > 1"
                        class="rounded-xl border bg-card p-4"
                    >
                        <h2 class="mb-2 text-sm font-bold">By bird</h2>
                        <ul class="space-y-1 text-sm">
                            <li
                                v-for="bird in winningsByBird"
                                :key="bird.id"
                                class="flex justify-between gap-3"
                            >
                                <span class="truncate">{{ label(bird) }}</span>
                                <span class="font-semibold tabular-nums">{{
                                    formatMoney(bird.stats.won, 'PHP')
                                }}</span>
                            </li>
                        </ul>
                    </div>
                </template>
            </template>
        </div>

        <RaceBirdPicker
            v-model:open="showAddBirds"
            :race="race"
            :candidates="candidates"
        />

        <FlightDialog
            v-model:open="showFlight"
            :race-id="race.id"
            :kind="kind"
            :race-types="raceTypes"
            :flight="editingFlight"
            :default-name="newFlight.name"
            :default-type="newFlight.type"
        />

        <WinningDialog
            v-model:open="showWinning"
            :race-id="race.id"
            :birds="birdOptions"
            :flights="flightOptions"
        />

        <Dialog
            :open="flightToDelete !== null"
            @update:open="(open: boolean) => !open && (flightToDelete = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle
                        >Delete {{ flightToDelete?.name }}?</DialogTitle
                    >
                    <DialogDescription
                        >Its results and the wins recorded in it are deleted
                        too. This can’t be undone.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="flightToDelete = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="deleteFlight"
                        >Delete</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
