<script setup lang="ts">
// A pair: its cock and hen, the clutch in the nest now as a timeline with the next step, and every earlier clutch
// with the youngsters it gave.
import GoldenPairBadge from '@/components/GoldenPairBadge.vue';
import InputError from '@/components/InputError.vue';
import MeritBadge from '@/components/MeritBadge.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useNestActions } from '@/composables/useNestActions';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDay, parseDay } from '@/lib/races';
import {
    destroy as pairingsDestroy,
    edit as pairingsEdit,
    endSession as pairingsEndSession,
    index as pairingsIndex,
    show as pairingsShow,
} from '@/routes/pairings';
import {
    destroy as clutchDestroy,
    store as clutchStore,
    update as clutchUpdate,
} from '@/routes/pairings/clutches';
import { show as pigeonsShow } from '@/routes/pigeons';
import type { BreadcrumbItem } from '@/types';
import type { NestState } from '@/types/breeding';
import type { NestClutch } from '@/types/dashboard';
import type { GoldenPairInfo } from '@/types/lineage';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    Check,
    Ellipsis,
    Flag,
    LoaderCircle,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

interface Bird {
    id: number;
    name: string | null;
    ring_number: string | null;
    bloodline?: string | null;
    color?: string | null;
    gender?: string | null;
    clutch_id?: number | null;
}

interface OtherPair {
    id: number;
    pair_name: string | null;
    sire: Bird | null;
    dam: Bird | null;
}

// Another pair together now: to foster eggs to, or whose eggs are raised here
interface ActivePair {
    id: number;
    pair_name: string | null;
    sire_name: string | null;
    dam_name: string | null;
}

interface Clutch {
    id: number;
    pairing_id: number;
    clutch_number: number;
    eggs_laid_date: string | null;
    hatched_date: string | null;
    status: NestClutch['status'];
    notes: string | null;
    is_fostered: boolean;
    biological_pairing_id: number | null;
    success_location_id?: number | null;
    success_location?: { id: number; name: string } | null;
    // Eggs of another pair, raised here
    biological_parents?: OtherPair | null;
    // The pair raising this pair's eggs (on foster_clutches)
    pairing?: OtherPair | null;
}

const props = defineProps<{
    today: string;
    pairing: {
        id: number;
        pair_name: string | null;
        status: 'active' | 'inactive';
        started_at: string | null;
        ended_at: string | null;
        sire: Bird;
        dam: Bird;
        breeding_location: { id: number; name: string } | null;
        offspring: Bird[];
        clutches: Clutch[];
        foster_clutches?: Clutch[];
    };
    // The nest now, while the pair is together
    nest: NestState | null;
    // Golden Pair status of this cock and hen, from their youngsters' merits
    goldenPair: GoldenPairInfo;
    activePairings: ActivePair[];
    locations: { id: number; name: string; type: string }[];
}>();

const birdLabel = (bird: Bird | null | undefined) =>
    bird ? bird.ring_number || bird.name || 'Unnamed' : '?';

const pairName = (pair: OtherPair | null | undefined) =>
    pair
        ? pair.pair_name || `${birdLabel(pair.sire)} × ${birdLabel(pair.dam)}`
        : 'another pair';

const name = computed(
    () =>
        props.pairing.pair_name ||
        `${birdLabel(props.pairing.sire)} × ${birdLabel(props.pairing.dam)}`,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Breeding', href: pairingsIndex().url },
    { title: name.value, href: pairingsShow(props.pairing.id).url },
];

const active = computed(() => props.pairing.status === 'active');
const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;
const day = (value: string | null | undefined) => value?.slice(0, 10) ?? '';

const addDays = (value: string, days: number) => {
    const date = parseDay(value);
    date.setDate(date.getDate() + days);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};
const daysBetween = (from: string, to: string) =>
    Math.round((parseDay(to).getTime() - parseDay(from).getTime()) / 86400000);

const subtitle = computed(() =>
    [
        props.pairing.started_at
            ? `Together since ${formatDay(props.pairing.started_at)}`
            : null,
        props.pairing.breeding_location?.name,
        active.value
            ? 'Active'
            : `Ended${props.pairing.ended_at ? ` ${formatDay(props.pairing.ended_at)}` : ''}`,
    ]
        .filter(Boolean)
        .join(' · '),
);

const SEX: Record<string, string> = { male: 'Cock', female: 'Hen' };

const parents = computed(() =>
    [
        { role: 'SIRE · COCK', bird: props.pairing.sire },
        { role: 'DAM · HEN', bird: props.pairing.dam },
    ].map(({ role, bird }) => ({
        role,
        bird,
        title: bird.ring_number || bird.name || 'Unnamed',
        name: bird.ring_number ? bird.name : null,
        line: [bird.bloodline, bird.color].filter(Boolean).join(' • '),
    })),
);

const youngstersOf = (clutchId: number) =>
    props.pairing.offspring.filter((bird) => bird.clutch_id === clutchId);

const stats = computed(() => [
    { label: 'clutches', value: props.pairing.clutches.length },
    { label: 'youngsters', value: props.pairing.offspring.length },
    { label: 'winners', value: props.goldenPair.winner_count, gold: true },
    {
        label: 'raised by others',
        value: props.pairing.foster_clutches?.length ?? 0,
    },
]);

