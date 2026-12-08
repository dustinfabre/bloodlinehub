<script setup lang="ts">
import BloodlineMultiSelect from '@/components/BloodlineMultiSelect.vue';
import DriveConnectNotice from '@/components/DriveConnectNotice.vue';
import InputError from '@/components/InputError.vue';
import MeritListEditor from '@/components/pedigree/MeritListEditor.vue';
import PhotoListInput from '@/components/PhotoListInput.vue';
import NestYoungstersForm, {
    type NestOption,
} from '@/components/pigeons/NestYoungstersForm.vue';
import ParentPickerDialog, {
    type OutsideParent,
} from '@/components/pigeons/ParentPickerDialog.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { photoDetails, photoFiles, type PhotoItem } from '@/lib/images';
import { PIGEON_STATUSES } from '@/lib/pigeon-status';
import {
    create as pigeonCreate,
    index as pigeonIndex,
    show as pigeonShow,
    store,
} from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import type {
    MeritInput,
    MeritLevelOption,
    MeritTypeOption,
} from '@/types/lineage';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import type { LocationOption } from '@/types/pigeons';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle,
    BadgeCheck,
    ChevronDown,
    LoaderCircle,
    Network,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface DuplicateMatch {
    pigeon: {
        id: number;
        ring_number: string;
        personal_number: string | null;
        name: string | null;
        gender: string | null;
        status: string | null;
        bloodline: string | null;
        photo: string | null;
    };
    similarity: number;
}

const props = defineProps<{
    mode: 'one' | 'nest';
    nests: NestOption[];
    nextRing: string | null;
    parentOptions: {
        sires: PigeonSearchItem[];
        dams: PigeonSearchItem[];
    };
    bloodlines: { id: number; name: string }[];
    colors: string[];
    locations: LocationOption[];
    // Images are saved to the user's Google Drive (Settings → Storage)
    driveConnected: boolean;
    meritTypes: MeritTypeOption[];
    meritLevels: MeritLevelOption[];
    prefill?: {
        sire_id?: string;
        dam_id?: string;
        pairing_id?: string;
        clutch_id?: string;
        hatch_date?: string;
        ring_number?: string;
    };
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pigeons', href: pigeonIndex().url },
    { title: 'Add', href: pigeonCreate().url },
];

// ---- One bird, or the youngsters of a nest ----

const mode = ref(props.mode);

watch(mode, (value) => {
    const url = new URL(window.location.href);
    if (value === 'nest') url.searchParams.set('mode', 'nest');
    else url.searchParams.delete('mode');
    window.history.replaceState(window.history.state, '', url);
});

// ---- One bird ----

const findParent = (side: 'sire' | 'dam', id?: string | number | null) =>
    id
        ? (props.parentOptions[side === 'sire' ? 'sires' : 'dams'].find(
              (pigeon) => pigeon.id === Number(id),
          ) ?? null)
        : null;

// Parents handed over from a pair's clutch start filled in
const prefillSire = findParent('sire', props.prefill?.sire_id);
const prefillDam = findParent('dam', props.prefill?.dam_id);

const form = useForm({
    ring_number: (props.prefill?.ring_number ?? '').toUpperCase(),
    bloodline: '', // Legacy field, set from the primary bloodline
    bloodlines: [] as { id: number; name: string; is_primary: boolean }[],
    name: '',
    personal_number: '',
    status: 'stock',
    hatch_date: props.prefill?.hatch_date || '',
    gender: '',
    color: '',
    remarks: '',
    notes: '',
    bred_by: '',
    merits: [] as MeritInput[],
    // Sent as photos[] (the first is the main photo) and pedigree_images[]
    photo_items: [] as PhotoItem[],
    certificate_items: [] as PhotoItem[],
    sire_id: prefillSire?.id ?? null,
    dam_id: prefillDam?.id ?? null,
    sire_name: prefillSire?.name ?? '',
    sire_ring_number: prefillSire?.ring_number ?? '',
    sire_color: prefillSire?.color ?? '',
    sire_notes: '',
    dam_name: prefillDam?.name ?? '',
    dam_ring_number: prefillDam?.ring_number ?? '',
    dam_color: prefillDam?.color ?? '',
    dam_notes: '',
    for_sale: false,
    sale_price: '',
    hide_price: false,
    sale_description: '',
    pairing_id: props.prefill?.pairing_id
        ? Number(props.prefill.pairing_id)
        : null,
    clutch_id: props.prefill?.clutch_id
        ? Number(props.prefill.clutch_id)
        : null,
    location_id: null as number | null,
});

