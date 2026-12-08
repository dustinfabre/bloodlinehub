<script setup lang="ts">
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import { useToast } from '@/composables/useToast';
import { COI_LEVEL_STYLES } from '@/lib/coi';
import { birdLabel, percent, statusStyles } from '@/lib/lineage';
import { index as pairingAnalysisIndex } from '@/routes/pairing-analysis';
import { create as createPairing } from '@/routes/pairings';
import { destroy as destroyPlan } from '@/routes/planned-pairings';
import type { BirdSummary, PlannedPair } from '@/types/lineage';
import { Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ClipboardList, Trash2 } from 'lucide-vue-next';
import { ref } from 'vue';

// The breeding plan: pairs saved while testing, to decide on next season. Each opens back in the test, or goes
// straight to making the pair.
const props = defineProps<{
    plans: PlannedPair[];
    // The pair open on the page, marked in the list
    currentSire: number | null;
    currentDam: number | null;
}>();

const { success } = useToast();
const removing = ref<number | null>(null);

// Birds that can't breed this season
const UNAVAILABLE = ['deceased', 'missing'];

const warnings = (plan: PlannedPair) =>
    [
        ...([plan.sire, plan.dam] as BirdSummary[])
            .filter((bird) => bird.status && UNAVAILABLE.includes(bird.status))
            .map(
                (bird) =>
                    `${birdLabel(bird)} is ${statusStyles[bird.status!]?.label.toLowerCase() ?? bird.status}`,
            ),
        plan.sire_plans > 1
            ? `${birdLabel(plan.sire)} is in ${plan.sire_plans} plans`
            : null,
        plan.dam_plans > 1
            ? `${birdLabel(plan.dam)} is in ${plan.dam_plans} plans`
            : null,
    ].filter((warning): warning is string => warning !== null);

const isCurrent = (plan: PlannedPair) =>
    plan.sire.id === props.currentSire && plan.dam.id === props.currentDam;

const ring = (bird: BirdSummary) => bird.ring_number || birdLabel(bird);

const remove = (plan: PlannedPair) => {
    router.delete(destroyPlan({ plannedPairing: plan.id }).url, {
        preserveScroll: true,
        onStart: () => (removing.value = plan.id),
        onFinish: () => (removing.value = null),
        onSuccess: () => success('Removed from your breeding plan'),
    });
};
</script>

<template>
    <div
        v-if="!plans.length"
        class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
    >
        <ClipboardList
            class="size-10 text-muted-foreground/60"
            aria-hidden="true"
        />
        <p class="text-[15px] font-semibold">No pairs saved yet</p>
        <p class="max-w-sm text-sm text-muted-foreground">
            Test a pair and tap "Save to plan" to keep it for next season. COI
            and Golden Pair status update as your loft changes.
        </p>
    </div>

    <ul v-else class="overflow-hidden rounded-2xl border bg-card">
        <li
            v-for="plan in plans"
            :key="plan.id"
            class="flex flex-col gap-2 border-t px-3.5 py-3 first:border-t-0"
            :class="{ 'bg-accent/60': isCurrent(plan) }"
        >
            <Link
                :href="
                    pairingAnalysisIndex({
                        query: {
                            sire: plan.sire.id ?? undefined,
                            dam: plan.dam.id ?? undefined,
                        },
                    }).url
                "
                class="group flex flex-col gap-0.5"
            >
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <b class="text-[15px] group-hover:underline"
                        >{{ ring(plan.sire) }}
                        <span class="font-normal text-muted-foreground">×</span>
                        {{ ring(plan.dam) }}</b
                    >
                    <GoldenPairBadge
                        v-if="plan.golden"
                        :winners="plan.winner_count"
                    />
                </span>
                <span
                    v-if="plan.sire.name || plan.dam.name"
                    class="truncate text-xs text-muted-foreground"
                    >{{ plan.sire.name || 'Unnamed' }} ×
                    {{ plan.dam.name || 'Unnamed' }}</span
                >
                <span
                    class="flex items-center gap-1.5 text-[13px] font-semibold"
                    :class="COI_LEVEL_STYLES[plan.assessment.level].text"
                >
                    <component
                        :is="COI_LEVEL_STYLES[plan.assessment.level].icon"
                        class="size-3.5"
                        aria-hidden="true"
                    />
                    {{ plan.assessment.label }} · COI {{ percent(plan.coi) }}
                </span>
            </Link>
            <p
                v-if="plan.notes"
                class="text-[13px] whitespace-pre-line text-muted-foreground italic"
            >
                {{ plan.notes }}
            </p>
            <p
                v-for="warning in warnings(plan)"
                :key="warning"
                class="flex items-center gap-1.5 text-[13px] text-amber-700 dark:text-amber-300"
            >
                <AlertTriangle class="size-3.5 shrink-0" aria-hidden="true" />
                {{ warning }}
            </p>
            <div class="flex items-center gap-2">
                <Link
                    :href="
                        createPairing({
                            query: {
                                sire_id: plan.sire.id ?? undefined,
                                dam_id: plan.dam.id ?? undefined,
                            },
                        }).url
                    "
                    class="flex h-10 items-center rounded-[10px] bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                >
                    Pair them
                </Link>
                <span
                    v-if="isCurrent(plan)"
                    class="text-xs text-muted-foreground"
                    >On the test tab now</span
                >
                <button
                    type="button"
                    class="ml-auto flex size-10 items-center justify-center rounded-[10px] text-muted-foreground hover:bg-accent hover:text-destructive disabled:opacity-50"
                    :disabled="removing === plan.id"
                    :aria-label="`Remove ${birdLabel(plan.sire)} × ${birdLabel(plan.dam)} from the plan`"
                    @click="remove(plan)"
                >
                    <Trash2 class="size-4" aria-hidden="true" />
                </button>
            </div>
        </li>
    </ul>
</template>
