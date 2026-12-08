<script setup lang="ts">
import MeritBadge from '@/components/MeritBadge.vue';
import { MAX_DEPTH, relationName } from '@/lib/pedigree';
import { show as showPigeon } from '@/routes/pigeons';
import type { PedigreeNode } from '@/types/pedigree';
import { Link } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { computed, ref } from 'vue';

// The pedigree on a phone: one bird in focus with its parents and grandparents under it. Tapping a parent walks
// up the line; the crumbs walk back down. The full chart stays one tap away.
const props = defineProps<{
    tree: PedigreeNode;
    // Name of the bird the pedigree is of, for the first crumb
    rootLabel: string;
    // Where missing ancestors are filled in (owner only)
    addHref?: string;
    // Loft birds link to their pages (owner only)
    linkable?: boolean;
}>();

const GENERATIONS = MAX_DEPTH + 1;

// Where the walk is: "" is the bird, "S" its sire, "SD" the sire's dam...
const path = ref('');

const nodeAt = (at: string): PedigreeNode | null => {
    let node: PedigreeNode | null = props.tree;
    for (const step of at) {
        node = (step === 'S' ? node?.sire : node?.dam) ?? null;
        if (!node) return null;
    }
    return node;
};

const role = (at: string) =>
    !at
        ? 'The bird'
        : at.length >= 2
          ? `${relationName(at)} · ${at}`
          : relationName(at);

const ring = (node: PedigreeNode) => node.ring_number || node.name || '—';

const focus = computed(() => nodeAt(path.value) ?? props.tree);

const columns = computed(() =>
    (['S', 'D'] as const).map((step) => {
        const at = path.value + step;
        const node = nodeAt(at);
        const deeper = at.length < MAX_DEPTH;
        return {
            at,
            node,
            label: step === 'S' ? 'Sire' : 'Dam',
            // Its own parents are on the chart, so walking up to it shows something
            canWalk: deeper,
            grandparents: deeper
                ? (['S', 'D'] as const).map((upper) => ({
                      at: at + upper,
                      node: nodeAt(at + upper),
                      label: `${upper === 'S' ? 'Sire' : 'Dam'} of ${step === 'S' ? 'sire' : 'dam'}`,
                      canWalk: (at + upper).length < MAX_DEPTH,
                  }))
                : [],
        };
    }),
);

const crumbs = computed(() => [
    { at: '', label: props.rootLabel },
    ...[...path.value].map((step, index) => {
        const at = path.value.slice(0, index + 1);
        const node = nodeAt(at);
        return { at, label: `${step} ${node ? ring(node) : '?'}` };
    }),
]);

const shownTo = computed(() => Math.min(path.value.length + 3, GENERATIONS));

