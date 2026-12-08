<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import PremiumBadge from '@/components/PremiumBadge.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { usePigeonFinder } from '@/composables/usePigeonFinder';
import {
    QUICK_ACTION_GROUPS,
    quickActions,
    type QuickAction,
    type QuickActionGroup,
} from '@/lib/quick-actions';
import type { AppPageProps, BreadcrumbItemType } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ChevronDown, Plus, Search } from 'lucide-vue-next';
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItemType[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);

const page = usePage<AppPageProps>();
const { openFinder } = usePigeonFinder();

const currentPage = computed(() => props.breadcrumbs.at(-1));
const parentPage = computed(() => props.breadcrumbs.at(-2));

const isMac =
    typeof navigator !== 'undefined' &&
    /Mac|iPhone|iPad/.test(navigator.platform);

const actionGroups = computed(() => {
    const actions = quickActions();
    return (Object.keys(QUICK_ACTION_GROUPS) as QuickActionGroup[]).map(
        (group) => ({
            key: group,
            title: QUICK_ACTION_GROUPS[group],
            actions: actions.filter((action) => action.group === group),
        }),
    );
});

const runAction = (action: QuickAction) => {
    if (action.run) action.run();
    else if (action.href) router.visit(action.href);
};
</script>

<template>
    <header
        class="sticky top-0 z-30 flex h-14 shrink-0 items-center gap-2 border-b border-sidebar-border/70 bg-background/95 px-3 backdrop-blur md:static md:h-16 md:bg-card md:px-4 md:transition-[width,height] md:ease-linear md:group-has-data-[collapsible=icon]/sidebar-wrapper:h-12"
    >
        <!-- Desktop: menu toggle, where you are, find a bird, add -->
        <div class="hidden min-w-0 flex-1 items-center gap-3 md:flex">
            <SidebarTrigger class="-ml-1 min-h-11 min-w-11" />
            <div
                v-if="breadcrumbs && breadcrumbs.length > 0"
                class="hidden min-w-0 shrink lg:block"
            >
                <Breadcrumbs :breadcrumbs="breadcrumbs" />
            </div>

            <button
                type="button"
                class="ml-auto flex h-10 w-full max-w-md min-w-48 items-center gap-2.5 rounded-lg border bg-background px-3 text-sm text-muted-foreground transition-colors hover:border-ring/60 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                @click="openFinder"
            >
                <Search class="size-4 text-foreground" aria-hidden="true" />
                <span class="flex-1 truncate text-left"
                    >Find a bird by ring or name</span
                >
                <kbd
                    class="rounded border bg-card px-1.5 py-0.5 font-sans text-[11px] font-semibold text-muted-foreground"
                    >{{ isMac ? '⌘' : 'Ctrl' }} K</kbd
                >
            </button>

            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="flex h-10 shrink-0 items-center gap-1.5 rounded-lg bg-navy px-3.5 text-sm font-bold text-white hover:bg-navy/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        <Plus
                            class="size-4 text-gold"
                            stroke-width="2.6"
                            aria-hidden="true"
                        />
                        Add
                        <ChevronDown
                            class="size-3.5 opacity-80"
                            aria-hidden="true"
                        />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-72">
                    <template
                        v-for="(group, index) in actionGroups"
                        :key="group.key"
                    >
                        <DropdownMenuSeparator v-if="index > 0" />
                        <DropdownMenuLabel
                            class="text-[11px] font-bold tracking-widest text-muted-foreground uppercase"
                        >
                            {{ group.title }}
                        </DropdownMenuLabel>
                        <DropdownMenuGroup>
                            <DropdownMenuItem
                                v-for="action in group.actions"
                                :key="action.key"
                                class="items-start gap-3 py-2"
                                @select="runAction(action)"
                            >
                                <component
                                    :is="action.icon"
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="flex min-w-0 flex-1 flex-col">
                                    <span class="font-semibold">{{
                                        action.title
                                    }}</span>
                                    <span
                                        class="text-xs text-muted-foreground"
                                        >{{ action.hint }}</span
                                    >
                                </span>
                                <PremiumBadge
                                    v-if="
                                        action.premium &&
                                        !page.props.auth.premium
                                    "
                                    icon-only
                                />
                            </DropdownMenuItem>
                        </DropdownMenuGroup>
                    </template>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>

        <!-- Phone: back or logo, the page title, find a bird -->
        <div class="flex min-w-0 flex-1 items-center gap-2 md:hidden">
            <Link
                v-if="parentPage"
                :href="parentPage.href"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :aria-label="`Back to ${parentPage.title}`"
            >
                <ArrowLeft class="size-5" aria-hidden="true" />
            </Link>
            <AppLogoIcon v-else class="size-11 shrink-0" alt="" />
            <h1 class="min-w-0 flex-1 truncate text-base font-semibold">
                {{ currentPage?.title ?? 'BloodlineHub' }}
            </h1>
            <button
                type="button"
                class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                aria-label="Find a bird"
                @click="openFinder"
            >
                <Search class="size-5" aria-hidden="true" />
            </button>
        </div>
    </header>
</template>
