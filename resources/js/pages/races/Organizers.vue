<script setup lang="ts">
// The clubs and one-loft organizers the user races with, and their races
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/composables/useToast';
import AppLayout from '@/layouts/AppLayout.vue';
import { KIND_TAGS, kindTagClass } from '@/lib/races';
import { safeHttpUrl } from '@/lib/utils';
import { index as racesIndex, show as racesShow } from '@/routes/races';
import {
    destroy as organizersDestroy,
    index as organizersIndex,
    store as organizersStore,
    update as organizersUpdate,
} from '@/routes/races/organizers';
import { type BreadcrumbItem } from '@/types';
import type { Option, RaceKind, RaceStatus } from '@/types/races';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    ExternalLink,
    MapPin,
    Pencil,
    Plus,
    Trash2,
    Users,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

type OrganizerKind = 'club' | 'one_loft';

interface OrganizerRow {
    id: number;
    kind: OrganizerKind;
    name: string;
    location: string | null;
    country: string | null;
    website: string | null;
    description: string | null;
    races_count: number;
    races: { id: number; kind: RaceKind; name: string; status: RaceStatus }[];
}

const props = defineProps<{
    organizers: OrganizerRow[];
    kinds: Option[];
}>();

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Races', href: racesIndex().url },
    { title: 'Clubs & organizers', href: organizersIndex().url },
];

const { success } = useToast();

const GROUPS: Record<OrganizerKind, { title: string; empty: string }> = {
    club: {
        title: 'Clubs',
        empty: 'No clubs yet. Add the club you fly club races and derbies with.',
    },
    one_loft: {
        title: 'One-loft organizers',
        empty: 'No one-loft organizers yet. Add the lofts you enter one-loft races at.',
    },
};

const groups = computed(() =>
    (['club', 'one_loft'] as OrganizerKind[]).map((kind) => ({
        kind,
        ...GROUPS[kind],
        organizers: props.organizers.filter(
            (organizer) => organizer.kind === kind,
        ),
    })),
);

const kindLabel = (kind: OrganizerKind) =>
    props.kinds.find((option) => option.value === kind)?.label ?? kind;

const place = (organizer: OrganizerRow) =>
    [organizer.location, organizer.country].filter(Boolean).join(', ');

const STATUS_LABELS: Record<RaceStatus, string> = {
    active: 'Active',
    completed: 'Finished',
    cancelled: 'Cancelled',
};

// ---- Add / edit ----

const open = ref(false);
const editing = ref<OrganizerRow | null>(null);

const form = useForm({
    kind: 'club' as OrganizerKind,
    name: '',
    location: '',
    country: '',
    website: '',
    description: '',
});

const add = (kind: OrganizerKind) => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.kind = kind;
    open.value = true;
};

const edit = (organizer: OrganizerRow) => {
    editing.value = organizer;
    form.clearErrors();
    form.kind = organizer.kind;
    form.name = organizer.name;
    form.location = organizer.location ?? '';
    form.country = organizer.country ?? '';
    form.website = organizer.website ?? '';
    form.description = organizer.description ?? '';
    open.value = true;
};

const submit = () => {
    const options = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false;
            success(
                editing.value ? `${form.name} updated.` : `${form.name} added.`,
            );
        },
    };

    if (editing.value) {
        // The kind is set when the organizer is added
        form.transform((data) => ({ ...data, kind: undefined })).patch(
            organizersUpdate({ organizer: editing.value.id }).url,
            options,
        );
    } else {
        form.transform((data) => data).post(organizersStore().url, options);
    }
};

// ---- Delete ----

const toDelete = ref<OrganizerRow | null>(null);

const deleteOrganizer = () => {
    const organizer = toDelete.value;
    if (!organizer) return;
    router.delete(organizersDestroy({ organizer: organizer.id }).url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            toDelete.value = null;
            success(`${organizer.name} deleted.`);
        },
    });
};
</script>