// Ring and name are kept in capitals, as on the pedigree
watch(
    () => form.ring_number,
    (value) => {
        if (value && value !== value.toUpperCase())
            form.ring_number = value.toUpperCase();
    },
);
watch(
    () => form.name,
    (value) => {
        if (value && value !== value.toUpperCase())
            form.name = value.toUpperCase();
    },
);

// ---- Ring already in the loft? ----

const checkingRing = ref(false);
const exactMatch = ref<DuplicateMatch['pigeon'] | null>(null);
const similarMatches = ref<DuplicateMatch[]>([]);

const checkRing = async () => {
    if (!form.ring_number || form.ring_number.length < 3) {
        exactMatch.value = null;
        similarMatches.value = [];
        return;
    }
    checkingRing.value = true;
    try {
        const { data } = await axios.get('/pigeons/check-ring-number', {
            params: { ring_number: form.ring_number },
        });
        exactMatch.value = data.exact_match;
        similarMatches.value = data.similar_matches || [];
    } finally {
        checkingRing.value = false;
    }
};

watch(
    () => form.ring_number,
    () => {
        exactMatch.value = null;
        similarMatches.value = [];
    },
);

if (form.ring_number) checkRing();

// ---- Sex ----

const SEXES = [
    { value: 'male', label: 'Cock' },
    { value: 'female', label: 'Hen' },
    { value: '', label: 'Not sure' },
] as const;

// ---- Parents: picked from the loft or typed as outside birds ----

const pickerSide = ref<'sire' | 'dam'>('sire');
const pickerOpen = ref(false);

const openPicker = (side: 'sire' | 'dam') => {
    pickerSide.value = side;
    pickerOpen.value = true;
};

const linkedParent = (side: 'sire' | 'dam') =>
    findParent(side, side === 'sire' ? form.sire_id : form.dam_id);

const outsideParent = (side: 'sire' | 'dam'): OutsideParent => ({
    name: form[`${side}_name`],
    ring_number: form[`${side}_ring_number`],
    color: form[`${side}_color`],
    notes: form[`${side}_notes`],
});

const pickParent = (pigeon: PigeonSearchItem) => {
    const side = pickerSide.value;
    form[`${side}_id`] = pigeon.id;
    form[`${side}_name`] = pigeon.name ?? '';
    form[`${side}_ring_number`] = pigeon.ring_number ?? '';
    form[`${side}_color`] = pigeon.color ?? '';
    // Notes on a linked parent are private notes on this bird's record
    form[`${side}_notes`] = '';
};

const typeParent = (parent: OutsideParent) => {
    const side = pickerSide.value;
    form[`${side}_id`] = null;
    form[`${side}_name`] = parent.name.trim().toUpperCase();
    form[`${side}_ring_number`] = parent.ring_number.trim().toUpperCase();
    form[`${side}_color`] = parent.color.trim();
    form[`${side}_notes`] = parent.notes.trim();
};

const clearParent = () => {
    const side = pickerSide.value;
    form[`${side}_id`] = null;
    form[`${side}_name`] = '';
    form[`${side}_ring_number`] = '';
    form[`${side}_color`] = '';
    form[`${side}_notes`] = '';
};

const parentRows = computed(() =>
    (['sire', 'dam'] as const).map((side) => {
        const linked = linkedParent(side);
        const outside = outsideParent(side);
        return {
            side,
            letter: side === 'sire' ? 'S' : 'D',
            linked,
            outside:
                !linked && (outside.name || outside.ring_number)
                    ? outside
                    : null,
            empty: `Pick a ${side === 'sire' ? 'cock' : 'hen'} from your loft, or type an outside ${side}`,
            error:
                form.errors[`${side}_id`] ??
                form.errors[`${side}_ring_number`] ??
                form.errors[`${side}_name`],
        };
    }),
);

