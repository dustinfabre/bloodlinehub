<script setup lang="ts">
// New race: the kind sets up the flights, how birds are ranked and when a bird is offered as missing
import FormActionBar from '@/components/FormActionBar.vue';
import InputError from '@/components/InputError.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import RaceLinksField from '@/components/races/RaceLinksField.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { sexSymbol } from '@/lib/pedigree';
import { today } from '@/lib/races';
import {
    create as racesCreate,
    index as racesIndex,
    store as racesStore,
} from '@/routes/races';
import { type BreadcrumbItem } from '@/types';
import type {
    LoftBird,
    Organizer,
    RaceKind,
    RaceKindOption,
} from '@/types/races';
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    kinds: RaceKindOption[];
    kind: RaceKind;
    organizers: Organizer[];
    pigeons: LoftBird[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Races', href: racesIndex().url },
    { title: 'New race', href: racesCreate().url },
];

const NEW_ORGANIZER = 'new';

const COPY: Record<
    RaceKind,
    { name: string; organizer: string; birds: string }
> = {
    one_loft: {
        name: 'Summer One-Loft 2026',
        organizer: 'Organizer',
        birds: 'Any bird in your loft. They move to the organizer’s loft location.',
    },
    club: {
        name: 'Young Bird Season 2026',
        organizer: 'Club',
        birds: 'Your racing team. You pick who flies each day.',
    },
    derby: {
        name: 'Christmas Derby 2026',
        organizer: 'Club',
        birds: 'Entered once; the same birds fly every lap.',
    },
    training: {
        name: 'Home trainings',
        organizer: 'Club (optional)',
        birds: 'Your birds. You pick who flies each time you toss.',
    },
};

const selectClass =
    'flex h-10 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const form = useForm({
    kind: props.kind,
    name: '',
    race_organizer_id: '' as number | '' | typeof NEW_ORGANIZER,
    organizer_name: '',
    starts_on: today(),
    field_size: '' as number | '',
    entry_fee: '' as number | '',
    hotspots: 3 as number | '',
    final: true,
    laps: Array.from({ length: 5 }, () => ({
        release_point: '',
        distance: '' as number | '',
    })),
    distance_unit: 'km',
    pigeon_ids: [] as number[],
    suggest_missing: true,
    notes: '',
    links: [] as { label: string; url: string }[],
});

const kind = computed(
    () =>
        props.kinds.find((option) => option.value === form.kind) ??
        props.kinds[0],
);
const copy = computed(() => COPY[form.kind]);

// A one-loft race is run by a one-loft organizer; club seasons, derbies and training logs by a club
const organizers = computed(() =>
    props.organizers.filter(
        (organizer) => organizer.kind === (kind.value.organizer_kind ?? 'club'),
    ),
);

watch(
    () => form.kind,
    () => {
        if (
            form.race_organizer_id !== NEW_ORGANIZER &&
            !organizers.value.some(
                (organizer) => organizer.id === form.race_organizer_id,
            )
        ) {
            form.race_organizer_id = '';
        }
    },
);

const addLap = () => form.laps.push({ release_point: '', distance: '' });
const removeLap = (index: number) => form.laps.splice(index, 1);

// ---- Birds ----

const search = ref('');

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return props.pigeons.filter(
        (bird) =>
            !q ||
            [
                bird.name,
                bird.ring_number,
                bird.personal_number,
                bird.bloodline,
                bird.color,
            ].some((value) => value?.toLowerCase().includes(q)),
    );
});

const allShownPicked = computed(
    () =>
        shown.value.length > 0 &&
        shown.value.every((bird) => form.pigeon_ids.includes(bird.id)),
);

const toggle = (id: number) => {
    form.pigeon_ids = form.pigeon_ids.includes(id)
        ? form.pigeon_ids.filter((other) => other !== id)
        : [...form.pigeon_ids, id];
};

