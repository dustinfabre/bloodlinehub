<script setup lang="ts">
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import FamilyReport from '@/components/lineage/FamilyReport.vue';
import PigeonPicker from '@/components/lineage/PigeonPicker.vue';
import SharedDescendants from '@/components/lineage/SharedDescendants.vue';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import { birdLabel, genderName, isProven } from '@/lib/lineage';
import { index as lineageIndex } from '@/routes/lineage';
import { index as pairingAnalysisIndex } from '@/routes/pairing-analysis';
import { pedigree as pedigreeRoute } from '@/routes/pigeons';
import { type BreadcrumbItem } from '@/types';
import type {
    BirdSummary,
    Family,
    PickerPigeon,
    SharedReport,
} from '@/types/lineage';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowUpDown, FlaskConical, GitFork, Network } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps<{
    mode: 'bird' | 'pair';
    generations: number;
    bird: BirdSummary | null;
    family: Family | null;
    a: BirdSummary | null;
    b: BirdSummary | null;
    shared: SharedReport | null;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Lineage', href: lineageIndex().url },
];

const visit = (params: Record<string, string | number | undefined>) =>
    router.get(lineageIndex().url, params, { preserveScroll: true });

const isSexed = (bird: BirdSummary | null) =>
    bird?.gender === 'male' || bird?.gender === 'female';

const pairingAnalysisLink = (bird: BirdSummary, mate?: BirdSummary | null) => {
    const birds = [bird, mate].filter((b): b is BirdSummary => !!b?.id);
    const sire = birds.find((b) => b.gender === 'male');
    const dam = birds.find((b) => b.gender === 'female');
    return pairingAnalysisIndex({ query: { sire: sire?.id, dam: dam?.id } })
        .url;
};

// One bird: the chosen bird shows as a card; "Change" swaps it for the search
const changing = ref(false);
watch(
    () => props.bird?.key,
    () => (changing.value = false),
);

const startChange = async () => {
    changing.value = true;
    await nextTick();
    document.getElementById('lineage-bird')?.focus();
};

const selectBird = (pigeon: PickerPigeon) => visit({ pigeon: pigeon.id });

// The chosen bird in the standard result format, its parents from the family report
const birdCard = computed<PigeonSearchItem | null>(() =>
    props.bird
        ? {
              id: props.bird.id ?? 0,
              name: props.bird.name,
              ring_number: props.bird.ring_number,
              personal_number: props.bird.personal_number,
              color: props.bird.color,
              bloodline: props.bird.bloodline,
              sire: props.family?.sire ?? null,
              dam: props.family?.dam ?? null,
          }
        : null,
);

const glance = computed(() => {
    const family = props.family;
    if (!family) return null;
    const count = (generation: number) =>
        family.descendants.find((group) => group.generation === generation)
            ?.birds.length ?? 0;
    return {
        children: count(1),
        grandchildren: count(2),
        proven: family.descendants.reduce(
            (sum, group) =>
                sum + group.birds.filter((row) => isProven(row.bird)).length,
            0,
        ),
    };
});

const parents = computed(() =>
    props.family
        ? [
              { label: 'Sire', bird: props.family.sire },
              { label: 'Dam', bird: props.family.dam },
          ]
        : [],
);

const parentText = (parent: BirdSummary) =>
    [parent.ring_number, parent.name].filter(Boolean).join(' ') ||
    birdLabel(parent);

// Two birds
const selectA = (pigeon: PickerPigeon) =>
    visit({ mode: 'pair', a: pigeon.id, b: props.b?.id ?? undefined });
const selectB = (pigeon: PickerPigeon) =>
    visit({ mode: 'pair', a: props.a?.id ?? undefined, b: pigeon.id });
const swap = () =>
    visit({
        mode: 'pair',
        a: props.b?.id ?? undefined,
        b: props.a?.id ?? undefined,
    });

const canAnalyzePair = computed(
    () =>
        isSexed(props.a) &&
        isSexed(props.b) &&
        props.a?.gender !== props.b?.gender,
);
</script>