// ---- Color: the usual ones as chips, anything else typed ----

const COMMON_COLORS = [
    'Blue Bar',
    'Blue Check',
    'Dark Check',
    'Mealy',
    'Red Check',
    'Grizzle',
];
const colorChoices = computed(() =>
    [...new Set([...COMMON_COLORS, ...props.colors])].slice(0, 10),
);
const otherColor = ref(false);

const pickColor = (color: string) => {
    otherColor.value = false;
    form.color = form.color === color ? '' : color;
};

// ---- More details ----

const MORE_FIELDS = [
    'name',
    'personal_number',
    'status',
    'location_id',
    'bred_by',
    'remarks',
    'notes',
    'merits',
    'photos',
    'pedigree_images',
    'sale_price',
    'sale_description',
];
const moreOpen = ref(false);

// Errors in a folded field open the fold, so they are seen
watch(
    () => form.errors,
    (errors) => {
        if (
            Object.keys(errors).some((key) =>
                MORE_FIELDS.some(
                    (field) => key === field || key.startsWith(`${field}.`),
                ),
            )
        )
            moreOpen.value = true;
    },
);

// Errors for a list field arrive per file too (photos.0, photos.1, ...)
const fieldError = (field: string) => {
    const errors = form.errors as Record<string, string | undefined>;
    return (
        errors[field] ??
        Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1]
    );
};

// ---- Save ----

const { success } = useToast();
const meritEditor = ref<InstanceType<typeof MeritListEditor> | null>(null);

const submit = (event?: SubmitEvent) => {
    // A merit picked but not added yet is saved rather than dropped
    meritEditor.value?.flush();
    const next = (event?.submitter as HTMLElement | null)?.dataset.next;
    form.transform(({ photo_items, certificate_items, ...data }) => {
        const photos = photoFiles(photo_items);
        const pedigreeImages = photoFiles(certificate_items);
        return {
            ...data,
            photos,
            pedigree_images: pedigreeImages,
            pedigree_image_details: photoDetails(certificate_items),
            upload_count: photos.length + pedigreeImages.length,
            for_sale: data.for_sale ? 1 : 0,
            hide_price: data.hide_price ? 1 : 0,
            // "Save and fill in ancestors" continues to the pedigree editor; "Save, add next" to a fresh form
            edit_pedigree: next === 'pedigree' ? 1 : 0,
            add_next: next === 'add' ? 1 : 0,
        };
    }).post(store().url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => success('Pigeon saved'),
    });
};

const INPUT =
    'h-12 w-full rounded-xl border bg-card px-3 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring';
const TEXTAREA =
    'w-full rounded-xl border bg-card px-3 py-2 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring placeholder:text-muted-foreground';
</script>

