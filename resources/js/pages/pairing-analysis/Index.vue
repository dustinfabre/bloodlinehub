<script setup lang="ts">
// Pairing analysis: pick a cock and a hen and get the verdict first (how inbred the youngsters would be), the
// reasons in folds underneath, and the pair saved to the breeding plan or made from a fixed bar.
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import InputError from '@/components/InputError.vue';
import BreedingPlan from '@/components/lineage/BreedingPlan.vue';
import PigeonPicker from '@/components/lineage/PigeonPicker.vue';
import SharedDescendants from '@/components/lineage/SharedDescendants.vue';
import BloodShare from '@/components/pairing-analysis/BloodShare.vue';
import CommonAncestors from '@/components/pairing-analysis/CommonAncestors.vue';
import PedigreeDepth from '@/components/pairing-analysis/PedigreeDepth.vue';
import PedigreeChart from '@/components/pedigree/PedigreeChart.vue';
import PedigreeExportActions from '@/components/pedigree/PedigreeExportActions.vue';
import PedigreeViewer from '@/components/pedigree/PedigreeViewer.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { COI_LEVEL_STYLES } from '@/lib/coi';
import { birdLabel, percent } from '@/lib/lineage';
import { pedigreeFilename } from '@/lib/pedigree';
import { index as lineageIndex } from '@/routes/lineage';
import { index as pairingAnalysisIndex } from '@/routes/pairing-analysis';
import {
    create as createPairing,
    show as showPairing,
} from '@/routes/pairings';
import {
    destroy as destroyPlan,
    store as storePlan,
    update as updatePlan,
} from '@/routes/planned-pairings';
import { type BreadcrumbItem } from '@/types';
import type {
    Assessment,
    BirdSummary,
    PairingAnalysisReport,
    PickerPigeon,
    PlannedPair,
} from '@/types/lineage';
import type { PedigreeMeta, PedigreeNode } from '@/types/pedigree';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeftRight,
    BookmarkCheck,
    ChevronDown,
    FlaskConical,
    Info,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

// The pair's analysis, with their pairings so far (owner page only)
type Analysis = PairingAnalysisReport & {
    pairings: {
        id: number;
        pair_name: string | null;
        status: string;
        started_at: string | null;
    }[];
};

const props = defineProps<{
    sire: BirdSummary | null;
    dam: BirdSummary | null;
    generations: number;
    analysis: Analysis | null;
    // The open pair's entry in the breeding plan, if saved
    plan: { id: number; notes: string | null } | null;
    plans: PlannedPair[];
    // The pedigree a youngster of the pair would have
    sample: { tree: PedigreeNode; meta: PedigreeMeta } | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pairing analysis', href: pairingAnalysisIndex().url },
];

const { success } = useToast();

// Test a pair | Breeding plan (?tab=plan opens the plan)
type Tab = 'test' | 'plan';
const tab = ref<Tab>(
    new URLSearchParams(usePage().url.split('?')[1] ?? '').get('tab') === 'plan'
        ? 'plan'
        : 'test',
);
watch(tab, (value) => {
    const url = new URL(window.location.href);
    if (value === 'plan') url.searchParams.set('tab', 'plan');
    else url.searchParams.delete('tab');
    window.history.replaceState(window.history.state, '', url);
});

// Choosing the birds: tap a slot to search for its bird
const visit = (sire?: number | null, dam?: number | null) =>
    router.get(
        pairingAnalysisIndex().url,
        { sire: sire ?? undefined, dam: dam ?? undefined },
        { preserveScroll: true },
    );

const picking = ref<'sire' | 'dam' | null>(
    !props.sire ? 'sire' : !props.dam ? 'dam' : null,
);
const pick = async (slot: 'sire' | 'dam') => {
    picking.value = picking.value === slot ? null : slot;
    await nextTick();
    document.getElementById('analysis-picker')?.focus();
};
const choose = (pigeon: PickerPigeon) =>
    picking.value === 'sire'
        ? visit(pigeon.id, props.dam?.id)
        : visit(props.sire?.id, pigeon.id);
