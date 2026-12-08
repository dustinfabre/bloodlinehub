<script setup lang="ts">
// A bird's status in one race (Flying, Missing, Lost, Dead, Withdrawn, Finished), changed from its chip. A missing,
// lost or dead bird's loft status follows (RaceEntries::setStatus).
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useToast } from '@/composables/useToast';
import {
    ENTRY_STATUS_LABELS,
    ENTRY_STATUS_STYLES,
    MISSING_OFFER_STYLE,
    today,
} from '@/lib/races';
import {
    destroy as entriesDestroy,
    snooze as entriesSnooze,
    update as entriesUpdate,
} from '@/routes/races/entries';
import type {
    EntryStatus,
    EntryStatusOption,
    MissingOffer,
    RaceBird,
    RaceKind,
} from '@/types/races';
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

const props = defineProps<{
    race: { id: number; kind: RaceKind };
    bird: RaceBird;
    statuses: EntryStatusOption[];
    offer?: MissingOffer | null;
}>();

const { success, error } = useToast();

const open = ref(false);
const status = ref<EntryStatus>(props.bird.entry.status);
const since = ref('');
const note = ref('');
const saving = ref(false);
const confirmRemove = ref(false);

const label = () =>
    `${props.bird.name || 'Unnamed'} - ${props.bird.ring_number || props.bird.personal_number || '—'}`;

watch(open, (isOpen) => {
    if (!isOpen) return;
    const offered = props.offer && props.bird.entry.status === 'flying';
    status.value = offered ? 'missing' : props.bird.entry.status;
    since.value =
        (offered ? props.offer?.since : props.bird.entry.status_on) ?? today();
    note.value = props.bird.entry.status_note ?? '';
    confirmRemove.value = false;
});

const save = () => {
    saving.value = true;
    router.patch(
        entriesUpdate({ race: props.race.id, pigeon: props.bird.id }).url,
        {
            status: status.value,
            status_on: since.value || null,
            status_note: note.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                success(
                    `${label()} is now ${ENTRY_STATUS_LABELS[status.value].toLowerCase()}.`,
                );
            },
            onError: (errors) =>
                error(Object.values(errors)[0] ?? 'Could not save the status.'),
            onFinish: () => (saving.value = false),
        },
    );
};

const stillWaiting = () => {
    router.post(
        entriesSnooze({ race: props.race.id }).url,
        { pigeon_ids: [props.bird.id] },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
        },
    );
};

const remove = () => {
    if (!confirmRemove.value) {
        confirmRemove.value = true;
        return;
    }
    router.delete(
        entriesDestroy({ race: props.race.id, pigeon: props.bird.id }).url,
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                success(`${label()} taken out of the race.`);
            },
        },
    );
};
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="inline-flex min-h-7 items-center rounded-md px-2.5 py-1 text-xs font-bold whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :class="
                    offer && bird.entry.status === 'flying'
                        ? MISSING_OFFER_STYLE
                        : ENTRY_STATUS_STYLES[bird.entry.status]
                "
                :aria-label="`Change the race status of ${label()}`"
            >
                {{
                    offer && bird.entry.status === 'flying'
                        ? 'Missing?'
                        : ENTRY_STATUS_LABELS[bird.entry.status]
                }}
            </button>
        </PopoverTrigger>
        <PopoverContent align="start" class="w-80 space-y-3">
            <div>
                <p class="truncate text-sm font-semibold">{{ label() }}</p>
                <p class="text-xs text-muted-foreground">
                    {{
                        race.kind === 'one_loft'
                            ? 'What did the organizer tell you?'
                            : 'Where does this bird stand in the race?'
                    }}
                </p>
            </div>

            <p
                v-if="offer && bird.entry.status === 'flying'"
                class="rounded-md bg-orange-50 px-2.5 py-2 text-xs text-orange-900 dark:bg-orange-500/10 dark:text-orange-200"
            >
                {{ offer.reason }}.
            </p>

            <div
                class="grid grid-cols-2 gap-1.5"
                role="radiogroup"
                aria-label="Race status"
            >
                <button
                    v-for="option in statuses"
                    :key="option.value"
                    type="button"
                    role="radio"
                    :aria-checked="status === option.value"
                    class="h-10 rounded-md text-xs font-semibold transition-shadow"
                    :class="[
                        ENTRY_STATUS_STYLES[option.value],
                        status === option.value
                            ? 'ring-2 ring-ring ring-offset-1 ring-offset-background'
                            : 'opacity-80 hover:opacity-100',
                    ]"
                    @click="status = option.value"
                >
                    {{ option.label }}
                </button>
            </div>

            <div class="grid gap-1.5">
                <Label for="status-since" class="text-xs text-muted-foreground"
                    >Since</Label
                >
                <Input
                    id="status-since"
                    v-model="since"
                    type="date"
                    class="h-9"
                />
            </div>
            <div class="grid gap-1.5">
                <Label for="status-note" class="text-xs text-muted-foreground"
                    >Note</Label
                >
                <Input
                    id="status-note"
                    v-model="note"
                    maxlength="255"
                    class="h-9"
                    :placeholder="
                        race.kind === 'one_loft'
                            ? 'Organizer emailed: not back from HS1'
                            : 'Seen on a roof in town'
                    "
                />
            </div>

            <div class="flex gap-2">
                <Button
                    v-if="offer && bird.entry.status === 'flying'"
                    variant="outline"
                    class="flex-1"
                    @click="stillWaiting"
                    >Still waiting</Button
                >
                <Button class="flex-1" :disabled="saving" @click="save"
                    >Save status</Button
                >
            </div>

            <button
                type="button"
                class="w-full text-center text-xs font-medium text-muted-foreground hover:text-destructive"
                @click="remove"
            >
                {{
                    confirmRemove
                        ? 'Click again to take it out, with its results in this race'
                        : 'Take this bird out of the race'
                }}
            </button>
        </PopoverContent>
    </Popover>
</template>
