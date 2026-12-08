<script setup lang="ts">
// Count a group of birds in the loft: tap each bird's tile as you see it, or type the last digits of its ring on
// the pad, then review the ones not seen before marking them missing. Ticks are kept on this phone until the check
// is saved, so a lost signal, a locked phone or "Later" loses nothing.
import MultiSelectFilter, {
    type FilterOption,
    type FilterPreset,
} from '@/components/MultiSelectFilter.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import AppLayout from '@/layouts/AppLayout.vue';
import { PIGEON_STATUSES, statusStyle } from '@/lib/pigeon-status';
import { dashboard } from '@/routes';
import {
    create as createRoute,
    index as indexRoute,
    show as showRoute,
    store as storeRoute,
} from '@/routes/loft-checks';
import type { AppPageProps, BreadcrumbItem } from '@/types';
import {
    formatCheckDate,
    formatShortDay,
    type LoftCheckBird,
    type LoftCheckScope,
    type LoftCheckSummary,
    type RingSeriesOption,
} from '@/types/loft-check';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronDown,
    ChevronLeft,
    ClipboardCheck,
    Delete,
    LoaderCircle,
} from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps<{
    scope: LoftCheckScope;
    label: string;
    locations: { id: number; name: string }[];
    seriesOptions: RingSeriesOption[];
    inLoftStatuses: string[];
    birds: LoftCheckBird[];
    missingBirds: LoftCheckBird[];
    lastCheck: LoftCheckSummary | null;
    earlierChecks: LoftCheckSummary[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Loft check', href: indexRoute().url },
    { title: 'Count', href: createRoute().url },
];

const page = usePage<AppPageProps>();
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

// ---- What to count ----

const scopeOpen = ref(false);
const location = ref(props.scope.location);
const series = ref(props.scope.series);
const statuses = ref<string[]>([...props.scope.status]);

const statusOptions: FilterOption[] = PIGEON_STATUSES.filter((status) =>
    props.inLoftStatuses.includes(status.value),
).map(({ value, label, dotClass }) => ({ value, label, dotClass }));

// Shown on the filter instead of "4 selected" while every in-loft status is counted
const statusPresets: FilterPreset[] = [
    { label: 'All in the loft', values: props.inLoftStatuses },
];

const seriesChoices = computed(() => {
    const options = [...props.seriesOptions];
    // A series picked earlier that has no birds here (e.g. after changing the location) stays selectable
    if (
        series.value !== 'all' &&
        !options.some((option) => option.value === series.value)
    ) {
        options.push({
            value: series.value,
            label: series.value,
            count: 0,
            from: null,
            to: null,
        });
    }
    return options;
});

const seriesRange = (option: RingSeriesOption) =>
    option.from && option.to && option.from !== option.to
        ? ` (${option.from}–${option.to})`
        : '';

const changeScope = () => {
    const allStatuses =
        !statuses.value.length ||
        statuses.value.length === props.inLoftStatuses.length;

    router.get(
        createRoute().url,
        {
            location: location.value === 'all' ? undefined : location.value,
            series: series.value === 'all' ? undefined : series.value,
            status: allStatuses ? undefined : statuses.value,
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};

const setLocation = (value: string) => {
    location.value = value;
    // Series differ from one location to another
    series.value = 'all';
    changeScope();
};

const setSeries = (value: string) => {
    series.value = value;
    changeScope();
};

watch(statuses, changeScope, { deep: true });

// ---- Ticks, kept on this phone until saved ----

const seen = ref(new Set<number>());
// Missing birds that came back
const back = ref(new Set<number>());
const startedAt = ref(Date.now());
const restoredAt = ref<number | null>(null);

// The last tap, for the bar under the counter and its Undo
const last = ref<{ id: number; kind: 'seen' | 'back'; on: boolean } | null>(
    null,
);

const DRAFT_MAX_AGE = 12 * 60 * 60 * 1000;

const draftKey = computed(
    () =>
        `loft-check:v1:${page.props.auth.user.id}:${props.scope.location}|${props.scope.series}|${props.scope.status.join(',')}`,
);

const loadDraft = () => {
    seen.value = new Set();
    back.value = new Set();
    restoredAt.value = null;
    startedAt.value = Date.now();
    last.value = null;

    try {
        const raw = localStorage.getItem(draftKey.value);
        if (!raw) return;

        const draft = JSON.parse(raw) as {
            seen?: number[];
            back?: number[];
            startedAt?: number;
        };
        if (!draft.startedAt || Date.now() - draft.startedAt > DRAFT_MAX_AGE) {
            localStorage.removeItem(draftKey.value);
            return;
        }

        const birdIds = new Set(props.birds.map((bird) => bird.id));
        const missingIds = new Set(props.missingBirds.map((bird) => bird.id));
        seen.value = new Set(
            (draft.seen ?? []).filter((id) => birdIds.has(id)),
        );
        back.value = new Set(
            (draft.back ?? []).filter((id) => missingIds.has(id)),
        );

        if (seen.value.size || back.value.size) {
            startedAt.value = draft.startedAt;
            restoredAt.value = draft.startedAt;
        }
    } catch {
        // Storage can be unavailable (private window, blocked site data): the count just isn't kept
    }
};

const saveDraft = () => {
    try {
        if (!seen.value.size && !back.value.size) {
            localStorage.removeItem(draftKey.value);
            return;
        }
        localStorage.setItem(
            draftKey.value,
            JSON.stringify({
                seen: [...seen.value],
                back: [...back.value],
                startedAt: startedAt.value,
            }),
        );
    } catch {
        // See loadDraft
    }
};

watch(draftKey, loadDraft, { immediate: true });
watch([seen, back], saveDraft, { deep: true });

const startOver = () => {
    seen.value = new Set();
    back.value = new Set();
    startedAt.value = Date.now();
    restoredAt.value = null;
    last.value = null;
};

const toggleSeen = (bird: LoftCheckBird) => {
    const on = !seen.value.has(bird.id);
    if (on) seen.value.add(bird.id);
    else seen.value.delete(bird.id);
    last.value = { id: bird.id, kind: 'seen', on };
};

const toggleBack = (bird: LoftCheckBird) => {
    const on = !back.value.has(bird.id);
    if (on) back.value.add(bird.id);
    else back.value.delete(bird.id);
    last.value = { id: bird.id, kind: 'back', on };
};

const undo = () => {
    const action = last.value;
    if (!action) return;
    const set = action.kind === 'seen' ? seen.value : back.value;
    if (action.on) set.delete(action.id);
    else set.add(action.id);
    last.value = null;
};

const byId = computed(
    () =>
        new Map(
            [...props.birds, ...props.missingBirds].map((bird) => [
                bird.id,
                bird,
            ]),
        ),
);

const fullLabel = (bird: LoftCheckBird) =>
    bird.ring_number ||
    bird.personal_number ||
    bird.name ||
    `Pigeon #${bird.id}`;

const SEX: Record<string, string> = { male: 'cock', female: 'hen' };

const lastText = computed(() => {
    const action = last.value;
    const bird = action ? byId.value.get(action.id) : null;
    if (!action || !bird) return null;
    const what = [bird.color, SEX[bird.gender ?? '']].filter(Boolean).join(' ');
    if (action.kind === 'back')
        return action.on
            ? `${fullLabel(bird)} back home`
            : `${fullLabel(bird)} still missing`;
    return action.on
        ? `✓ ${fullLabel(bird)} seen${what ? ` · ${what}` : ''}`
        : `${fullLabel(bird)} unticked`;
});

const seenCount = computed(
    () => props.birds.filter((bird) => seen.value.has(bird.id)).length,
);
const notSeen = computed(() =>
    props.birds.filter((bird) => !seen.value.has(bird.id)),
);
const progress = computed(() =>
    props.birds.length
        ? Math.round((seenCount.value / props.birds.length) * 100)
        : 0,
);

// ---- The board ----

const onlyNotSeen = ref(false);

const withoutLeadingZeros = (value: string) => value.replace(/^0+(?=\d)/, '');

// The big number on a tile: the bird's number in its ring series, or what else identifies it
const tileLabel = (bird: LoftCheckBird) =>
    (bird.number ? withoutLeadingZeros(bird.number) : null) ??
    bird.personal_number ??
    bird.ring_number ??
    bird.name ??
    `#${bird.id}`;

const seriesLabel = (value: string) =>
    props.seriesOptions.find((option) => option.value === value)?.label ??
    value;

// Birds by ring series, each with how many of them are seen
const groups = computed(() => {
    const bySeries = new Map<string, LoftCheckBird[]>();
    for (const bird of props.birds) {
        if (!bySeries.has(bird.series)) bySeries.set(bird.series, []);
        bySeries.get(bird.series)!.push(bird);
    }
    return [...bySeries].map(([value, birds]) => ({
        value,
        label: seriesLabel(value),
        seen: birds.filter((bird) => seen.value.has(bird.id)).length,
        total: birds.length,
        birds: onlyNotSeen.value
            ? birds.filter((bird) => !seen.value.has(bird.id))
            : birds,
    }));
});

const showGroupHeadings = computed(
    () => groups.value.length > 1 || props.missingBirds.length > 0,
);

// ---- The number pad: type the last digits of a ring ----

const typed = ref('');
const padMessage = ref<string | null>(null);

// Birds still to tick (and missing birds not marked back) whose number ends with the digits typed
const padMatches = computed(() => {
    const digits = withoutLeadingZeros(typed.value);
    if (!typed.value) return [];
    const ends = (bird: LoftCheckBird) => {
        const number = bird.number ? withoutLeadingZeros(bird.number) : '';
        const ringDigits = (bird.ring_number ?? '').replace(/\D/g, '');
        return number.endsWith(digits) || ringDigits.endsWith(typed.value);
    };
    return [
        ...props.birds
            .filter((bird) => !seen.value.has(bird.id) && ends(bird))
            .map((bird) => ({ bird, missing: false })),
        ...props.missingBirds
            .filter((bird) => !back.value.has(bird.id) && ends(bird))
            .map((bird) => ({ bird, missing: true })),
    ];
});

const tick = (match: { bird: LoftCheckBird; missing: boolean }) => {
    if (match.missing) toggleBack(match.bird);
    else toggleSeen(match.bird);
    typed.value = '';
    padMessage.value = null;
};

const press = (digit: string) => {
    typed.value = (typed.value + digit).slice(-6);
    padMessage.value = null;
    // One bird left with these digits: tick it straight away
    const exact = padMatches.value.filter(
        ({ bird }) =>
            bird.number &&
            withoutLeadingZeros(bird.number) ===
                withoutLeadingZeros(typed.value),
    );
    if (typed.value.length >= 2 && padMatches.value.length === 1)
        tick(padMatches.value[0]);
    else if (typed.value.length >= 2 && !padMatches.value.length)
        padMessage.value = 'No bird left with that';
    else if (exact.length === 1 && padMatches.value.length > 1)
        padMessage.value = 'Several match: tap the right one';
};

const backspace = () => {
    typed.value = typed.value.slice(0, -1);
    padMessage.value = null;
};

const clearTyped = () => {
    typed.value = '';
    padMessage.value = null;
};

const PAD = ['1', '2', '3', '4', '5', '6', '7', '8', '9'];

// On a computer: type the digits (or any part of a ring or name) and press Enter
const entry = ref('');
const entryMessage = ref<{ text: string; tone: 'ok' | 'warn' } | null>(null);

const submitEntry = () => {
    const query = entry.value.trim().toUpperCase();
    if (!query) return;
    const digits = /^\d+$/.test(query) ? withoutLeadingZeros(query) : '';
    const candidates = [
        ...props.birds.map((bird) => ({ bird, missing: false })),
        ...props.missingBirds.map((bird) => ({ bird, missing: true })),
    ];
    const score = (bird: LoftCheckBird) => {
        const number = bird.number ? withoutLeadingZeros(bird.number) : '';
        if (digits && number === digits) return 3;
        if (digits && number.endsWith(digits)) return 2;
        return [bird.ring_number, bird.personal_number, bird.name].some(
            (text) => text?.toUpperCase().includes(query),
        )
            ? 1
            : 0;
    };
    const scored = candidates
        .map((candidate) => ({ ...candidate, score: score(candidate.bird) }))
        .filter((candidate) => candidate.score > 0);
    const best = Math.max(0, ...scored.map((candidate) => candidate.score));
    const top = scored.filter((candidate) => candidate.score === best);

    if (!top.length) {
        entryMessage.value = {
            text: `No bird ${entry.value.trim()} in this group`,
            tone: 'warn',
        };
        return;
    }
    if (top.length > 1) {
        entryMessage.value = {
            text: `Several birds match: ${top
                .slice(0, 4)
                .map(({ bird }) => fullLabel(bird))
                .join(', ')}`,
            tone: 'warn',
        };
        return;
    }
    const { bird, missing } = top[0];
    if (missing) {
        if (!back.value.has(bird.id)) toggleBack(bird);
        entryMessage.value = {
            text: `${fullLabel(bird)} was missing: marked back home`,
            tone: 'ok',
        };
    } else if (seen.value.has(bird.id)) {
        entryMessage.value = {
            text: `${fullLabel(bird)} is already ticked`,
            tone: 'warn',
        };
    } else {
        toggleSeen(bird);
        entryMessage.value = { text: `${fullLabel(bird)} ticked`, tone: 'ok' };
    }
    entry.value = '';
};

// ---- Review, then save ----

const step = ref<'count' | 'review'>('count');
// Birds not seen that will be marked missing; "Leave as is" takes a bird out
const markMissing = ref(new Set<number>());
const note = ref('');
const saving = ref(false);
const errors = ref<Record<string, string>>({});

const review = async () => {
    markMissing.value = new Set(notSeen.value.map((bird) => bird.id));
    errors.value = {};
    step.value = 'review';
    await nextTick();
    window.scrollTo({ top: 0 });
};

const keepCounting = async () => {
    step.value = 'count';
    await nextTick();
    window.scrollTo({ top: 0 });
};

const setMissing = (id: number, missing: boolean) => {
    if (missing) markMissing.value.add(id);
    else markMissing.value.delete(id);
};

const missingToMark = computed(() =>
    notSeen.value.filter((bird) => markMissing.value.has(bird.id)),
);
const backBirds = computed(() =>
    props.missingBirds.filter((bird) => back.value.has(bird.id)),
);

const now = new Date().toISOString();

const ring = computed(() => {
    const total = props.birds.length || 1;
    const pct = Math.round((seenCount.value / total) * 100);
    return `conic-gradient(var(--color-green-600) 0 ${pct}%, var(--muted) ${pct}% 100%)`;
});

const earlierTag = (check: LoftCheckSummary) => {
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
        text: `${check.expected_count - check.present_count} left as is`,
        tone: 'text-muted-foreground',
    };
};

const saveLabel = computed(() => {
    const count = missingToMark.value.length;
    return count ? `Save · ${count} missing` : 'Save check';
});

const save = () => {
    router.post(
        storeRoute().url,
        {
            location: props.scope.location,
            series: props.scope.series,
            status: props.scope.status,
            present: props.birds
                .filter((bird) => seen.value.has(bird.id))
                .map((bird) => bird.id),
            missing: missingToMark.value.map((bird) => bird.id),
            returned: backBirds.value.map((bird) => bird.id),
            note: note.value.trim() || null,
        },
        {
            onStart: () => (saving.value = true),
            onFinish: () => (saving.value = false),
            onSuccess: () => {
                try {
                    localStorage.removeItem(draftKey.value);
                } catch {
                    // See loadDraft
                }
            },
            onError: (formErrors) => (errors.value = formErrors),
        },
    );
};

const FIELD =
    'h-12 w-full rounded-xl border bg-background px-3 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <Head title="Loft check" />

    <AppLayout :breadcrumbs="breadcrumbs" focus>
        <!-- ================= Count ================= -->
        <template v-if="step === 'count'">
            <div
                class="sticky top-0 z-20 flex flex-col gap-2.5 border-b bg-card px-3 pt-2 pb-3.5 md:static md:mx-auto md:mt-6 md:w-full md:max-w-3xl md:rounded-2xl md:border md:px-4"
            >
                <div class="flex items-center justify-between gap-2">
                    <Link
                        :href="dashboard().url"
                        class="-ml-1 flex h-11 items-center gap-1 px-1.5 text-[15px] font-semibold"
                    >
                        <ChevronLeft class="size-4.5" aria-hidden="true" />
                        Later
                    </Link>
                    <span
                        v-if="seen.size || back.size"
                        class="text-xs text-muted-foreground"
                        >Saved on this phone</span
                    >
                    <button
                        type="button"
                        class="h-11 rounded-[10px] bg-primary px-4 text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                        :disabled="!birds.length && !back.size"
                        @click="review"
                    >
                        Finish
                    </button>
                </div>
                <div class="flex flex-col gap-2 px-1">
                    <button
                        type="button"
                        class="flex h-[34px] max-w-full items-center gap-1 self-start rounded-full border bg-background px-3 text-[13px] font-semibold"
                        @click="scopeOpen = true"
                    >
                        <span class="truncate">{{ label }}</span>
                        <ChevronDown
                            class="size-3.5 flex-none"
                            aria-hidden="true"
                        />
                    </button>
                    <div class="flex items-baseline gap-2">
                        <span
                            class="text-[34px] leading-[38px] font-bold tabular-nums"
                            >{{ seenCount }}</span
                        >
                        <span
                            class="text-base font-semibold text-muted-foreground"
                            >of {{ birds.length }} seen</span
                        >
                        <span
                            v-if="notSeen.length"
                            class="ml-auto text-[13px] font-bold text-purple-700 tabular-nums dark:text-purple-300"
                            >{{ notSeen.length }} not seen</span
                        >
                        <span
                            v-else-if="birds.length"
                            class="ml-auto text-[13px] font-bold text-green-700 dark:text-green-300"
                            >All seen</span
                        >
                    </div>
                    <div
                        class="h-2.5 overflow-hidden rounded-full bg-muted"
                        role="progressbar"
                        :aria-valuenow="progress"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        aria-label="Birds seen"
                    >
                        <div
                            class="h-full rounded-full bg-green-600 transition-[width]"
                            :style="{ width: `${progress}%` }"
                        />
                    </div>
                </div>
            </div>

            <div
                class="mx-auto flex w-full max-w-3xl flex-col gap-1 px-3 pt-3 pb-[calc(19rem+env(safe-area-inset-bottom))] md:px-4 md:pb-10"
            >
                <!-- Nothing to count -->
                <div
                    v-if="!birds.length && !missingBirds.length"
                    class="mt-4 flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
                >
                    <ClipboardCheck
                        class="size-10 text-muted-foreground/60"
                        aria-hidden="true"
                    />
                    <p class="text-[15px] font-semibold">
                        No birds in this group
                    </p>
                    <button
                        type="button"
                        class="text-sm font-semibold underline underline-offset-2"
                        @click="scopeOpen = true"
                    >
                        Count another group
                    </button>
                </div>

                <template v-else>
                    <div
                        v-if="restoredAt"
                        class="mb-1 flex items-center justify-between gap-2 rounded-xl bg-muted px-3 py-2 text-[13px]"
                    >
                        <span
                            >Picked up your count from
                            {{
                                formatCheckDate(
                                    new Date(restoredAt).toISOString(),
                                )
                            }}.</span
                        >
                        <button
                            type="button"
                            class="h-9 shrink-0 font-semibold underline underline-offset-2"
                            @click="startOver"
                        >
                            Start over
                        </button>
                    </div>

                    <!-- The last tap, with Undo -->
                    <div
                        class="flex min-h-12 items-center gap-2.5 rounded-xl pr-1.5 pl-3"
                        :class="
                            lastText && last?.on
                                ? 'bg-green-100 dark:bg-green-500/15'
                                : 'bg-muted'
                        "
                        role="status"
                    >
                        <span class="flex-1 text-sm font-semibold">{{
                            lastText ?? 'Tap a tile or type the last digits'
                        }}</span>
                        <button
                            v-if="last"
                            type="button"
                            class="h-10 rounded-[9px] border bg-card px-3.5 text-sm font-bold hover:bg-accent"
                            @click="undo"
                        >
                            Undo
                        </button>
                    </div>

                    <!-- On a computer: type instead of the pad -->
                    <form
                        class="mt-2 hidden flex-col gap-1.5 md:flex"
                        @submit.prevent="submitEntry"
                    >
                        <div class="flex gap-2">
                            <input
                                v-model="entry"
                                inputmode="numeric"
                                autocomplete="off"
                                aria-label="Ring number or last digits"
                                placeholder="Type the last digits and press Enter"
                                :class="[FIELD, 'font-mono']"
                            />
                            <button
                                type="submit"
                                class="h-12 rounded-xl border bg-card px-4 text-sm font-bold hover:bg-accent"
                            >
                                Tick
                            </button>
                        </div>
                        <p
                            v-if="entryMessage"
                            class="text-sm"
                            :class="
                                entryMessage.tone === 'ok'
                                    ? 'text-green-700 dark:text-green-300'
                                    : 'text-amber-700 dark:text-amber-300'
                            "
                        >
                            {{ entryMessage.text }}
                        </p>
                    </form>

                    <div class="flex justify-end pt-1">
                        <button
                            type="button"
                            class="h-9 rounded-full border px-3 text-[13px] font-semibold"
                            :class="
                                onlyNotSeen
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'bg-card hover:bg-accent'
                            "
                            :aria-pressed="onlyNotSeen"
                            @click="onlyNotSeen = !onlyNotSeen"
                        >
                            Only not seen
                        </button>
                    </div>

                    <!-- The birds -->
                    <section
                        v-for="group in groups"
                        :key="group.value"
                        :aria-label="group.label"
                        class="flex flex-col gap-1.5"
                    >
                        <div
                            v-if="showGroupHeadings"
                            class="flex justify-between px-1 pt-2.5"
                        >
                            <h2
                                class="text-[13px] font-bold tracking-[0.04em] text-muted-foreground uppercase"
                            >
                                {{ group.label }}
                            </h2>
                            <span class="text-xs text-muted-foreground"
                                >{{ group.seen }} of {{ group.total }}</span
                            >
                        </div>
                        <div
                            class="grid grid-cols-4 gap-1.5 sm:grid-cols-6 lg:grid-cols-8"
                        >
                            <button
                                v-for="bird in group.birds"
                                :key="bird.id"
                                type="button"
                                :aria-pressed="seen.has(bird.id)"
                                :aria-label="`${fullLabel(bird)}, ${seen.has(bird.id) ? 'seen. Tap to undo.' : 'not seen. Tap when you see it.'}`"
                                class="flex h-[58px] min-w-0 flex-col items-center justify-center gap-px rounded-xl px-1 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="[
                                    seen.has(bird.id)
                                        ? 'bg-primary text-primary-foreground'
                                        : 'border border-input bg-card hover:bg-accent',
                                    last?.id === bird.id && last.kind === 'seen'
                                        ? 'ring-[3px] ring-gold'
                                        : '',
                                ]"
                                @click="toggleSeen(bird)"
                            >
                                <span
                                    class="max-w-full truncate text-[19px] font-bold tracking-[0.02em] tabular-nums"
                                    >{{ tileLabel(bird) }}</span
                                >
                                <span
                                    class="max-w-full truncate text-[10px] opacity-75"
                                    >{{ fullLabel(bird) }}</span
                                >
                            </button>
                        </div>
                        <p
                            v-if="onlyNotSeen && !group.birds.length"
                            class="px-1 text-[13px] text-muted-foreground"
                        >
                            All seen.
                        </p>
                    </section>

                    <!-- Missing birds of this group, in case one came back -->
                    <section
                        v-if="missingBirds.length"
                        aria-label="Missing in this group"
                        class="flex flex-col gap-1.5"
                    >
                        <div class="flex justify-between px-1 pt-2.5">
                            <h2
                                class="text-[13px] font-bold tracking-[0.04em] text-purple-700 uppercase dark:text-purple-300"
                            >
                                Missing · tap if back
                            </h2>
                            <span class="text-xs text-muted-foreground">{{
                                missingBirds.length
                            }}</span>
                        </div>
                        <div
                            class="grid grid-cols-4 gap-1.5 sm:grid-cols-6 lg:grid-cols-8"
                        >
                            <button
                                v-for="bird in missingBirds"
                                :key="bird.id"
                                type="button"
                                :aria-pressed="back.has(bird.id)"
                                :aria-label="`${fullLabel(bird)}, missing. ${back.has(bird.id) ? 'Marked back home.' : 'Tap if it came back.'}`"
                                class="flex h-[58px] min-w-0 flex-col items-center justify-center gap-px rounded-xl border-2 border-dashed px-1"
                                :class="
                                    back.has(bird.id)
                                        ? 'border-green-600 bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-300'
                                        : 'border-purple-400 bg-purple-50 text-purple-700 dark:bg-purple-500/10 dark:text-purple-300'
                                "
                                @click="toggleBack(bird)"
                            >
                                <span
                                    class="max-w-full truncate text-[19px] font-bold tabular-nums"
                                    >{{ tileLabel(bird) }}</span
                                >
                                <span
                                    class="max-w-full truncate text-[10px] font-semibold"
                                    >{{
                                        back.has(bird.id)
                                            ? 'Back home'
                                            : bird.status_since
                                              ? `since ${formatShortDay(bird.status_since)}`
                                              : fullLabel(bird)
                                    }}</span
                                >
                            </button>
                        </div>
                    </section>

                    <p
                        v-if="lastCheck"
                        class="px-1 pt-4 text-[13px] text-muted-foreground"
                    >
                        Last count of this group:
                        <Link
                            :href="showRoute(lastCheck.id).url"
                            class="font-semibold text-foreground underline-offset-2 hover:underline"
                            >{{ formatCheckDate(lastCheck.created_at) }}</Link
                        >
                        · {{ lastCheck.present_count }} of
                        {{ lastCheck.expected_count }} seen
                    </p>
                </template>
            </div>

            <!-- The number pad, under the thumb (phones) -->
            <div
                v-if="birds.length || missingBirds.length"
                class="fixed inset-x-0 bottom-0 z-30 flex flex-col gap-2 border-t bg-card px-3 pt-2.5 pb-[calc(0.75rem+env(safe-area-inset-bottom))] md:hidden"
            >
                <div
                    v-if="typed && padMatches.length > 1"
                    class="-mx-3 flex gap-1.5 overflow-x-auto px-3"
                >
                    <button
                        v-for="match in padMatches.slice(0, 8)"
                        :key="`${match.missing ? 'm' : 's'}-${match.bird.id}`"
                        type="button"
                        class="h-9 flex-none rounded-full border px-3 text-[13px] font-semibold"
                        :class="
                            match.missing
                                ? 'border-dashed border-purple-400 text-purple-700 dark:text-purple-300'
                                : 'bg-background'
                        "
                        @click="tick(match)"
                    >
                        {{ fullLabel(match.bird) }}
                    </button>
                </div>
                <div
                    class="flex h-12 items-center gap-2 rounded-xl border-2 border-foreground bg-background px-3"
                    aria-live="polite"
                >
                    <span class="text-[13px] text-muted-foreground"
                        >Last digits</span
                    >
                    <span
                        class="flex-1 text-2xl font-bold tracking-[0.08em] tabular-nums"
                        >{{ typed || '—' }}</span
                    >
                    <span
                        class="max-w-[50%] truncate text-right text-xs text-muted-foreground"
                        >{{
                            padMessage ??
                            (typed
                                ? `${padMatches.length} ${padMatches.length === 1 ? 'match' : 'matches'}`
                                : 'Ticks when one bird matches')
                        }}</span
                    >
                </div>
                <div class="grid grid-cols-3 gap-1.5">
                    <button
                        v-for="digit in PAD"
                        :key="digit"
                        type="button"
                        class="h-[50px] rounded-[10px] bg-muted text-[22px] font-semibold active:bg-accent"
                        @click="press(digit)"
                    >
                        {{ digit }}
                    </button>
                    <button
                        type="button"
                        class="h-[50px] rounded-[10px] border text-[15px] font-semibold active:bg-accent"
                        @click="clearTyped"
                    >
                        Clear
                    </button>
                    <button
                        type="button"
                        class="h-[50px] rounded-[10px] bg-muted text-[22px] font-semibold active:bg-accent"
                        @click="press('0')"
                    >
                        0
                    </button>
                    <button
                        type="button"
                        aria-label="Delete last digit"
                        class="flex h-[50px] items-center justify-center rounded-[10px] border active:bg-accent"
                        @click="backspace"
                    >
                        <Delete class="size-5" aria-hidden="true" />
                    </button>
                </div>
            </div>
        </template>

        <!-- ================= Review ================= -->
        <template v-else>
            <div
                class="mx-auto flex w-full max-w-3xl flex-col gap-3 px-3 pt-2 pb-[calc(6rem+env(safe-area-inset-bottom))] md:px-4 md:pt-6"
            >
                <button
                    type="button"
                    class="-ml-1 flex h-11 items-center gap-1 self-start px-1.5 text-[15px] font-semibold"
                    @click="keepCounting"
                >
                    <ChevronLeft class="size-4.5" aria-hidden="true" />
                    Keep counting
                </button>

                <div class="flex items-center gap-4 px-1.5 pb-2">
                    <div
                        class="flex size-[92px] flex-none items-center justify-center rounded-full"
                        :style="{ background: ring }"
                    >
                        <span
                            class="flex size-[74px] flex-col items-center justify-center rounded-full bg-background"
                        >
                            <b class="text-[22px]">{{ seenCount }}</b>
                            <span class="text-[11px] text-muted-foreground"
                                >of {{ birds.length }}</span
                            >
                        </span>
                    </div>
                    <div class="flex min-w-0 flex-col gap-1">
                        <h1 class="text-2xl leading-[30px] font-bold">
                            {{
                                notSeen.length
                                    ? `${plural(notSeen.length, 'bird')} not seen`
                                    : birds.length
                                      ? `All ${birds.length} birds home`
                                      : 'Missing birds back'
                            }}
                        </h1>
                        <span class="text-sm text-muted-foreground"
                            >{{ label }} · {{ formatCheckDate(now) }}</span
                        >
                        <span
                            v-if="backBirds.length"
                            class="text-[13px] font-semibold text-green-700 dark:text-green-300"
                            >{{ plural(backBirds.length, 'missing bird') }} came
                            back</span
                        >
                    </div>
                </div>

                <section
                    v-if="notSeen.length"
                    aria-labelledby="not-seen"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <div class="flex flex-col gap-0.5 px-3.5 pt-3 pb-1.5">
                        <h2 id="not-seen" class="text-base font-bold">
                            Not seen
                        </h2>
                        <span class="text-[13px] text-muted-foreground"
                            >Choose for each bird. Missing birds leave the loft
                            count.</span
                        >
                    </div>
                    <div
                        v-for="bird in notSeen"
                        :key="bird.id"
                        class="flex flex-col gap-2 border-t px-3.5 pt-2.5 pb-3"
                    >
                        <PigeonSearchResult :pigeon="bird">
                            <template #aside>
                                <span
                                    class="rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="statusStyle(bird.status).className"
                                    >{{ statusStyle(bird.status).label }}</span
                                >
                            </template>
                        </PigeonSearchResult>
                        <div
                            class="grid grid-cols-2 gap-1.5"
                            role="group"
                            :aria-label="`${fullLabel(bird)}: mark missing or leave as is`"
                        >
                            <button
                                type="button"
                                class="h-11 rounded-[10px] text-sm"
                                :class="
                                    markMissing.has(bird.id)
                                        ? 'bg-purple-700 font-bold text-white'
                                        : 'border bg-card font-semibold hover:bg-accent'
                                "
                                :aria-pressed="markMissing.has(bird.id)"
                                @click="setMissing(bird.id, true)"
                            >
                                Mark missing
                            </button>
                            <button
                                type="button"
                                class="h-11 rounded-[10px] text-sm"
                                :class="
                                    !markMissing.has(bird.id)
                                        ? 'bg-primary font-bold text-primary-foreground'
                                        : 'border bg-card font-semibold hover:bg-accent'
                                "
                                :aria-pressed="!markMissing.has(bird.id)"
                                @click="setMissing(bird.id, false)"
                            >
                                Leave as is
                            </button>
                        </div>
                    </div>
                </section>

                <section
                    v-if="backBirds.length"
                    aria-labelledby="came-back"
                    class="overflow-hidden rounded-2xl border bg-card"
                >
                    <div class="flex flex-col gap-0.5 px-3.5 pt-3 pb-1.5">
                        <h2 id="came-back" class="text-base font-bold">
                            Came back
                        </h2>
                        <span class="text-[13px] text-muted-foreground"
                            >Each gets back the status it had before it went
                            missing.</span
                        >
                    </div>
                    <div
                        v-for="bird in backBirds"
                        :key="bird.id"
                        class="border-t px-3.5 py-2.5"
                    >
                        <PigeonSearchResult :pigeon="bird">
                            <template #aside>
                                <span
                                    class="rounded-full bg-green-100 px-2.5 py-1 text-xs font-semibold text-green-700 dark:bg-green-500/15 dark:text-green-300"
                                    >Back home</span
                                >
                            </template>
                        </PigeonSearchResult>
                    </div>
                </section>

                <label class="flex flex-col gap-1.5 text-sm font-bold">
                    Note
                    <textarea
                        v-model="note"
                        rows="2"
                        placeholder="e.g. Training toss, 40 km, hawk about"
                        class="w-full rounded-xl border bg-card px-3 py-2.5 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    />
                </label>

                <p
                    v-for="(message, field) in errors"
                    :key="field"
                    class="text-sm text-destructive"
                >
                    {{ message }}
                </p>

                <section
                    v-if="earlierChecks.length"
                    aria-labelledby="earlier"
                    class="flex flex-col gap-1.5 pt-2"
                >
                    <h2
                        id="earlier"
                        class="px-1 text-[13px] font-bold tracking-[0.04em] text-muted-foreground uppercase"
                    >
                        Earlier counts of this group
                    </h2>
                    <div class="overflow-hidden rounded-2xl border bg-card">
                        <Link
                            v-for="check in earlierChecks"
                            :key="check.id"
                            :href="showRoute(check.id).url"
                            class="flex min-h-13 items-center gap-2.5 border-t px-3.5 first:border-t-0 hover:bg-accent/60"
                        >
                            <span class="w-24 text-[13px] font-semibold">{{
                                formatShortDay(check.created_at)
                            }}</span>
                            <span
                                class="flex-1 text-[13px] text-muted-foreground"
                                >{{ check.present_count }} of
                                {{ check.expected_count }} seen</span
                            >
                            <span
                                class="text-xs font-bold"
                                :class="earlierTag(check).tone"
                                >{{ earlierTag(check).text }}</span
                            >
                        </Link>
                    </div>
                </section>
            </div>

            <div
                class="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t bg-card px-3 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] md:sticky md:mx-auto md:mb-4 md:w-full md:max-w-3xl md:rounded-2xl md:border md:shadow-lg"
            >
                <button
                    type="button"
                    class="h-[52px] flex-1 rounded-xl border text-[15px] font-semibold hover:bg-accent"
                    @click="keepCounting"
                >
                    Keep counting
                </button>
                <button
                    type="button"
                    class="flex h-[52px] flex-[1.3] items-center justify-center gap-2 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                    :disabled="saving"
                    @click="save"
                >
                    <LoaderCircle
                        v-if="saving"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    {{ saveLabel }}
                </button>
            </div>
        </template>

        <!-- What to count -->
        <Dialog v-model:open="scopeOpen">
            <DialogContent
                class="top-auto bottom-0 flex max-h-[92dvh] translate-y-0 flex-col gap-4 overflow-y-auto rounded-b-none p-4 sm:top-[12vh] sm:bottom-auto sm:rounded-lg"
            >
                <div class="pr-8">
                    <DialogTitle>What to count</DialogTitle>
                    <DialogDescription
                        >A section, a ring series, or birds of one
                        status.</DialogDescription
                    >
                </div>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Section
                    <select
                        :value="location"
                        :class="FIELD"
                        @change="
                            setLocation(
                                ($event.target as HTMLSelectElement).value,
                            )
                        "
                    >
                        <option value="all">All sections</option>
                        <option
                            v-for="loc in locations"
                            :key="loc.id"
                            :value="String(loc.id)"
                        >
                            {{ loc.name }}
                        </option>
                        <option value="none">No section</option>
                    </select>
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Ring series
                    <select
                        :value="series"
                        :class="FIELD"
                        @change="
                            setSeries(
                                ($event.target as HTMLSelectElement).value,
                            )
                        "
                    >
                        <option value="all">All rings</option>
                        <option
                            v-for="option in seriesChoices"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}{{ seriesRange(option) }} ·
                            {{ option.count }}
                        </option>
                    </select>
                </label>
                <div class="flex flex-col gap-1.5 text-sm font-semibold">
                    Status
                    <MultiSelectFilter
                        id="check-status"
                        v-model="statuses"
                        :options="statusOptions"
                        :presets="statusPresets"
                        placeholder="All in the loft"
                        :searchable="false"
                    />
                </div>
                <button
                    type="button"
                    class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90"
                    @click="scopeOpen = false"
                >
                    Count {{ plural(birds.length, 'bird') }}
                </button>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
