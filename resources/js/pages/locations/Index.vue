<script setup lang="ts">
// The sections of the loft: how many cocks, hens and unsexed birds each holds. Open a section to see its birds,
// tick some (in any section) and move them in one go.
import InputError from '@/components/InputError.vue';
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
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
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AppLayout from '@/layouts/AppLayout.vue';
import { statusStyle } from '@/lib/pigeon-status';
import {
    destroy as locationsDestroy,
    index as locationsIndex,
    show as locationsShow,
    store as locationsStore,
    update as locationsUpdate,
} from '@/routes/locations';
import { store as locationPigeonsStore } from '@/routes/locations/pigeons';
import type { BreadcrumbItem } from '@/types';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, LoaderCircle, Pencil, Plus } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

interface Location {
    id: number;
    name: string;
    type: 'manual' | 'olr';
    is_breeding: boolean;
    description: string | null;
    pigeons_count: number;
    pairings_count: number;
    clutches_count: number;
    active_pairs_count: number;
}

interface SectionCounts {
    in_loft: number;
    cocks: number;
    hens: number;
    unsexed: number;
    statuses: Record<string, number>;
}

type Bird = PigeonSearchItem & { status: string };

const props = defineProps<{
    locations: Location[];
    // Birds in the loft per section id ("none": not in a section)
    counts: Record<string, SectionCounts>;
    birds?: Record<string, Bird[]>;
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Locations', href: locationsIndex().url },
];

const plural = (n: number, word: string) => `${n} ${word}${n === 1 ? '' : 's'}`;

const EMPTY: SectionCounts = {
    in_loft: 0,
    cocks: 0,
    hens: 0,
    unsexed: 0,
    statuses: {},
};

const totalBirds = computed(() =>
    Object.values(props.counts).reduce((sum, count) => sum + count.in_loft, 0),
);

// A line under the counts: what the section is for, or what its birds are doing
const describe = (location: Location | null, counts: SectionCounts) => {
    if (location?.type === 'olr')
        return 'At the organizer’s loft · set by the race';
    const parts: string[] = [];
    if (location?.is_breeding && location.active_pairs_count)
        parts.push(`${plural(location.active_pairs_count, 'pair')} together`);
    const statuses = Object.entries(counts.statuses)
        .slice(0, 2)
        .map(
            ([status, n]) => `${n} ${statusStyle(status).label.toLowerCase()}`,
        );
    parts.push(...statuses);
    if (location?.description) parts.unshift(location.description);
    return parts.join(' · ') || 'No birds here yet';
};

interface SectionCard {
    key: string;
    // Null for the birds not in any section
    location: Location | null;
    name: string;
    counts: SectionCounts;
    desc: string;
}

const sections = computed(() => {
    const list: SectionCard[] = props.locations.map((location) => {
        const counts = props.counts[String(location.id)] ?? EMPTY;
        return {
            key: String(location.id),
            location,
            name: location.name,
            counts,
            desc: describe(location, counts),
        };
    });
    const loose = props.counts.none;
    if (loose?.in_loft)
        list.push({
            key: 'none',
            location: null,
            name: 'Not in a section',
            counts: loose,
            desc: describe(null, loose),
        });
    return list;
});

// ---- Open a section: its birds load the first time ----

const open = ref<string | null>(null);
const loading = ref(false);

// The birds aren't part of an ordinary page load, so they are fetched again after a change
const loadBirds = () => {
    if (loading.value) return;
    router.reload({
        only: ['birds'],
        onStart: () => (loading.value = true),
        onFinish: () => (loading.value = false),
    });
};

const toggle = (key: string) => {
    open.value = open.value === key ? null : key;
    if (open.value && !props.birds) loadBirds();
};

const birdsOf = (key: string) => props.birds?.[key] ?? [];

const SEX: Record<string, string> = { male: 'Cock', female: 'Hen' };

// ---- Tick birds, then move them ----

const selected = ref(new Set<number>());

const toggleBird = (id: number) => {
    if (selected.value.has(id)) selected.value.delete(id);
    else selected.value.add(id);
};