// ---- The clutch in the nest now ----

const { busy, eggsLaid, hatchedToday, markClear, markWeaned, ringHref } =
    useNestActions();

const current = computed(() =>
    props.nest && props.nest.stage !== 'empty' && props.nest.clutch
        ? (props.pairing.clutches.find(
              (clutch) => clutch.id === props.nest!.clutch!.id,
          ) ?? null)
        : null,
);

type StepState = 'done' | 'current' | 'late' | 'next';

const timeline = computed(() => {
    const clutch = current.value;
    const nest = props.nest;
    if (!clutch || !nest) return [];
    const laid = day(clutch.eggs_laid_date);
    const hatched = day(clutch.hatched_date);
    const overdue = nest.task === 'clear';
    const ringed = nest.ringed;

    return [
        {
            label: 'Eggs laid',
            when: laid ? formatDay(laid) : 'Date not recorded',
            state: 'done' as StepState,
        },
        {
            label: 'Hatched',
            when: hatched
                ? `${formatDay(hatched)}${laid ? ` · day ${daysBetween(laid, hatched)}` : ''}`
                : laid
                  ? overdue
                      ? `Day ${nest.day} and no hatch: the eggs are likely clear`
                      : `Due ${formatDay(addDays(laid, 17))}, day 17`
                  : 'About 17 days after laying',
            state: (hatched
                ? 'done'
                : overdue
                  ? 'late'
                  : 'current') as StepState,
        },
        {
            label: ringed
                ? `${plural(ringed, 'youngster')} ringed`
                : 'Ring them',
            when: hatched
                ? ringed
                    ? 'Entered as pigeons'
                    : `From ${formatDay(addDays(hatched, 5))}, day 5`
                : 'From day 5 after hatching',
            state: (!hatched
                ? 'next'
                : ringed
                  ? 'done'
                  : 'current') as StepState,
        },
        {
            label: 'Weaned',
            when: hatched
                ? `Around ${formatDay(addDays(hatched, 28))}`
                : 'At about four weeks',
            state: (hatched && ringed ? 'current' : 'next') as StepState,
        },
    ];
});

const nowTag = computed(() => {
    const nest = props.nest;
    if (!nest || !current.value) return null;
    if (nest.stage === 'sitting')
        return {
            text: nest.day === null ? 'SITTING' : `DAY ${nest.day}`,
            tone:
                nest.task === 'clear'
                    ? 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300'
                    : 'bg-amber-100 text-amber-900 dark:bg-amber-400/15 dark:text-amber-200',
        };
    return {
        text:
            nest.day === null
                ? 'FEEDING'
                : `${plural(nest.day, 'DAY').toUpperCase()} OLD`,
        tone: 'bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300',
    };
});

const nowEdge = computed(() => {
    switch (props.nest?.task) {
        case 'hatch':
            return 'border-amber-400 dark:border-amber-400/70';
        case 'clear':
            return 'border-red-300 dark:border-red-500/60';
        case 'ring':
            return 'border-blue-300 dark:border-blue-500/60';
        case 'wean':
            return 'border-green-300 dark:border-green-500/60';
        default:
            return 'border-border';
    }
});

// What to tap now; the second step is offered too when it is a fair alternative
const nowActions = computed(() => {
    const clutch = current.value;
    const nest = props.nest;
    if (!clutch || !nest?.clutch) return [];
    const state = nest.clutch;
    const pair = props.pairing;
    const actions: {
        key: string;
        label: string;
        kind: 'primary' | 'danger' | 'outline';
        href?: string;
        run?: () => void;
    }[] = [];
    const hatch = {
        key: `hatch-${clutch.id}`,
        label: 'Hatched today',
        run: () => hatchedToday(pair.id, state, props.today, name.value),
    };

    if (nest.stage === 'sitting') {
        if (nest.task === 'clear') {
            actions.push({
                key: `clear-${clutch.id}`,
                label: 'Mark eggs clear',
                kind: 'danger',
                run: () => markClear(pair.id, state, name.value),
            });
            actions.push({ ...hatch, kind: 'outline' });
        } else {
            actions.push({
                ...hatch,
                kind: nest.task === 'hatch' ? 'primary' : 'outline',
            });
        }
    } else {
        const ring = {
            key: `ring-${clutch.id}`,
            label: nest.ringed
                ? 'Ring another youngster'
                : 'Ring the youngsters',
            href: ringHref(
                { id: pair.id, sire_id: pair.sire.id, dam_id: pair.dam.id },
                state,
            ),
        };
        const wean = {
            key: `wean-${clutch.id}`,
            label: 'Weaned',
            run: () => markWeaned(pair.id, state, name.value),
        };
        if (!nest.ringed) actions.push({ ...ring, kind: 'primary' });
        actions.push({
            ...wean,
            kind: nest.ringed && nest.task === 'wean' ? 'primary' : 'outline',
        });
        if (nest.ringed) actions.push({ ...ring, kind: 'outline' });
    }
    return actions;
});

const ACTION_CLASS = {
    primary: 'bg-primary text-primary-foreground hover:bg-primary/90',
    danger: 'bg-destructive text-white hover:bg-destructive/90',
    outline: 'border bg-card hover:bg-accent',
};