const swap = () => visit(props.dam?.id, props.sire?.id);

const slots = computed(() => [
    { key: 'sire' as const, label: 'Sire · Cock', bird: props.sire },
    { key: 'dam' as const, label: 'Dam · Hen', bird: props.dam },
]);

const genderWarning = computed(() => {
    if (props.sire?.gender === 'female')
        return `${birdLabel(props.sire)} is recorded as a hen.`;
    if (props.dam?.gender === 'male')
        return `${birdLabel(props.dam)} is recorded as a cock.`;
    return null;
});

// The verdict
const style = computed(() =>
    props.analysis ? COI_LEVEL_STYLES[props.analysis.assessment.level] : null,
);

// Deepest generation where every ancestor is known
const completeGenerations = computed(() => {
    let complete = 0;
    for (const row of props.analysis?.completeness ?? []) {
        if (row.known < row.total) break;
        complete = row.generation;
    }
    return complete;
});

const ancestorName = (bird: BirdSummary) =>
    [bird.name, bird.ring_number].filter(Boolean).join(' ') || birdLabel(bird);

// The scale under the verdict: one band per assessment level, the marker placed within its band
const BANDS: {
    level: Assessment['level'];
    label: string;
    from: number;
    to: number;
    width: number;
    tone: string;
}[] = [
    {
        level: 'outcross',
        label: 'Outcross',
        from: 0,
        to: 0,
        width: 1,
        tone: 'bg-sky-200 dark:bg-sky-900',
    },
    {
        level: 'light',
        label: 'Light',
        from: 0,
        to: 0.03125,
        width: 2,
        tone: 'bg-sky-300 dark:bg-sky-700',
    },
    {
        level: 'linebreeding',
        label: 'Line',
        from: 0.03125,
        to: 0.125,
        width: 3,
        tone: 'bg-sky-400 dark:bg-sky-500',
    },
    {
        level: 'close',
        label: 'Close',
        from: 0.125,
        to: 0.25,
        width: 2,
        tone: 'bg-amber-400',
    },
    {
        level: 'inbreeding',
        label: 'Inbred',
        from: 0.25,
        to: 0.5,
        width: 2,
        tone: 'bg-red-500',
    },
];
const BAND_TOTAL = BANDS.reduce((sum, band) => sum + band.width, 0);

const markerLeft = computed(() => {
    if (!props.analysis) return 0;
    const coi = props.analysis.coi;
    let start = 0;
    for (const band of BANDS) {
        if (band.level === props.analysis.assessment.level) {
            const within =
                band.to > band.from
                    ? Math.min(
                          1,
                          Math.max(
                              0,
                              (coi - band.from) / (band.to - band.from),
                          ),
                      )
                    : 0.5;
            return ((start + within * band.width) / BAND_TOTAL) * 100;
        }
        start += band.width;
    }
    return 0;
});

const verdictText = computed(() => {
    const analysis = props.analysis;
    if (!analysis) return '';
    const common = analysis.common_ancestors;
    if (!common.length)
        return 'No bird appears in both pedigrees as recorded, so the youngsters would be an outcross.';
    const more = common.length - 1;
    return `Both birds go back to ${ancestorName(common[0].bird)}${more ? ` and ${more} more ${more === 1 ? 'bird' : 'birds'}` : ''}. ${analysis.assessment.equivalent}.`;
});

const stats = computed(() =>
    props.analysis
        ? [
              {
                  label: 'Related to each other',
                  value: percent(props.analysis.relationship),
              },
              {
                  label: 'Complete generations',
                  value: `${completeGenerations.value} of ${props.generations}`,
              },
              {
                  label: "Sire's own COI",
                  value: percent(props.analysis.sire_coi),
              },
              {
                  label: "Dam's own COI",
                  value: percent(props.analysis.dam_coi),
              },
          ]
        : [],
);

// The reasons, one fold each
type FoldKey = 'common' | 'blood' | 'carry' | 'depth' | 'chart' | 'past';
const open = ref<FoldKey | null>('common');
const toggle = (key: FoldKey) => (open.value = open.value === key ? null : key);

