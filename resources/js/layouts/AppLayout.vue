<script setup lang="ts">
import AppLayout from '@/layouts/app/AppSidebarLayout.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
    focus?: boolean;
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
    focus: false,
});
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs" :focus="focus">
        <slot />
    </AppLayout>
</template>
