<script setup lang="ts">
// A race's details: name, organizer, dates, status, fee, links and the missing rule. A club season, derby and training log
// can be turned into one another; a one-loft race stays one.
import FormActionBar from '@/components/FormActionBar.vue';
import InputError from '@/components/InputError.vue';
import RaceLinksField from '@/components/races/RaceLinksField.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import AppLayout from '@/layouts/AppLayout.vue';
import {
    destroy as racesDestroy,
    edit as racesEdit,
    index as racesIndex,
    show as racesShow,
    update as racesUpdate,
} from '@/routes/races';
import { type BreadcrumbItem } from '@/types';
import type {
    Organizer,
    RaceDetails,
    RaceKind,
    RaceKindOption,
    RaceStatus,
} from '@/types/races';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Trash2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    race: RaceDetails;
    kinds: RaceKindOption[];
    organizers: Organizer[];
}>();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: 'Races', href: racesIndex().url },
    { title: props.race.name, href: racesShow({ race: props.race.id }).url },
    { title: 'Edit', href: racesEdit({ race: props.race.id }).url },
]);

const NEW_ORGANIZER = 'new';

const STATUSES: { value: RaceStatus; label: string; description: string }[] = [
    {
        value: 'active',
        label: 'Active',
        description: 'Still flying. Shown in “Needs you”.',
    },
    {
        value: 'completed',
        label: 'Finished',
        description:
            'Over. Superset and Finisher are suggested from its standings.',
    },
    {
        value: 'cancelled',
        label: 'Cancelled',
        description: 'Called off. Kept for the record.',
    },
];

const selectClass =
    'flex h-10 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const form = useForm({
    kind: props.race.kind,
    name: props.race.name,
    race_organizer_id: (props.race.race_organizer_id ?? '') as
        | number
        | ''
        | typeof NEW_ORGANIZER,
    organizer_name: '',
    starts_on: props.race.starts_on ?? '',
    ends_on: props.race.ends_on ?? '',
    status: props.race.status,
    field_size: (props.race.field_size ?? '') as number | '',
    entry_fee: (props.race.entry_fee !== null
        ? Number(props.race.entry_fee)
        : '') as number | '',
    suggest_missing: props.race.suggest_missing,
    notes: props.race.notes ?? '',
    links: props.race.links.map((link) => ({
        label: link.label ?? '',
        url: link.url,
    })),
});

const oneLoft = props.race.kind === 'one_loft';
// The kinds this race can become
const kindOptions = computed(() =>
    props.kinds.filter((option) =>
        oneLoft ? option.value === 'one_loft' : option.value !== 'one_loft',
    ),
);
const kind = computed(
    () =>
        props.kinds.find((option) => option.value === form.kind) ??
        props.kinds[0],
);

const organizerLabel: Record<RaceKind, string> = {
    one_loft: 'Organizer',
    club: 'Club',
    derby: 'Club',
    training: 'Club (optional)',
};

// A one-loft race is run by a one-loft organizer; club seasons, derbies and training logs by a club
const organizers = computed(() =>
    props.organizers.filter(
        (organizer) => organizer.kind === (kind.value.organizer_kind ?? 'club'),
    ),
);

watch(
    () => form.kind,
    () => {
        if (
            form.race_organizer_id !== NEW_ORGANIZER &&
            form.race_organizer_id !== '' &&
            !organizers.value.some(
                (organizer) => organizer.id === form.race_organizer_id,
            )
        ) {
            form.race_organizer_id = '';
        }
    },
);

const submit = () => {
    form.transform((data) => ({
        ...data,
        kind: oneLoft ? undefined : data.kind,
        race_organizer_id:
            data.race_organizer_id === NEW_ORGANIZER ||
            data.race_organizer_id === ''
                ? null
                : data.race_organizer_id,
        organizer_name:
            data.race_organizer_id === NEW_ORGANIZER
                ? data.organizer_name
                : null,
    })).patch(racesUpdate({ race: props.race.id }).url);
};

// ---- Delete ----

const confirmDelete = ref(false);
const deleting = ref(false);

const deleteRace = () => {
    deleting.value = true;
    router.delete(racesDestroy({ race: props.race.id }).url, {
        onFinish: () => (deleting.value = false),
    });
};
</script>

