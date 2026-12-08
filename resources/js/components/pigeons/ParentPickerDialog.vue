<script setup lang="ts">
// Pick a bird's sire or dam: a bird from the loft (searched by ring or name), or an outside bird typed in
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import { Search } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

export interface OutsideParent {
    name: string;
    ring_number: string;
    color: string;
    // Remarks on an outside parent are shown on the pedigree
    notes: string;
}

const props = defineProps<{
    side: 'sire' | 'dam';
    options: PigeonSearchItem[];
    selectedId: number | null;
    outside: OutsideParent;
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    pick: [pigeon: PigeonSearchItem];
    outside: [parent: OutsideParent];
    clear: [];
}>();

const tab = ref<'loft' | 'outside'>('loft');
const query = ref('');
const searchInput = ref<HTMLInputElement | null>(null);
const draft = ref<OutsideParent>({ ...props.outside });

const word = computed(() => (props.side === 'sire' ? 'cock' : 'hen'));
const title = computed(() => (props.side === 'sire' ? 'Sire' : 'Dam'));

watch(open, async (isOpen) => {
    if (!isOpen) return;
    query.value = '';
    draft.value = { ...props.outside };
    // An outside parent already typed opens on its own tab
    tab.value =
        !props.selectedId && (props.outside.name || props.outside.ring_number)
            ? 'outside'
            : 'loft';
    await nextTick();
    if (tab.value === 'loft') searchInput.value?.focus();
});

const results = computed(() => {
    const q = query.value.trim().toLowerCase();
    const matches = q
        ? props.options.filter((pigeon) =>
              [
                  pigeon.name,
                  pigeon.ring_number,
                  pigeon.personal_number,
                  pigeon.bloodline,
                  pigeon.color,
              ].some((value) => value?.toLowerCase().includes(q)),
          )
        : props.options;
    return matches.slice(0, 60);
});

const pick = (pigeon: PigeonSearchItem) => {
    emit('pick', pigeon);
    open.value = false;
};

const useOutside = () => {
    emit('outside', { ...draft.value });
    open.value = false;
};

const clear = () => {
    emit('clear');
    open.value = false;
};

const FIELD =
    'h-12 w-full rounded-xl border bg-background px-3 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring';
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-auto bottom-0 flex max-h-[92dvh] translate-y-0 flex-col gap-3 overflow-hidden rounded-b-none p-4 sm:top-[8vh] sm:bottom-auto sm:max-h-[80vh] sm:rounded-lg"
            @open-auto-focus.prevent
        >
            <div class="pr-8">
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription>
                    A {{ word }} from your loft, or an outside bird.
                </DialogDescription>
            </div>

            <div
                role="tablist"
                class="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1"
            >
                <button
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'loft'"
                    class="h-10 rounded-[9px] text-sm"
                    :class="
                        tab === 'loft'
                            ? 'bg-card font-bold shadow-xs'
                            : 'font-semibold text-muted-foreground'
                    "
                    @click="tab = 'loft'"
                >
                    From your loft
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="tab === 'outside'"
                    class="h-10 rounded-[9px] text-sm"
                    :class="
                        tab === 'outside'
                            ? 'bg-card font-bold shadow-xs'
                            : 'font-semibold text-muted-foreground'
                    "
                    @click="tab = 'outside'"
                >
                    Outside bird
                </button>
            </div>

            <div
                v-if="tab === 'loft'"
                class="flex min-h-0 flex-1 flex-col gap-2"
                role="tabpanel"
            >
                <label
                    class="flex h-12 items-center gap-2 rounded-xl border bg-background px-3 focus-within:ring-2 focus-within:ring-ring"
                >
                    <Search
                        class="size-4.5 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        ref="searchInput"
                        v-model="query"
                        type="search"
                        autocomplete="off"
                        :placeholder="`Ring, name or bloodline of the ${word}`"
                        :aria-label="`Find the ${word}`"
                        class="h-full min-w-0 flex-1 bg-transparent text-base outline-none"
                    />
                </label>
                <div
                    class="min-h-0 overflow-y-auto rounded-xl border"
                    role="listbox"
                    :aria-label="`${title} options`"
                >
                    <button
                        v-for="pigeon in results"
                        :key="pigeon.id"
                        type="button"
                        role="option"
                        :aria-selected="pigeon.id === selectedId"
                        class="block w-full border-b px-3 py-2.5 text-left last:border-b-0 hover:bg-accent"
                        :class="{ 'bg-secondary': pigeon.id === selectedId }"
                        @click="pick(pigeon)"
                    >
                        <PigeonSearchResult :pigeon="pigeon" />
                    </button>
                    <p
                        v-if="!results.length"
                        class="px-3 py-6 text-center text-sm text-muted-foreground"
                    >
                        No {{ word }} matches. Add it as an outside bird
                        instead.
                    </p>
                </div>
            </div>

            <form
                v-else
                class="flex flex-col gap-3 overflow-y-auto"
                role="tabpanel"
                @submit.prevent="useOutside"
            >
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Ring number
                    <input
                        v-model="draft.ring_number"
                        autocomplete="off"
                        :class="[FIELD, 'uppercase']"
                    />
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Name
                    <input
                        v-model="draft.name"
                        autocomplete="off"
                        :class="FIELD"
                    />
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    Color
                    <input
                        v-model="draft.color"
                        autocomplete="off"
                        :class="FIELD"
                    />
                </label>
                <label class="flex flex-col gap-1.5 text-sm font-semibold">
                    <span
                        >Remarks
                        <span class="font-normal text-muted-foreground"
                            >(shown on the pedigree)</span
                        ></span
                    >
                    <textarea
                        v-model="draft.notes"
                        rows="2"
                        class="w-full rounded-xl border bg-background px-3 py-2 text-base outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        placeholder="Race results or key traits"
                    />
                </label>
                <button
                    type="submit"
                    class="h-12 rounded-xl bg-primary text-[15px] font-bold text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                    :disabled="!draft.name.trim() && !draft.ring_number.trim()"
                >
                    Use this {{ word }}
                </button>
            </form>

            <button
                v-if="selectedId || outside.name || outside.ring_number"
                type="button"
                class="h-10 text-sm font-semibold text-destructive hover:underline"
                @click="clear"
            >
                No {{ title.toLowerCase() }}
            </button>
        </DialogContent>
    </Dialog>
</template>
