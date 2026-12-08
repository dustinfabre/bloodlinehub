<script setup lang="ts">
import BloodlineMultiSelect from '@/components/BloodlineMultiSelect.vue';
import DriveConnectNotice from '@/components/DriveConnectNotice.vue';
import InputError from '@/components/InputError.vue';
import MeritListEditor from '@/components/pedigree/MeritListEditor.vue';
import PhotoListInput from '@/components/PhotoListInput.vue';
import ParentPickerDialog, {
    type OutsideParent,
} from '@/components/pigeons/ParentPickerDialog.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    photoDetails,
    photoFiles,
    photoOrder,
    savedPhotoItems,
    type PhotoItem,
} from '@/lib/images';
import { listLabels } from '@/lib/pedigree';
import { PIGEON_STATUSES } from '@/lib/pigeon-status';
import {
    edit as pigeonEdit,
    editPedigree,
    index as pigeonIndex,
    show as pigeonShow,
    update,
} from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import type {
    Merit,
    MeritInput,
    MeritLevelOption,
    MeritTypeOption,
} from '@/types/lineage';
import type { PedigreeSyncReport } from '@/types/pedigree';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import type { LocationOption } from '@/types/pigeons';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import {
    AlertTriangle,
    BadgeCheck,
    ChevronDown,
    Link2,
    LoaderCircle,
    Network,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface ParentSummary {
    id: number;
    name: string | null;
    ring_number: string | null;
    personal_number: string | null;
    color: string | null;
}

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

interface SelectedBloodline {
    id: number;
    name: string;
    is_primary: boolean;
}

interface Pigeon {
    id: number;
    name: string | null;
    bloodline: string | null;
    bloodlines: SelectedBloodline[];
    gender: string | null;
    hatch_date: string | null;
    status: string;
    ring_number: string | null;
    personal_number: string | null;
    color: string | null;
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
    for_sale: boolean;
    sale_price: string | null;
    hide_price: boolean;
    sale_description: string | null;
    location_id: number | null;
    merits: Merit[];
}

// A saved merit keeps its id, so the form can send which ones were taken off
type FormMerit = MeritInput & { id?: number | null };

const savedMerits = (merits: Merit[]): FormMerit[] =>
    merits.map(({ id, type, level, year, detail }) => ({
        id,
        type,
        level,
        year,
        detail,
    }));

const props = defineProps<{
    pigeon: Pigeon;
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
    // Other pedigrees that record the same outside sire or dam (matched by ring number)
    outsideLinks: { sire: string[]; dam: string[] };
    syncReport: PedigreeSyncReport | null;
}>();

const pigeonLabel = computed(
    () =>
        props.pigeon.name ||
        props.pigeon.ring_number ||
        props.pigeon.personal_number ||
        `Pigeon #${props.pigeon.id}`,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pigeons', href: pigeonIndex().url },
    {
        title: pigeonLabel.value,
        href: pigeonShow({ pigeon: props.pigeon.id }).url,
    },
    { title: 'Edit', href: pigeonEdit({ pigeon: props.pigeon.id }).url },
];

const form = useForm({
    ring_number: props.pigeon.ring_number ?? '',
    bloodline: props.pigeon.bloodline ?? '', // Legacy field
    bloodlines: props.pigeon.bloodlines ?? ([] as SelectedBloodline[]),
    name: props.pigeon.name ?? '',
    personal_number: props.pigeon.personal_number ?? '',
    status: props.pigeon.status ?? 'stock',
    hatch_date: props.pigeon.hatch_date ?? '',
    gender: props.pigeon.gender ?? '',
    color: props.pigeon.color ?? '',
    remarks: props.pigeon.remarks ?? '',
    notes: props.pigeon.notes ?? '',
    // Sent as photos[] + photo_order (the first is the main photo) and pedigree_images[] + remove_pedigree[]
    photo_items: savedPhotoItems(props.pigeon.photos) as PhotoItem[],
    certificate_items: savedPhotoItems(
        props.pigeon.pedigree_images,
        props.pigeon.pedigree_image_relations,
        props.pigeon.pedigree_images_public,
    ) as PhotoItem[],
    bred_by: props.pigeon.bred_by ?? '',
    // Sent as merits[] (the added ones) and remove_merits[] (ids of saved ones taken off)
    merits: savedMerits(props.pigeon.merits),
    sire_id: props.pigeon.sire?.id ?? null,
    dam_id: props.pigeon.dam?.id ?? null,
    sire_name: props.pigeon.sire_name ?? '',
    sire_ring_number: props.pigeon.sire_ring_number ?? '',
    sire_color: props.pigeon.sire_color ?? '',
    sire_notes: props.pigeon.sire_notes ?? '',
    dam_name: props.pigeon.dam_name ?? '',
    dam_ring_number: props.pigeon.dam_ring_number ?? '',
    dam_color: props.pigeon.dam_color ?? '',
    dam_notes: props.pigeon.dam_notes ?? '',
    // Carry changes to an outside sire or dam over to its records in other pedigrees
    sync_sire: true,
    sync_dam: true,
    for_sale: props.pigeon.for_sale ?? false,
    sale_price: props.pigeon.sale_price ?? '',
    hide_price: props.pigeon.hide_price ?? false,
    sale_description: props.pigeon.sale_description ?? '',
    location_id: props.pigeon.location_id ?? (null as number | null),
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

// ---- New ring already in the loft? ----

const originalRing = (props.pigeon.ring_number ?? '').toUpperCase();
const checkingRing = ref(false);
const exactMatch = ref<DuplicateMatch['pigeon'] | null>(null);
const similarMatches = ref<DuplicateMatch[]>([]);

const checkRing = async () => {
    if (
        form.ring_number.toUpperCase() === originalRing ||
        form.ring_number.length < 3
    ) {
        exactMatch.value = null;
        similarMatches.value = [];
        return;
    }
    checkingRing.value = true;
    try {
        const { data } = await axios.get('/pigeons/check-ring-number', {
            params: {
                ring_number: form.ring_number,
                exclude_id: props.pigeon.id,
            },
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

// ---- Sex ----

const SEXES = [
    { value: 'male', label: 'Cock' },
    { value: 'female', label: 'Hen' },
    { value: '', label: 'Not sure' },
] as const;

// ---- Parents: picked from the loft or typed as outside birds ----

type Side = 'sire' | 'dam';

const findParent = (
    side: Side,
    id: number | null,
): PigeonSearchItem | null => {
    if (!id) return null;
    const option = props.parentOptions[
        side === 'sire' ? 'sires' : 'dams'
    ].find((pigeon) => pigeon.id === id);
    if (option) return option;
    // A linked parent missing from the options (its sex not recorded, say) still shows
    const saved = props.pigeon[side];
    return saved?.id === id ? saved : null;
};

const pickerSide = ref<Side>('sire');
const pickerOpen = ref(false);

const openPicker = (side: Side) => {
    pickerSide.value = side;
    pickerOpen.value = true;
};

const outsideParent = (side: Side): OutsideParent => ({
    name: form[`${side}_name`],
    ring_number: form[`${side}_ring_number`],
    color: form[`${side}_color`],
    notes: form[`${side}_notes`],
});

const pickParent = (pigeon: PigeonSearchItem) => {
    const side = pickerSide.value;
    // Notes on a linked parent are private notes on this bird's record: kept when the same bird is picked again
    if (form[`${side}_id`] !== pigeon.id) form[`${side}_notes`] = '';
    form[`${side}_id`] = pigeon.id;
    form[`${side}_name`] = pigeon.name ?? '';
    form[`${side}_ring_number`] = pigeon.ring_number ?? '';
    form[`${side}_color`] = pigeon.color ?? '';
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
        const linked = findParent(side, form[`${side}_id`]);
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
            // Other pedigrees that record this outside parent too
            alsoIn: form[`${side}_id`] ? [] : props.outsideLinks[side],
            error:
                form.errors[`${side}_id`] ??
                form.errors[`${side}_ring_number`] ??
                form.errors[`${side}_name`] ??
                form.errors[`${side}_color`] ??
                (linked ? undefined : form.errors[`${side}_notes`]),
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

// ---- Merits, photos, sale: folded away until needed ----

const FOLD_FIELDS = [
    'merits',
    'photos',
    'photo_order',
    'pedigree_images',
    'remove_pedigree',
    'sire_notes',
    'dam_notes',
    'for_sale',
    'sale_price',
    'hide_price',
    'sale_description',
];
const moreOpen = ref(false);

// Errors in a folded field open the fold, so they are seen
watch(
    () => form.errors,
    (errors) => {
        if (
            Object.keys(errors).some((key) =>
                FOLD_FIELDS.some(
                    (field) => key === field || key.startsWith(`${field}.`),
                ),
            )
        )
            moreOpen.value = true;
    },
);

const count = (n: number, word: string) =>
    `${n} ${word}${n === 1 ? '' : 's'}`;

const foldSummary = computed(() =>
    [
        count(form.merits.length, 'merit'),
        count(form.photo_items.length, 'photo'),
        form.for_sale ? 'for sale' : 'not for sale',
    ].join(' · '),
);

// Errors for a list field arrive per file too (photos.0, photos.1, ...)
const fieldError = (field: string) => {
    const errors = form.errors as Record<string, string | undefined>;
    return (
        errors[field] ??
        Object.entries(errors).find(([key]) => key.startsWith(`${field}.`))?.[1]
    );
};

// ---- What changed: named in the save bar ----

const CHANGE_LABELS: Record<string, string> = {
    ring_number: 'ring',
    name: 'name',
    personal_number: 'personal number',
    gender: 'sex',
    status: 'status',
    location_id: 'section',
    sire_id: 'sire',
    sire_name: 'sire',
    sire_ring_number: 'sire',
    sire_color: 'sire',
    sire_notes: 'sire',
    dam_id: 'dam',
    dam_name: 'dam',
    dam_ring_number: 'dam',
    dam_color: 'dam',
    dam_notes: 'dam',
    bred_by: 'bred by',
    color: 'color',
    bloodlines: 'bloodline',
    hatch_date: 'hatched',
    remarks: 'remarks',
    notes: 'private notes',
    merits: 'merits',
    photo_items: 'photos',
    certificate_items: 'certificates',
    for_sale: 'sale',
    sale_price: 'sale',
    hide_price: 'sale',
    sale_description: 'sale',
};

const snapshot = () =>
    Object.fromEntries(
        Object.entries(form.data()).map(([key, value]) => [
            key,
            JSON.stringify(value),
        ]),
    );

// The form as last saved
const baseline = ref(snapshot());

const changes = computed(() => {
    const now = snapshot();
    return [
        ...new Set(
            Object.keys(CHANGE_LABELS)
                .filter((key) => now[key] !== baseline.value[key])
                .map((key) => CHANGE_LABELS[key]),
        ),
    ];
});

const saveLabel = computed(() =>
    changes.value.length
        ? `Save ${count(changes.value.length, 'change')}`
        : 'Save changes',
);

// ---- Save ----

const { success } = useToast();
const meritEditor = ref<InstanceType<typeof MeritListEditor> | null>(null);

const submit = (event?: SubmitEvent) => {
    // A merit picked but not added yet is saved rather than dropped
    meritEditor.value?.flush();
    // "Save and edit its ancestors" continues to the pedigree editor after saving
    const continueToPedigree =
        (event?.submitter as HTMLElement | null)?.dataset.next === 'pedigree';
    form.transform(({ photo_items, certificate_items, merits, ...data }) => {
        const photos = photoFiles(photo_items);
        const pedigreeImages = photoFiles(certificate_items);
        const keptCertificates = new Set(
            certificate_items.map((item) => item.saved),
        );
        const keptMerits = new Set(merits.map((merit) => merit.id));
        return {
            ...data,
            merits: merits
                .filter((merit) => !merit.id)
                .map(({ type, level, year, detail }) => ({
                    type,
                    level,
                    year,
                    detail,
                })),
            remove_merits: props.pigeon.merits
                .filter(
                    (merit) => merit.id !== null && !keptMerits.has(merit.id),
                )
                .map((merit) => merit.id),
            photos,
            photo_order: photoOrder(photo_items),
            pedigree_images: pedigreeImages,
            pedigree_image_details: photoDetails(certificate_items),
            remove_pedigree: (props.pigeon.pedigree_images ?? []).filter(
                (url) => !keptCertificates.has(url),
            ),
            upload_count: photos.length + pedigreeImages.length,
            for_sale: data.for_sale ? 1 : 0,
            hide_price: data.hide_price ? 1 : 0,
            edit_pedigree: continueToPedigree ? 1 : 0,
            sync_sire: data.sync_sire ? 1 : 0,
            sync_dam: data.sync_dam ? 1 : 0,
        };
    }).patch(update({ pigeon: props.pigeon.id }).url, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: (page) => {
            // Still on this form: start again from what was just saved, so photos added now
            // are not sent twice and the save bar counts from here
            if (page.component === 'pigeons/Edit') {
                const saved = page.props.pigeon as Pigeon;
                form.merits = savedMerits(saved.merits);
                form.photo_items = savedPhotoItems(saved.photos);
                form.certificate_items = savedPhotoItems(
                    saved.pedigree_images,
                    saved.pedigree_image_relations,
                    saved.pedigree_images_public,
                );
                baseline.value = snapshot();
            }
            const report = page.props.syncReport as PedigreeSyncReport | null;
            success(
                report?.updated.length
                    ? `Pigeon updated, also in the pedigrees of ${listLabels(report.updated)}`
                    : 'Pigeon updated',
            );
        },
    });
};

const INPUT =
    'h-12 w-full rounded-xl border bg-card px-3 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring';
// Without a background: each textarea sets its own
const TEXTAREA =
    'w-full rounded-xl border px-3 py-2 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring placeholder:text-muted-foreground';
</script>

<template>
    <Head :title="`Edit ${pigeonLabel}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-2xl flex-col gap-4 px-4 pt-4 md:px-6 md:pt-6"
        >
            <h1 class="truncate text-[26px] leading-8 font-bold">
                Edit {{ pigeonLabel }}
            </h1>

            <form
                class="flex flex-col gap-5 pb-40 md:pb-28"
                @submit.prevent="submit"
            >
                <div class="flex flex-col gap-1.5">
                    <label for="ring_number" class="text-sm font-bold"
                        >Ring number</label
                    >
                    <div class="relative">
                        <input
                            id="ring_number"
                            v-model="form.ring_number"
                            required
                            autocomplete="off"
                            placeholder="e.g. 26-06560, or PERSO"
                            class="h-14 w-full rounded-xl border bg-card px-3.5 text-[22px] font-bold tracking-wide outline-none placeholder:text-base placeholder:font-normal placeholder:tracking-normal focus-visible:ring-2 focus-visible:ring-ring/40"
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
                            >, already in your loft. Check it is not the same
                            bird.
                        </span>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <label class="flex flex-col gap-1.5 text-sm font-bold">
                        Name
                        <input
                            v-model="form.name"
                            autocomplete="off"
                            placeholder="Optional"
                            :class="[INPUT, 'font-normal']"
                        />
                        <InputError :message="form.errors.name" />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-bold">
                        Personal number
                        <input
                            v-model="form.personal_number"
                            autocomplete="off"
                            placeholder="Optional"
                            :class="[INPUT, 'font-normal']"
                        />
                        <InputError :message="form.errors.personal_number" />
                    </label>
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

                <fieldset class="flex flex-col gap-1.5">
                    <legend class="pb-1.5 text-sm font-bold">Status</legend>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="option in PIGEON_STATUSES"
                            :key="option.value"
                            type="button"
                            :aria-pressed="form.status === option.value"
                            class="flex h-10 items-center gap-1.5 rounded-full border px-3 text-[13px] font-semibold"
                            :class="
                                form.status === option.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            @click="form.status = option.value"
                        >
                            <span
                                class="size-2 rounded-full"
                                :class="option.dotClass"
                                aria-hidden="true"
                            ></span>
                            {{ option.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.status" />
                </fieldset>

                <label class="flex flex-col gap-1.5 text-sm font-bold">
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
                            }}{{ location.type === 'olr' ? ' (OLR)' : '' }}
                        </option>
                    </select>
                    <InputError :message="form.errors.location_id" />
                </label>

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
                                    <span
                                        v-if="row.outside.notes"
                                        class="truncate text-xs text-muted-foreground italic"
                                        >{{ row.outside.notes }}</span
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
                            <div
                                v-if="row.alsoIn.length"
                                class="mx-3 mb-2.5 flex flex-col gap-2 rounded-xl border border-gold/40 bg-secondary/50 p-3 text-[13px]"
                            >
                                <p class="flex gap-2">
                                    <Link2
                                        class="mt-0.5 size-4 shrink-0 text-gold"
                                        aria-hidden="true"
                                    />
                                    This {{ row.side }} is also recorded in the
                                    pedigrees of {{ listLabels(row.alsoIn) }},
                                    matched by ring number.
                                </p>
                                <label class="flex items-center gap-2 pl-6">
                                    <Checkbox
                                        v-model="form[`sync_${row.side}`]"
                                    />
                                    Update those records with changes made here
                                </label>
                            </div>
                            <p
                                v-if="row.error"
                                class="px-3 pb-2 text-sm text-destructive"
                            >
                                {{ row.error }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Who bred the bird: the user when both parents are their birds, otherwise whoever they enter -->
                <p
                    v-if="form.sire_id && form.dam_id"
                    class="-mt-2 flex items-center gap-1.5 text-[13px] text-muted-foreground"
                >
                    <BadgeCheck class="size-4 text-gold" aria-hidden="true" />
                    Both parents are yours: the pedigree names you as the
                    breeder.
                </p>
                <label v-else class="flex flex-col gap-1.5 text-sm font-bold">
                    Bred by
                    <input
                        v-model="form.bred_by"
                        autocomplete="off"
                        placeholder="Loft or breeder name"
                        :class="[INPUT, 'font-normal']"
                    />
                    <span class="text-xs font-normal text-muted-foreground"
                        >Not both parents are your birds, so the pedigree names
                        you as its owner and shows who bred it.</span
                    >
                    <InputError :message="form.errors.bred_by" />
                </label>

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

                <label class="flex flex-col gap-1.5 text-sm font-bold">
                    <span
                        >Remarks
                        <span class="font-normal text-muted-foreground"
                            >(on the pedigree)</span
                        ></span
                    >
                    <textarea
                        v-model="form.remarks"
                        rows="3"
                        :class="[TEXTAREA, 'bg-card font-normal']"
                        placeholder="e.g. 1st club 300 km 2024, strong in headwinds"
                    />
                    <InputError :message="form.errors.remarks" />
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-bold">
                    <span
                        >Private notes
                        <span class="font-normal text-muted-foreground"
                            >(only you see these)</span
                        ></span
                    >
                    <textarea
                        v-model="form.notes"
                        rows="3"
                        :class="[TEXTAREA, 'bg-secondary/60 font-normal']"
                        placeholder="Breeding, health, pairing notes…"
                    />
                    <InputError :message="form.errors.notes" />
                </label>

                <!-- Merits, photos and sale, folded away until needed -->
                <section class="overflow-hidden rounded-2xl border bg-card">
                    <button
                        type="button"
                        class="flex min-h-13 w-full items-center justify-between gap-3 px-3.5 text-left"
                        :aria-expanded="moreOpen"
                        aria-controls="more-details"
                        @click="moreOpen = !moreOpen"
                    >
                        <span class="text-[15px] font-bold"
                            >Merits, photos, sale</span
                        >
                        <span
                            class="flex items-center gap-1 text-[13px] text-muted-foreground"
                        >
                            {{ moreOpen ? 'Hide' : foldSummary }}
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
                                    :error="
                                        fieldError('photos') ??
                                        fieldError('photo_order')
                                    "
                                />
                                <PhotoListInput
                                    id="pedigree_images"
                                    v-model="form.certificate_items"
                                    label="Certificates & relatives' photos"
                                    description="Say who each photo shows, and tick Show on pedigree for the ones you want on the pedigree, certificates included. The rest only you see."
                                    note="Is the relative already in your pigeon list? Add its photos on its own page instead, then tick it under Notable relatives in Edit pedigree, so it isn't shown twice. Photos and certificates you show on a parent from your loft already appear on this bird's pedigree."
                                    relations
                                    :error="
                                        fieldError('pedigree_images') ??
                                        fieldError('remove_pedigree')
                                    "
                                />
                            </template>
                        </div>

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
                                    :class="[TEXTAREA, 'bg-card font-normal']"
                                />
                                <InputError
                                    :message="form.errors[`${row.side}_notes`]"
                                />
                            </label>
                        </template>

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
                                        :class="[
                                            TEXTAREA,
                                            'bg-card font-normal',
                                        ]"
                                    />
                                    <InputError
                                        :message="form.errors.sale_description"
                                    />
                                </label>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Grandparents and beyond live in the pedigree editor -->
                <button
                    v-if="changes.length"
                    type="submit"
                    data-next="pedigree"
                    class="flex items-center gap-2 self-start text-sm font-semibold hover:underline disabled:opacity-50"
                    :disabled="form.processing || !!exactMatch"
                >
                    <Network class="size-4" aria-hidden="true" />
                    Save and edit its ancestors
                </button>
                <Link
                    v-else
                    :href="editPedigree({ pigeon: pigeon.id }).url"
                    class="flex items-center gap-2 self-start text-sm font-semibold hover:underline"
                >
                    <Network class="size-4" aria-hidden="true" />
                    Edit its ancestors
                </Link>

                <div
                    class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 flex flex-col gap-2 border-t bg-background/95 p-3 backdrop-blur md:sticky md:bottom-4 md:rounded-2xl md:border md:bg-card md:shadow-lg"
                >
                    <p
                        class="truncate text-center text-[13px] text-muted-foreground"
                        aria-live="polite"
                    >
                        {{
                            changes.length
                                ? `Changed: ${changes.join(', ')}`
                                : 'Nothing changed yet'
                        }}
                    </p>
                    <div class="flex gap-2">
                        <Link
                            :href="pigeonShow({ pigeon: pigeon.id }).url"
                            class="flex h-13 flex-1 items-center justify-center rounded-xl border bg-card text-[15px] font-semibold hover:bg-accent"
                        >
                            Cancel
                        </Link>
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
                            {{ saveLabel }}
                        </button>
                    </div>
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