<template>
    <Head :title="`Edit ${race.name}`" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <form
            class="mx-auto flex w-full max-w-3xl flex-col gap-6 p-4 pb-32 sm:p-6 md:pb-6"
            @submit.prevent="submit"
        >
            <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">
                Edit race
            </h1>

            <!-- Kind -->
            <section
                v-if="!oneLoft"
                aria-labelledby="kind-heading"
                class="space-y-3"
            >
                <h2 id="kind-heading" class="font-bold">Kind</h2>
                <div
                    role="radiogroup"
                    aria-labelledby="kind-heading"
                    class="grid gap-2.5 sm:grid-cols-3"
                >
                    <button
                        v-for="option in kindOptions"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="form.kind === option.value"
                        class="flex flex-col items-start gap-1 rounded-xl border bg-card p-3.5 text-left"
                        :class="
                            form.kind === option.value
                                ? 'border-2 border-primary ring-3 ring-secondary'
                                : 'hover:border-foreground/30'
                        "
                        @click="form.kind = option.value"
                    >
                        <span class="font-bold">{{ option.label }}</span>
                        <span class="text-sm leading-5 text-muted-foreground">{{
                            option.description
                        }}</span>
                    </button>
                </div>
                <p
                    v-if="form.kind !== race.kind"
                    class="text-sm text-muted-foreground"
                >
                    The flights and results stay as they are. Standings and the
                    race sheet follow the new kind.
                </p>
                <InputError :message="form.errors.kind" />
            </section>

            <!-- Details -->
            <section
                aria-labelledby="details-heading"
                class="space-y-4 rounded-xl border bg-card p-5"
            >
                <h2 id="details-heading" class="font-bold">Details</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid content-start gap-1.5 sm:col-span-2">
                        <Label for="race-name">Name</Label>
                        <Input
                            id="race-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                            class="h-10"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-organizer">{{
                            organizerLabel[form.kind]
                        }}</Label>
                        <select
                            id="race-organizer"
                            v-model="form.race_organizer_id"
                            :class="selectClass"
                        >
                            <option value="">
                                {{ oneLoft ? 'No organizer' : 'No club' }}
                            </option>
                            <option
                                v-for="organizer in organizers"
                                :key="organizer.id"
                                :value="organizer.id"
                            >
                                {{ organizer.name }}
                            </option>
                            <option :value="NEW_ORGANIZER">
                                + Add a new one
                            </option>
                        </select>
                        <Input
                            v-if="form.race_organizer_id === NEW_ORGANIZER"
                            v-model="form.organizer_name"
                            maxlength="255"
                            :aria-label="
                                oneLoft ? 'New organizer name' : 'New club name'
                            "
                            :placeholder="
                                oneLoft ? 'Organizer name' : 'Club name'
                            "
                            class="h-10"
                        />
                        <InputError
                            :message="
                                form.errors.race_organizer_id ??
                                form.errors.organizer_name
                            "
                        />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-status">Status</Label>
                        <select
                            id="race-status"
                            v-model="form.status"
                            :class="selectClass"
                            aria-describedby="race-status-help"
                        >
                            <option
                                v-for="status in STATUSES"
                                :key="status.value"
                                :value="status.value"
                            >
                                {{ status.label }}
                            </option>
                        </select>
                        <p
                            id="race-status-help"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                STATUSES.find(
                                    (status) => status.value === form.status,
                                )?.description
                            }}
                        </p>
                        <InputError :message="form.errors.status" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-starts">Starts</Label>
                        <Input
                            id="race-starts"
                            v-model="form.starts_on"
                            type="date"
                            class="h-10"
                        />
                        <InputError :message="form.errors.starts_on" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="race-ends">Ends</Label>
                        <Input
                            id="race-ends"
                            v-model="form.ends_on"
                            type="date"
                            :min="form.starts_on || undefined"
                            class="h-10"
                        />
                        <InputError :message="form.errors.ends_on" />
                    </div>
                    <div
                        v-if="form.kind !== 'training'"
                        class="grid content-start gap-1.5"
                    >
                        <Label for="race-fee">Entry fee per bird (₱)</Label>
                        <Input
                            id="race-fee"
                            v-model="form.entry_fee"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            class="h-10"
                        />
                        <InputError :message="form.errors.entry_fee" />
                    </div>
                    <div
                        v-if="form.kind === 'one_loft'"
                        class="grid content-start gap-1.5"
                    >
                        <Label for="race-field">Birds in the race</Label>
                        <Input
                            id="race-field"
                            v-model="form.field_size"
                            type="number"
                            min="1"
                            inputmode="numeric"
                            class="h-10"
                        />
                        <InputError :message="form.errors.field_size" />
                    </div>
                    <div class="grid content-start gap-1.5 sm:col-span-2">
                        <Label for="race-notes">Notes</Label>
                        <Textarea
                            id="race-notes"
                            v-model="form.notes"
                            rows="3"
                            maxlength="5000"
                        />
                        <InputError :message="form.errors.notes" />
                    </div>
                </div>
                <RaceLinksField
                    v-model="form.links"
                    :errors="form.errors"
                    class="border-t pt-4"
                />
            </section>

            <!-- Missing rule -->
            <section
                aria-labelledby="missing-heading"
                class="space-y-2.5 rounded-xl border bg-card p-5"
            >
                <h2 id="missing-heading" class="font-bold">
                    When is a bird missing?
                </h2>
                <label class="flex items-center gap-2.5 text-sm">
                    <Checkbox v-model="form.suggest_missing" />
                    {{ kind.missing_rule }}
                </label>
                <p class="text-xs text-muted-foreground">
                    You confirm each one. Nothing is marked missing on its own.
                </p>
            </section>

            <!-- Delete -->
            <section
                aria-labelledby="delete-heading"
                class="flex flex-col gap-3 rounded-xl border border-destructive/30 p-5 sm:flex-row sm:items-center sm:justify-between"
            >
                <div>
                    <h2 id="delete-heading" class="font-bold">
                        Delete this race
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Its flights, results and winnings are deleted. The birds
                        stay in your loft.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    @click="confirmDelete = true"
                >
                    <Trash2 class="size-4" /> Delete race
                </Button>
            </section>

            <FormActionBar
                :cancel-href="racesShow({ race: race.id }).url"
                submit-label="Save race"
                :processing="form.processing"
            />
        </form>

        <Dialog v-model:open="confirmDelete">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Delete {{ race.name }}?</DialogTitle>
                    <DialogDescription
                        >Every flight, result and win in this race is deleted.
                        This can’t be undone.</DialogDescription
                    >
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="confirmDelete = false"
                        >Cancel</Button
                    >
                    <Button
                        variant="destructive"
                        :disabled="deleting"
                        @click="deleteRace"
                        >Delete race</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
