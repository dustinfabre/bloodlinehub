<script setup lang="ts">
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import BirdRow from '@/components/lineage/BirdRow.vue';
import { Button } from '@/components/ui/button';
import { birdLabel, generationShort, percent } from '@/lib/lineage';
import { index as lineageIndex } from '@/routes/lineage';
import { show as showPigeon } from '@/routes/pigeons';
import type { BirdSummary, Family } from '@/types/lineage';
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

// A bird's descendants, siblings and mates (Lineage, and the breeding report on a pedigree), one tab each.
// Birds link to their pages only when ids are sent (owner view).
const props = defineProps<{
    bird: BirdSummary;
    family: Family;
    // On a shared pedigree: no hints about how to add birds
    publicView?: boolean;
}>();

type Tab = 'descendants' | 'siblings' | 'mates';
type SiblingKind = 'full' | 'sire_side' | 'dam_side';

const PAGE = 30;

const descendantTotal = computed(() =>
    props.family.descendants.reduce(
        (sum, group) => sum + group.birds.length,
        0,
    ),
);

const siblingGroups = computed(() =>
    (
        [
            ['full', 'Full'],
            ['sire_side', 'Same sire'],
            ['dam_side', 'Same dam'],
        ] as [SiblingKind, string][]
    ).map(([key, label]) => ({
        key,
        label,
        birds: props.family.siblings[key],
    })),
);
const siblingTotal = computed(() =>
    siblingGroups.value.reduce((sum, group) => sum + group.birds.length, 0),
);

const tabs = computed(() => [
    {
        key: 'descendants' as Tab,
        label: 'Descendants',
        count: descendantTotal.value,
    },
    { key: 'siblings' as Tab, label: 'Siblings', count: siblingTotal.value },
    { key: 'mates' as Tab, label: 'Mates', count: props.family.mates.length },
]);

// Open on the first tab with something in it, and the first non-empty group of that tab
const tab = ref<Tab>('descendants');
const generation = ref(1);
const siblingKind = ref<SiblingKind>('full');
const limit = ref(PAGE);

const reset = () => {
    tab.value = tabs.value.find((t) => t.count)?.key ?? 'descendants';
    generation.value = props.family.descendants[0]?.generation ?? 1;
    siblingKind.value =
        siblingGroups.value.find((group) => group.birds.length)?.key ?? 'full';
    limit.value = PAGE;
};
reset();
watch(() => props.family, reset);
watch([tab, generation, siblingKind], () => (limit.value = PAGE));

const descendants = computed(
    () =>
        props.family.descendants.find(
            (group) => group.generation === generation.value,
        )?.birds ?? [],
);
const siblings = computed(
    () =>
        siblingGroups.value.find((group) => group.key === siblingKind.value)
            ?.birds ?? [],
);

const shown = computed(() =>
    tab.value === 'descendants'
        ? descendants.value.length
        : tab.value === 'siblings'
          ? siblings.value.length
          : props.family.mates.length,
);

const bloodWord = computed(() =>
    props.bird.gender === 'male'
        ? 'of his blood'
        : props.bird.gender === 'female'
          ? 'of her blood'
          : 'of its blood',
);

const year = (bird: BirdSummary) => bird.hatch_date?.slice(0, 4) ?? '';

const pill = (on: boolean) =>
    on
        ? 'border-primary bg-primary text-primary-foreground'
        : 'bg-card hover:bg-accent';
</script>

