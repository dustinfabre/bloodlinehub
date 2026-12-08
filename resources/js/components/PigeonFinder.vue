<script setup lang="ts">
import PigeonSearchResult from '@/components/PigeonSearchResult.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { usePigeonFinder } from '@/composables/usePigeonFinder';
import { statusStyle } from '@/lib/pigeon-status';
import { search as searchRoute } from '@/routes/lineage';
import { show as pigeonShow } from '@/routes/pigeons';
import type { PigeonSearchItem } from '@/types/pigeon-search';
import { router } from '@inertiajs/vue3';
import { onKeyStroke, useDebounceFn } from '@vueuse/core';
import axios from 'axios';
import { LoaderCircle, Search } from 'lucide-vue-next';
import { nextTick, ref, watch } from 'vue';

type FoundPigeon = PigeonSearchItem & { status: string | null };

const { open } = usePigeonFinder();

const query = ref('');
const results = ref<FoundPigeon[]>([]);
const loading = ref(false);
const highlighted = ref(0);
const inputRef = ref<HTMLInputElement | null>(null);
let requestId = 0;

const load = async () => {
    const current = ++requestId;
    loading.value = true;
    try {
        const { data } = await axios.get(searchRoute().url, {
            params: { q: query.value.trim() || undefined },
        });
        // Ignore responses that arrive after a newer search
        if (current !== requestId) return;
        results.value = data.pigeons;
        highlighted.value = 0;
    } finally {
        if (current === requestId) loading.value = false;
    }
};

const debouncedLoad = useDebounceFn(load, 200);

watch(query, () => debouncedLoad());

// Start fresh each time, with the cursor in the box (the phone keyboard comes up straight away)
watch(open, async (isOpen) => {
    if (!isOpen) return;
    query.value = '';
    load();
    await nextTick();
    inputRef.value?.focus();
});

// Ctrl/Cmd+K from anywhere
onKeyStroke('k', (event) => {
    if (!(event.metaKey || event.ctrlKey)) return;
    event.preventDefault();
    open.value = !open.value;
});

const go = (pigeon: FoundPigeon) => {
    open.value = false;
    router.visit(pigeonShow(pigeon.id).url);
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        highlighted.value = Math.min(
            highlighted.value + 1,
            results.value.length - 1,
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlighted.value = Math.max(highlighted.value - 1, 0);
    } else if (event.key === 'Enter' && results.value[highlighted.value]) {
        event.preventDefault();
        go(results.value[highlighted.value]);
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-3 max-h-[calc(100dvh-1.5rem)] translate-y-0 grid-rows-[auto_minmax(0,1fr)] gap-0 overflow-hidden p-0 sm:top-[12vh] sm:max-h-[70vh] sm:max-w-xl"
            :show-close-button="false"
            @open-auto-focus.prevent
        >
            <DialogTitle class="sr-only">Find a bird</DialogTitle>
            <DialogDescription class="sr-only">
                Search your pigeons by ring number, name or bloodline
            </DialogDescription>

            <div class="flex items-center gap-3 border-b px-4">
                <Search
                    class="size-5 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    ref="inputRef"
                    v-model="query"
                    type="search"
                    inputmode="search"
                    autocomplete="off"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="pigeon-finder-results"
                    aria-label="Find a bird by ring or name"
                    placeholder="Find a bird by ring or name"
                    class="h-14 min-w-0 flex-1 bg-transparent text-base outline-none placeholder:text-muted-foreground"
                    @keydown="onKeydown"
                />
                <LoaderCircle
                    v-if="loading"
                    class="size-4 shrink-0 animate-spin text-muted-foreground"
                    aria-hidden="true"
                />
                <button
                    type="button"
                    class="-mr-2 min-h-11 shrink-0 rounded-md px-2 text-sm font-semibold text-muted-foreground hover:text-foreground"
                    @click="open = false"
                >
                    Close
                </button>
            </div>

            <div
                id="pigeon-finder-results"
                role="listbox"
                aria-label="Pigeons"
                class="overflow-y-auto p-1.5"
            >
                <button
                    v-for="(pigeon, index) in results"
                    :key="pigeon.id"
                    type="button"
                    role="option"
                    :aria-selected="index === highlighted"
                    class="block w-full rounded-md px-3 py-2.5 text-left"
                    :class="
                        index === highlighted ? 'bg-accent' : 'hover:bg-accent'
                    "
                    @mouseenter="highlighted = index"
                    @click="go(pigeon)"
                >
                    <PigeonSearchResult :pigeon="pigeon">
                        <template #aside>
                            <span
                                v-if="pigeon.status"
                                class="ml-auto shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                :class="statusStyle(pigeon.status).className"
                                >{{ statusStyle(pigeon.status).label }}</span
                            >
                        </template>
                    </PigeonSearchResult>
                </button>
                <p
                    v-if="!loading && results.length === 0"
                    class="px-3 py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        query.trim()
                            ? `No bird matches “${query.trim()}”`
                            : 'No pigeons yet'
                    }}
                </p>
            </div>
        </DialogContent>
    </Dialog>
</template>
