<script setup lang="ts">
import MeritBadge from '@/components/MeritBadge.vue';
import MultiSelectFilter, {
    type FilterOption,
} from '@/components/MultiSelectFilter.vue';
import PigeonPreview from '@/components/pigeons/PigeonPreview.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/AppLayout.vue';
import { byImportance } from '@/lib/merits';
import { PIGEON_STATUSES, statusStyle } from '@/lib/pigeon-status';
import { formatDay } from '@/lib/races';
import { cn } from '@/lib/utils';
import { store as locationPigeonsStore } from '@/routes/locations/pigeons';
import { index as pedigreeImports } from '@/routes/pedigree-imports';
import {
    create as pigeonCreate,
    index as pigeonIndex,
    show as pigeonShow,
} from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import type { MeritTypeOption } from '@/types/lineage';
import {
    birdYear,
    sexLabel,
    type ListPigeon,
    type LocationOption,
} from '@/types/pigeons';
import { Head, Link, router } from '@inertiajs/vue3';
import { useDebounceFn, useMediaQuery, useStorage } from '@vueuse/core';
import {
    ArrowDownUp,
    Bird,
    Check,
    LoaderCircle,
    MapPin,
    Plus,
    ScanLine,
    Search,
    X,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

interface PaginatedPigeons {
    data: ListPigeon[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

const props = defineProps<{
    pigeons: PaginatedPigeons;
    bloodlines: { id: number; name: string }[];
    locations: LocationOption[];
    meritTypes: MeritTypeOption[];
    sorts: { value: string; label: string }[];
    // In stock, racing, breeding and injured: the list shows these unless another status filter is picked
    inLoftStatuses: string[];
    counts: { in_loft: number; gone: number };
    filters: {
        search?: string | null;
        status: string[];
        bloodline: string[];
        location: string[];
        merit: string[];
        // male / female / none (no gender recorded)
        gender: string[];
        per_page: number;
        sort: string;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pigeons', href: pigeonIndex().url },
];

const GONE_STATUSES = PIGEON_STATUSES.filter((status) => status.gone).map(
    (status) => status.value,
);

const sameSet = (a: string[], b: string[]) =>
    a.length === b.length && b.every((value) => a.includes(value));

// ---- Filters: the URL is the state; results update as you type or tap a chip ----

const search = ref(props.filters.search || '');
const statuses = ref<string[]>([...props.filters.status]);
const bloodlineIds = ref<string[]>([...props.filters.bloodline]);
const locationIds = ref<string[]>([...props.filters.location]);
const meritValues = ref<string[]>([...props.filters.merit]);
const genders = ref<string[]>([...props.filters.gender]);
const sort = ref(props.filters.sort || 'recent');
const isFiltering = ref(false);

const showingInLoft = computed(() =>
    sameSet(statuses.value, props.inLoftStatuses),
);
const showingGone = computed(() => sameSet(statuses.value, GONE_STATUSES));
// Some other pick of statuses, e.g. "Racing" from a Home tile
const otherStatuses = computed(() =>
    statuses.value.length && !showingInLoft.value && !showingGone.value
        ? statuses.value.map((status) => statusStyle(status).label).join(', ')
        : null,
);

const filterParams = () => ({
    search: search.value.trim() || undefined,
    // No status in the URL means "in the loft"; an empty selection means every status
    status: showingInLoft.value
        ? undefined
        : statuses.value.length
          ? statuses.value
          : 'all',
    bloodline: bloodlineIds.value.length ? bloodlineIds.value : undefined,
    location: locationIds.value.length ? locationIds.value : undefined,
    merit: meritValues.value.length ? meritValues.value : undefined,
    gender: genders.value.length ? genders.value : undefined,
    sort: sort.value === 'recent' ? undefined : sort.value,
});

// Skip a request when nothing actually changed (e.g. the debounced search firing after "Clear")
let lastApplied = JSON.stringify(filterParams());

const applyFilters = () => {
    const params = filterParams();
    const serialized = JSON.stringify(params);
    if (serialized === lastApplied) return;
    lastApplied = serialized;

    router.get(pigeonIndex().url, params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (isFiltering.value = true),
        onFinish: () => (isFiltering.value = false),
    });
};

watch(search, useDebounceFn(applyFilters, 300));
watch(
    [statuses, bloodlineIds, locationIds, meritValues, genders, sort],
    applyFilters,
    { deep: true },
);

const hasFilters = computed(
    () =>
        !!search.value.trim() ||
        !showingInLoft.value ||
        bloodlineIds.value.length > 0 ||
        locationIds.value.length > 0 ||
        meritValues.value.length > 0 ||
        genders.value.length > 0,
);

const clearFilters = () => {
    search.value = '';
    statuses.value = [...props.inLoftStatuses];
    bloodlineIds.value = [];
    locationIds.value = [];
    meritValues.value = [];
    genders.value = [];
};

const toggleInLoft = () =>
    (statuses.value = showingInLoft.value ? [] : [...props.inLoftStatuses]);
const toggleGone = () =>
    (statuses.value = showingGone.value
        ? [...props.inLoftStatuses]
        : [...GONE_STATUSES]);
const toggleSex = (gender: 'male' | 'female') =>
    (genders.value = sameSet(genders.value, [gender]) ? [] : [gender]);

const locationOptions = computed<FilterOption[]>(() => [
    ...props.locations.map((location) => ({
        value: String(location.id),
        label: location.name,
    })),
    { value: 'none', label: 'No section' },
]);
const bloodlineOptions = computed<FilterOption[]>(() =>
    props.bloodlines.map((line) => ({
        value: String(line.id),
        label: line.name,
    })),
);
const meritOptions = computed<FilterOption[]>(() =>
    props.meritTypes.map((type) => ({
        value: type.value,
        label: `${type.label} (${type.code})`,
        dotColor: type.color,
    })),
);

const sortLabel = computed(
    () =>
        props.sorts.find((option) => option.value === sort.value)?.label ??
        'Sort',
);

// The ring field opens the number keys on a phone; ABC switches to letters (remembered)
const numericKeys = useStorage('pigeons.search.numeric', true);

const CHIP =
    'flex h-9 shrink-0 items-center gap-1 rounded-full border px-3 text-[13px] font-semibold whitespace-nowrap transition-colors';
const chipClass = (pressed: boolean) =>
    cn(
        CHIP,
        pressed
            ? 'border-primary bg-primary text-primary-foreground'
            : 'bg-card text-foreground hover:bg-accent',
    );
const selectChipClass = (active: boolean) =>
    cn(
        CHIP,
        'w-auto justify-start shadow-none dark:bg-card [&_svg]:text-current',
        active
            ? 'border-primary bg-primary text-primary-foreground dark:bg-primary [&_span]:text-primary-foreground'
            : 'bg-card hover:bg-accent [&>span:first-child]:text-foreground',
    );

// ---- The list: one page at a time, "Show more" adds the next under it ----

const rows = ref<ListPigeon[]>([...props.pigeons.data]);
let appending = false;
const loadingMore = ref(false);

watch(
    () => props.pigeons,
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
    () => props.pigeons.current_page < props.pigeons.last_page,
);

const loadMore = () => {
    appending = true;
    router.get(
        pigeonIndex().url,
        { ...filterParams(), page: props.pigeons.current_page + 1 },
        {
            only: ['pigeons'],
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            onStart: () => (loadingMore.value = true),
            onFinish: () => (loadingMore.value = false),
        },
    );
};

// Year headings when the list is in year order (by ring or hatch date)
const YEAR_SORTS = ['ring', 'ring_desc', 'youngest', 'oldest'];
const thisYear = new Date().getFullYear();

const groups = computed(() => {
    if (!YEAR_SORTS.includes(sort.value)) {
        return [
            { key: 'all', title: null as string | null, birds: rows.value },
        ];
    }
    const result: { key: string; title: string | null; birds: ListPigeon[] }[] =
        [];
    for (const bird of rows.value) {
        const year = birdYear(bird);
        const key = String(year ?? 'none');
        const last = result.at(-1);
        if (last && last.key === key) {
            last.birds.push(bird);
        } else {
            result.push({
                key: `${key}-${result.length}`,
                title:
                    year === null
                        ? 'No year'
                        : year === thisYear
                          ? `${year} youngsters`
                          : String(year),
                birds: [bird],
            });
        }
    }
    return result;
});

const birdsLabel = (n: number) => `${n} bird${n === 1 ? '' : 's'}`;

// ---- Desktop: pick a bird to see it beside the list ----

const wide = useMediaQuery('(min-width: 1280px)');
const pickedId = ref<number | null>(props.pigeons.data[0]?.id ?? null);
const picked = computed(
    () =>
        rows.value.find((row) => row.id === pickedId.value) ??
        rows.value[0] ??
        null,
);

// ---- Select birds and move them to a section ----

const selecting = ref(false);
const selected = ref<number[]>([]);
const moving = ref(false);

const toggleSelected = (id: number) =>
    (selected.value = selected.value.includes(id)
        ? selected.value.filter((value) => value !== id)
        : [...selected.value, id]);

const stopSelecting = () => {
    selecting.value = false;
    selected.value = [];
};

// Bound with @click.capture: Inertia's Link runs its own click handler before
// a plain @click, and visits the profile unless the event is already
// prevented. Capturing lets us prevent it first when picking or selecting.
const onRowClick = (event: MouseEvent, bird: ListPigeon) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey) return;
    if (selecting.value) {
        event.preventDefault();
        toggleSelected(bird.id);
    } else if (wide.value) {
        event.preventDefault();
        pickedId.value = bird.id;
    }
};

const moveTo = (location: LocationOption) => {
    moving.value = true;
    router.post(
        locationPigeonsStore({ location: location.id }).url,
        { pigeon_ids: selected.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(
                    `${birdsLabel(selected.value.length)} moved to ${location.name}`,
                );
                stopSelecting();
            },
            onError: (errors) =>
                toast.error(errors.pigeon_ids ?? 'Those birds could not move'),
            onFinish: () => (moving.value = false),
        },
    );
};