const walk = (at: string) => {
    path.value = at;
};
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <nav
            v-if="path"
            aria-label="Where you are in the pedigree"
            class="flex flex-wrap items-center gap-1"
        >
            <button
                v-for="crumb in crumbs"
                :key="crumb.at"
                type="button"
                class="h-[34px] max-w-full truncate rounded-lg border px-2.5 text-[13px] font-semibold"
                :class="
                    crumb.at === path
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card hover:bg-accent'
                "
                :aria-current="crumb.at === path ? 'step' : undefined"
                @click="walk(crumb.at)"
            >
                {{ crumb.label }}
            </button>
        </nav>

        <!-- The bird in focus -->
        <section
            aria-label="Bird in focus"
            class="flex flex-col gap-1 rounded-2xl bg-navy px-4 py-3.5 text-white"
        >
            <span
                class="text-[11px] font-bold tracking-[0.06em] text-gold uppercase"
                >{{ role(path) }}</span
            >
            <span class="text-[22px] leading-7 font-bold tabular-nums">{{
                ring(focus)
            }}</span>
            <span class="text-[15px] font-semibold"
                >{{ focus.name || 'Unnamed'
                }}<template v-if="focus.color">
                    · {{ focus.color }}</template
                ></span
            >
            <span class="text-[13px] text-white/75 italic">{{
                focus.remarks || 'No remarks'
            }}</span>
            <div v-if="focus.merits.length" class="flex flex-wrap gap-1 pt-1">
                <MeritBadge
                    v-for="(merit, index) in focus.merits"
                    :key="`${merit.type}-${index}`"
                    :merit="merit"
                />
            </div>
            <Link
                v-if="linkable && path && focus.id"
                :href="showPigeon({ pigeon: focus.id }).url"
                class="flex items-center gap-0.5 self-start pt-1 text-[13px] font-semibold text-gold hover:underline"
            >
                Open its page
                <ChevronRight class="size-3.5" aria-hidden="true" />
            </Link>
        </section>

        <!-- Its parents, each with their parents underneath -->
        <div class="grid grid-cols-2 gap-2">
            <div
                v-for="column in columns"
                :key="column.at"
                class="flex min-w-0 flex-col gap-1.5"
            >
                <component
                    :is="column.canWalk ? 'button' : 'div'"
                    v-if="column.node"
                    :type="column.canWalk ? 'button' : undefined"
                    class="flex min-h-32 flex-col gap-[3px] rounded-[14px] border bg-card px-3 py-2.5 text-left"
                    :class="{ 'hover:bg-accent': column.canWalk }"
                    :aria-label="
                        column.canWalk
                            ? `Go up to ${ring(column.node)}`
                            : undefined
                    "
                    @click="column.canWalk && walk(column.at)"
                >
                    <span
                        class="text-[11px] font-bold tracking-[0.06em] text-muted-foreground uppercase"
                        >{{ column.label }}</span
                    >
                    <span class="truncate text-base font-bold tabular-nums">{{
                        ring(column.node)
                    }}</span>
                    <span class="truncate text-[13px] font-semibold">{{
                        column.node.name || 'Unnamed'
                    }}</span>
                    <span
                        v-if="column.node.color"
                        class="truncate text-xs text-muted-foreground"
                        >{{ column.node.color }}</span
                    >
                    <span
                        v-if="column.node.remarks"
                        class="line-clamp-2 text-xs text-muted-foreground italic"
                        >{{ column.node.remarks }}</span
                    >
                    <span
                        class="mt-auto pt-1 text-xs font-bold"
                        :class="
                            column.canWalk
                                ? 'text-amber-700 dark:text-gold'
                                : 'text-muted-foreground'
                        "
                        >{{
                            column.canWalk ? 'Go up ›' : 'Oldest generation'
                        }}</span
                    >
                </component>
                <component
                    :is="addHref ? Link : 'div'"
                    v-else
                    :href="addHref"
                    class="flex min-h-32 items-center justify-center rounded-[14px] border-2 border-dashed text-[13px] font-semibold text-muted-foreground"
                    :class="{ 'hover:bg-accent': addHref }"
                >
                    {{ column.label }} · {{ addHref ? 'add' : 'not recorded' }}
                </component>

                <template v-for="upper in column.grandparents" :key="upper.at">
                    <component
                        :is="upper.node && upper.canWalk ? 'button' : 'div'"
                        :type="
                            upper.node && upper.canWalk ? 'button' : undefined
                        "
                        class="flex min-h-[58px] flex-col gap-px rounded-[10px] border px-2.5 py-[7px] text-left"
                        :class="
                            upper.node
                                ? [
                                      'bg-card',
                                      upper.canWalk ? 'hover:bg-accent' : '',
                                  ]
                                : 'border-dashed'
                        "
                        @click="upper.node && upper.canWalk && walk(upper.at)"
                    >
                        <span
                            class="text-[10px] font-bold tracking-[0.06em] text-muted-foreground uppercase"
                            >{{ upper.label }}</span
                        >
                        <template v-if="upper.node">
                            <span
                                class="truncate text-[13px] font-bold tabular-nums"
                                >{{ ring(upper.node) }}</span
                            >
                            <span
                                class="truncate text-xs text-muted-foreground"
                                >{{
                                    upper.node.name ||
                                    upper.node.color ||
                                    'Unnamed'
                                }}</span
                            >
                        </template>
                        <span v-else class="text-xs text-muted-foreground"
                            >Not recorded</span
                        >
                    </component>
                </template>
            </div>
        </div>

        <div class="flex items-center gap-2 text-xs text-muted-foreground">
            <span class="flex gap-1" aria-hidden="true">
                <span
                    v-for="generation in GENERATIONS"
                    :key="generation"
                    class="h-1.5 w-[18px] rounded-full"
                    :class="
                        generation - 1 >= path.length &&
                        generation - 1 < shownTo
                            ? 'bg-foreground'
                            : 'bg-border'
                    "
                />
            </span>
            <span
                >Generations {{ path.length + 1 }}–{{ shownTo }} of
                {{ GENERATIONS }}.<template v-if="path.length < MAX_DEPTH - 1">
                    Tap a parent to go up.</template
                ></span
            >
        </div>
    </div>
</template>