<template>
    <Head title="Clubs & organizers" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 p-4 sm:p-6">
            <header
                class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
            >
                <div class="space-y-1">
                    <Link
                        :href="racesIndex().url"
                        class="text-sm text-muted-foreground hover:text-foreground"
                        >← Races</Link
                    >
                    <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                        Clubs & organizers
                    </h1>
                    <p class="text-sm text-muted-foreground">
                        Who runs your races. A one-loft organizer has its own
                        loft location, where your entered birds go.
                    </p>
                </div>
            </header>

            <section
                v-for="group in groups"
                :key="group.kind"
                :aria-labelledby="`${group.kind}-heading`"
                class="space-y-3"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2 :id="`${group.kind}-heading`" class="text-lg font-bold">
                        {{ group.title }}
                        <span class="font-medium text-muted-foreground"
                            >({{ group.organizers.length }})</span
                        >
                    </h2>
                    <Button variant="outline" size="sm" @click="add(group.kind)"
                        ><Plus class="size-4" /> Add
                        {{ kindLabel(group.kind).toLowerCase() }}</Button
                    >
                </div>

                <p
                    v-if="!group.organizers.length"
                    class="rounded-xl border border-dashed py-8 text-center text-sm text-muted-foreground"
                >
                    {{ group.empty }}
                </p>

                <ul v-else class="grid gap-3 md:grid-cols-2">
                    <li
                        v-for="organizer in group.organizers"
                        :key="organizer.id"
                        class="flex flex-col gap-3 rounded-xl border bg-card p-4"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <h3 class="truncate font-bold">
                                    {{ organizer.name }}
                                </h3>
                                <p
                                    v-if="place(organizer)"
                                    class="flex items-center gap-1 text-sm text-muted-foreground"
                                >
                                    <MapPin class="size-3.5 flex-none" />
                                    <span class="truncate">{{
                                        place(organizer)
                                    }}</span>
                                </p>
                                <a
                                    v-if="safeHttpUrl(organizer.website)"
                                    :href="safeHttpUrl(organizer.website)"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="flex items-center gap-1 text-sm font-medium underline-offset-4 hover:underline"
                                >
                                    <ExternalLink class="size-3.5 flex-none" />
                                    <span class="truncate">{{
                                        organizer.website
                                    }}</span>
                                </a>
                            </div>
                            <div class="flex flex-none gap-1">
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    :aria-label="`Edit ${organizer.name}`"
                                    @click="edit(organizer)"
                                    ><Pencil class="size-4"
                                /></Button>
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    class="text-muted-foreground hover:text-destructive"
                                    :aria-label="`Delete ${organizer.name}`"
                                    @click="toDelete = organizer"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>

                        <p
                            v-if="organizer.description"
                            class="line-clamp-3 text-sm whitespace-pre-line text-muted-foreground"
                        >
                            {{ organizer.description }}
                        </p>

                        <div class="mt-auto border-t pt-3">
                            <p
                                v-if="!organizer.races.length"
                                class="flex items-center gap-1.5 text-sm text-muted-foreground"
                            >
                                <Users class="size-4" /> No races yet
                            </p>
                            <ul v-else class="space-y-1.5">
                                <li
                                    v-for="race in organizer.races"
                                    :key="race.id"
                                    class="flex items-center gap-2 text-sm"
                                >
                                    <span
                                        :class="[
                                            kindTagClass,
                                            KIND_TAGS[race.kind].className,
                                            'px-1.5 py-0.5 text-[10px]',
                                        ]"
                                        >{{ KIND_TAGS[race.kind].label }}</span
                                    >
                                    <Link
                                        :href="racesShow({ race: race.id }).url"
                                        class="min-w-0 flex-1 truncate font-medium hover:underline"
                                        >{{ race.name }}</Link
                                    >
                                    <span
                                        v-if="race.status !== 'active'"
                                        class="text-xs text-muted-foreground"
                                        >{{ STATUS_LABELS[race.status] }}</span
                                    >
                                </li>
                            </ul>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <!-- Add / edit -->
        <Dialog v-model:open="open">
            <DialogContent class="sm:max-w-lg">
                <form class="space-y-4" @submit.prevent="submit">
                    <DialogHeader>
                        <DialogTitle>{{
                            editing
                                ? `Edit ${editing.name}`
                                : `Add a ${kindLabel(form.kind).toLowerCase()}`
                        }}</DialogTitle>
                        <DialogDescription>
                            <template v-if="form.kind === 'one_loft'"
                                >A loft location is made for it, named after it.
                                Birds you enter in its races move
                                there.</template
                            >
                            <template v-else
                                >The club you fly club races, derbies or
                                trainings with.</template
                            >
                        </DialogDescription>
                    </DialogHeader>

                    <div
                        v-if="!editing"
                        role="radiogroup"
                        aria-label="Kind"
                        class="grid grid-cols-2 gap-2"
                    >
                        <button
                            v-for="option in kinds"
                            :key="option.value"
                            type="button"
                            role="radio"
                            :aria-checked="form.kind === option.value"
                            class="h-10 rounded-md border text-sm font-semibold"
                            :class="
                                form.kind === option.value
                                    ? 'border-2 border-primary bg-secondary/40'
                                    : 'hover:bg-accent'
                            "
                            @click="form.kind = option.value as OrganizerKind"
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <InputError :message="form.errors.kind" />

                    <div class="grid gap-1.5">
                        <Label for="organizer-name">Name</Label>
                        <Input
                            id="organizer-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <Label for="organizer-location">Location</Label>
                            <Input
                                id="organizer-location"
                                v-model="form.location"
                                maxlength="255"
                                placeholder="Town or province"
                            />
                            <InputError :message="form.errors.location" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="organizer-country">Country</Label>
                            <Input
                                id="organizer-country"
                                v-model="form.country"
                                maxlength="255"
                            />
                            <InputError :message="form.errors.country" />
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="organizer-website">Website</Label>
                        <Input
                            id="organizer-website"
                            v-model="form.website"
                            type="text"
                            inputmode="url"
                            maxlength="255"
                            placeholder="https://"
                        />
                        <InputError :message="form.errors.website" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="organizer-description">Notes</Label>
                        <Textarea
                            id="organizer-description"
                            v-model="form.description"
                            rows="3"
                            maxlength="5000"
                        />
                        <InputError :message="form.errors.description" />
                    </div>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing">{{
                            editing ? 'Save' : 'Add'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Delete -->
        <Dialog
            :open="toDelete !== null"
            @update:open="(value: boolean) => !value && (toDelete = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete {{ toDelete?.name }}?</DialogTitle>
                    <DialogDescription>
                        <template v-if="toDelete?.races_count">
                            Its {{ toDelete.races_count }} race{{
                                toDelete.races_count === 1 ? '' : 's'
                            }}
                            stay, without an organizer.
                        </template>
                        <template v-if="toDelete?.kind === 'one_loft'">
                            Its loft location stays too, for the birds still
                            there.</template
                        >
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="toDelete = null"
                        >Cancel</Button
                    >
                    <Button variant="destructive" @click="deleteOrganizer"
                        >Delete</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
