<script setup lang="ts">
import BirdRow from '@/components/lineage/BirdRow.vue';
import { Button } from '@/components/ui/button';
import { birdLabel, isProven, percent, relationName } from '@/lib/lineage';
import { show as showPigeon } from '@/routes/pigeons';
import type {
    DescentLine,
    SharedDescendant,
    SharedReport,
} from '@/types/lineage';
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    report: SharedReport;
    aLabel: string;
    bLabel: string;
    emptyText?: string;
}>();

type View = 'all' | 'direct' | 'proven';

const view = ref<View>('all');
const limit = ref(30);

const rows = computed(() =>
    props.report.birds.filter((row: SharedDescendant) =>
        view.value === 'direct'
            ? row.direct
            : view.value === 'proven'
              ? isProven(row.bird)
              : true,
    ),
);

watch(view, () => (limit.value = 30));

const views = computed(() => [
    { value: 'all' as View, label: 'All', count: props.report.total },
    {
        value: 'direct' as View,
        label: 'Their youngsters',
        count: props.report.direct,
    },
    { value: 'proven' as View, label: 'Proven', count: props.report.proven },
]);

const lineText = (line: DescentLine, ancestor: string) =>
    `${relationName(line.generation)} of ${ancestor}`;
</script>

<template>
    <div class="flex flex-col gap-3">
        <div class="flex gap-1.5 overflow-x-auto px-1" role="tablist">
            <button
                v-for="option in views"
                :key="option.value"
                type="button"
                role="tab"
                :aria-selected="view === option.value"
                class="flex h-8 shrink-0 items-center gap-1 rounded-full border px-3 text-[13px] font-semibold transition-colors"
                :class="
                    view === option.value
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-card hover:bg-accent'
                "
                @click="view = option.value"
            >
                {{ option.label }} {{ option.count }}
            </button>
        </div>

        <div
            v-if="rows.length"
            class="overflow-hidden rounded-2xl border bg-card [&>*+*]:border-t"
        >
            <BirdRow
                v-for="row in rows.slice(0, limit)"
                :key="row.bird.key"
                :bird="row.bird"
            >
                <p v-if="row.direct" class="font-medium text-foreground">
                    Youngster of this pair
                </p>
                <template v-else>
                    <p
                        v-for="[line, ancestor] in [
                            [row.from_a, aLabel],
                            [row.from_b, bLabel],
                        ] as [DescentLine, string][]"
                        :key="ancestor"
                    >
                        <span class="font-medium text-foreground">{{
                            lineText(line, ancestor)
                        }}</span>
                        <template v-if="line.via.length">
                            via
                            <template
                                v-for="(via, index) in line.via"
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
                        </template>
                    </p>
                </template>
                <template #aside>
                    <b
                        class="text-sm tabular-nums"
                        :title="`Expected share of genes from ${aLabel} and ${bLabel}`"
                    >
                        {{ percent(row.from_a.share) }} /
                        {{ percent(row.from_b.share) }}
                    </b>
                    <span class="text-[11px] text-muted-foreground"
                        >of each</span
                    >
                </template>
            </BirdRow>
        </div>
        <p
            v-else
            class="rounded-2xl border border-dashed p-6 text-center text-sm text-muted-foreground"
        >
            {{
                view === 'all'
                    ? (emptyText ?? 'No birds descend from both.')
                    : view === 'direct'
                      ? 'No youngsters of this pair recorded.'
                      : 'None of these birds has a merit or a top-10 result yet.'
            }}
        </p>

        <div v-if="rows.length > limit" class="text-center">
            <Button variant="outline" size="sm" @click="limit += 30"
                >Show more ({{ rows.length - limit }} left)</Button
            >
        </div>
    </div>
</template>