const layToday = () =>
    eggsLaid(
        `eggs-${props.pairing.id}`,
        props.pairing.id,
        props.today,
        `${name.value}: eggs laid today`,
        (page) => (page.props.nest as NestState | null)?.clutch?.id,
    );

// ---- Earlier clutches, newest first, and this pair's eggs raised by others ----

const clutchTag = (clutch: Clutch) => {
    switch (clutch.status) {
        case 'successful':
            return {
                text: 'Weaned',
                tone: 'bg-green-100 text-green-700 dark:bg-green-500/15 dark:text-green-300',
            };
        case 'unsuccessful':
            return {
                text: clutch.hatched_date ? 'Lost' : 'Clear eggs',
                tone: 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300',
            };
        default:
            return { text: 'Open', tone: 'bg-muted text-foreground' };
    }
};

const clutchDates = (clutch: Clutch) =>
    [
        clutch.eggs_laid_date
            ? `Laid ${formatDay(clutch.eggs_laid_date)}`
            : 'Lay date not recorded',
        clutch.hatched_date
            ? `hatched ${formatDay(clutch.hatched_date)}`
            : clutch.status === 'unsuccessful'
              ? 'no hatch'
              : null,
        clutch.success_location
            ? `youngsters to ${clutch.success_location.name}`
            : null,
    ]
        .filter(Boolean)
        .join(' · ');

const earlier = computed(() =>
    [...props.pairing.clutches]
        .filter((clutch) => clutch.id !== current.value?.id)
        .sort((a, b) => b.clutch_number - a.clutch_number),
);

const kidLabel = (bird: Bird) =>
    [bird.ring_number || bird.name || 'Unnamed', SEX[bird.gender ?? '']]
        .filter(Boolean)
        .join(' ');

// ---- Dialogs: add, edit and foster a clutch; end or delete the pair ----

const SHEET =
    'top-auto bottom-0 flex max-h-[92dvh] translate-y-0 flex-col gap-4 overflow-y-auto rounded-b-none p-4 sm:top-[10vh] sm:bottom-auto sm:max-h-[80vh] sm:rounded-lg';
const FIELD =
    'h-12 w-full rounded-xl border bg-background px-3 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring';
const TEXTAREA =
    'w-full rounded-xl border bg-background px-3 py-2 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring';

const otherPairLabel = (pair: ActivePair) =>
    pair.pair_name || `${pair.sire_name} × ${pair.dam_name}`;

// Add a clutch on another day than today, or eggs from another pair
const addOpen = ref(false);
const addForm = useForm({
    eggs_laid_date: props.today,
    hatched_date: '',
    notes: '',
    is_fostered: false,
    biological_pairing_id: '' as string | number,
});

const openAdd = () => {
    addForm.reset();
    addForm.clearErrors();
    addForm.eggs_laid_date = props.today;
    addOpen.value = true;
};

const submitAdd = () =>
    addForm
        .transform((data) => ({
            ...data,
            biological_pairing_id: data.is_fostered
                ? data.biological_pairing_id || null
                : null,
        }))
        .post(clutchStore(props.pairing.id).url, {
            preserveScroll: true,
            onSuccess: () => {
                addOpen.value = false;
                toast.success('Clutch added');
            },
        });

// Edit any clutch
const editing = ref<Clutch | null>(null);
const editForm = useForm({
    eggs_laid_date: '',
    hatched_date: '',
    status: 'pending' as NestClutch['status'],
    notes: '',
    is_fostered: false,
    biological_pairing_id: '' as string | number,
    success_location_id: '' as string | number,
});

const openEdit = (clutch: Clutch) => {
    editForm.clearErrors();
    editForm.eggs_laid_date = day(clutch.eggs_laid_date);
    editForm.hatched_date = day(clutch.hatched_date);
    editForm.status = clutch.status;
    editForm.notes = clutch.notes ?? '';
    editForm.is_fostered = clutch.is_fostered;
    editForm.biological_pairing_id = clutch.biological_pairing_id ?? '';
    editForm.success_location_id = clutch.success_location_id ?? '';
    editing.value = clutch;
};

const editOpen = computed({
    get: () => editing.value !== null,
    set: (open) => {
        if (!open) editing.value = null;
    },
});

const submitEdit = () => {
    if (!editing.value) return;
    editForm
        .transform((data) => ({
            ...data,
            hatched_date: data.hatched_date || null,
            biological_pairing_id: data.is_fostered
                ? data.biological_pairing_id || null
                : null,
            success_location_id: data.success_location_id || null,
        }))
        .patch(
            clutchUpdate({
                pairing: props.pairing.id,
                clutch: editing.value.id,
            }).url,
            {
                preserveScroll: true,
                onSuccess: () => {
                    editing.value = null;
                    toast.success('Clutch saved');
                },
            },
        );
};

// Move eggs to another pair to raise: a fostered clutch on that pair, with this pair as the parents
const fostering = ref<Clutch | null>(null);
const fosterForm = useForm({
    target: '' as string | number,
    eggs_laid_date: '',
    notes: '',
});