const folds = computed(() => {
    const analysis = props.analysis;
    if (!analysis) return [];
    const common = analysis.common_ancestors.length;
    const blood = analysis.influential_ancestors.slice(0, 2);
    const past = analysis.pairings.length;
    return [
        {
            key: 'common' as FoldKey,
            title: 'Common ancestors',
            hint: common
                ? `${common} ${common === 1 ? 'bird' : 'birds'} in both pedigrees`
                : 'None: an outcross',
        },
        {
            key: 'blood' as FoldKey,
            title: 'Whose blood the youngsters carry',
            hint: blood.length
                ? blood
                      .map(
                          (row) =>
                              `${row.bird.name || row.bird.ring_number || birdLabel(row.bird)} ${percent(row.share)}`,
                      )
                      .join(' · ')
                : 'Not enough pedigree recorded yet',
        },
        {
            key: 'carry' as FoldKey,
            title: 'Birds that already carry both',
            hint: analysis.shared.total
                ? `${analysis.shared.total} in your loft, ${analysis.shared.proven} proven`
                : 'None yet: this would be a new cross',
        },
        {
            key: 'depth' as FoldKey,
            title: 'How complete the pedigrees are',
            hint: `${completeGenerations.value} of ${props.generations} generations complete`,
        },
        ...(props.sample
            ? [
                  {
                      key: 'chart' as FoldKey,
                      title: 'Sample pedigree of a youngster',
                      hint: 'Shared ancestors outlined in gold',
                  },
              ]
            : []),
        {
            key: 'past' as FoldKey,
            title: 'Earlier pairings of these birds',
            hint: past
                ? `Paired together ${past} ${past === 1 ? 'time' : 'times'} before`
                : 'Never paired together',
        },
    ];
});

const sampleChart = ref<InstanceType<typeof PedigreeChart> | null>(null);
const sampleFilename = computed(() =>
    pedigreeFilename(
        [props.sire?.ring_number, props.dam?.ring_number]
            .filter(Boolean)
            .join('-x-') || null,
        'sample',
    ),
);

// The fixed bar: save to the plan, and pair them (or open the pair if they are together now)
const activePairing = computed(
    () =>
        props.analysis?.pairings.find(
            (pairing) => pairing.status === 'active',
        ) ?? null,
);
const pairUrl = computed(() =>
    activePairing.value
        ? showPairing({ pairing: activePairing.value.id }).url
        : createPairing({
              query: {
                  sire_id: props.sire?.id ?? undefined,
                  dam_id: props.dam?.id ?? undefined,
              },
          }).url,
);

const planForm = useForm({ notes: props.plan?.notes ?? '' });
const planOpen = ref(false);

watch(
    () => props.plan,
    (plan) => {
        planForm.defaults({ notes: plan?.notes ?? '' });
        planForm.reset();
        planForm.clearErrors();
    },
);

const planErrors = computed(
    () =>
        planForm.errors.notes ||
        (planForm.errors as Record<string, string>).dam_id,
);

const saveToPlan = () => {
    if (!props.sire?.id || !props.dam?.id) return;
    planForm
        .transform((data) => ({
            ...data,
            sire_id: props.sire!.id,
            dam_id: props.dam!.id,
        }))
        .post(storePlan().url, {
            preserveScroll: true,
            onSuccess: () => success('Saved to your breeding plan'),
        });
};

const saveNote = () => {
    if (!props.plan) return;
    planForm.patch(updatePlan({ plannedPairing: props.plan.id }).url, {
        preserveScroll: true,
        onSuccess: () => {
            planOpen.value = false;
            success('Plan note saved');
        },
    });
};

const removePlan = () => {
    if (!props.plan) return;
    router.delete(destroyPlan({ plannedPairing: props.plan.id }).url, {
        preserveScroll: true,
        onSuccess: () => {
            planOpen.value = false;
            success('Removed from your breeding plan');
        },
    });
};
</script>