const toggleAll = () => {
    const ids = shown.value.map((bird) => bird.id);
    form.pigeon_ids = allShownPicked.value
        ? form.pigeon_ids.filter((id) => !ids.includes(id))
        : [...new Set([...form.pigeon_ids, ...ids])];
};

const submit = () => {
    form.transform((data) => ({
        ...data,
        race_organizer_id:
            data.race_organizer_id === NEW_ORGANIZER
                ? null
                : data.race_organizer_id,
        organizer_name:
            data.race_organizer_id === NEW_ORGANIZER
                ? data.organizer_name
                : null,
        // Each lap row becomes a lap, details or not
        laps: data.kind === 'derby' ? data.laps : [],
        hotspots: data.kind === 'one_loft' ? data.hotspots : 0,
        final: data.kind === 'one_loft' && data.final,
    })).post(racesStore().url);
};

const lapError = (index: number, field: 'release_point' | 'distance') =>
    (form.errors as Record<string, string | undefined>)[
        `laps.${index}.${field}`
    ];
</script>

<template>
    <Head title="New race" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form
            class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 pb-32 sm:p-6 md:pb-6"
            @submit.prevent="submit"
        >
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                New race
            </h1>

            <!-- 1. Kind -->
            <section aria-labelledby="kind-heading" class="space-y-3">
                <h2 id="kind-heading" class="font-bold">
                    1. What are you entering?
                </h2>
                <div
                    role="radiogroup"
                    aria-labelledby="kind-heading"
                    class="grid [grid-template-columns:repeat(auto-fit,minmax(min(12rem,100%),1fr))] gap-2.5"
                >
                    <button
                        v-for="option in kinds"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.kind === option.value"
                        class="flex min-h-24 flex-col items-start gap-1.5 rounded-xl border bg-card p-3.5 text-left transition-shadow"
                        :class="
                            form.kind === option.value
                                ? 'border-2 border-primary ring-3 ring-secondary'
                                : 'hover:border-foreground/30'
                        "
                        @click="form.kind = option.value"
                    >
                        <span class="font-bold">{{ option.label }}</span>
                        <span class="text-sm leading-5 text-muted-foreground">{{
                            option.description
                        }}</span>
                    </button>
                </div>
                <InputError :message="form.errors.kind" />
            </section>

            <!-- 2. Details -->
            <section
                aria-labelledby="details-heading"
                class="space-y-4 rounded-xl border bg-card p-5"
            >
                <h2 id="details-heading" class="font-bold">2. Details</h2>
                <div
                    class="grid [grid-template-columns:repeat(auto-fit,minmax(min(14rem,100%),1fr))] gap-4"
                >
                    <div class="grid content-start gap-1.5">
                        <Label for="race-name">Name</Label>
                        <Input
                            id="race-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            :placeholder="copy.name"
                            class="h-10"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-organizer">{{ copy.organizer }}</Label>
                        <select
                            id="race-organizer"
                            v-model="form.race_organizer_id"
                            :class="selectClass"
                        >
                            <option value="">
                                {{
                                    form.kind === 'training'
                                        ? 'No club'
                                        : 'Pick one'
                                }}
                            </option>
                            <option
                                v-for="organizer in organizers"
                                :key="organizer.id"
                                :value="organizer.id"
                            >
                                {{ organizer.name }}
                            </option>
                            <option :value="NEW_ORGANIZER">
                                + Add a new one
                            </option>
                        </select>
                        <Input
                            v-if="form.race_organizer_id === NEW_ORGANIZER"
                            v-model="form.organizer_name"
                            maxlength="255"
                            :aria-label="`New ${copy.organizer.toLowerCase()} name`"
                            :placeholder="
                                form.kind === 'one_loft'
                                    ? 'Organizer name'
                                    : 'Club name'
                            "
                            class="h-10"
                        />
                        <InputError
                            :message="
                                form.errors.race_organizer_id ??
                                form.errors.organizer_name
                            "
                        />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-starts">Starts</Label>
                        <Input
                            id="race-starts"
                            v-model="form.starts_on"
                            type="date"
                            class="h-10"
                        />
                        <InputError :message="form.errors.starts_on" />
                    </div>
                </div>
                <RaceLinksField
                    v-model="form.links"
                    :errors="form.errors"
                    class="border-t pt-4"
                />
            </section>

            <!-- 3. Flights -->
            <section
                aria-labelledby="flights-heading"
                class="space-y-4 rounded-xl border bg-card p-5"
            >
                <h2 id="flights-heading" class="font-bold">
                    3. {{ form.kind === 'derby' ? 'Laps' : 'Flights' }}
                </h2>

                <template v-if="form.kind === 'one_loft'">
                    <div
                        class="grid [grid-template-columns:repeat(auto-fit,minmax(min(12rem,100%),1fr))] gap-4"
                    >
                        <div class="grid content-start gap-1.5">
                            <Label for="race-hotspots">Hotspots</Label>
                            <Input
                                id="race-hotspots"
                                v-model="form.hotspots"
                                type="number"
                                min="0"
                                max="20"
                                inputmode="numeric"
                                class="h-10"
                            />
                            <InputError :message="form.errors.hotspots" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="race-final">Final race</Label>
                            <select
                                id="race-final"
                                v-model="form.final"
                                :class="selectClass"
                            >
                                <option :value="true">Yes, one final</option>
                                <option :value="false">No final</option>
                            </select>
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="race-fee">Entry fee per bird (₱)</Label>
                            <Input
                                id="race-fee"
                                v-model="form.entry_fee"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                                class="h-10"
                            />
                            <InputError :message="form.errors.entry_fee" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="race-field">Birds in the race</Label>
                            <Input
                                id="race-field"
                                v-model="form.field_size"
                                type="number"
                                min="1"
                                inputmode="numeric"
                                placeholder="1,840"
                                class="h-10"
                            />
                            <InputError :message="form.errors.field_size" />
                        </div>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        Trainings are added as the organizer posts them. You can
                        add or rename any flight later.
                    </p>
                </template>

                <p v-else-if="form.kind === 'club'" class="text-sm leading-6">
                    Races and trainings are added as you fly them, so nothing to
                    set up here. Each flight asks who you basketed and whether
                    you have speeds or only the arrival order.
                </p>

                <template v-else-if="form.kind === 'derby'">
                    <div class="overflow-hidden rounded-lg border">
                        <div
                            class="grid grid-cols-[4rem_minmax(0,1fr)_8rem_2.25rem] gap-2.5 bg-muted px-3 py-2 text-xs font-semibold text-muted-foreground"
                        >
                            <span>Lap</span><span>Release point</span
                            ><span>Distance ({{ form.distance_unit }})</span
                            ><span class="sr-only">Remove</span>
                        </div>
                        <div
                            v-for="(lap, index) in form.laps"
                            :key="index"
                            class="grid grid-cols-[4rem_minmax(0,1fr)_8rem_2.25rem] items-start gap-2.5 border-t px-3 py-2"
                        >
                            <span class="pt-2 text-sm font-bold"
                                >Lap {{ index + 1 }}</span
                            >
                            <div>
                                <Input
                                    v-model="lap.release_point"
                                    maxlength="255"
                                    :aria-label="`Release point for lap ${index + 1}`"
                                    class="h-9"
                                />
                                <InputError
                                    :message="lapError(index, 'release_point')"
                                />
                            </div>
                            <div>
                                <Input
                                    v-model="lap.distance"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    inputmode="decimal"
                                    :aria-label="`Distance for lap ${index + 1}`"
                                    class="h-9"
                                />
                                <InputError
                                    :message="lapError(index, 'distance')"
                                />
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-9 text-muted-foreground"
                                :aria-label="`Remove lap ${index + 1}`"
                                @click="removeLap(index)"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <button
                            type="button"
                            class="flex h-10 w-full items-center justify-center gap-1.5 border-t bg-muted/40 text-sm font-semibold hover:bg-muted"
                            @click="addLap"
                        >
                            <Plus class="size-4" />
                            Add lap
                        </button>
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p class="text-sm text-muted-foreground">
                            You record each bird’s speed per lap. Standings rank
                            your birds by average speed. Laps can be added later
                            if the club adds one.
                        </p>
                        <select
                            v-model="form.distance_unit"
                            aria-label="Distance unit"
                            :class="[selectClass, 'h-9 w-24']"
                        >
                            <option value="km">km</option>
                            <option value="mi">miles</option>
                        </select>
                    </div>
                </template>

                <p v-else class="text-sm leading-6">
                    A running log of your own tosses. No club, no end date.
                    Standings show who is fastest on average and who is first
                    home most often.
                </p>
            </section>

            <!-- 4. Birds -->
            <section
                aria-labelledby="birds-heading"
                class="space-y-3 rounded-xl border bg-card p-5"
            >
                <div
                    class="flex flex-wrap items-baseline justify-between gap-3"
                >
                    <h2 id="birds-heading" class="font-bold">4. Birds</h2>
                    <span class="text-sm text-muted-foreground">{{
                        copy.birds
                    }}</span>
                </div>

                <p
                    v-if="!pigeons.length"
                    class="rounded-lg border border-dashed py-8 text-center text-sm text-muted-foreground"
                >
                    No birds in your loft yet. You can add birds to the race
                    later.
                </p>

                <template v-else>
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Search by name or ring number"
                        aria-label="Search birds"
                        class="h-10"
                    />
                    <div
                        class="flex items-center justify-between gap-3 text-sm"
                    >
                        <label
                            class="flex cursor-pointer items-center gap-2 font-medium"
                        >
                            <Checkbox
                                :model-value="allShownPicked"
                                :disabled="!shown.length"
                                @update:model-value="toggleAll"
                            />
                            Select all shown ({{ shown.length }})
                        </label>
                        <span class="text-muted-foreground"
                            >{{ form.pigeon_ids.length }} selected</span
                        >
                    </div>
                    <div
                        class="max-h-[28rem] divide-y overflow-y-auto rounded-lg border"
                    >
                        <p
                            v-if="!shown.length"
                            class="py-8 text-center text-sm text-muted-foreground"
                        >
                            No birds found.
                        </p>
                        <label
                            v-for="bird in shown"
                            :key="bird.id"
                            class="flex cursor-pointer items-start gap-3 px-3 py-2.5 hover:bg-accent/50"
                            :class="{
                                'bg-accent/40': form.pigeon_ids.includes(
                                    bird.id,
                                ),
                            }"
                        >
                            <Checkbox
                                class="mt-0.5"
                                :model-value="form.pigeon_ids.includes(bird.id)"
                                @update:model-value="toggle(bird.id)"
                            />
                            <PigeonSearchResult :pigeon="bird" class="flex-1">
                                <template #aside>
                                    <span
                                        v-if="sexSymbol(bird.gender ?? null)"
                                        class="text-sm text-muted-foreground"
                                        >{{
                                            sexSymbol(bird.gender ?? null)
                                        }}</span
                                    >
                                </template>
                            </PigeonSearchResult>
                        </label>
                    </div>
                    <InputError :message="form.errors.pigeon_ids" />
                </template>
            </section>

            <!-- 5. Missing rule -->
            <section
                aria-labelledby="missing-heading"
                class="space-y-2.5 rounded-xl border bg-card p-5"
            >
                <h2 id="missing-heading" class="font-bold">
                    5. When is a bird missing?
                </h2>
                <label class="flex items-center gap-2.5 text-sm">
                    <Checkbox v-model="form.suggest_missing" />
                    {{ kind.missing_rule }}
                </label>
                <p class="text-xs text-muted-foreground">
                    You confirm each one. Nothing is marked missing on its own.
                </p>
            </section>

            <FormActionBar
                :cancel-href="racesIndex().url"
                submit-label="Create race"
                processing-label="Creating..."
                :processing="form.processing"
            />
        </form>
    </AppLayout>
</template>