const searchedRing = computed(() => search.value.trim());
</script>

<template>
    <Head title="Pigeons" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="flex flex-1 flex-col xl:grid xl:grid-cols-[minmax(380px,460px)_minmax(0,1fr)] xl:items-start"
        >
            <!-- The list -->
            <section
                aria-label="Pigeon list"
                class="flex min-w-0 flex-col pb-28 md:pb-8 xl:min-h-full xl:border-r xl:bg-card xl:pb-6"
            >
                <div
                    class="flex flex-col gap-3 border-b bg-background px-4 pt-5 pb-2.5 md:px-6 xl:bg-card xl:px-4 xl:pt-4"
                >
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h1
                                class="text-[26px] leading-8 font-bold xl:text-[22px]"
                            >
                                Pigeons
                            </h1>
                            <p class="text-[13px] text-muted-foreground">
                                {{ counts.in_loft }} in the loft<template
                                    v-if="counts.gone"
                                >
                                    · {{ counts.gone }} gone</template
                                >
                            </p>
                        </div>
                        <div class="flex shrink-0 gap-2">
                            <Link
                                :href="pedigreeImports().url"
                                class="hidden h-10 items-center gap-1.5 rounded-lg border bg-card px-3 text-sm font-semibold hover:bg-accent md:flex xl:hidden"
                            >
                                <ScanLine class="size-4" aria-hidden="true" />
                                Import
                            </Link>
                            <button
                                v-if="rows.length"
                                type="button"
                                class="h-11 rounded-lg border bg-card px-3.5 text-sm font-semibold hover:bg-accent md:h-10"
                                :aria-pressed="selecting"
                                @click="
                                    selecting
                                        ? stopSelecting()
                                        : (selecting = true)
                                "
                            >
                                {{ selecting ? 'Done' : 'Select' }}
                            </button>
                        </div>
                    </div>

                    <!-- Ring first: the number keys come up on a phone -->
                    <div
                        class="flex h-13 items-center gap-2.5 rounded-2xl border-2 border-foreground bg-card px-3 focus-within:ring-2 focus-within:ring-ring/40 xl:h-10.5 xl:rounded-lg xl:border xl:border-input xl:bg-background"
                    >
                        <Search
                            class="size-5 shrink-0 xl:size-4.5"
                            aria-hidden="true"
                        />
                        <input
                            v-model="search"
                            type="search"
                            :inputmode="numericKeys ? 'numeric' : 'text'"
                            autocomplete="off"
                            placeholder="Ring digits, name or bloodline"
                            aria-label="Find a pigeon"
                            class="h-full min-w-0 flex-1 bg-transparent text-base outline-none placeholder:text-muted-foreground xl:text-sm"
                        />
                        <LoaderCircle
                            v-if="isFiltering"
                            class="size-4 shrink-0 animate-spin text-muted-foreground"
                            aria-hidden="true"
                        />
                        <button
                            v-else-if="search"
                            type="button"
                            class="flex size-8 shrink-0 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
                            aria-label="Clear search"
                            @click="search = ''"
                        >
                            <X class="size-4" />
                        </button>
                        <button
                            type="button"
                            class="h-8 shrink-0 rounded-md bg-muted px-2 text-xs font-bold md:hidden"
                            :aria-label="
                                numericKeys
                                    ? 'Switch to the letters keyboard'
                                    : 'Switch to the number keys'
                            "
                            @click="numericKeys = !numericKeys"
                        >
                            {{ numericKeys ? 'ABC' : '123' }}
                        </button>
                    </div>

                    <!-- Quick filters; scroll sideways on a phone -->
                    <div
                        class="-mx-4 flex gap-1.5 overflow-x-auto px-4 pb-0.5 [scrollbar-width:none] md:-mx-6 md:px-6 xl:mx-0 xl:flex-wrap xl:px-0"
                    >
                        <button
                            type="button"
                            :class="chipClass(showingInLoft)"
                            :aria-pressed="showingInLoft"
                            @click="toggleInLoft"
                        >
                            In the loft
                        </button>
                        <button
                            type="button"
                            :class="chipClass(sameSet(genders, ['male']))"
                            :aria-pressed="sameSet(genders, ['male'])"
                            @click="toggleSex('male')"
                        >
                            Cocks
                        </button>
                        <button
                            type="button"
                            :class="chipClass(sameSet(genders, ['female']))"
                            :aria-pressed="sameSet(genders, ['female'])"
                            @click="toggleSex('female')"
                        >
                            Hens
                        </button>
                        <button
                            type="button"
                            :class="chipClass(showingGone)"
                            :aria-pressed="showingGone"
                            @click="toggleGone"
                        >
                            Missing &amp; dead
                        </button>
                        <button
                            v-if="otherStatuses"
                            type="button"
                            :class="chipClass(true)"
                            :aria-label="`Showing ${otherStatuses}. Back to the birds in the loft`"
                            @click="statuses = [...inLoftStatuses]"
                        >
                            {{ otherStatuses }}
                            <X class="size-3.5" aria-hidden="true" />
                        </button>
                        <MultiSelectFilter
                            v-model="locationIds"
                            :options="locationOptions"
                            placeholder="Section"
                            :class="selectChipClass(locationIds.length > 0)"
                        />
                        <MultiSelectFilter
                            v-if="bloodlines.length"
                            v-model="bloodlineIds"
                            :options="bloodlineOptions"
                            placeholder="Bloodline"
                            empty-text="No bloodlines yet"
                            :class="selectChipClass(bloodlineIds.length > 0)"
                        />
                        <MultiSelectFilter
                            v-model="meritValues"
                            :options="meritOptions"
                            placeholder="Merits"
                            :searchable="false"
                            :class="selectChipClass(meritValues.length > 0)"
                        />
                        <DropdownMenu>
                            <DropdownMenuTrigger
                                :class="cn(chipClass(false), 'xl:ml-auto')"
                            >
                                <ArrowDownUp
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ sortLabel }}
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" class="w-56">
                                <DropdownMenuLabel>Sort by</DropdownMenuLabel>
                                <DropdownMenuRadioGroup v-model="sort">
                                    <DropdownMenuRadioItem
                                        v-for="option in sorts"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </DropdownMenuRadioItem>
                                </DropdownMenuRadioGroup>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>

                    <div
                        v-if="hasFilters"
                        class="flex items-center justify-between text-[13px] text-muted-foreground"
                    >
                        <span>{{ birdsLabel(pigeons.total) }}</span>
                        <button
                            type="button"
                            class="font-semibold text-foreground hover:underline"
                            @click="clearFilters"
                        >
                            Clear filters
                        </button>
                    </div>
                </div>

                <!-- Birds, by year when sorted by ring or age -->
                <div
                    v-for="group in groups"
                    :key="group.key"
                    class="flex flex-col"
                >
                    <div
                        v-if="group.title"
                        class="flex items-baseline justify-between px-4.5 pt-3.5 pb-1.5 md:px-6 xl:px-4"
                    >
                        <h2
                            class="text-[13px] font-bold tracking-wider text-muted-foreground uppercase"
                        >
                            {{ group.title }}
                        </h2>
                        <span class="text-xs text-muted-foreground">{{
                            birdsLabel(group.birds.length)
                        }}</span>
                    </div>
                    <div
                        class="mx-3 overflow-hidden rounded-2xl border bg-card md:mx-6 xl:mx-0 xl:rounded-none xl:border-x-0 xl:border-t-0 xl:border-b-0"
                        :class="{ 'mt-3': !group.title }"
                    >
                        <Link
                            v-for="(bird, index) in group.birds"
                            :key="bird.id"
                            :href="pigeonShow(bird.id).url"
                            class="flex items-start gap-2.5 py-2.5 pr-2.5 pl-3 transition-colors hover:bg-accent/60 xl:border-l-3 xl:px-4"
                            :class="[
                                index > 0 ? 'border-t' : '',
                                bird.status === 'deceased' ? 'opacity-60' : '',
                                wide && !selecting && picked?.id === bird.id
                                    ? 'bg-secondary xl:border-l-gold'
                                    : 'xl:border-l-transparent',
                            ]"
                            :aria-current="
                                wide && picked?.id === bird.id
                                    ? 'true'
                                    : undefined
                            "
                            :aria-pressed="
                                selecting
                                    ? selected.includes(bird.id)
                                    : undefined
                            "
                            @click.capture="onRowClick($event, bird)"
                        >
                            <!-- The whole row toggles; this only shows it -->
                            <span
                                v-if="selecting"
                                class="mt-3 flex size-5 shrink-0 items-center justify-center rounded-md border-2"
                                :class="
                                    selected.includes(bird.id)
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-input bg-card'
                                "
                                aria-hidden="true"
                            >
                                <Check
                                    v-if="selected.includes(bird.id)"
                                    class="size-3.5"
                                    stroke-width="3"
                                />
                            </span>
                            <span
                                class="flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-[10px] xl:hidden"
                                :class="
                                    bird.merits.length
                                        ? 'bg-secondary'
                                        : 'bg-muted'
                                "
                                aria-hidden="true"
                            >
                                <img
                                    v-if="bird.photo_url"
                                    :src="bird.photo_url"
                                    alt=""
                                    loading="lazy"
                                    class="size-full object-cover"
                                />
                                <Bird
                                    v-else
                                    class="size-5.5 text-muted-foreground/70"
                                />
                            </span>
                            <PigeonSearchResult :pigeon="bird" class="flex-1">
                                <template #aside>
                                    <span class="ml-auto flex shrink-0 gap-1">
                                        <span
                                            v-if="sexLabel(bird.gender)"
                                            class="rounded-[5px] bg-muted px-1.5 py-px text-[11px] font-semibold"
                                            >{{ sexLabel(bird.gender) }}</span
                                        >
                                        <span
                                            class="rounded-full px-2 py-px text-[11px] font-semibold"
                                            :class="
                                                statusStyle(bird.status)
                                                    .className
                                            "
                                            >{{ statusStyle(bird.status).label
                                            }}<template
                                                v-if="
                                                    bird.status_since &&
                                                    GONE_STATUSES.includes(
                                                        bird.status,
                                                    )
                                                "
                                            >
                                                ·
                                                {{
                                                    formatDay(bird.status_since)
                                                }}</template
                                            ></span
                                        >
                                    </span>
                                </template>
                                <div
                                    v-if="bird.location || bird.merits.length"
                                    class="flex flex-wrap items-center gap-1 pt-0.5"
                                >
                                    <span
                                        v-if="bird.location"
                                        class="mr-1 inline-flex items-center gap-1"
                                    >
                                        <MapPin
                                            class="size-3"
                                            aria-hidden="true"
                                        />{{ bird.location.name }}
                                    </span>
                                    <MeritBadge
                                        v-for="(
                                            merit, meritIndex
                                        ) in byImportance(bird.merits).slice(
                                            0,
                                            3,
                                        )"
                                        :key="`${merit.type}-${meritIndex}`"
                                        :merit="merit"
                                    />
                                    <span
                                        v-if="bird.merits.length > 3"
                                        class="text-[11px] font-semibold"
                                        >+{{ bird.merits.length - 3 }}</span
                                    >
                                </div>
                            </PigeonSearchResult>
                        </Link>
                    </div>
                </div>

                <!-- Nothing found -->
                <div
                    v-if="!rows.length && hasFilters"
                    class="mx-4 mt-6 flex flex-col items-center gap-2.5 rounded-2xl border border-dashed p-6 text-center md:mx-6 xl:mx-4"
                >
                    <p class="text-[15px] font-semibold">
                        {{
                            searchedRing
                                ? `No bird with “${searchedRing}”`
                                : 'No birds match these filters'
                        }}
                    </p>
                    <Link
                        v-if="searchedRing"
                        :href="
                            pigeonCreate({
                                query: { ring_number: searchedRing },
                            }).url
                        "
                        class="flex h-11 items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                    >
                        <Plus class="size-4" aria-hidden="true" />
                        Add {{ searchedRing }} as a new bird
                    </Link>
                    <button
                        type="button"
                        class="text-sm font-semibold hover:underline"
                        @click="clearFilters"
                    >
                        Clear filters
                    </button>
                </div>

                <div
                    v-else-if="!rows.length"
                    class="mx-4 mt-6 flex flex-col items-center rounded-2xl border border-dashed bg-card px-4 py-10 text-center md:mx-6 xl:mx-4"
                >
                    <Bird
                        class="size-10 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <h2 class="mt-3 font-semibold">No pigeons yet</h2>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        Add your first pigeon, or import your pedigree sheets to
                        bring in your birds with their ancestors.
                    </p>
                    <div
                        class="mt-4 flex w-full flex-col gap-2 sm:w-auto sm:flex-row"
                    >
                        <Link
                            :href="pigeonCreate().url"
                            class="flex h-11 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            <Plus class="size-4" aria-hidden="true" />
                            Add a pigeon
                        </Link>
                        <Link
                            :href="pedigreeImports().url"
                            class="flex h-11 items-center justify-center gap-1.5 rounded-xl border bg-card px-4 text-sm font-semibold hover:bg-accent"
                        >
                            <ScanLine class="size-4" aria-hidden="true" />
                            Import pedigrees
                        </Link>
                    </div>
                </div>

                <div
                    v-if="rows.length"
                    class="flex flex-col items-center gap-2 px-4 pt-4 text-xs text-muted-foreground"
                >
                    <button
                        v-if="hasMore"
                        type="button"
                        class="flex h-11 w-full max-w-xs items-center justify-center gap-2 rounded-xl border bg-card text-sm font-semibold text-foreground hover:bg-accent disabled:opacity-60"
                        :disabled="loadingMore"
                        @click="loadMore"
                    >
                        <LoaderCircle
                            v-if="loadingMore"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        Show more
                        <span class="font-normal text-muted-foreground"
                            >{{ rows.length }} of {{ pigeons.total }}</span
                        >
                    </button>
                    <span v-else>{{ birdsLabel(rows.length) }}</span>
                </div>
            </section>

            <!-- Desktop: the picked bird beside the list -->
            <section
                v-if="wide"
                aria-label="Selected pigeon"
                class="sticky top-0 hidden max-h-[calc(100dvh-4rem)] overflow-y-auto p-6 xl:block"
            >
                <PigeonPreview v-if="picked" :pigeon="picked" />
                <p
                    v-else
                    class="pt-10 text-center text-sm text-muted-foreground"
                >
                    Pick a bird to see it here.
                </p>
            </section>
        </div>

        <!-- Selected birds: move them to a section -->
        <div
            v-if="selecting"
            class="fixed inset-x-3 bottom-[calc(env(safe-area-inset-bottom)+5rem)] z-40 flex items-center gap-2 rounded-2xl bg-navy p-2 pl-4 text-white shadow-xl md:inset-x-auto md:right-6 md:bottom-6 md:min-w-96"
            role="region"
            aria-label="Selected birds"
        >
            <span class="flex-1 text-sm font-semibold">
                {{
                    selected.length
                        ? `${birdsLabel(selected.length)} selected`
                        : 'Tap birds to select them'
                }}
            </span>
            <DropdownMenu>
                <DropdownMenuTrigger
                    class="flex h-10 items-center gap-1.5 rounded-xl bg-gold px-3.5 text-sm font-bold text-navy disabled:opacity-50"
                    :disabled="!selected.length || moving || !locations.length"
                >
                    <MapPin class="size-4" aria-hidden="true" />
                    Move to…
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" side="top" class="w-56">
                    <DropdownMenuLabel>Move to section</DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="location in locations"
                        :key="location.id"
                        @select="moveTo(location)"
                    >
                        {{ location.name }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <button
                type="button"
                class="h-10 rounded-xl px-3 text-sm font-semibold text-white/80 hover:text-white"
                @click="stopSelecting"
            >
                Cancel
            </button>
        </div>
    </AppLayout>
</template>
