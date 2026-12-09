<script setup lang="ts">
// Links on a race, edited as rows of label + address: its Facebook group, the race's results page, your loft profile
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Plus, X } from 'lucide-vue-next';
import { nextTick } from 'vue';

const props = defineProps<{
    // The form's errors, for "links.0.url" and the like
    errors: Partial<Record<string, string>>;
    max?: number;
}>();

const links = defineModel<{ label: string; url: string }[]>({ required: true });

// Examples for the label of each new row
const EXAMPLES = ['Facebook group', 'Race results', 'My loft profile'];

const error = (index: number, field: 'label' | 'url') =>
    props.errors[`links.${index}.${field}`];

const add = async () => {
    links.value = [...links.value, { label: '', url: '' }];
    await nextTick();
    document.getElementById(`race-link-url-${links.value.length - 1}`)?.focus();
};

const remove = (index: number) => {
    links.value = links.value.filter((_, other) => other !== index);
};
</script>

<template>
    <fieldset class="space-y-2.5">
        <legend class="text-sm font-medium">Links</legend>
        <p class="text-xs text-muted-foreground">
            The race’s Facebook group, its results page, your loft’s profile…
            They open from the race page.
        </p>

        <div
            v-for="(link, index) in links"
            :key="index"
            class="grid grid-cols-[minmax(0,1fr)_2.25rem] gap-2 sm:grid-cols-[12rem_minmax(0,1fr)_2.25rem]"
        >
            <div class="order-2 col-span-2 sm:order-none sm:col-span-1">
                <Input
                    v-model="link.label"
                    maxlength="60"
                    :placeholder="EXAMPLES[index % EXAMPLES.length]"
                    :aria-label="`Name of link ${index + 1}`"
                    class="h-10"
                />
                <InputError :message="error(index, 'label')" />
            </div>
            <div>
                <Input
                    :id="`race-link-url-${index}`"
                    v-model="link.url"
                    type="text"
                    inputmode="url"
                    autocomplete="url"
                    maxlength="2048"
                    placeholder="https://"
                    :aria-label="`Address of link ${index + 1}`"
                    class="h-10"
                />
                <InputError :message="error(index, 'url')" />
            </div>
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="size-10 text-muted-foreground"
                :aria-label="`Remove link ${index + 1}`"
                @click="remove(index)"
            >
                <X class="size-4" />
            </Button>
        </div>

        <InputError :message="errors.links" />
        <Button
            v-if="links.length < (max ?? 10)"
            type="button"
            variant="outline"
            size="sm"
            @click="add"
        >
            <Plus class="size-4" />
            Add a link
        </Button>
    </fieldset>
</template>