const moving = ref(false);

const moveTo = (location: Location) => {
    const ids = [...selected.value];
    router.post(
        locationPigeonsStore({ location: location.id }).url,
        { pigeon_ids: ids },
        {
            preserveScroll: true,
            onStart: () => (moving.value = true),
            onFinish: () => (moving.value = false),
            onSuccess: () => {
                selected.value = new Set();
                toast.success(
                    `${plural(ids.length, 'bird')} moved to ${location.name}`,
                );
                if (open.value) loadBirds();
            },
            onError: (errors) =>
                toast.error(
                    errors.pigeon_ids ?? 'That didn’t save. Try again.',
                ),
        },
    );
};

// Sections birds can be moved to (one-loft races are set by the race)
const targets = computed(() =>
    props.locations.filter((location) => location.type === 'manual'),
);

// ---- New section, edit, delete ----

const FIELD =
    'h-12 w-full rounded-xl border bg-background px-3 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring';
const SHEET =
    'top-auto bottom-0 flex max-h-[92dvh] translate-y-0 flex-col gap-4 overflow-y-auto rounded-b-none p-4 sm:top-[12vh] sm:bottom-auto sm:max-w-md sm:rounded-lg';

const editing = ref<Location | null>(null);
const formOpen = ref(false);
const form = useForm({ name: '', description: '', is_breeding: false });

const openNew = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    formOpen.value = true;
};

const openEdit = (location: Location) => {
    editing.value = location;
    form.clearErrors();
    form.name = location.name;
    form.description = location.description ?? '';
    form.is_breeding = location.is_breeding;
    formOpen.value = true;
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formOpen.value = false;
            toast.success(editing.value ? 'Section saved' : 'Section added');
            if (open.value) loadBirds();
        },
    };
    if (editing.value)
        form.patch(locationsUpdate(editing.value.id).url, options);
    else form.post(locationsStore().url, options);
};

const inUse = (location: Location) =>
    location.pigeons_count + location.pairings_count + location.clutches_count >
    0;

const deleting = ref(false);

const destroy = () => {
    if (!editing.value) return;
    router.delete(locationsDestroy(editing.value.id).url, {
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
        onSuccess: () => {
            formOpen.value = false;
            toast.success('Section deleted');
        },
        onError: (errors) =>
            toast.error(errors.location ?? 'That section can’t be deleted.'),
    });
};
</script>