<template>
    <Head title="Add pigeon" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-2xl flex-col gap-4 px-4 pt-4 md:px-6 md:pt-6"
        >
            <h1 class="text-[26px] leading-8 font-bold">Add</h1>

            <div
                role="tablist"
                aria-label="What are you adding"
                class="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="mode === 'one'"
                    class="h-11 rounded-[9px] text-sm font-bold"
                    :class="
                        mode === 'one'
                            ? 'bg-card shadow-xs'
                            : 'text-muted-foreground'
                    "
                    @click="mode = 'one'"
                >
                    One bird
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="mode === 'nest'"
                    class="h-11 rounded-[9px] text-sm font-bold"
                    :class="
                        mode === 'nest'
                            ? 'bg-card shadow-xs'
                            : 'text-muted-foreground'
                    "
                    @click="mode = 'nest'"
                >
                    Youngsters from a nest
                </button>
            </div>

            <NestYoungstersForm
                v-if="mode === 'nest'"
                :nests="nests"
                :locations="locations"
                :next-ring="nextRing"
                :clutch-id="
                    prefill?.clutch_id ? Number(prefill.clutch_id) : null
                "
            />

            <form
                v-else
                class="flex flex-col gap-5 pb-36 md:pb-24"
                @submit.prevent="submit"
            >
                <!-- Ring number: the one thing every bird needs -->
                <div class="flex flex-col gap-1.5">
                    <label for="ring_number" class="text-sm font-bold"
                        >Ring number</label
                    >
                    <div class="relative">
                        <input
                            id="ring_number"
                            v-model="form.ring_number"
                            required
                            autofocus
                            autocomplete="off"
                            placeholder="e.g. 26-06560, or PERSO"
                            class="h-14 w-full rounded-xl border-2 border-foreground bg-card px-3.5 text-[22px] font-bold tracking-wide outline-none placeholder:text-base placeholder:font-normal placeholder:tracking-normal focus-visible:ring-2 focus-visible:ring-ring/40"
                            :class="{ 'border-destructive': exactMatch }"
                            @blur="checkRing"
                        />
                        <LoaderCircle
                            v-if="checkingRing"
                            class="absolute top-1/2 right-3.5 size-4 -translate-y-1/2 animate-spin text-muted-foreground"
                            aria-hidden="true"
                        />
                    </div>
                    <InputError :message="form.errors.ring_number" />
                    <div
                        v-if="exactMatch"
                        class="rounded-xl border border-destructive bg-destructive/10 p-3 text-[13px]"
                        role="alert"
                    >
                        <b>{{ exactMatch.ring_number }}</b> is already in your
                        loft.
                        <Link
                            :href="pigeonShow({ pigeon: exactMatch.id }).url"
                            class="font-bold underline"
                            >Open it</Link
                        >
                    </div>
                    <div
                        v-else-if="similarMatches.length"
                        class="flex items-start gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-[13px] leading-[18px] dark:border-amber-500/40 dark:bg-amber-500/10"
                    >
                        <AlertTriangle
                            class="mt-px size-4.5 shrink-0 text-amber-700 dark:text-amber-300"
                            aria-hidden="true"
                        />
                        <span>
                            Close to
                            <template
                                v-for="(match, index) in similarMatches.slice(
                                    0,
                                    3,
                                )"
                                :key="match.pigeon.id"
                                ><template v-if="index">, </template
                                ><Link
                                    :href="
                                        pigeonShow({ pigeon: match.pigeon.id })
                                            .url
                                    "
                                    class="font-bold underline"
                                    >{{ match.pigeon.ring_number }}</Link
                                ></template
                            >, already in your loft. Keep going if this is a
                            different bird.
                        </span>
                    </div>
                </div>

                <fieldset class="flex flex-col gap-1.5">
                    <legend class="pb-1.5 text-sm font-bold">Sex</legend>
                    <div class="grid grid-cols-3 gap-2">
                        <button
                            v-for="sex in SEXES"
                            :key="sex.value"
                            type="button"
                            :aria-pressed="form.gender === sex.value"
                            class="h-13 rounded-xl border text-[15px] font-bold"
                            :class="
                                form.gender === sex.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            @click="form.gender = sex.value"
                        >
                            {{ sex.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.gender" />
                </fieldset>

                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-bold">Parents</span>
                    <div class="overflow-hidden rounded-2xl border bg-card">
                        <div
                            v-for="row in parentRows"
                            :key="row.side"
                            class="border-t first:border-t-0"
                        >
                            <button
                                type="button"
                                class="flex min-h-13 w-full items-start gap-2.5 px-3 py-2.5 text-left hover:bg-accent/60"
                                @click="openPicker(row.side)"
                            >
                                <span
                                    class="flex size-7 shrink-0 items-center justify-center rounded-lg text-[13px] font-bold"
                                    :class="
                                        row.linked || row.outside
                                            ? 'bg-navy text-gold'
                                            : 'border border-dashed border-muted-foreground text-muted-foreground'
                                    "
                                    >{{ row.letter }}</span
                                >
                                <PigeonSearchResult
                                    v-if="row.linked"
                                    :pigeon="row.linked"
                                    class="flex-1"
                                />
                                <span
                                    v-else-if="row.outside"
                                    class="flex min-w-0 flex-1 flex-col gap-0.5"
                                >
                                    <span class="truncate text-sm font-medium"
                                        >{{ row.outside.name || 'Unnamed' }} -
                                        {{
                                            row.outside.ring_number || '—'
                                        }}</span
                                    >
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{
                                            [row.outside.color, 'outside bird']
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}</span
                                    >
                                </span>
                                <span
                                    v-else
                                    class="flex-1 self-center text-sm text-muted-foreground"
                                    >{{ row.empty }}</span
                                >
                                <span
                                    v-if="row.linked || row.outside"
                                    class="pt-1 text-[13px] font-semibold text-muted-foreground"
                                    >Change</span
                                >
                            </button>
                            <p
                                v-if="row.error"
                                class="px-3 pb-2 text-sm text-destructive"
                            >
                                {{ row.error }}
                            </p>
                        </div>
                    </div>
                    <p
                        v-if="form.sire_id && form.dam_id"
                        class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                    >
                        <BadgeCheck
                            class="size-4 text-gold"
                            aria-hidden="true"
                        />
                        Both parents are yours: the pedigree names you as the
                        breeder.
                    </p>
                </div>

                <div class="flex flex-col gap-1.5">
                    <span id="color-label" class="text-sm font-bold"
                        >Color</span
                    >
                    <div
                        class="flex flex-wrap gap-1.5"
                        role="group"
                        aria-labelledby="color-label"
                    >
                        <button
                            v-for="color in colorChoices"
                            :key="color"
                            type="button"
                            :aria-pressed="form.color === color"
                            class="h-10 rounded-full border px-3 text-[13px] font-semibold"
                            :class="
                                form.color === color && !otherColor
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            @click="pickColor(color)"
                        >
                            {{ color }}
                        </button>
                        <button
                            type="button"
                            :aria-pressed="
                                otherColor ||
                                (!!form.color &&
                                    !colorChoices.includes(form.color))
                            "
                            class="h-10 rounded-full border px-3 text-[13px] font-semibold"
                            :class="
                                otherColor ||
                                (form.color &&
                                    !colorChoices.includes(form.color))
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            @click="otherColor = true"
                        >
                            {{
                                form.color && !colorChoices.includes(form.color)
                                    ? form.color
                                    : 'Other…'
                            }}
                        </button>
                    </div>
                    <input
                        v-if="otherColor"
                        v-model="form.color"
                        aria-label="Color"
                        autocomplete="off"
                        placeholder="Type the color"
                        :class="INPUT"
                    />
                    <InputError :message="form.errors.color" />
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-bold">Bloodline</span>
                        <BloodlineMultiSelect
                            v-model="form.bloodlines"
                            :bloodlines="bloodlines"
                        />
                        <InputError :message="form.errors.bloodlines" />
                    </div>
                    <label class="flex flex-col gap-1.5 text-sm font-bold">
                        Hatched
                        <input
                            v-model="form.hatch_date"
                            type="date"
                            :class="[INPUT, 'font-normal']"
                        />
                        <InputError :message="form.errors.hatch_date" />
                    </label>
                </div>

                <!-- Everything else, folded away until needed -->
                <section class="overflow-hidden rounded-2xl border bg-card">
                    <button
                        type="button"
                        class="flex min-h-13 w-full items-center justify-between gap-3 px-3.5 text-left"
                        :aria-expanded="moreOpen"
                        aria-controls="more-details"
                        @click="moreOpen = !moreOpen"
                    >
                        <span class="text-[15px] font-bold">More details</span>
                        <span
                            class="flex items-center gap-1 text-[13px] text-muted-foreground"
                        >
                            {{
                                moreOpen
                                    ? 'Hide'
                                    : 'Name, status, section, notes, photos…'
                            }}
                            <ChevronDown
                                class="size-4 transition-transform"
                                :class="{ 'rotate-180': moreOpen }"
                                aria-hidden="true"
                            />
                        </span>
                    </button>

                    <div
                        v-show="moreOpen"
                        id="more-details"
                        class="flex flex-col gap-4 border-t px-3.5 py-4"
                    >
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label
                                class="flex flex-col gap-1.5 text-sm font-semibold"
                            >
                                Name
                                <input
                                    v-model="form.name"
                                    autocomplete="off"
                                    placeholder="Optional"
                                    :class="[INPUT, 'font-normal']"
                                />
                                <InputError :message="form.errors.name" />
                            </label>
                            <label
                                class="flex flex-col gap-1.5 text-sm font-semibold"
                            >
                                Personal number
                                <input
                                    v-model="form.personal_number"
                                    autocomplete="off"
                                    placeholder="Optional"
                                    :class="[INPUT, 'font-normal']"
                                />
                                <InputError
                                    :message="form.errors.personal_number"
                                />
                            </label>
                            <label
                                class="flex flex-col gap-1.5 text-sm font-semibold"
                            >
                                Status
                                <select
                                    v-model="form.status"
                                    :class="[INPUT, 'font-normal']"
                                >
                                    <option
                                        v-for="option in PIGEON_STATUSES"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </option>
                                </select>
                                <InputError :message="form.errors.status" />
                            </label>
                            <label
                                class="flex flex-col gap-1.5 text-sm font-semibold"
                            >
                                Section
                                <select
                                    v-model="form.location_id"
                                    :class="[INPUT, 'font-normal']"
                                >
                                    <option :value="null">No section</option>
                                    <option
                                        v-for="location in locations"
                                        :key="location.id"
                                        :value="location.id"
                                    >
                                        {{ location.name
                                        }}{{
                                            location.type === 'olr'
                                                ? ' (OLR)'
                                                : ''
                                        }}
                                    </option>
                                </select>
                                <InputError
                                    :message="form.errors.location_id"
                                />
                            </label>
                        </div>

                        <label
                            v-if="!(form.sire_id && form.dam_id)"
                            class="flex flex-col gap-1.5 text-sm font-semibold"
                        >
                            Bred by
                            <input
                                v-model="form.bred_by"
                                autocomplete="off"
                                placeholder="Loft or breeder name"
                                :class="[INPUT, 'font-normal']"
                            />
                            <span
                                class="text-xs font-normal text-muted-foreground"
                                >Not both parents are your birds, so the
                                pedigree names you as its owner and shows who
                                bred it.</span
                            >
                            <InputError :message="form.errors.bred_by" />
                        </label>

                        <label
                            class="flex flex-col gap-1.5 text-sm font-semibold"
                        >
                            <span
                                >Remarks
                                <span class="font-normal text-muted-foreground"
                                    >(on the pedigree)</span
                                ></span
                            >
                            <textarea
                                v-model="form.remarks"
                                rows="2"
                                :class="[TEXTAREA, 'font-normal']"
                                placeholder="e.g. 1st club 300 km 2024, strong in headwinds"
                            />
                            <InputError :message="form.errors.remarks" />
                        </label>
                        <label
                            class="flex flex-col gap-1.5 text-sm font-semibold"
                        >
                            <span
                                >Private notes
                                <span class="font-normal text-muted-foreground"
                                    >(never on the pedigree)</span
                                ></span
                            >
                            <textarea
                                v-model="form.notes"
                                rows="3"
                                :class="[TEXTAREA, 'font-normal']"
                                placeholder="Breeding, health, pairing notes…"
                            />
                            <InputError :message="form.errors.notes" />
                        </label>

                        <template v-for="row in parentRows" :key="row.side">
                            <label
                                v-if="row.linked"
                                class="flex flex-col gap-1.5 text-sm font-semibold"
                            >
                                <span
                                    >Notes on the
                                    {{ row.side }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >(private, on this bird's record)</span
                                    ></span
                                >
                                <textarea
                                    v-model="form[`${row.side}_notes`]"
                                    rows="2"
                                    :class="[TEXTAREA, 'font-normal']"
                                />
                            </label>
                        </template>

                        <div class="flex flex-col gap-2">
                            <span class="text-sm font-semibold">Photos</span>
                            <DriveConnectNotice
                                v-if="!driveConnected"
                                unsaved-changes
                            />
                            <template v-else>
                                <PhotoListInput
                                    id="photos"
                                    v-model="form.photo_items"
                                    label="Pigeon photos"
                                    description="The first is its main photo, shown in lists and on the pedigree. Saved to your own Google Drive."
                                    main
                                    :error="fieldError('photos')"
                                />
                                <PhotoListInput
                                    id="pedigree_images"
                                    v-model="form.certificate_items"
                                    label="Certificates & relatives' photos"
                                    description="Say who each photo shows, and tick Show on pedigree for the ones you want on the pedigree. The rest only you see."
                                    note="Is the relative already in your pigeon list? Add its photos on its own page instead, then tick it under Notable relatives in Edit pedigree, so it isn't shown twice."
                                    relations
                                    :error="fieldError('pedigree_images')"
                                />
                            </template>
                        </div>

                        <div class="flex flex-col gap-2">
                            <span class="text-sm font-semibold">Merits</span>
                            <MeritListEditor
                                ref="meritEditor"
                                v-model="form.merits"
                                :merit-types="meritTypes"
                                :merit-levels="meritLevels"
                                :error="fieldError('merits')"
                            />
                        </div>

                        <div class="flex flex-col gap-3">
                            <label
                                class="flex items-center gap-2 text-sm font-semibold"
                            >
                                <input
                                    v-model="form.for_sale"
                                    type="checkbox"
                                    class="size-4.5 rounded border-input"
                                />
                                For sale
                            </label>
                            <div
                                v-if="form.for_sale"
                                class="flex flex-col gap-3 rounded-xl bg-muted p-3"
                            >
                                <label
                                    class="flex flex-col gap-1.5 text-sm font-semibold sm:w-1/2"
                                >
                                    Price ($)
                                    <input
                                        v-model="form.sale_price"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        inputmode="decimal"
                                        :class="[INPUT, 'font-normal']"
                                    />
                                    <InputError
                                        :message="form.errors.sale_price"
                                    />
                                </label>
                                <label class="flex items-center gap-2 text-sm">
                                    <input
                                        v-model="form.hide_price"
                                        type="checkbox"
                                        class="size-4.5 rounded border-input"
                                    />
                                    Hide the price (buyers ask)
                                </label>
                                <label
                                    class="flex flex-col gap-1.5 text-sm font-semibold"
                                >
                                    Sale description
                                    <textarea
                                        v-model="form.sale_description"
                                        rows="3"
                                        :class="[TEXTAREA, 'font-normal']"
                                    />
                                    <InputError
                                        :message="form.errors.sale_description"
                                    />
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                <button
                    type="submit"
                    data-next="pedigree"
                    class="flex items-center gap-2 self-start text-sm font-semibold hover:underline disabled:opacity-50"
                    :disabled="form.processing || !!exactMatch"
                >
                    <Network class="size-4" aria-hidden="true" />
                    Save and fill in its ancestors
                </button>

                <div
                    class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 flex gap-2 border-t bg-background/95 p-3 backdrop-blur md:sticky md:bottom-4 md:rounded-2xl md:border md:bg-card md:shadow-lg"
                >
                    <button
                        type="submit"
                        data-next="add"
                        class="h-13 flex-1 rounded-xl border bg-card text-[15px] font-semibold hover:bg-accent disabled:opacity-50"
                        :disabled="form.processing || !!exactMatch"
                    >
                        Save, add next
                    </button>
                    <button
                        type="submit"
                        class="flex h-13 flex-[1.2] items-center justify-center gap-2 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                        :disabled="form.processing || !!exactMatch"
                    >
                        <LoaderCircle
                            v-if="form.processing"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        Save bird
                    </button>
                </div>
            </form>
        </div>

        <ParentPickerDialog
            v-model:open="pickerOpen"
            :side="pickerSide"
            :options="
                pickerSide === 'sire' ? parentOptions.sires : parentOptions.dams
            "
            :selected-id="pickerSide === 'sire' ? form.sire_id : form.dam_id"
            :outside="outsideParent(pickerSide)"
            @pick="pickParent"
            @outside="typeParent"
            @clear="clearParent"
        />
    </AppLayout>
</template>
