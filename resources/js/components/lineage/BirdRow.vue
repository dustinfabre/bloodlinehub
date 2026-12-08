<script setup lang="ts">
import MeritBadge from '@/components/MeritBadge.vue';
import {
    birdTitle,
    genderName,
    raceRecordText,
    statusStyles,
} from '@/lib/lineage';
import { show as showPigeon } from '@/routes/pigeons';
import type { BirdSummary } from '@/types/lineage';
import { Link } from '@inertiajs/vue3';
import { Flag } from 'lucide-vue-next';
import { computed } from 'vue';

// One bird in a lineage list, in the standard result format: "name - ring" with its sex, then bloodline • color.
// The default slot adds lines underneath (its mate, the line it descends by); the aside slot is the value on the
// right ("50%" / "of his blood"). Loft birds link to their page from the whole row.
const props = defineProps<{ bird: BirdSummary }>();

const details = computed(() =>
    [
        [props.bird.bloodline, props.bird.color].filter(Boolean).join(' • '),
        props.bird.hatch_date ? props.bird.hatch_date.slice(0, 4) : null,
    ]
        .filter(Boolean)
        .join(' · '),
);

const record = computed(() => raceRecordText(props.bird.results));

// Racing and stock are the everyday statuses; only the others are worth a chip in a family list
const status = computed(() =>
    props.bird.status && !['racing', 'stock'].includes(props.bird.status)
        ? statusStyles[props.bird.status]
        : null,
);
</script>

<template>
    <div class="relative flex items-start gap-2.5 px-3 py-2.5">
        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
            <div class="flex min-w-0 items-center gap-1.5">
                <Link
                    v-if="bird.id"
                    :href="showPigeon({ pigeon: bird.id }).url"
                    class="truncate text-sm font-semibold after:absolute after:inset-0 hover:underline"
                >
                    {{ birdTitle(bird) }}
                </Link>
                <span v-else class="truncate text-sm font-semibold">{{
                    birdTitle(bird)
                }}</span>
                <span
                    v-if="genderName(bird.gender)"
                    class="shrink-0 rounded-[5px] bg-muted px-1.5 py-px text-[11px] font-semibold text-muted-foreground"
                    >{{ genderName(bird.gender) }}</span
                >
                <span
                    v-if="bird.external"
                    class="shrink-0 rounded-[5px] border px-1.5 py-px text-[11px] font-semibold text-muted-foreground"
                    >Not in loft</span
                >
                <span
                    v-if="status"
                    class="shrink-0 rounded-[5px] px-1.5 py-px text-[11px] font-semibold"
                    :class="status.className"
                    >{{ status.label }}</span
                >
            </div>
            <p v-if="details" class="truncate text-xs text-muted-foreground">
                {{ details }}
            </p>
            <p
                v-if="record"
                class="flex items-center gap-1 text-xs text-muted-foreground"
            >
                <Flag class="size-3 shrink-0" aria-hidden="true" />
                {{ record }}
            </p>
            <!-- Above the row link, so its own links and merit titles work -->
            <div
                v-if="bird.merits.length"
                class="relative z-[1] flex flex-wrap gap-1 pt-0.5"
            >
                <MeritBadge
                    v-for="(merit, index) in bird.merits"
                    :key="`${merit.type}-${index}`"
                    :merit="merit"
                />
            </div>
            <div
                v-if="$slots.default"
                class="relative z-[1] text-xs text-muted-foreground"
            >
                <slot />
            </div>
        </div>
        <div
            v-if="$slots.aside"
            class="flex shrink-0 flex-col items-end gap-0.5 text-right"
        >
            <slot name="aside" />
        </div>
    </div>
</template>