const openFoster = (clutch: Clutch) => {
    fosterForm.reset();
    fosterForm.clearErrors();
    fosterForm.eggs_laid_date = day(clutch.eggs_laid_date);
    fostering.value = clutch;
};

const fosterOpen = computed({
    get: () => fostering.value !== null,
    set: (open) => {
        if (!open) fostering.value = null;
    },
});

const submitFoster = () => {
    if (!fosterForm.target) return;
    fosterForm
        .transform((data) => ({
            eggs_laid_date: data.eggs_laid_date || null,
            notes: data.notes,
            is_fostered: true,
            biological_pairing_id: props.pairing.id,
            return_to: 'back',
        }))
        .post(clutchStore(Number(fosterForm.target)).url, {
            preserveScroll: true,
            onSuccess: () => {
                fostering.value = null;
                toast.success('Eggs moved to the foster pair');
            },
        });
};

// End the pair, delete it, or delete a clutch: each asks first
const confirming = ref<'end' | 'delete' | 'clutch' | null>(null);
const confirmBusy = ref(false);
const deletingClutch = ref<Clutch | null>(null);

// From the edit sheet: it closes, and the question takes its place
const askDeleteClutch = () => {
    deletingClutch.value = editing.value;
    editing.value = null;
    confirming.value = 'clutch';
};

const CONFIRM = {
    end: {
        title: 'End this pairing?',
        body: 'The cock and hen go back to stock. Their clutches and youngsters stay on record.',
        action: 'End pairing',
    },
    delete: {
        title: 'Delete this pair?',
        body: 'The pair and its clutch records are removed. Youngsters entered as pigeons stay in your loft.',
        action: 'Delete pair',
    },
    clutch: {
        title: 'Delete this clutch?',
        body: 'Only a clutch with no youngsters entered can be deleted.',
        action: 'Delete clutch',
    },
};

const confirmOpen = computed({
    get: () => confirming.value !== null,
    set: (open) => {
        if (!open) confirming.value = null;
    },
});

const runConfirm = () => {
    const options = {
        preserveScroll: true,
        onStart: () => (confirmBusy.value = true),
        onFinish: () => {
            confirmBusy.value = false;
            confirming.value = null;
        },
    };
    if (confirming.value === 'end') {
        router.post(pairingsEndSession(props.pairing.id).url, {}, options);
    } else if (confirming.value === 'delete') {
        router.delete(pairingsDestroy(props.pairing.id).url, options);
    } else if (confirming.value === 'clutch' && deletingClutch.value) {
        const clutch = deletingClutch.value;
        deletingClutch.value = null;
        router.delete(
            clutchDestroy({ pairing: props.pairing.id, clutch: clutch.id }).url,
            options,
        );
    }
};
</script>