<template>
    <Head title="Pairing analysis" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-3 px-3 pt-4 md:px-4 md:pt-6"
            :class="tab === 'test' && analysis ? 'pb-28 md:pb-8' : 'pb-8'"
        >
            <div class="flex flex-col gap-3 px-1.5">
                <h1 class="text-[26px] leading-8 font-bold">
                    Pairing analysis
                </h1>
                <div
                    class="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
                    role="tablist"
                    aria-label="Pairing analysis"
                >
                    <button
                        v-for="option in [
                            { key: 'test' as Tab, label: 'Test a pair' },
                            {
                                key: 'plan' as Tab,
                                label: `Breeding plan${plans.length ? ` ${plans.length}` : ''}`,
                            },
                        ]"
                        :key="option.key"
                        type="button"
                        role="tab"
                        :aria-selected="tab === option.key"
                        class="h-10 rounded-[9px] text-sm transition-colors"
                        :class="
                            tab === option.key
                                ? 'bg-card font-bold text-foreground shadow-sm'
                                : 'font-semibold text-muted-foreground hover:text-foreground'
                        "
                        @click="tab = option.key"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <!-- BREEDING PLAN -->
            <BreedingPlan
                v-if="tab === 'plan'"
                :plans="plans"
                :current-sire="sire?.id ?? null"
                :current-dam="dam?.id ?? null"
            />

            <!-- TEST A PAIR -->
            <template v-else>
                <div class="flex items-stretch gap-1.5">
                    <template v-for="(slot, index) in slots" :key="slot.key">
                        <button
                            v-if="index"
                            type="button"
                            class="flex w-11 shrink-0 items-center justify-center rounded-xl border bg-card hover:bg-accent disabled:opacity-50"
                            :disabled="!sire && !dam"
                            aria-label="Swap sire and dam"
                            @click="swap"
                        >
                            <ArrowLeftRight
                                class="size-[18px]"
                                aria-hidden="true"
                            />
                        </button>
                        <button
                            type="button"
                            class="flex min-w-0 flex-1 flex-col gap-0.5 rounded-2xl border px-3 py-2.5 text-left transition-colors"
                            :class="[
                                slot.bird
                                    ? 'bg-card hover:bg-accent'
                                    : 'border-dashed hover:bg-accent',
                                picking === slot.key
                                    ? 'border-foreground ring-1 ring-foreground'
                                    : '',
                            ]"
                            :aria-expanded="picking === slot.key"
                            @click="pick(slot.key)"
                        >
                            <span
                                class="text-[10px] font-bold tracking-[0.06em] text-muted-foreground uppercase"
                                >{{ slot.label }}</span
                            >
                            <template v-if="slot.bird">
                                <b class="truncate text-[15px]">{{
                                    slot.bird.ring_number ||
                                    birdLabel(slot.bird)
                                }}</b>
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                    >{{ slot.bird.name || 'Unnamed' }}</span
                                >
                            </template>
                            <template v-else>
                                <b class="text-[15px] text-muted-foreground"
                                    >Pick a
                                    {{
                                        slot.key === 'sire' ? 'cock' : 'hen'
                                    }}</b
                                >
                                <span class="text-xs text-muted-foreground"
                                    >Tap to search</span
                                >
                            </template>
                        </button>
                    </template>
                </div>

                <div
                    v-if="picking"
                    class="flex flex-col gap-1.5 rounded-2xl border bg-card p-3"
                >
                    <div class="flex items-center justify-between">
                        <Label for="analysis-picker">
                            {{
                                picking === 'sire'
                                    ? 'Which cock?'
                                    : 'Which hen?'
                            }}
                        </Label>
                        <button
                            v-if="sire && dam"
                            type="button"
                            class="text-[13px] font-semibold text-muted-foreground hover:text-foreground"
                            @click="picking = null"
                        >
                            Cancel
                        </button>
                    </div>
                    <PigeonPicker
                        id="analysis-picker"
                        :key="picking"
                        :selected="null"
                        :gender="picking === 'sire' ? 'male' : 'female'"
                        in-loft
                        :placeholder="
                            picking === 'sire'
                                ? 'Ring number or name of a cock…'
                                : 'Ring number or name of a hen…'
                        "
                        @select="choose"
                    />
                </div>

                <p
                    v-if="genderWarning"
                    class="flex items-center gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-300"
                >
                    <AlertTriangle class="size-4 shrink-0" aria-hidden="true" />
                    {{ genderWarning }} The figures still show how related the
                    two birds are.
                </p>

                <div
                    v-if="!analysis"
                    class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
                >
                    <FlaskConical
                        class="size-10 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <p class="text-[15px] font-semibold">
                        Pick a cock and a hen
                    </p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        See how inbred their youngsters would be, the ancestors
                        they share, and how birds that already carry both have
                        done.
                    </p>
                </div>

                <template v-else-if="sire && dam && style">
                    <!-- Verdict -->
                    <section
                        aria-labelledby="verdict"
                        class="flex flex-col gap-3 rounded-2xl border bg-card p-4"
                    >
                        <div class="flex items-center gap-3">
                            <span
                                class="flex size-12 shrink-0 items-center justify-center rounded-[14px]"
                                :class="[style.track, style.text]"
                            >
                                <component
                                    :is="style.icon"
                                    class="size-6"
                                    aria-hidden="true"
                                />
                            </span>
                            <div class="flex min-w-0 flex-col">
                                <h2
                                    id="verdict"
                                    class="text-xl leading-6 font-bold"
                                >
                                    {{ analysis.assessment.label }}
                                </h2>
                                <span class="text-sm text-muted-foreground"
                                    >Youngsters' inbreeding (COI)
                                    <b class="text-foreground tabular-nums">{{
                                        percent(analysis.coi)
                                    }}</b></span
                                >
                            </div>
                        </div>
                        <p class="text-sm leading-5 text-muted-foreground">
                            {{ verdictText }}
                        </p>
                        <GoldenPairBadge
                            v-if="analysis.golden_pair.golden"
                            class="self-start"
                            :winners="analysis.golden_pair.winner_count"
                            :offspring="analysis.golden_pair.offspring"
                        />

                        <div
                            class="flex flex-col gap-1.5"
                            role="meter"
                            :aria-valuenow="
                                Number((analysis.coi * 100).toFixed(2))
                            "
                            aria-valuemin="0"
                            aria-valuemax="50"
                            :aria-label="`COI ${percent(analysis.coi)}, ${analysis.assessment.label}`"
                        >
                            <div class="relative flex h-2.5 gap-[3px]">
                                <span
                                    v-for="(band, index) in BANDS"
                                    :key="band.level"
                                    :class="[
                                        band.tone,
                                        index === 0 ? 'rounded-l-full' : '',
                                        index === BANDS.length - 1
                                            ? 'rounded-r-full'
                                            : '',
                                    ]"
                                    :style="{ flex: band.width }"
                                />
                                <span
                                    aria-hidden="true"
                                    class="absolute -top-1 h-[18px] w-1 -translate-x-1/2 rounded-sm bg-foreground"
                                    :style="{ left: `${markerLeft}%` }"
                                />
                            </div>
                            <div
                                class="flex text-[11px] text-muted-foreground"
                                aria-hidden="true"
                            >
                                <span
                                    v-for="band in BANDS"
                                    :key="band.level"
                                    class="text-center first:text-left last:text-right"
                                    :class="{
                                        'font-bold text-foreground':
                                            band.level ===
                                            analysis.assessment.level,
                                    }"
                                    :style="{ flex: band.width }"
                                    >{{ band.label }}</span
                                >
                            </div>
                        </div>

                        <dl class="grid grid-cols-2 gap-2">
                            <div
                                v-for="stat in stats"
                                :key="stat.label"
                                class="flex flex-col rounded-[10px] bg-muted px-2.5 py-2"
                            >
                                <dt
                                    class="order-2 text-xs text-muted-foreground"
                                >
                                    {{ stat.label }}
                                </dt>
                                <dd
                                    class="order-1 text-base font-bold tabular-nums"
                                >
                                    {{ stat.value }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <!-- The reasons -->
                    <div class="overflow-hidden rounded-2xl border bg-card">
                        <div
                            v-for="fold in folds"
                            :key="fold.key"
                            class="border-t first:border-t-0"
                        >
                            <button
                                type="button"
                                class="flex min-h-[54px] w-full items-center gap-2.5 px-3.5 py-2 text-left hover:bg-accent/50"
                                :aria-expanded="open === fold.key"
                                :aria-controls="`fold-${fold.key}`"
                                @click="toggle(fold.key)"
                            >
                                <span class="flex min-w-0 flex-1 flex-col">
                                    <span class="text-[15px] font-semibold">{{
                                        fold.title
                                    }}</span>
                                    <span
                                        class="truncate text-xs text-muted-foreground"
                                        >{{ fold.hint }}</span
                                    >
                                </span>
                                <ChevronDown
                                    class="size-[18px] shrink-0 text-muted-foreground transition-transform"
                                    :class="{
                                        'rotate-180': open === fold.key,
                                    }"
                                    aria-hidden="true"
                                />
                            </button>
                            <div
                                v-if="open === fold.key"
                                :id="`fold-${fold.key}`"
                                class="flex flex-col gap-2 px-3.5 pb-3.5"
                            >
                                <CommonAncestors
                                    v-if="fold.key === 'common'"
                                    bare
                                    :ancestors="analysis.common_ancestors"
                                />
                                <BloodShare
                                    v-else-if="fold.key === 'blood'"
                                    bare
                                    :ancestors="analysis.influential_ancestors"
                                />
                                <template v-else-if="fold.key === 'carry'">
                                    <SharedDescendants
                                        v-if="analysis.shared.total"
                                        :report="analysis.shared"
                                        :a-label="birdLabel(sire)"
                                        :b-label="birdLabel(dam)"
                                    />
                                    <p
                                        v-else
                                        class="text-sm text-muted-foreground"
                                    >
                                        Nothing in your loft combines these two
                                        birds yet.
                                    </p>
                                    <Link
                                        v-if="sire.id && dam.id"
                                        :href="
                                            lineageIndex({
                                                query: {
                                                    mode: 'pair',
                                                    a: sire.id,
                                                    b: dam.id,
                                                },
                                            }).url
                                        "
                                        class="self-start text-[13px] font-semibold hover:underline"
                                        >Open in Lineage →</Link
                                    >
                                </template>
                                <template v-else-if="fold.key === 'depth'">
                                    <PedigreeDepth
                                        bare
                                        :completeness="analysis.completeness"
                                    />
                                    <p
                                        class="flex items-start gap-2 text-xs text-muted-foreground"
                                    >
                                        <Info
                                            class="mt-0.5 size-3.5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        Worked out with Wright's method from the
                                        pedigrees recorded here, up to
                                        {{ generations }} generations. Unknown
                                        ancestors count as unrelated, so the
                                        true COI can only be the same or higher.
                                        Bought-in ancestors are matched by ring
                                        number.
                                    </p>
                                </template>
                                <template
                                    v-else-if="fold.key === 'chart' && sample"
                                >
                                    <p class="text-sm text-muted-foreground">
                                        The pedigree a youngster of
                                        {{ birdLabel(sire) }} ×
                                        {{ birdLabel(dam) }} would have.
                                        Ancestors that appear more than once are
                                        outlined in gold.
                                    </p>
                                    <div class="flex flex-wrap gap-2">
                                        <PedigreeExportActions
                                            :target="sampleChart?.paper"
                                            :filename="sampleFilename"
                                        />
                                    </div>
                                    <PedigreeViewer>
                                        <PedigreeChart
                                            ref="sampleChart"
                                            :tree="sample.tree"
                                            :meta="sample.meta"
                                            sample
                                            linkable
                                        />
                                    </PedigreeViewer>
                                </template>
                                <template v-else-if="fold.key === 'past'">
                                    <div
                                        v-if="analysis.pairings.length"
                                        class="overflow-hidden rounded-xl border"
                                    >
                                        <Link
                                            v-for="pairing in analysis.pairings"
                                            :key="pairing.id"
                                            :href="
                                                showPairing({
                                                    pairing: pairing.id,
                                                }).url
                                            "
                                            class="flex items-center justify-between gap-3 border-t px-3 py-2.5 first:border-t-0 hover:bg-accent"
                                        >
                                            <span class="font-semibold">{{
                                                pairing.pair_name ||
                                                `Pair #${pairing.id}`
                                            }}</span>
                                            <span
                                                class="text-[13px] text-muted-foreground"
                                            >
                                                {{
                                                    pairing.status === 'active'
                                                        ? 'Together now'
                                                        : 'Ended'
                                                }}<template
                                                    v-if="pairing.started_at"
                                                >
                                                    ·
                                                    {{
                                                        pairing.started_at.slice(
                                                            0,
                                                            4,
                                                        )
                                                    }}</template
                                                >
                                            </span>
                                        </Link>
                                    </div>
                                    <p
                                        v-else
                                        class="text-sm text-muted-foreground"
                                    >
                                        These two have not been paired yet.
                                    </p>
                                </template>
                            </div>
                        </div>
                    </div>

                    <p
                        v-if="plan?.notes"
                        class="px-1.5 text-[13px] whitespace-pre-line text-muted-foreground italic"
                    >
                        Plan note: {{ plan.notes }}
                    </p>
                    <InputError :message="planErrors" />

                    <!-- Save / pair -->
                    <div
                        class="fixed inset-x-0 bottom-[calc(4rem+env(safe-area-inset-bottom))] z-30 flex gap-2 border-t bg-background/95 p-3 backdrop-blur md:sticky md:bottom-4 md:rounded-2xl md:border md:bg-card md:shadow-lg"
                    >
                        <button
                            v-if="plan"
                            type="button"
                            class="flex h-[52px] flex-1 items-center justify-center gap-1.5 rounded-xl border bg-card text-[15px] font-semibold hover:bg-accent"
                            @click="planOpen = true"
                        >
                            <BookmarkCheck
                                class="size-4 text-gold"
                                aria-hidden="true"
                            />
                            In your plan
                        </button>
                        <button
                            v-else
                            type="button"
                            class="flex h-[52px] flex-1 items-center justify-center rounded-xl border bg-card text-[15px] font-semibold hover:bg-accent disabled:opacity-50"
                            :disabled="planForm.processing"
                            @click="saveToPlan"
                        >
                            Save to plan
                        </button>
                        <Link
                            :href="pairUrl"
                            class="flex h-[52px] flex-[1.2] items-center justify-center rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90"
                        >
                            {{ activePairing ? 'Open the pair' : 'Pair them' }}
                        </Link>
                    </div>
                </template>
            </template>
        </div>

        <!-- The plan note -->
        <Dialog v-model:open="planOpen">
            <DialogContent class="sm:max-w-md">
                <DialogTitle>In your breeding plan</DialogTitle>
                <DialogDescription>
                    {{ sire ? birdLabel(sire) : '' }} ×
                    {{ dam ? birdLabel(dam) : '' }}
                </DialogDescription>
                <form class="flex flex-col gap-3" @submit.prevent="saveNote">
                    <div class="flex flex-col gap-1.5">
                        <Label for="plan-notes">Note</Label>
                        <Textarea
                            id="plan-notes"
                            v-model="planForm.notes"
                            rows="3"
                            placeholder="e.g. pair after the derby; hoping for a cock"
                        />
                        <InputError :message="planForm.errors.notes" />
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="h-11 rounded-xl px-3 text-sm font-semibold text-destructive hover:bg-destructive/10"
                            @click="removePlan"
                        >
                            Remove from plan
                        </button>
                        <button
                            type="submit"
                            class="ml-auto h-11 rounded-xl bg-primary px-5 text-sm font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                            :disabled="planForm.processing || !planForm.isDirty"
                        >
                            Save note
                        </button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
