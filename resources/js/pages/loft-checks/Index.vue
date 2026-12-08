<script setup lang="ts">
// Loft check history: every count, newest first, with the birds each one marked missing and where they are now
import AppLayout from '@/layouts/AppLayout.vue';
import {
    create as createRoute,
    index as indexRoute,
    show as showRoute,
} from '@/routes/loft-checks';
import { show as pigeonShow, index as pigeonsIndex } from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import {
    formatCheckDate,
    scopeQuery,
    type LoftCheckSummary,
} from '@/types/loft-check';
import { Head, Link } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    RotateCcw,
    ScanLine,
} from 'lucide-vue-next';

interface MissingBird {
    id: number;
    name: string | null;
    ring_number: string | null;
    personal_number: string | null;
    // Where the bird is now: still missing, or back in the loft
    status: string;
}

interface PaginatedChecks {
    data: (LoftCheckSummary & { missing: MissingBird[] })[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

defineProps<{
    checks: PaginatedChecks;
    // Birds missing right now, across the whole loft
    missingNow: number;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Loft check', href: indexRoute().url },
];

const birdLabel = (bird: MissingBird) =>
    bird.ring_number || bird.personal_number || bird.name || `#${bird.id}`;

const tag = (check: LoftCheckSummary) => {
    if (check.missing_count)
        return {
            text: `${check.missing_count} missing`,
            tone: 'text-purple-700 dark:text-purple-300',
        };
    if (check.present_count === check.expected_count)
        return {
            text: 'All home',
            tone: 'text-green-700 dark:text-green-300',
        };
    return {
        text: `${check.unchecked_count} left as is`,
        tone: 'text-muted-foreground',
    };
};
</script>

<template>
    <Head title="Loft check" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-3 px-3 pt-4 pb-8 md:px-4 md:pt-6"
        >
            <div class="flex flex-col gap-0.5 px-1.5">
                <h1 class="text-[26px] leading-8 font-bold">Loft check</h1>
                <span class="text-[13px] text-muted-foreground"
                    >Count a section after a toss or a race, and see who isn't
                    home.</span
                >
            </div>

            <Link
                :href="createRoute().url"
                class="flex h-14 items-center justify-center gap-2 rounded-2xl bg-primary text-base font-bold text-primary-foreground hover:bg-primary/90"
            >
                <ScanLine class="size-5" aria-hidden="true" />
                Start a count
            </Link>

            <Link
                v-if="missingNow"
                :href="pigeonsIndex({ query: { status: 'missing' } }).url"
                class="flex min-h-12 items-center justify-between gap-2 rounded-xl border border-purple-300 bg-purple-50 px-3.5 text-sm text-purple-800 hover:bg-purple-100 dark:border-purple-500/40 dark:bg-purple-500/10 dark:text-purple-200 dark:hover:bg-purple-500/20"
            >
                <span
                    ><b>{{ missingNow }}</b>
                    {{ missingNow === 1 ? 'bird is' : 'birds are' }} missing
                    right now</span
                >
                <ChevronRight class="size-4 shrink-0" aria-hidden="true" />
            </Link>

            <div
                v-if="!checks.data.length"
                class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
            >
                <ClipboardCheck
                    class="size-10 text-muted-foreground/60"
                    aria-hidden="true"
                />
                <p class="text-[15px] font-semibold">No counts yet</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    After a training toss, start a count, pick the section or
                    ring series, and tap each bird you see.
                </p>
            </div>

            <section
                v-else
                aria-labelledby="history"
                class="flex flex-col gap-1.5 pt-1"
            >
                <h2
                    id="history"
                    class="px-1.5 text-[13px] font-bold tracking-[0.04em] text-muted-foreground uppercase"
                >
                    Earlier counts
                </h2>
                <div class="overflow-hidden rounded-2xl border bg-card">
                    <div
                        v-for="check in checks.data"
                        :key="check.id"
                        class="flex flex-col gap-2 border-t px-3.5 py-3 first:border-t-0"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <Link
                                :href="showRoute(check.id).url"
                                class="group flex min-w-0 flex-1 flex-col gap-0.5"
                            >
                                <span
                                    class="text-[13px] font-semibold group-hover:underline"
                                    >{{
                                        formatCheckDate(check.created_at)
                                    }}</span
                                >
                                <span
                                    class="truncate text-[13px] text-muted-foreground"
                                    >{{ check.label }} ·
                                    {{ check.present_count }} of
                                    {{ check.expected_count }} seen</span
                                >
                            </Link>
                            <span
                                class="pt-0.5 text-xs font-bold"
                                :class="tag(check).tone"
                                >{{ tag(check).text }}</span
                            >
                        </div>
                        <p
                            v-if="check.note"
                            class="text-xs text-muted-foreground italic"
                        >
                            {{ check.note }}
                        </p>
                        <div
                            v-if="check.missing.length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Link
                                v-for="bird in check.missing"
                                :key="bird.id"
                                :href="pigeonShow(bird.id).url"
                                class="flex h-8 items-center gap-1 rounded-lg border px-2.5 font-mono text-xs font-semibold"
                                :class="
                                    bird.status === 'missing'
                                        ? 'border-dashed border-purple-400 text-purple-700 hover:bg-purple-50 dark:text-purple-300 dark:hover:bg-purple-500/10'
                                        : 'border-green-600/50 text-green-700 hover:bg-green-50 dark:text-green-300 dark:hover:bg-green-500/10'
                                "
                                :title="
                                    bird.status === 'missing'
                                        ? 'Still missing'
                                        : 'Back in the loft'
                                "
                            >
                                {{ birdLabel(bird) }}
                                <span
                                    v-if="bird.status !== 'missing'"
                                    class="font-sans"
                                    >· back</span
                                >
                            </Link>
                        </div>
                        <Link
                            :href="
                                createRoute({ query: scopeQuery(check.scope) })
                                    .url
                            "
                            class="flex h-9 items-center gap-1.5 self-start text-[13px] font-semibold hover:underline"
                        >
                            <RotateCcw class="size-3.5" aria-hidden="true" />
                            Count this group again
                        </Link>
                    </div>
                </div>
            </section>

            <nav
                v-if="checks.last_page > 1"
                class="flex items-center justify-between gap-2"
                aria-label="Pages"
            >
                <Link
                    v-if="checks.prev_page_url"
                    :href="checks.prev_page_url"
                    class="flex h-11 items-center gap-1 rounded-xl border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >
                    <ChevronLeft class="size-4" aria-hidden="true" />
                    Newer
                </Link>
                <span v-else />
                <span class="text-[13px] text-muted-foreground"
                    >Page {{ checks.current_page }} of
                    {{ checks.last_page }}</span
                >
                <Link
                    v-if="checks.next_page_url"
                    :href="checks.next_page_url"
                    class="flex h-11 items-center gap-1 rounded-xl border bg-card px-3.5 text-sm font-semibold hover:bg-accent"
                >
                    Older
                    <ChevronRight class="size-4" aria-hidden="true" />
                </Link>
                <span v-else />
            </nav>
        </div>
    </AppLayout>
</template>
