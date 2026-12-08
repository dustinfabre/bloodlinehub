<script setup lang="ts">
// Ring a nest: pick a hatched clutch, type a ring (and the sex, if known) for each youngster, save them all at once
import InputError from '@/components/InputError.vue';
import { formatDay } from '@/lib/races';
import { index as pairingIndex } from '@/routes/pairings';
import { store as nestStore } from '@/routes/pigeons/nest';
import type { LocationOption } from '@/types/pigeons';
import { Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Plus, X } from 'lucide-vue-next';
import { computed, watch } from 'vue';

export interface NestOption {
    clutch_id: number;
    clutch_number: number;
    pairing_id: number;
    name: string;
    sire: {
        id: number;
        name: string | null;
        ring_number: string | null;
    } | null;
    dam: { id: number; name: string | null; ring_number: string | null } | null;
    fostered: boolean;
    hatched_date: string | null;
    // Youngsters of this clutch already entered
    ringed: number;
}

const props = defineProps<{
    nests: NestOption[];
    locations: LocationOption[];
    // A starting suggestion: the ring after the last one entered
    nextRing: string | null;
    // The clutch the user came from (e.g. "Ring them" on Home)
    clutchId?: number | null;
}>();

// "26-06560" → "26-06561", keeping the zeros
const increment = (ring: string | null): string => {
    const match = ring?.match(/^(.*?)(\d+)(\D*)$/);
    if (!match) return '';
    const next = String(Number(match[2]) + 1).padStart(match[2].length, '0');
    return `${match[1]}${next}${match[3]}`;
};

const ringsFrom = (first: string | null, count: number) => {
    const rings: string[] = [];
    let ring = first ?? '';
    for (let i = 0; i < count; i++) {
        rings.push(ring);
        ring = ring ? increment(ring) : '';
    }
    return rings;
};

const firstNest =
    props.nests.find((nest) => nest.clutch_id === props.clutchId) ??
    props.nests.find((nest) => nest.ringed === 0) ??
    props.nests[0] ??
    null;

// Two eggs to a clutch: offer the youngsters not entered yet
const youngstersFor = (nest: NestOption | null) =>
    ringsFrom(props.nextRing, Math.max(1, 2 - (nest?.ringed ?? 0))).map(
        (ring) => ({ ring_number: ring, gender: '' as '' | 'male' | 'female' }),
    );

const form = useForm({
    clutch_id: firstNest?.clutch_id ?? null,
    youngsters: youngstersFor(firstNest),
    location_id: null as number | null,
    next: false,
});

const nest = computed(
    () =>
        props.nests.find((option) => option.clutch_id === form.clutch_id) ??
        null,
);

watch(
    () => form.clutch_id,
    () => {
        // Keep rings already typed; only adjust how many rows there are
        const wanted = youngstersFor(nest.value).length;
        while (form.youngsters.length < wanted) addYoungster();
    },
);

const addYoungster = () => {
    const last = form.youngsters.at(-1)?.ring_number ?? props.nextRing;
    form.youngsters.push({
        ring_number: form.youngsters.length ? increment(last) : (last ?? ''),
        gender: '',
    });
};

const removeYoungster = (index: number) => form.youngsters.splice(index, 1);

const birdLabel = (bird: NestOption['sire']) =>
    bird ? bird.ring_number || bird.name || 'Unknown' : 'Unknown';

const SEXES = [
    { value: 'male', label: 'Cock' },
    { value: 'female', label: 'Hen' },
    { value: '', label: 'Later' },
] as const;

const errorFor = (index: number, field: string) =>
    (form.errors as Record<string, string | undefined>)[
        `youngsters.${index}.${field}`
    ];

const submit = (next: boolean) => {
    form.next = next;
    form.transform((data) => ({
        ...data,
        youngsters: data.youngsters.map((youngster) => ({
            ring_number: youngster.ring_number.trim().toUpperCase(),
            gender: youngster.gender || null,
        })),
    })).post(nestStore().url, { preserveScroll: true });
};

const saveLabel = computed(() => {
    const n = form.youngsters.length;
    return `Save ${n} youngster${n === 1 ? '' : 's'}`;
});
</script>

