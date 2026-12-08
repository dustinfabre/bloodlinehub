<script setup lang="ts">
// One saved loft check: the birds it found missing (with their status now, to change if one comes back), the birds
// that came back, the ones not seen but left as they were, and the ones seen
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import PigeonStatusMenu from '@/components/PigeonStatusMenu.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    create as createRoute,
    destroy as destroyRoute,
    index as indexRoute,
    show as showRoute,
} from '@/routes/loft-checks';
import { show as pigeonShow } from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import {
    formatCheckDate,
    scopeQuery,
    type LoftCheckResultBird,
    type LoftCheckSummary,
} from '@/types/loft-check';
import { Head, Link, router } from '@inertiajs/vue3';
import { LoaderCircle, RotateCcw, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    check: LoftCheckSummary;
    present: LoftCheckResultBird[];
    missing: LoftCheckResultBird[];
    unchecked: LoftCheckResultBird[];
    returned: LoftCheckResultBird[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Loft check', href: indexRoute().url },
    {
        title: formatCheckDate(props.check.created_at),
        href: showRoute(props.check.id).url,
    },
]);

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
const birdLabel = (bird: LoftCheckResultBird) =>
    bird.ring_number || bird.personal_number || bird.name || `#${bird.id}`;

const headline = computed(() => {
    const { expected_count, present_count, missing_count } = props.check;
    if (missing_count) return `${plural(missing_count, 'bird')} marked missing`;
    if (expected_count && present_count === expected_count)
        return `All ${expected_count} birds home`;
    if (expected_count)
        return `${plural(expected_count - present_count, 'bird')} not seen`;
    return 'Missing birds back';
});

const ring = computed(() => {
    const total = props.check.expected_count || 1;
    const pct = Math.round((props.check.present_count / total) * 100);
    return `conic-gradient(var(--color-green-600) 0 ${pct}%, var(--muted) ${pct}% 100%)`;
});

// Birds this check marked missing that are back in the loft since
const backSince = computed(
    () => props.missing.filter((bird) => bird.status !== 'missing').length,
);

const sections = computed(() => [
    {
        key: 'missing',
        title: 'Marked missing',
        hint: backSince.value
            ? `${backSince.value} of them ${backSince.value === 1 ? 'is' : 'are'} back since. Change the status of a bird that comes home.`
            : 'Change the status of a bird that comes home.',
        birds: props.missing,
    },
    {
        key: 'returned',
        title: 'Came back',
        hint: 'Missing before this count, found home.',
        birds: props.returned,
    },
    {
        key: 'unchecked',
        title: 'Not seen, left as is',
        hint: 'Not ticked, but not marked missing either.',
        birds: props.unchecked,
    },
]);

const confirmDelete = ref(false);
const deleting = ref(false);

const destroy = () => {
    router.delete(destroyRoute(props.check.id).url, {
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
    });
};
</script>

<template>
    <Head :title="`Loft check ${formatCheckDate(check.created_at)}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-3 px-3 pt-4 pb-8 md:px-4 md:pt-6"
        >
            <div class="flex items-center gap-4 px-1.5 pb-1">
                <div
                    class="flex size-[92px] flex-none items-center justify-center rounded-full"
                    :style="{ background: ring }"
                >
                    <span
                        class="flex size-[74px] flex-col items-center justify-center rounded-full bg-background"
                    >
                        <b class="text-[22px]">{{ check.present_count }}</b>
                        <span class="text-[11px] text-muted-foreground"
                            >of {{ check.expected_count }}</span
                        >
                    </span>
                </div>
                <div class="flex min-w-0 flex-col gap-1">
                    <h1 class="text-2xl leading-[30px] font-bold">
                        {{ headline }}
                    </h1>
                    <span class="text-sm text-muted-foreground"
                        >{{ check.label }} ·
                        {{ formatCheckDate(check.created_at) }}</span
                    >
                    <span
                        v-if="check.returned_count"
                        class="text-[13px] font-semibold text-green-700 dark:text-green-300"
                        >{{ plural(check.returned_count, 'missing bird') }} came
                        back</span
                    >
                </div>
            </div>

            <p
                v-if="check.note"
                class="rounded-xl bg-muted px-3.5 py-2.5 text-sm italic"
            >
                {{ check.note }}
            </p>

            <div class="flex gap-2">
                <Link
                    :href="createRoute({ query: scopeQuery(check.scope) }).url"
                    class="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90"
                >
                    <RotateCcw class="size-4" aria-hidden="true" />
                    Count this group again
                </Link>
                <button
                    type="button"
                    class="flex size-12 items-center justify-center rounded-xl border bg-card hover:bg-accent"
                    aria-label="Delete this check"
                    @click="confirmDelete = true"
                >
                    <Trash2 class="size-4.5" />
                </button>
            </div>

            <template v-for="section in sections" :key="section.key">
                <section
                    v-if="section.birds.length"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <div class="flex flex-col gap-0.5 px-3.5 pt-3 pb-1.5">
                        <h2 class="text-base font-bold">
                            {{ section.title }} · {{ section.birds.length }}
                        </h2>
                        <span class="text-[13px] text-muted-foreground">{{
                            section.hint
                        }}</span>
                    </div>
                    <div
                        v-for="bird in section.birds"
                        :key="bird.id"
                        class="flex items-start justify-between gap-3 border-t px-3.5 py-2.5"
                    >
                        <Link
                            :href="pigeonShow(bird.id).url"
                            class="min-w-0 flex-1"
                        >
                            <PigeonSearchResult :pigeon="bird" />
                        </Link>
                        <PigeonStatusMenu
                            :pigeon="bird"
                            :label="birdLabel(bird)"
                            class="shrink-0"
                        />
                    </div>
                </section>
            </template>

            <section
                v-if="present.length"
                class="flex flex-col gap-2 rounded-2xl border bg-card px-3.5 py-3"
            >
                <h2 class="text-base font-bold">Seen · {{ present.length }}</h2>
                <div class="flex flex-wrap gap-1.5">
                    <Link
                        v-for="bird in present"
                        :key="bird.id"
                        :href="pigeonShow(bird.id).url"
                        class="flex h-8 items-center rounded-lg border bg-muted/50 px-2.5 font-mono text-xs font-semibold hover:bg-accent"
                    >
                        {{ birdLabel(bird) }}
                    </Link>
                </div>
            </section>
        </div>

        <Dialog v-model:open="confirmDelete">
            <DialogContent class="sm:max-w-md">
                <DialogTitle>Delete this check?</DialogTitle>
                <DialogDescription>
                    The count is removed from the history. Birds it marked
                    missing stay missing, and their status history still shows
                    when they went missing.
                </DialogDescription>
                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        class="h-11 rounded-xl border px-4 text-sm font-semibold hover:bg-accent"
                        @click="confirmDelete = false"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="flex h-11 items-center gap-2 rounded-xl bg-destructive px-4 text-sm font-bold text-white hover:bg-destructive/90 disabled:opacity-60"
                        :disabled="deleting"
                        @click="destroy"
                    >
                        <LoaderCircle
                            v-if="deleting"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        Delete check
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