<template>
    <Head title="Lineage" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-3 px-3 pt-4 pb-8 md:px-4 md:pt-6"
        >
            <div class="flex flex-col gap-3 px-1.5">
                <h1 class="text-[26px] leading-8 font-bold">Lineage</h1>
                <div
                    class="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
                    role="tablist"
                    aria-label="Lineage mode"
                >
                    <Link
                        :href="lineageIndex().url"
                        role="tab"
                        :aria-selected="mode === 'bird'"
                        class="flex h-10 items-center justify-center rounded-[9px] text-sm transition-colors"
                        :class="
                            mode === 'bird'
                                ? 'bg-card font-bold text-foreground shadow-sm'
                                : 'font-semibold text-muted-foreground hover:text-foreground'
                        "
                    >
                        One bird
                    </Link>
                    <Link
                        :href="
                            lineageIndex({
                                query: {
                                    mode: 'pair',
                                    a: bird?.id ?? undefined,
                                },
                            }).url
                        "
                        role="tab"
                        :aria-selected="mode === 'pair'"
                        class="flex h-10 items-center justify-center rounded-[9px] text-sm transition-colors"
                        :class="
                            mode === 'pair'
                                ? 'bg-card font-bold text-foreground shadow-sm'
                                : 'font-semibold text-muted-foreground hover:text-foreground'
                        "
                    >
                        Two birds
                    </Link>
                </div>
            </div>

            <!-- ONE BIRD -->
            <template v-if="mode === 'bird'">
                <button
                    v-if="bird && birdCard && !changing"
                    type="button"
                    class="flex items-start gap-2.5 rounded-2xl border bg-card p-3 text-left hover:bg-accent"
                    @click="startChange"
                >
                    <PigeonSearchResult :pigeon="birdCard" class="flex-1">
                        <template #aside>
                            <span
                                v-if="genderName(bird.gender)"
                                class="shrink-0 rounded-[5px] bg-muted px-1.5 py-px text-[11px] font-semibold text-muted-foreground"
                                >{{ genderName(bird.gender) }}</span
                            >
                        </template>
                    </PigeonSearchResult>
                    <span
                        class="text-[13px] font-semibold text-muted-foreground"
                        >Change</span
                    >
                </button>
                <div
                    v-else
                    class="flex flex-col gap-1.5 rounded-2xl border bg-card p-3"
                >
                    <div class="flex items-center justify-between">
                        <Label for="lineage-bird">Which bird?</Label>
                        <button
                            v-if="bird"
                            type="button"
                            class="text-[13px] font-semibold text-muted-foreground hover:text-foreground"
                            @click="changing = false"
                        >
                            Cancel
                        </button>
                    </div>
                    <PigeonPicker
                        id="lineage-bird"
                        :selected="null"
                        placeholder="Ring number or name…"
                        @select="selectBird"
                        @clear="visit({})"
                    />
                </div>

                <div
                    v-if="!bird"
                    class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
                >
                    <GitFork
                        class="size-10 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <p class="text-[15px] font-semibold">Pick a bird</p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        See its children down to {{ generations }} generations,
                        its brothers and sisters, and every mate it bred with.
                    </p>
                </div>

                <template v-else-if="family && glance">
                    <!-- Family at a glance -->
                    <section
                        aria-label="Family at a glance"
                        class="flex flex-col gap-2.5 rounded-2xl bg-navy p-3.5 text-white"
                    >
                        <div class="grid grid-cols-2 gap-2">
                            <template
                                v-for="parent in parents"
                                :key="parent.label"
                            >
                                <Link
                                    v-if="parent.bird?.id"
                                    :href="
                                        lineageIndex({
                                            query: { pigeon: parent.bird.id },
                                        }).url
                                    "
                                    class="flex min-w-0 flex-col rounded-[10px] bg-white/10 px-2.5 py-2 hover:bg-white/15"
                                >
                                    <span
                                        class="text-[10px] font-bold tracking-[0.06em] text-white/60 uppercase"
                                        >{{ parent.label }}</span
                                    >
                                    <b class="truncate text-[13px]">{{
                                        parentText(parent.bird)
                                    }}</b>
                                </Link>
                                <div
                                    v-else
                                    class="flex min-w-0 flex-col rounded-[10px] bg-white/10 px-2.5 py-2"
                                >
                                    <span
                                        class="text-[10px] font-bold tracking-[0.06em] text-white/60 uppercase"
                                        >{{ parent.label }}</span
                                    >
                                    <b
                                        class="truncate text-[13px]"
                                        :class="{
                                            'text-white/50': !parent.bird,
                                        }"
                                        >{{
                                            parent.bird
                                                ? parentText(parent.bird)
                                                : 'Not recorded'
                                        }}</b
                                    >
                                </div>
                            </template>
                        </div>
                        <div
                            class="max-w-full self-center truncate rounded-[10px] bg-gold px-4 py-2 text-sm font-bold text-navy"
                        >
                            {{
                                [bird.name, bird.ring_number]
                                    .filter(Boolean)
                                    .join(' · ') || birdLabel(bird)
                            }}
                        </div>
                        <div class="grid grid-cols-3 gap-1.5 text-center">
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7">{{
                                    glance.children
                                }}</b>
                                <span class="text-[11px] text-white/70">{{
                                    glance.children === 1 ? 'child' : 'children'
                                }}</span>
                            </span>
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7">{{
                                    glance.grandchildren
                                }}</b>
                                <span class="text-[11px] text-white/70">{{
                                    glance.grandchildren === 1
                                        ? 'grandchild'
                                        : 'grandchildren'
                                }}</span>
                            </span>
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7 text-gold">{{
                                    glance.proven
                                }}</b>
                                <span
                                    class="text-[11px] text-white/70"
                                    title="Descendants with a merit or a top-10 result"
                                    >proven</span
                                >
                            </span>
                        </div>
                    </section>

                    <div class="flex gap-2">
                        <Link
                            v-if="bird.id"
                            :href="pedigreeRoute({ pigeon: bird.id }).url"
                            class="flex h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                        >
                            <Network class="size-4" aria-hidden="true" />
                            Pedigree
                        </Link>
                        <Link
                            v-if="isSexed(bird)"
                            :href="pairingAnalysisLink(bird)"
                            class="flex h-11 flex-1 items-center justify-center gap-1.5 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                        >
                            <FlaskConical class="size-4" aria-hidden="true" />
                            Test a pair
                        </Link>
                    </div>

                    <FamilyReport class="pt-1" :bird="bird" :family="family" />
                </template>
            </template>

            <!-- TWO BIRDS -->
            <template v-else>
                <div class="flex flex-col gap-2 rounded-2xl border bg-card p-3">
                    <div class="flex flex-col gap-1.5">
                        <Label for="lineage-a">First bird</Label>
                        <PigeonPicker
                            id="lineage-a"
                            :selected="a"
                            @select="selectA"
                            @clear="
                                visit({
                                    mode: 'pair',
                                    b: b?.id ?? undefined,
                                })
                            "
                        />
                    </div>
                    <button
                        type="button"
                        class="flex h-8 items-center gap-1.5 self-center rounded-full px-3 text-[13px] font-semibold text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-50"
                        :disabled="!a && !b"
                        @click="swap"
                    >
                        <ArrowUpDown class="size-3.5" aria-hidden="true" />
                        Swap
                    </button>
                    <div class="flex flex-col gap-1.5">
                        <Label for="lineage-b">Second bird</Label>
                        <PigeonPicker
                            id="lineage-b"
                            :selected="b"
                            @select="selectB"
                            @clear="
                                visit({
                                    mode: 'pair',
                                    a: a?.id ?? undefined,
                                })
                            "
                        />
                    </div>
                </div>

                <div
                    v-if="!a || !b"
                    class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
                >
                    <GitFork
                        class="size-10 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <p class="text-[15px] font-semibold">Pick two birds</p>
                    <p class="max-w-sm text-sm text-muted-foreground">
                        See every bird that carries both: the youngsters of a
                        pair, their grandchildren, or birds where two lines were
                        crossed.
                    </p>
                </div>
                <div
                    v-else-if="a.key === b.key"
                    class="rounded-2xl border border-dashed p-10 text-center text-sm text-muted-foreground"
                >
                    Pick two different birds.
                </div>

                <template v-else-if="shared">
                    <section
                        aria-label="Bred from both"
                        class="flex flex-col gap-2.5 rounded-2xl bg-navy p-3.5 text-white"
                    >
                        <p class="text-sm font-semibold">
                            Bred from {{ birdLabel(a) }} and {{ birdLabel(b) }}
                        </p>
                        <div class="grid grid-cols-3 gap-1.5 text-center">
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7">{{
                                    shared.total
                                }}</b>
                                <span class="text-[11px] text-white/70">{{
                                    shared.total === 1
                                        ? 'carries both'
                                        : 'carry both'
                                }}</span>
                            </span>
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7">{{
                                    shared.direct
                                }}</b>
                                <span class="text-[11px] text-white/70"
                                    >their youngsters</span
                                >
                            </span>
                            <span class="flex flex-col">
                                <b class="text-[22px] leading-7 text-gold">{{
                                    shared.proven
                                }}</b>
                                <span class="text-[11px] text-white/70"
                                    >proven</span
                                >
                            </span>
                        </div>
                    </section>

                    <Link
                        v-if="canAnalyzePair"
                        :href="pairingAnalysisLink(a, b)"
                        class="flex h-11 items-center justify-center gap-1.5 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                    >
                        <FlaskConical class="size-4" aria-hidden="true" />
                        Test this pair
                    </Link>

                    <p class="px-1.5 text-xs text-muted-foreground">
                        Percentages are the expected share of each bird's blood.
                    </p>
                    <SharedDescendants
                        :report="shared"
                        :a-label="birdLabel(a)"
                        :b-label="birdLabel(b)"
                        empty-text="No bird in your loft descends from both of these birds yet."
                    />
                </template>
            </template>
        </div>
    </AppLayout>
</template>