<template>
    <div
        v-if="!nests.length"
        class="flex flex-col items-center gap-3 rounded-2xl border border-dashed px-4 py-10 text-center"
    >
        <p class="text-[15px] font-semibold">No hatched nest waiting</p>
        <p class="max-w-sm text-sm text-muted-foreground">
            When a clutch hatches, mark it hatched on the breeding board. Its
            youngsters can then be ringed here in one go.
        </p>
        <Link
            :href="pairingIndex().url"
            class="flex h-11 items-center rounded-xl bg-primary px-4 text-sm font-bold text-primary-foreground hover:bg-primary/90"
            >Open the breeding board</Link
        >
    </div>

    <form
        v-else
        class="flex flex-col gap-4 pb-36 md:pb-24"
        @submit.prevent="submit(false)"
    >
        <fieldset class="flex flex-col gap-2">
            <legend class="pb-2 text-sm font-bold">Which nest?</legend>
            <label
                v-for="option in nests"
                :key="option.clutch_id"
                class="flex cursor-pointer flex-col gap-0.5 rounded-2xl border bg-card p-3 has-[:checked]:border-2 has-[:checked]:border-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
            >
                <input
                    v-model="form.clutch_id"
                    type="radio"
                    name="clutch"
                    :value="option.clutch_id"
                    class="sr-only"
                />
                <span class="text-[15px] font-bold"
                    >{{ option.name }} · {{ birdLabel(option.sire) }} ×
                    {{ birdLabel(option.dam) }}</span
                >
                <span class="text-[13px] text-muted-foreground">
                    Clutch {{ option.clutch_number }}
                    <template v-if="option.hatched_date">
                        · hatched {{ formatDay(option.hatched_date) }}</template
                    >
                    ·
                    {{
                        option.ringed
                            ? `${option.ringed} ringed already`
                            : 'none ringed'
                    }}
                    <template v-if="option.fostered">
                        · fostered, the real parents are filled in</template
                    >
                </span>
            </label>
            <InputError :message="form.errors.clutch_id" />
        </fieldset>

        <p
            v-if="nest"
            class="rounded-xl bg-secondary p-3 text-[13px] leading-5 text-secondary-foreground"
        >
            Filled in for each youngster:
            <b>Sire {{ birdLabel(nest.sire) }}</b
            >, <b>Dam {{ birdLabel(nest.dam) }}</b
            ><template v-if="nest.hatched_date"
                >, <b>hatched {{ formatDay(nest.hatched_date) }}</b></template
            >
            and their bloodlines.
        </p>

        <div
            v-for="(youngster, index) in form.youngsters"
            :key="index"
            class="flex flex-col gap-2.5 rounded-2xl border bg-card p-3"
        >
            <div class="flex items-center justify-between">
                <b class="text-[15px]">Youngster {{ index + 1 }}</b>
                <button
                    v-if="form.youngsters.length > 1"
                    type="button"
                    class="flex size-9 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
                    :aria-label="`Remove youngster ${index + 1}`"
                    @click="removeYoungster(index)"
                >
                    <X class="size-4" />
                </button>
            </div>
            <input
                v-model="youngster.ring_number"
                :aria-label="`Ring number for youngster ${index + 1}`"
                autocomplete="off"
                placeholder="Ring number"
                class="h-13 rounded-xl border bg-background px-3 text-xl font-bold tracking-wide uppercase outline-none focus-visible:border-2 focus-visible:border-foreground"
            />
            <InputError :message="errorFor(index, 'ring_number')" />
            <div
                class="grid grid-cols-3 gap-1.5"
                role="radiogroup"
                :aria-label="`Sex of youngster ${index + 1}`"
            >
                <button
                    v-for="sex in SEXES"
                    :key="sex.value"
                    type="button"
                    role="radio"
                    :aria-checked="youngster.gender === sex.value"
                    class="h-11 rounded-[10px] border text-sm font-semibold"
                    :class="
                        youngster.gender === sex.value
                            ? 'border-primary bg-primary font-bold text-primary-foreground'
                            : 'bg-card hover:bg-accent'
                    "
                    @click="youngster.gender = sex.value"
                >
                    {{ sex.label }}
                </button>
            </div>
        </div>

        <button
            v-if="form.youngsters.length < 12"
            type="button"
            class="flex h-12 items-center justify-center gap-1.5 rounded-xl border border-dashed text-sm font-bold hover:bg-accent"
            @click="addYoungster"
        >
            <Plus class="size-4" aria-hidden="true" />
            Another youngster
        </button>

        <label
            v-if="locations.length"
            class="flex flex-col gap-1.5 text-sm font-bold"
        >
            Section for the youngsters
            <select
                v-model="form.location_id"
                class="h-12 rounded-xl border bg-card px-3 text-base font-normal"
            >
                <option :value="null">No section yet</option>
                <option
                    v-for="location in locations"
                    :key="location.id"
                    :value="location.id"
                >
                    {{ location.name }}
                </option>
            </select>
        </label>
        <InputError :message="form.errors.youngsters" />

        <div
            class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 flex gap-2 border-t bg-background/95 p-3 backdrop-blur md:sticky md:bottom-0 md:rounded-2xl md:border md:bg-card"
        >
            <button
                type="button"
                class="h-13 flex-1 rounded-xl border bg-card text-[15px] font-semibold hover:bg-accent disabled:opacity-50"
                :disabled="form.processing || !form.clutch_id"
                @click="submit(true)"
            >
                Save, next nest
            </button>
            <button
                type="submit"
                class="flex h-13 flex-[1.2] items-center justify-center gap-2 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                :disabled="form.processing || !form.clutch_id"
            >
                <LoaderCircle
                    v-if="form.processing"
                    class="size-4 animate-spin"
                    aria-hidden="true"
                />
                {{ saveLabel }}
            </button>
        </div>
    </form>
</template>