<template>
    <Head title="Locations" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div
            class="mx-auto flex w-full max-w-3xl flex-col gap-2.5 px-3 pt-4 md:px-4 md:pt-6"
            :class="selected.size ? 'pb-28' : 'pb-8'"
        >
            <div class="flex items-center justify-between gap-3 px-1.5 pb-1">
                <div class="flex flex-col">
                    <h1 class="text-[26px] leading-8 font-bold">Locations</h1>
                    <span class="text-[13px] text-muted-foreground"
                        >{{ plural(locations.length, 'section') }} ·
                        {{ plural(totalBirds, 'bird') }} in the loft</span
                    >
                </div>
                <button
                    type="button"
                    class="flex h-11 items-center gap-1.5 rounded-[10px] border bg-card px-3.5 text-sm font-bold hover:bg-accent"
                    @click="openNew"
                >
                    <Plus class="size-4" aria-hidden="true" />
                    New section
                </button>
            </div>

            <div
                v-if="!sections.length"
                class="flex flex-col items-center gap-2 rounded-2xl border border-dashed px-4 py-12 text-center"
            >
                <p class="text-[15px] font-semibold">No sections yet</p>
                <p class="max-w-sm text-sm text-muted-foreground">
                    Add the lofts or sections you keep birds in (race loft,
                    breeding loft, youngsters) to count and move them by
                    section.
                </p>
            </div>

            <article
                v-for="section in sections"
                :key="section.key"
                class="overflow-hidden rounded-2xl border bg-card"
                :class="{ 'border-foreground/70': open === section.key }"
            >
                <button
                    type="button"
                    class="flex w-full flex-col gap-2 px-3.5 py-3 text-left"
                    :aria-expanded="open === section.key"
                    @click="toggle(section.key)"
                >
                    <span class="flex items-center gap-2">
                        <b class="flex-1 text-base">{{ section.name }}</b>
                        <span
                            v-if="section.location?.is_breeding"
                            class="rounded-md bg-pink-100 px-1.5 py-0.5 text-[11px] font-bold text-pink-700 dark:bg-pink-500/15 dark:text-pink-300"
                            >BREEDING</span
                        >
                        <span
                            v-if="section.location?.type === 'olr'"
                            class="rounded-md bg-sky-100 px-1.5 py-0.5 text-[11px] font-bold text-sky-800 dark:bg-sky-500/15 dark:text-sky-300"
                            >OLR</span
                        >
                        <ChevronDown
                            class="size-4.5 text-muted-foreground transition-transform"
                            :class="{ 'rotate-180': open === section.key }"
                            aria-hidden="true"
                        />
                    </span>
                    <span class="grid grid-cols-3 gap-1.5">
                        <span class="flex flex-col">
                            <b class="text-xl">{{ section.counts.cocks }}</b>
                            <span class="text-xs text-muted-foreground"
                                >cocks</span
                            >
                        </span>
                        <span class="flex flex-col">
                            <b class="text-xl">{{ section.counts.hens }}</b>
                            <span class="text-xs text-muted-foreground"
                                >hens</span
                            >
                        </span>
                        <span class="flex flex-col">
                            <b class="text-xl">{{ section.counts.unsexed }}</b>
                            <span class="text-xs text-muted-foreground"
                                >not sexed</span
                            >
                        </span>
                    </span>
                    <span class="text-xs text-muted-foreground">{{
                        section.desc
                    }}</span>
                </button>

                <div v-if="open === section.key" class="border-t">
                    <div
                        v-if="loading && !birds"
                        class="flex items-center justify-center gap-2 py-6 text-sm text-muted-foreground"
                    >
                        <LoaderCircle
                            class="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        Loading the birds…
                    </div>
                    <p
                        v-else-if="!birdsOf(section.key).length"
                        class="px-3.5 py-5 text-center text-sm text-muted-foreground"
                    >
                        No birds in the loft here.
                    </p>
                    <label
                        v-for="bird in birdsOf(section.key)"
                        :key="bird.id"
                        class="flex cursor-pointer items-start gap-3 border-t px-3.5 py-2.5 first:border-t-0 hover:bg-accent/50"
                    >
                        <input
                            type="checkbox"
                            class="mt-0.5 size-5.5 flex-none accent-[var(--color-navy)]"
                            :checked="selected.has(bird.id)"
                            :aria-label="`Select ${bird.ring_number || bird.name || 'this bird'}`"
                            @change="toggleBird(bird.id)"
                        />
                        <PigeonSearchResult
                            :pigeon="bird"
                            class="min-w-0 flex-1"
                        >
                            <template #aside>
                                <span
                                    v-if="SEX[bird.gender ?? '']"
                                    class="rounded-[5px] bg-muted px-1.5 py-px text-[11px] font-semibold"
                                    >{{ SEX[bird.gender ?? ''] }}</span
                                >
                            </template>
                        </PigeonSearchResult>
                    </label>
                    <div
                        v-if="section.location"
                        class="grid grid-cols-2 gap-2 border-t px-3.5 pt-2.5 pb-3.5"
                    >
                        <Link
                            :href="locationsShow(section.location.id).url"
                            class="flex h-11 items-center justify-center rounded-[10px] border text-sm font-semibold hover:bg-accent"
                            >Add birds here</Link
                        >
                        <button
                            v-if="section.location.type === 'manual'"
                            type="button"
                            class="flex h-11 items-center justify-center gap-1.5 rounded-[10px] border text-sm font-semibold hover:bg-accent"
                            @click="openEdit(section.location)"
                        >
                            <Pencil class="size-3.5" aria-hidden="true" />
                            Edit section
                        </button>
                        <Link
                            v-else
                            :href="locationsShow(section.location.id).url"
                            class="flex h-11 items-center justify-center rounded-[10px] border text-sm font-semibold hover:bg-accent"
                            >All
                            {{ section.location.pigeons_count }} birds</Link
                        >
                    </div>
                </div>
            </article>
        </div>

        <!-- Ticked birds: move them -->
        <div
            v-if="selected.size"
            class="fixed inset-x-3 bottom-[calc(4.75rem+env(safe-area-inset-bottom))] z-30 mx-auto flex max-w-3xl items-center gap-2.5 rounded-2xl bg-navy py-2.5 pr-2.5 pl-4 text-white shadow-[0_8px_20px_rgba(20,36,58,0.3)] md:bottom-4"
        >
            <span class="flex-1 text-sm font-bold"
                >{{ plural(selected.size, 'bird') }} selected</span
            >
            <button
                type="button"
                class="h-11 rounded-[10px] border border-white/25 px-3 text-sm font-semibold hover:bg-white/10"
                @click="selected = new Set()"
            >
                Clear
            </button>
            <DropdownMenu>
                <DropdownMenuTrigger
                    class="flex h-11 items-center gap-1.5 rounded-[10px] bg-gold px-3.5 text-sm font-bold text-navy disabled:opacity-60"
                    :disabled="moving || !targets.length"
                >
                    <LoaderCircle
                        v-if="moving"
                        class="size-4 animate-spin"
                        aria-hidden="true"
                    />
                    Move to…
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-56">
                    <DropdownMenuLabel>Move to</DropdownMenuLabel>
                    <DropdownMenuItem
                        v-for="location in targets"
                        :key="location.id"
                        @select="moveTo(location)"
                    >
                        {{ location.name }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <!-- New section / edit -->
        <Dialog v-model:open="formOpen">
            <DialogContent :class="SHEET">
                <div class="pr-8">
                    <DialogTitle>{{
                        editing ? `Edit ${editing.name}` : 'New section'
                    }}</DialogTitle>
                    <DialogDescription
                        >A loft or section you keep birds in.</DialogDescription
                    >
                </div>
                <form class="flex flex-col gap-3" @submit.prevent="submit">
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        Name
                        <input
                            v-model="form.name"
                            required
                            autocomplete="off"
                            placeholder="e.g. Race loft, Youngster loft"
                            :class="FIELD"
                        />
                        <InputError :message="form.errors.name" />
                    </label>
                    <label class="flex flex-col gap-1.5 text-sm font-semibold">
                        <span
                            >Description
                            <span class="font-normal text-muted-foreground"
                                >(optional)</span
                            ></span
                        >
                        <textarea
                            v-model="form.description"
                            rows="2"
                            class="w-full rounded-xl border bg-background px-3 py-2 text-base font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                    </label>
                    <label class="flex items-start gap-2.5 text-sm">
                        <input
                            v-model="form.is_breeding"
                            type="checkbox"
                            class="mt-0.5 size-4.5 rounded border-input"
                        />
                        <span class="flex flex-col gap-0.5">
                            <b>Breeding section</b>
                            <span class="text-xs text-muted-foreground"
                                >Gets its own tab on the breeding board. Pairs
                                put together there move here.</span
                            >
                        </span>
                    </label>
                    <button
                        type="submit"
                        class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-60"
                        :disabled="form.processing"
                    >
                        {{ editing ? 'Save section' : 'Add section' }}
                    </button>
                    <template v-if="editing">
                        <button
                            v-if="!inUse(editing)"
                            type="button"
                            class="h-10 text-sm font-semibold text-destructive hover:underline disabled:opacity-60"
                            :disabled="deleting"
                            @click="destroy"
                        >
                            Delete this section
                        </button>
                        <p
                            v-else
                            class="text-center text-xs text-muted-foreground"
                        >
                            Birds, pairs or clutches are still recorded here, so
                            it can’t be deleted. Move them first.
                        </p>
                    </template>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
