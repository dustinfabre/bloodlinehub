<script setup lang="ts">
// "Add birds": enter loft birds in a race. The birds not entered yet come from the page's lazy "candidates" prop,
// fetched fresh each time the picker opens.
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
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
import { Spinner } from '@/components/ui/spinner';
import { useToast } from '@/composables/useToast';
import { sexSymbol } from '@/lib/pedigree';
import { statusStyle } from '@/lib/pigeon-status';
import { store as entriesStore } from '@/routes/races/entries';
import type { LoftBird, RaceKind } from '@/types/races';
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    race: { id: number; kind: RaceKind };
    candidates?: LoftBird[];
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    added: [ids: number[]];
}>();

const { success, error } = useToast();

const loading = ref(false);
const search = ref('');
const picked = ref<number[]>([]);
const saving = ref(false);

watch(open, (isOpen) => {
    if (!isOpen) return;
    search.value = '';
    picked.value = [];
    loading.value = true;
    router.reload({
        only: ['candidates'],
        onFinish: () => (loading.value = false),
    });
});

const shown = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.candidates ?? []).filter(
        (bird) =>
            !q ||
            [
                bird.name,
                bird.ring_number,
                bird.personal_number,
                bird.bloodline,
                bird.color,
            ].some((value) => value?.toLowerCase().includes(q)),
    );
});

const allShownPicked = computed(
    () =>
        shown.value.length > 0 &&
        shown.value.every((bird) => picked.value.includes(bird.id)),
);

const toggle = (id: number) => {
    picked.value = picked.value.includes(id)
        ? picked.value.filter((other) => other !== id)
        : [...picked.value, id];
};

const toggleAll = () => {
    const ids = shown.value.map((bird) => bird.id);
    picked.value = allShownPicked.value
        ? picked.value.filter((id) => !ids.includes(id))
        : [...new Set([...picked.value, ...ids])];
};

const plural = (n: number) => `${n} bird${n === 1 ? '' : 's'}`;

const add = () => {
    if (!picked.value.length) return;
    const ids = [...picked.value];
    saving.value = true;
    router.post(
        entriesStore({ race: props.race.id }).url,
        { pigeon_ids: ids },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                open.value = false;
                success(`${plural(ids.length)} entered.`);
                emit('added', ids);
            },
            onError: (errors) =>
                error(
                    Object.values(errors)[0] ?? 'Could not enter those birds.',
                ),
            onFinish: () => (saving.value = false),
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Add birds</DialogTitle>
                <DialogDescription>
                    <template v-if="race.kind === 'one_loft'"
                        >Birds entered move to the organizer's loft
                        location.</template
                    >
                    <template v-else
                        >Pick birds from your loft to enter in this
                        race.</template
                    >
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-3">
                <Input
                    v-model="search"
                    type="search"
                    placeholder="Search by name, ring number, bloodline, color..."
                    aria-label="Search birds"
                />

                <div
                    v-if="loading && !candidates"
                    class="flex items-center justify-center gap-2 py-12 text-sm text-muted-foreground"
                >
                    <Spinner />
                    Loading birds...
                </div>

                <template v-else>
                    <label
                        v-if="shown.length"
                        class="flex cursor-pointer items-center gap-2 border-b pb-2 text-sm font-medium"
                    >
                        <Checkbox
                            :model-value="allShownPicked"
                            @update:model-value="toggleAll"
                        />
                        Select all shown ({{ shown.length }})
                    </label>

                    <div class="max-h-96 space-y-2 overflow-y-auto">
                        <p
                            v-if="!shown.length"
                            class="py-8 text-center text-sm text-muted-foreground"
                        >
                            {{
                                (candidates ?? []).length
                                    ? 'No birds found.'
                                    : 'Every bird in your loft is already entered.'
                            }}
                        </p>
                        <label
                            v-for="bird in shown"
                            :key="bird.id"
                            class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 hover:bg-accent/50"
                            :class="{
                                'border-primary bg-accent/40': picked.includes(
                                    bird.id,
                                ),
                            }"
                        >
                            <Checkbox
                                class="mt-0.5"
                                :model-value="picked.includes(bird.id)"
                                @update:model-value="toggle(bird.id)"
                            />
                            <PigeonSearchResult :pigeon="bird" class="flex-1">
                                <template #aside>
                                    <span
                                        v-if="sexSymbol(bird.gender ?? null)"
                                        class="text-sm text-muted-foreground"
                                        >{{
                                            sexSymbol(bird.gender ?? null)
                                        }}</span
                                    >
                                </template>
                                <div
                                    v-if="
                                        bird.status !== 'racing' &&
                                        bird.status !== 'stock'
                                    "
                                    class="pt-0.5"
                                >
                                    <span
                                        :class="[
                                            'inline-block rounded-full px-2 py-0.5 text-xs font-medium',
                                            statusStyle(bird.status).className,
                                        ]"
                                    >
                                        {{ statusStyle(bird.status).label }}
                                    </span>
                                </div>
                            </PigeonSearchResult>
                        </label>
                    </div>
                </template>
            </div>

            <DialogFooter class="flex-col gap-2 sm:flex-row sm:items-center">
                <p
                    v-if="picked.length"
                    class="text-sm text-muted-foreground sm:mr-auto"
                >
                    {{ plural(picked.length) }} selected
                </p>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button :disabled="!picked.length || saving" @click="add">
                    Enter {{ picked.length ? plural(picked.length) : 'birds' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