<template>
    <div class="flex flex-col gap-3">
        <div
            class="flex gap-5 overflow-x-auto border-b px-1"
            role="tablist"
            aria-label="Family"
        >
            <button
                v-for="t in tabs"
                :key="t.key"
                type="button"
                role="tab"
                :aria-selected="tab === t.key"
                class="-mb-px flex h-11 shrink-0 items-center gap-1.5 border-b-[3px] px-0.5 text-[15px] transition-colors"
                :class="
                    tab === t.key
                        ? 'border-foreground font-bold text-foreground'
                        : 'border-transparent font-semibold text-muted-foreground hover:text-foreground'
                "
                @click="tab = t.key"
            >
                {{ t.label }}
                <span class="text-xs font-semibold text-muted-foreground">{{
                    t.count
                }}</span>
            </button>
        </div>

        <!-- Generation / sibling chips -->
        <div
            v-if="tab === 'descendants' && family.descendants.length"
            class="flex gap-1.5 overflow-x-auto px-1"
        >
            <button
                v-for="group in family.descendants"
                :key="group.generation"
                type="button"
                class="flex h-8 shrink-0 items-center gap-1 rounded-full border px-3 text-[13px] font-semibold transition-colors"
                :class="pill(generation === group.generation)"
                :aria-pressed="generation === group.generation"
                :title="group.label"
                @click="generation = group.generation"
            >
                {{ generationShort(group.generation) }}
                {{ group.birds.length }}
            </button>
        </div>
        <div
            v-else-if="tab === 'siblings' && siblingTotal"
            class="flex gap-1.5 overflow-x-auto px-1"
        >
            <button
                v-for="group in siblingGroups"
                :key="group.key"
                type="button"
                class="flex h-8 shrink-0 items-center gap-1 rounded-full border px-3 text-[13px] font-semibold transition-colors"
                :class="pill(siblingKind === group.key)"
                :aria-pressed="siblingKind === group.key"
                @click="siblingKind = group.key"
            >
                {{ group.label }} {{ group.birds.length }}
            </button>
        </div>

        <!-- Descendants -->
        <template v-if="tab === 'descendants'">
            <div
                v-if="descendants.length"
                class="overflow-hidden rounded-2xl border bg-card [&>*+*]:border-t"
            >
                <BirdRow
                    v-for="row in descendants.slice(0, limit)"
                    :key="row.bird.key"
                    :bird="row.bird"
                >
                    <p v-if="row.other_parent">
                        ×
                        <Link
                            v-if="row.other_parent.id"
                            :href="
                                showPigeon({ pigeon: row.other_parent.id }).url
                            "
                            class="font-medium text-foreground hover:underline"
                        >
                            {{ birdLabel(row.other_parent) }}
                        </Link>
                        <span v-else>{{ birdLabel(row.other_parent) }}</span>
                    </p>
                    <p v-else-if="row.via.length">
                        via
                        <template
                            v-for="(via, index) in row.via"
                            :key="via.key"
                        >
                            <span v-if="index"> → </span>
                            <Link
                                v-if="via.id"
                                :href="showPigeon({ pigeon: via.id }).url"
                                class="font-medium text-foreground hover:underline"
                                >{{ birdLabel(via) }}</Link
                            >
                            <span v-else>{{ birdLabel(via) }}</span>
                        </template>
                    </p>
                    <template #aside>
                        <b
                            class="text-sm tabular-nums"
                            :title="`Expected share of ${birdLabel(bird)}'s genes`"
                            >{{ percent(row.share) }}</b
                        >
                        <span class="text-[11px] text-muted-foreground">{{
                            bloodWord
                        }}</span>
                    </template>
                </BirdRow>
            </div>
            <p
                v-else
                class="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                No offspring recorded.<template v-if="!publicView">
                    Link birds to this one as their sire or dam to build its
                    family.</template
                >
            </p>
        </template>

        <!-- Siblings -->
        <template v-else-if="tab === 'siblings'">
            <div
                v-if="siblings.length"
                class="overflow-hidden rounded-2xl border bg-card [&>*+*]:border-t"
            >
                <BirdRow
                    v-for="sibling in siblings.slice(0, limit)"
                    :key="sibling.key"
                    :bird="sibling"
                >
                    <template #aside>
                        <b class="text-sm">{{
                            siblingKind === 'full' ? 'Full' : 'Half'
                        }}</b>
                        <span class="text-[11px] text-muted-foreground">{{
                            year(sibling)
                        }}</span>
                    </template>
                </BirdRow>
            </div>
            <p
                v-else
                class="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                No brothers or sisters recorded. Birds count as siblings when
                they share a sire or dam, bought-in parents matched by ring
                number.
            </p>
        </template>

        <!-- Mates -->
        <template v-else>
            <div
                v-if="family.mates.length"
                class="overflow-hidden rounded-2xl border bg-card [&>*+*]:border-t"
            >
                <template
                    v-for="(mate, index) in family.mates.slice(0, limit)"
                    :key="mate.bird?.key ?? `unknown-${index}`"
                >
                    <BirdRow v-if="mate.bird" :bird="mate.bird">
                        <div class="flex flex-wrap items-center gap-2 pt-0.5">
                            <GoldenPairBadge
                                v-if="mate.golden"
                                :winners="mate.winners"
                                :offspring="mate.offspring"
                            />
                            <Link
                                v-if="mate.bird.id && bird.id"
                                :href="
                                    lineageIndex({
                                        query: {
                                            mode: 'pair',
                                            a: bird.id,
                                            b: mate.bird.id,
                                        },
                                    }).url
                                "
                                class="font-semibold text-foreground hover:underline"
                                >Their family →</Link
                            >
                        </div>
                        <template #aside>
                            <b class="text-sm tabular-nums">{{
                                mate.offspring
                            }}</b>
                            <span class="text-[11px] text-muted-foreground">{{
                                mate.proven
                                    ? `${mate.proven} proven`
                                    : mate.offspring === 1
                                      ? 'youngster'
                                      : 'youngsters'
                            }}</span>
                        </template>
                    </BirdRow>
                    <div v-else class="flex items-start gap-2.5 px-3 py-2.5">
                        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-sm font-semibold"
                                >Unknown mate</span
                            >
                            <span class="text-xs text-muted-foreground"
                                >Youngsters with no
                                {{ bird.gender === 'female' ? 'sire' : 'dam' }}
                                recorded</span
                            >
                        </div>
                        <div class="flex shrink-0 flex-col items-end gap-0.5">
                            <b class="text-sm tabular-nums">{{
                                mate.offspring
                            }}</b>
                            <span class="text-[11px] text-muted-foreground">{{
                                mate.offspring === 1
                                    ? 'youngster'
                                    : 'youngsters'
                            }}</span>
                        </div>
                    </div>
                </template>
            </div>
            <p
                v-else
                class="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground"
            >
                No youngsters recorded with any mate yet.
            </p>
        </template>

        <div v-if="shown > limit" class="text-center">
            <Button variant="outline" size="sm" @click="limit += PAGE"
                >Show more ({{ shown - limit }} left)</Button
            >
        </div>
    </div>
</template>