<template>
    <Head :title="name" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-3.5 px-3 pt-3 pb-8 sm:px-4 md:px-6 md:pt-6"
        >
            <!-- Who -->
            <header class="flex items-start justify-between gap-2 px-1.5">
                <div class="flex min-w-0 flex-col gap-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-2xl leading-[30px] font-bold">
                            {{ name }}
                        </h1>
                        <GoldenPairBadge
                            v-if="goldenPair.golden"
                            :winners="goldenPair.winner_count"
                            :offspring="goldenPair.offspring"
                        />
                    </div>
                    <span class="text-[13px] text-muted-foreground">{{
                        subtitle
                    }}</span>
                </div>
                <DropdownMenu>
                    <DropdownMenuTrigger
                        class="flex size-11 flex-none items-center justify-center rounded-lg hover:bg-accent md:border md:bg-card"
                        aria-label="Edit, end pairing or delete"
                    >
                        <Ellipsis class="size-5" aria-hidden="true" />
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <DropdownMenuItem as-child>
                            <Link :href="pairingsEdit(pairing.id).url">
                                <Pencil class="size-4" />
                                Edit pair
                            </Link>
                        </DropdownMenuItem>
                        <DropdownMenuItem @select="openAdd">
                            <Plus class="size-4" />
                            Add a clutch…
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="active"
                            @select="confirming = 'end'"
                        >
                            <Flag class="size-4" />
                            End pairing
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            class="text-destructive focus:text-destructive"
                            @select="confirming = 'delete'"
                        >
                            <Trash2 class="size-4" />
                            Delete pair
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </header>

            <!-- Cock and hen -->
            <div class="grid grid-cols-2 gap-2">
                <Link
                    v-for="parent in parents"
                    :key="parent.role"
                    :href="pigeonsShow(parent.bird.id).url"
                    class="flex min-w-0 flex-col gap-0.5 rounded-2xl border bg-card px-3 py-2.5 hover:bg-accent/60"
                >
                    <span
                        class="text-[11px] font-bold tracking-[0.06em] text-muted-foreground"
                        >{{ parent.role }}</span
                    >
                    <b class="truncate text-[15px]">{{ parent.title }}</b>
                    <span v-if="parent.name" class="truncate text-[13px]">{{
                        parent.name
                    }}</span>
                    <span
                        v-if="parent.line"
                        class="truncate text-xs text-muted-foreground"
                        >{{ parent.line }}</span
                    >
                </Link>
            </div>

            <!-- At a glance -->
            <div
                class="grid grid-cols-4 rounded-2xl bg-navy px-1.5 py-3 text-white"
            >
                <span
                    v-for="stat in stats"
                    :key="stat.label"
                    class="flex flex-col items-center text-center"
                >
                    <b class="text-xl" :class="{ 'text-gold': stat.gold }">{{
                        stat.value
                    }}</b>
                    <span class="text-[11px] leading-tight text-white/70">{{
                        stat.label
                    }}</span>
                </span>
            </div>

            <!-- Winners bred by this pair -->
            <div
                v-if="goldenPair.winners.length"
                class="flex flex-col gap-2 rounded-2xl border border-gold/40 bg-gold/10 px-3.5 py-3"
            >
                <span class="text-[13px] font-bold"
                    >Winners bred by this pair</span
                >
                <ul class="flex flex-col gap-1.5">
                    <li
                        v-for="winner in goldenPair.winners"
                        :key="winner.id"
                        class="flex flex-wrap items-center gap-1.5"
                    >
                        <Link
                            :href="pigeonsShow(winner.id).url"
                            class="text-sm font-semibold hover:underline"
                        >
                            {{
                                winner.ring_number ||
                                winner.name ||
                                winner.personal_number
                            }}
                        </Link>
                        <MeritBadge
                            v-for="(merit, index) in winner.merits.slice(0, 3)"
                            :key="`${merit.type}-${index}`"
                            :merit="merit"
                        />
                    </li>
                </ul>
            </div>

            <!-- The nest now -->
            <section
                v-if="current && nest"
                aria-labelledby="now"
                class="flex flex-col gap-3 rounded-2xl border-2 bg-card p-3.5"
                :class="nowEdge"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <h2 id="now" class="text-[17px] font-bold">
                        Clutch {{ current.clutch_number }} · now
                    </h2>
                    <span
                        v-if="nowTag"
                        class="rounded-md px-2 py-0.5 text-xs font-bold"
                        :class="nowTag.tone"
                        >{{ nowTag.text }}</span
                    >
                </div>
                <p
                    v-if="current.is_fostered"
                    class="-mt-1.5 text-[13px] text-amber-800 dark:text-amber-300"
                >
                    Eggs of {{ pairName(current.biological_parents) }}, raised
                    here. Their youngsters get those parents.
                </p>

                <ol class="flex flex-col">
                    <li
                        v-for="(step, index) in timeline"
                        :key="step.label"
                        class="flex min-h-[46px] gap-3"
                    >
                        <span class="flex w-[22px] flex-col items-center">
                            <span
                                class="flex size-[22px] flex-none items-center justify-center rounded-full text-xs font-bold"
                                :class="{
                                    'bg-foreground text-background':
                                        step.state === 'done',
                                    'border-[3px] border-blue-600 bg-card dark:border-blue-400':
                                        step.state === 'current',
                                    'border-[3px] border-red-600 bg-card dark:border-red-400':
                                        step.state === 'late',
                                    'border-2 border-muted-foreground/40 bg-card':
                                        step.state === 'next',
                                }"
                            >
                                <Check
                                    v-if="step.state === 'done'"
                                    class="size-3.5"
                                    stroke-width="3"
                                    aria-hidden="true"
                                />
                            </span>
                            <span
                                v-if="index < timeline.length - 1"
                                class="w-0.5 flex-1"
                                :class="
                                    step.state === 'done'
                                        ? 'bg-foreground'
                                        : 'bg-border'
                                "
                            />
                        </span>
                        <span class="flex flex-col pb-2.5">
                            <span
                                class="text-sm"
                                :class="
                                    step.state === 'next'
                                        ? 'font-medium text-muted-foreground'
                                        : step.state === 'done'
                                          ? 'font-semibold'
                                          : 'font-bold'
                                "
                                >{{ step.label }}</span
                            >
                            <span class="text-xs text-muted-foreground">{{
                                step.when
                            }}</span>
                        </span>
                    </li>
                </ol>

                <div
                    v-if="nest.stage === 'feeding'"
                    class="flex flex-col gap-1.5"
                >
                    <span class="text-[13px] font-bold"
                        >Youngsters in the nest</span
                    >
                    <div class="grid grid-cols-2 gap-1.5">
                        <Link
                            v-for="bird in youngstersOf(current.id)"
                            :key="bird.id"
                            :href="pigeonsShow(bird.id).url"
                            class="flex h-11 items-center justify-center rounded-[10px] border bg-muted/50 px-2 text-[13px] font-semibold hover:bg-accent"
                            >{{ kidLabel(bird) }}</Link
                        >
                        <template v-if="!nest.ringed">
                            <span
                                v-for="n in 2"
                                :key="n"
                                class="flex h-11 items-center justify-center rounded-[10px] border border-dashed border-muted-foreground/60 text-[13px] text-muted-foreground"
                                >Youngster {{ n }} · no ring</span
                            >
                        </template>
                    </div>
                </div>

                <div class="flex flex-col gap-2">
                    <template v-for="action in nowActions" :key="action.key">
                        <Link
                            v-if="action.href"
                            :href="action.href"
                            class="flex h-[50px] items-center justify-center rounded-xl text-[15px] font-bold"
                            :class="ACTION_CLASS[action.kind]"
                            >{{ action.label }}</Link
                        >
                        <button
                            v-else
                            type="button"
                            class="flex h-[50px] items-center justify-center gap-2 rounded-xl text-[15px] font-bold disabled:opacity-60"
                            :class="ACTION_CLASS[action.kind]"
                            :disabled="busy !== null"
                            @click="action.run?.()"
                        >
                            <LoaderCircle
                                v-if="busy === action.key"
                                class="size-4 animate-spin"
                                aria-hidden="true"
                            />
                            {{ action.label }}
                        </button>
                    </template>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <button
                        v-if="nest.stage === 'sitting'"
                        type="button"
                        class="h-11 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                        @click="openFoster(current)"
                    >
                        Foster to…
                    </button>
                    <button
                        type="button"
                        class="h-11 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                        :class="{ 'col-span-2': nest.stage !== 'sitting' }"
                        @click="openEdit(current)"
                    >
                        Edit clutch
                    </button>
                </div>
            </section>

            <!-- Nest empty, pair together -->
            <section
                v-else-if="active"
                class="flex flex-col gap-3 rounded-2xl border bg-card p-3.5"
            >
                <div class="flex flex-col gap-0.5">
                    <h2 class="text-[17px] font-bold">Nest empty</h2>
                    <span class="text-[13px] text-muted-foreground">
                        {{
                            pairing.clutches.length
                                ? `${plural(pairing.clutches.length, 'clutch')} so far. Tap when the next eggs are laid.`
                                : 'Tap when the first eggs are laid.'
                        }}
                    </span>
                </div>
                <button
                    type="button"
                    class="flex h-[50px] items-center justify-center gap-2 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                    :disabled="busy !== null"
                    @click="layToday"
                >
                    <LoaderCircle
                        v-if="busy === `eggs-${pairing.id}`"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    Eggs laid today
                </button>
                <button
                    type="button"
                    class="h-11 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                    @click="openAdd"
                >
                    Another day, or eggs from another pair…
                </button>
            </section>

            <!-- Earlier clutches -->
            <section
                v-if="earlier.length"
                aria-labelledby="earlier"
                class="flex flex-col gap-1.5"
            >
                <h2
                    id="earlier"
                    class="px-1.5 text-[13px] font-bold tracking-[0.04em] text-muted-foreground uppercase"
                >
                    {{ current ? 'Earlier clutches' : 'Clutches' }}
                </h2>
                <div class="overflow-hidden rounded-2xl border bg-card">
                    <div
                        v-for="clutch in earlier"
                        :key="clutch.id"
                        class="flex flex-col gap-1.5 border-t px-3.5 py-3 first:border-t-0"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex flex-wrap items-center gap-1.5">
                                <b class="text-sm"
                                    >Clutch {{ clutch.clutch_number }}</b
                                >
                                <span
                                    class="rounded-md px-2 py-0.5 text-[11px] font-bold uppercase"
                                    :class="clutchTag(clutch).tone"
                                    >{{ clutchTag(clutch).text }}</span
                                >
                                <span
                                    v-if="clutch.is_fostered"
                                    class="rounded-md bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900 uppercase dark:bg-amber-400/15 dark:text-amber-200"
                                    >Fostered</span
                                >
                            </span>
                            <button
                                type="button"
                                class="flex size-9 items-center justify-center rounded-lg text-muted-foreground hover:bg-accent hover:text-foreground"
                                :aria-label="`Edit clutch ${clutch.clutch_number}`"
                                @click="openEdit(clutch)"
                            >
                                <Pencil class="size-4" />
                            </button>
                        </div>
                        <span class="text-xs text-muted-foreground">
                            {{ clutchDates(clutch)
                            }}<template v-if="clutch.is_fostered">
                                · eggs of
                                {{ pairName(clutch.biological_parents) }}
                            </template>
                        </span>
                        <p
                            v-if="clutch.notes"
                            class="text-xs text-muted-foreground italic"
                        >
                            {{ clutch.notes }}
                        </p>
                        <div
                            v-if="youngstersOf(clutch.id).length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Link
                                v-for="bird in youngstersOf(clutch.id)"
                                :key="bird.id"
                                :href="pigeonsShow(bird.id).url"
                                class="flex h-8 items-center rounded-lg border bg-muted/50 px-2.5 text-xs font-semibold hover:bg-accent"
                                >{{ kidLabel(bird) }}</Link
                            >
                        </div>
                        <Link
                            v-else-if="clutch.hatched_date"
                            :href="
                                ringHref(
                                    {
                                        id: pairing.id,
                                        sire_id: pairing.sire.id,
                                        dam_id: pairing.dam.id,
                                    },
                                    {
                                        ...clutch,
                                        hatched_date: day(clutch.hatched_date),
                                    },
                                )
                            "
                            class="self-start text-[13px] font-semibold underline underline-offset-2"
                            >Enter its youngsters</Link
                        >
                    </div>
                </div>
            </section>

            <!-- This pair's eggs, raised by other pairs -->
            <section
                v-if="pairing.foster_clutches?.length"
                aria-labelledby="raised-by-others"
                class="flex flex-col gap-1.5"
            >
                <h2
                    id="raised-by-others"
                    class="px-1.5 text-[13px] font-bold tracking-[0.04em] text-muted-foreground uppercase"
                >
                    Raised by other pairs
                </h2>
                <div class="overflow-hidden rounded-2xl border bg-card">
                    <div
                        v-for="clutch in pairing.foster_clutches"
                        :key="clutch.id"
                        class="flex flex-col gap-1.5 border-t px-3.5 py-3 first:border-t-0"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <b class="text-sm">
                                <Link
                                    v-if="clutch.pairing"
                                    :href="pairingsShow(clutch.pairing.id).url"
                                    class="hover:underline"
                                    >{{ pairName(clutch.pairing) }}</Link
                                >
                                · clutch {{ clutch.clutch_number }}
                            </b>
                            <span
                                class="rounded-md px-2 py-0.5 text-[11px] font-bold uppercase"
                                :class="clutchTag(clutch).tone"
                                >{{ clutchTag(clutch).text }}</span
                            >
                        </div>
                        <span class="text-xs text-muted-foreground">{{
                            clutchDates(clutch)
                        }}</span>
                        <div
                            v-if="youngstersOf(clutch.id).length"
                            class="flex flex-wrap gap-1.5"
                        >
                            <Link
                                v-for="bird in youngstersOf(clutch.id)"
                                :key="bird.id"
                                :href="pigeonsShow(bird.id).url"
                                class="flex h-8 items-center rounded-lg border bg-muted/50 px-2.5 text-xs font-semibold hover:bg-accent"
                                >{{ kidLabel(bird) }}</Link
                            >
                        </div>
                    </div>
                </div>
            </section>

            <p
                v-if="!pairing.clutches.length && !active"
                class="rounded-2xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
            >
                No clutches were recorded for this pair.
            </p>
        </div>

        <!-- Add a clutch -->
        <Dialog v-model:open="addOpen">
            <DialogContent :class="SHEET">
                <div class="pr-8">
                    <DialogTitle>Add a clutch</DialogTitle>
                    <DialogDescription
                        >Eggs laid by this pair, or eggs from another pair
                        raised here.</DialogDescription
                    >
                </div>
                <form class="flex flex-col gap-3" @submit.prevent="submitAdd">
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Eggs laid
                        <input
                            v-model="addForm.eggs_laid_date"
                            type="date"
                            :max="today"
                            :class="FIELD"
                        />
                        <InputError :message="addForm.errors.eggs_laid_date" />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        <span
                            >Hatched
                            <span class="font-normal text-muted-foreground"
                                >(if already)</span
                            ></span
                        >
                        <input
                            v-model="addForm.hatched_date"
                            type="date"
                            :min="addForm.eggs_laid_date"
                            :max="today"
                            :class="FIELD"
                        />
                        <InputError :message="addForm.errors.hatched_date" />
                    </label>
                    <label
                        class="flex items-center gap-2 text-sm font-semibold"
                    >
                        <input
                            v-model="addForm.is_fostered"
                            type="checkbox"
                            class="size-4.5 rounded border-input"
                        />
                        Eggs from another pair, raised here
                    </label>
                    <label
                        v-if="addForm.is_fostered"
                        class="flex flex-col gap-1.5 text-sm font-semibold"
                    >
                        Whose eggs
                        <select
                            v-model="addForm.biological_pairing_id"
                            required
                            :class="FIELD"
                        >
                            <option value="" disabled>Pick the pair</option>
                            <option
                                v-for="pair in activePairings"
                                :key="pair.id"
                                :value="pair.id"
                            >
                                {{ otherPairLabel(pair) }}
                            </option>
                        </select>
                        <InputError
                            :message="addForm.errors.biological_pairing_id"
                        />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Notes
                        <textarea
                            v-model="addForm.notes"
                            rows="2"
                            :class="TEXTAREA"
                        />
                    </label>
                    <button
                        type="submit"
                        class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                        :disabled="addForm.processing"
                    >
                        Add clutch
                    </button>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Edit a clutch -->
        <Dialog v-model:open="editOpen">
            <DialogContent :class="SHEET">
                <div class="pr-8">
                    <DialogTitle
                        >Clutch {{ editing?.clutch_number }}</DialogTitle
                    >
                    <DialogDescription
                        >Dates, how it went, and where the youngsters
                        went.</DialogDescription
                    >
                </div>
                <form class="flex flex-col gap-3" @submit.prevent="submitEdit">
                    <div class="grid grid-cols-2 gap-2">
                        <label
                            class="flex flex-col gap-1.5 text-sm font-semibold"
                        >
                            Eggs laid
                            <input
                                v-model="editForm.eggs_laid_date"
                                type="date"
                                :class="FIELD"
                            />
                        </label>
                        <label
                            class="flex flex-col gap-1.5 text-sm font-semibold"
                        >
                            <span class="flex items-center justify-between"
                                >Hatched
                                <button
                                    type="button"
                                    class="text-xs font-semibold underline underline-offset-2"
                                    @click="editForm.hatched_date = today"
                                >
                                    Today
                                </button></span
                            >
                            <input
                                v-model="editForm.hatched_date"
                                type="date"
                                :min="editForm.eggs_laid_date"
                                :class="FIELD"
                            />
                        </label>
                    </div>
                    <InputError :message="editForm.errors.eggs_laid_date" />
                    <InputError :message="editForm.errors.hatched_date" />
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        How it went
                        <select v-model="editForm.status" :class="FIELD">
                            <option value="pending">
                                Still in the nest (open)
                            </option>
                            <option value="successful">
                                Weaned (successful)
                            </option>
                            <option value="unsuccessful">
                                Clear eggs or lost (unsuccessful)
                            </option>
                        </select>
                        <InputError :message="editForm.errors.status" />
                    </label>
                    <label
                        v-if="editForm.status === 'successful'"
                        class="flex flex-col gap-1.5 text-sm font-semibold"
                    >
                        <span
                            >Youngsters went to
                            <span class="font-normal text-muted-foreground"
                                >(those entered are moved there)</span
                            ></span
                        >
                        <select
                            v-model="editForm.success_location_id"
                            :class="FIELD"
                        >
                            <option value="">Keep where they are</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="location.id"
                            >
                                {{ location.name
                                }}{{ location.type === 'olr' ? ' (OLR)' : '' }}
                            </option>
                        </select>
                        <InputError
                            :message="editForm.errors.success_location_id"
                        />
                    </label>
                    <label
                        class="flex items-center gap-2 text-sm font-semibold"
                    >
                        <input
                            v-model="editForm.is_fostered"
                            type="checkbox"
                            class="size-4.5 rounded border-input"
                        />
                        Eggs from another pair, raised here
                    </label>
                    <label
                        v-if="editForm.is_fostered"
                        class="flex flex-col gap-1.5 text-sm font-semibold"
                    >
                        Whose eggs
                        <select
                            v-model="editForm.biological_pairing_id"
                            required
                            :class="FIELD"
                        >
                            <option value="" disabled>Pick the pair</option>
                            <option
                                v-for="pair in activePairings"
                                :key="pair.id"
                                :value="pair.id"
                            >
                                {{ otherPairLabel(pair) }}
                            </option>
                        </select>
                        <InputError
                            :message="editForm.errors.biological_pairing_id"
                        />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Notes
                        <textarea
                            v-model="editForm.notes"
                            rows="2"
                            :class="TEXTAREA"
                        />
                    </label>
                    <button
                        type="submit"
                        class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                        :disabled="editForm.processing"
                    >
                        Save clutch
                    </button>
                    <button
                        v-if="editing && !youngstersOf(editing.id).length"
                        type="button"
                        class="h-10 text-sm font-semibold text-destructive hover:underline"
                        @click="askDeleteClutch"
                    >
                        Delete this clutch
                    </button>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Foster the eggs to another pair -->
        <Dialog v-model:open="fosterOpen">
            <DialogContent :class="SHEET">
                <div class="pr-8">
                    <DialogTitle>Foster to another pair</DialogTitle>
                    <DialogDescription>
                        The eggs of clutch {{ fostering?.clutch_number }} go
                        under another pair. They get a fostered clutch with
                        {{ name }} as the parents, so the youngsters are
                        recorded correctly.
                    </DialogDescription>
                </div>
                <form
                    class="flex flex-col gap-3"
                    @submit.prevent="submitFoster"
                >
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Raised by
                        <select
                            v-model="fosterForm.target"
                            required
                            :class="FIELD"
                        >
                            <option value="" disabled>Pick the pair</option>
                            <option
                                v-for="pair in activePairings"
                                :key="pair.id"
                                :value="pair.id"
                            >
                                {{ otherPairLabel(pair) }}
                            </option>
                        </select>
                    </label>
                    <p
                        v-if="!activePairings.length"
                        class="text-[13px] text-amber-800 dark:text-amber-300"
                    >
                        No other pair is together right now.
                    </p>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Eggs laid
                        <input
                            v-model="fosterForm.eggs_laid_date"
                            type="date"
                            :class="FIELD"
                        />
                        <InputError
                            :message="fosterForm.errors.eggs_laid_date"
                        />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Notes
                        <textarea
                            v-model="fosterForm.notes"
                            rows="2"
                            :class="TEXTAREA"
                        />
                    </label>
                    <button
                        type="submit"
                        class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                        :disabled="fosterForm.processing || !fosterForm.target"
                    >
                        Move the eggs
                    </button>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Are you sure? -->
        <Dialog v-model:open="confirmOpen">
            <DialogContent v-if="confirming" class="sm:max-w-md">
                <DialogTitle>{{ CONFIRM[confirming].title }}</DialogTitle>
                <DialogDescription>{{
                    CONFIRM[confirming].body
                }}</DialogDescription>
                <div class="flex justify-end gap-2 pt-2">
                    <button
                        type="button"
                        class="h-11 rounded-xl border px-4 text-sm font-semibold hover:bg-accent"
                        @click="confirming = null"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        class="flex h-11 items-center gap-2 rounded-xl px-4 text-sm font-bold disabled:opacity-60"
                        :class="
                            confirming === 'end'
                                ? 'bg-primary text-primary-foreground hover:bg-primary/90'
                                : 'bg-destructive text-white hover:bg-destructive/90'
                        "
                        :disabled="confirmBusy"
                        @click="runConfirm"
                    >
                        <LoaderCircle
                            v-if="confirmBusy"
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        {{ CONFIRM[confirming].action }}
                    </button>
                </div>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
