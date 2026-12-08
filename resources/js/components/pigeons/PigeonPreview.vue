<script setup lang="ts">
// The bird picked in the desktop pigeons list, beside the list: who it is, its parents and notes, and the way on
import MeritBadge from '@/components/MeritBadge.vue';
import PigeonStatusMenu from '@/components/PigeonStatusMenu.vue';
import { byImportance } from '@/lib/merits';
import { formatDay } from '@/lib/races';
import { index as lineageIndex } from '@/routes/lineage';
import { index as pairingAnalysisIndex } from '@/routes/pairing-analysis';
import {
    edit as pigeonEdit,
    pedigree as pigeonPedigree,
    show as pigeonShow,
} from '@/routes/pigeons';
import {
    pigeonLabel,
    sexLabel,
    type ListParent,
    type ListPigeon,
} from '@/types/pigeons';
import { Link } from '@inertiajs/vue3';
import { Bird, ChevronRight } from 'lucide-vue-next';
import { computed } from 'vue';

const props = defineProps<{ pigeon: ListPigeon }>();

const label = computed(() => pigeonLabel(props.pigeon));

const subtitle = computed(() =>
    [
        sexLabel(props.pigeon.gender),
        [props.pigeon.bloodline, props.pigeon.color]
            .filter(Boolean)
            .join(' • '),
        props.pigeon.hatch_date
            ? `hatched ${formatDay(props.pigeon.hatch_date)}`
            : null,
    ]
        .filter(Boolean)
        .join(' · '),
);

const pairingAnalysisUrl = computed(() => {
    if (props.pigeon.gender === 'male')
        return pairingAnalysisIndex({ query: { sire: props.pigeon.id } }).url;
    if (props.pigeon.gender === 'female')
        return pairingAnalysisIndex({ query: { dam: props.pigeon.id } }).url;
    return null;
});

const parentLabel = (parent: ListParent | null) =>
    parent ? parent.ring_number || parent.name || '—' : 'Not recorded';

const details = computed(
    () =>
        [
            {
                key: 'Section',
                value: props.pigeon.location?.name ?? 'No section',
            },
            {
                key: 'Sire',
                value: parentLabel(props.pigeon.sire),
                parent: props.pigeon.sire,
            },
            {
                key: 'Dam',
                value: parentLabel(props.pigeon.dam),
                parent: props.pigeon.dam,
            },
            {
                key: 'Bred by',
                value: props.pigeon.bred_in_loft
                    ? 'Your loft'
                    : props.pigeon.bred_by || '—',
            },
            {
                key: 'Personal number',
                value: props.pigeon.personal_number || '—',
            },
        ] as { key: string; value: string; parent?: ListParent | null }[],
);
</script>

<template>
    <article class="flex flex-col gap-4">
        <div class="flex flex-wrap items-start gap-4">
            <div
                class="flex size-28 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-secondary"
            >
                <img
                    v-if="pigeon.photo_url"
                    :src="pigeon.photo_url"
                    :alt="label"
                    class="size-full object-cover"
                />
                <Bird
                    v-else
                    class="size-11 text-muted-foreground/60"
                    aria-hidden="true"
                />
            </div>
            <div class="flex min-w-60 flex-1 flex-col gap-1.5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-2xl leading-8 font-bold">
                        {{ pigeon.name || 'Unnamed' }}
                    </h2>
                    <PigeonStatusMenu :pigeon="pigeon" :label="label" />
                </div>
                <p
                    v-if="pigeon.ring_number || pigeon.personal_number"
                    class="text-xl font-semibold tracking-wide tabular-nums"
                >
                    {{ pigeon.ring_number || pigeon.personal_number }}
                </p>
                <p v-if="subtitle" class="text-sm text-muted-foreground">
                    {{ subtitle }}
                </p>
                <div
                    v-if="pigeon.merits.length"
                    class="flex flex-wrap gap-1 pt-1"
                >
                    <MeritBadge
                        v-for="(merit, index) in byImportance(pigeon.merits)"
                        :key="`${merit.type}-${index}`"
                        :merit="merit"
                    />
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <Link
                :href="pigeonShow(pigeon.id).url"
                class="flex h-10 items-center gap-1 rounded-lg bg-primary px-3.5 text-sm font-bold text-primary-foreground hover:bg-primary/90"
            >
                Open profile
                <ChevronRight class="size-4" aria-hidden="true" />
            </Link>
            <Link
                :href="pigeonEdit(pigeon.id).url"
                class="flex h-10 items-center rounded-lg border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >Edit</Link
            >
            <Link
                :href="pigeonPedigree(pigeon.id).url"
                class="flex h-10 items-center rounded-lg border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >Pedigree</Link
            >
            <Link
                :href="lineageIndex({ query: { pigeon: pigeon.id } }).url"
                class="flex h-10 items-center rounded-lg border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >Family</Link
            >
            <Link
                v-if="pairingAnalysisUrl"
                :href="pairingAnalysisUrl"
                class="flex h-10 items-center rounded-lg border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >Test a pair</Link
            >
        </div>

        <div class="grid gap-3.5 2xl:grid-cols-2">
            <section class="rounded-2xl border bg-card px-4 py-3">
                <h3 class="mb-1 text-[15px] font-bold">Details</h3>
                <dl>
                    <div
                        v-for="(detail, index) in details"
                        :key="detail.key"
                        class="flex justify-between gap-3 py-1.5 text-sm"
                        :class="{ 'border-t': index > 0 }"
                    >
                        <dt class="text-muted-foreground">{{ detail.key }}</dt>
                        <dd class="text-right font-semibold">
                            <Link
                                v-if="detail.parent?.id"
                                :href="pigeonShow(detail.parent.id).url"
                                class="hover:underline"
                                >{{ detail.value }}</Link
                            >
                            <template v-else>{{ detail.value }}</template>
                        </dd>
                    </div>
                </dl>
            </section>

            <section
                class="flex flex-col gap-2 rounded-2xl border bg-card px-4 py-3"
            >
                <h3 class="text-[15px] font-bold">Notes</h3>
                <div>
                    <p
                        class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        On the pedigree
                    </p>
                    <p class="text-sm whitespace-pre-wrap">
                        {{ pigeon.remarks || 'No remarks yet.' }}
                    </p>
                </div>
                <div class="rounded-lg bg-muted p-2.5">
                    <p
                        class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                    >
                        Private
                    </p>
                    <p class="text-sm whitespace-pre-wrap italic">
                        {{ pigeon.notes || 'No private notes.' }}
                    </p>
                </div>
            </section>
        </div>
    </article>
</template>
