<script setup lang="ts">
import PremiumBadge from '@/components/PremiumBadge.vue';
import UserInfo from '@/components/UserInfo.vue';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { moreNavGroups, primaryMobileNavItems } from '@/lib/navigation';
import {
    QUICK_ACTION_GROUPS,
    quickActions,
    type QuickAction,
} from '@/lib/quick-actions';
import { toUrl } from '@/lib/utils';
import { logout } from '@/routes';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as billing } from '@/routes/billing';
import { create as feedback } from '@/routes/feedback';
import { edit as profileEdit } from '@/routes/profile';
import type { AppPageProps } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    ChevronRight,
    Crown,
    Download,
    LogOut,
    Menu,
    MessageSquare,
    Plus,
    Settings,
    Share,
    Shield,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

const page = usePage<AppPageProps>();
const moreOpen = ref(false);
const addOpen = ref(false);
const installPrompt = ref<BeforeInstallPromptEvent | null>(null);
const isIos = computed(
    () =>
        typeof navigator !== 'undefined' &&
        /iPad|iPhone|iPod/.test(navigator.userAgent) &&
        !('standalone' in navigator && navigator.standalone),
);

const isSectionActive = (href: Parameters<typeof toUrl>[0]) => {
    const target = toUrl(href);
    const path = page.url.split('?')[0];

    if (target === '/dashboard') {
        return path === target;
    }

    return path === target || path.startsWith(`${target}/`);
};

const moreIsActive = computed(() =>
    moreNavGroups.some((group) =>
        group.items.some((item) => isSectionActive(item.href)),
    ),
);

const actions = computed(() => quickActions());
const actionsIn = (group: keyof typeof QUICK_ACTION_GROUPS) =>
    actions.value.filter((action) => action.group === group);

const locked = (action: QuickAction) =>
    !!action.premium && !page.props.auth.premium;

const runAction = (action: QuickAction) => {
    addOpen.value = false;
    action.run?.();
};

const handleLogout = () => {
    moreOpen.value = false;
    router.flushAll();
};

const captureInstallPrompt = (event: Event) => {
    event.preventDefault();
    installPrompt.value = event as BeforeInstallPromptEvent;
};

const installApp = async () => {
    if (!installPrompt.value) return;

    await installPrompt.value.prompt();
    await installPrompt.value.userChoice;
    installPrompt.value = null;
};

onMounted(() => {
    window.addEventListener('beforeinstallprompt', captureInstallPrompt);
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeinstallprompt', captureInstallPrompt);
});

const tabClass =
    'flex min-h-13 flex-col items-center justify-center gap-1 rounded-md px-1 text-[11px] transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const rowClass =
    'flex min-h-14 items-center gap-3 px-3 transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const accountClass =
    'flex min-h-12 items-center justify-center gap-2 rounded-lg border bg-card px-3 text-sm font-semibold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>

<template>
    <nav
        aria-label="Primary navigation"
        data-mobile-bottom-nav
        class="fixed inset-x-0 bottom-0 z-40 border-t border-border/80 bg-background/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-8px_24px_rgba(15,23,20,0.08)] backdrop-blur md:hidden"
    >
        <div class="grid h-16 grid-cols-5 px-1">
            <template
                v-for="(item, index) in primaryMobileNavItems"
                :key="item.title"
            >
                <!-- The Add button sits in the middle, between Pigeons and Breeding -->
                <button
                    v-if="index === 2"
                    type="button"
                    :class="[tabClass, 'font-bold text-foreground']"
                    :aria-expanded="addOpen"
                    aria-controls="mobile-add-actions"
                    @click="addOpen = true"
                >
                    <span
                        class="flex h-8.5 w-14 items-center justify-center rounded-xl bg-navy text-gold shadow-md ring-1 shadow-navy/25 ring-gold/30"
                    >
                        <Plus
                            class="size-6"
                            stroke-width="2.4"
                            aria-hidden="true"
                        />
                    </span>
                    <span>Add</span>
                </button>
                <Link
                    :href="item.href"
                    :aria-current="
                        isSectionActive(item.href) ? 'page' : undefined
                    "
                    :class="[
                        tabClass,
                        isSectionActive(item.href)
                            ? 'font-bold text-foreground'
                            : 'font-medium text-muted-foreground hover:text-foreground',
                    ]"
                >
                    <span
                        class="flex h-6.5 w-11 items-center justify-center rounded-full"
                        :class="isSectionActive(item.href) ? 'bg-accent' : ''"
                    >
                        <component
                            :is="item.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                    <span>{{ item.title }}</span>
                </Link>
            </template>
            <button
                type="button"
                :class="[
                    tabClass,
                    moreIsActive
                        ? 'font-bold text-foreground'
                        : 'font-medium text-muted-foreground hover:text-foreground',
                ]"
                :aria-expanded="moreOpen"
                aria-controls="mobile-more-navigation"
                @click="moreOpen = true"
            >
                <span
                    class="flex h-6.5 w-11 items-center justify-center rounded-full"
                    :class="moreIsActive ? 'bg-accent' : ''"
                >
                    <Menu class="size-5" aria-hidden="true" />
                </span>
                <span>More</span>
            </button>
        </div>
    </nav>

    <!-- Add: the quick loft jobs -->
    <Sheet v-model:open="addOpen">
        <SheetContent
            id="mobile-add-actions"
            side="bottom"
            class="max-h-[90svh] gap-4 overflow-y-auto rounded-t-2xl px-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] md:hidden"
        >
            <SheetHeader class="px-0 pr-8 pb-0 text-left">
                <SheetTitle class="text-xl">Add</SheetTitle>
                <SheetDescription class="sr-only"
                    >Quick loft jobs</SheetDescription
                >
            </SheetHeader>

            <section aria-labelledby="add-birds" class="space-y-1.5">
                <h3
                    id="add-birds"
                    class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                >
                    {{ QUICK_ACTION_GROUPS.birds }}
                </h3>
                <div class="grid grid-cols-2 gap-2">
                    <Link
                        v-for="action in actionsIn('birds')"
                        :key="action.key"
                        :href="action.href!"
                        class="flex min-h-24 flex-col gap-1.5 rounded-xl border bg-card p-3 hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        @click="addOpen = false"
                    >
                        <span
                            class="flex size-8.5 items-center justify-center rounded-lg"
                            :class="
                                action.key === 'pigeon'
                                    ? 'bg-navy text-gold'
                                    : 'bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300'
                            "
                        >
                            <component
                                :is="action.icon"
                                class="size-4.5"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="leading-5 font-bold">{{
                            action.title
                        }}</span>
                        <span class="text-xs leading-4 text-muted-foreground">{{
                            action.hint
                        }}</span>
                    </Link>
                </div>
            </section>

            <section aria-labelledby="add-nest" class="space-y-1.5">
                <h3
                    id="add-nest"
                    class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                >
                    {{ QUICK_ACTION_GROUPS.nest }}
                </h3>
                <div class="divide-y overflow-hidden rounded-xl border bg-card">
                    <Link
                        v-for="action in actionsIn('nest')"
                        :key="action.key"
                        :href="action.href!"
                        :class="rowClass"
                        @click="addOpen = false"
                    >
                        <span
                            class="flex size-8.5 shrink-0 items-center justify-center rounded-lg"
                            :class="
                                action.key === 'pair'
                                    ? 'bg-pink-100 text-pink-700 dark:bg-pink-500/15 dark:text-pink-300'
                                    : 'bg-secondary text-secondary-foreground'
                            "
                        >
                            <component
                                :is="action.icon"
                                class="size-4.5"
                                aria-hidden="true"
                            />
                        </span>
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="font-semibold">{{
                                action.title
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                action.hint
                            }}</span>
                        </span>
                        <ChevronRight
                            class="size-4.5 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </section>

            <section aria-labelledby="add-loft" class="space-y-1.5">
                <h3
                    id="add-loft"
                    class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                >
                    {{ QUICK_ACTION_GROUPS.loft }}
                </h3>
                <div class="grid grid-cols-2 gap-2">
                    <template
                        v-for="action in actionsIn('loft')"
                        :key="action.key"
                    >
                        <Link
                            v-if="action.href"
                            :href="action.href"
                            class="flex min-h-14 items-center gap-2.5 rounded-xl bg-navy px-3 font-bold text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="addOpen = false"
                        >
                            <component
                                :is="action.icon"
                                class="size-5 text-gold"
                                aria-hidden="true"
                            />
                            <span class="flex-1">{{ action.title }}</span>
                            <Crown
                                v-if="locked(action)"
                                class="size-4 text-gold"
                                aria-label="Premium"
                            />
                        </Link>
                        <button
                            v-else
                            type="button"
                            class="flex min-h-14 items-center gap-2.5 rounded-xl border bg-card px-3 text-left font-bold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="runAction(action)"
                        >
                            <component
                                :is="action.icon"
                                class="size-5"
                                aria-hidden="true"
                            />
                            {{ action.title }}
                        </button>
                    </template>
                </div>
            </section>
        </SheetContent>
    </Sheet>

    <!-- More: every other page, grouped by job, and the account -->
    <Sheet v-model:open="moreOpen">
        <SheetContent
            id="mobile-more-navigation"
            side="bottom"
            class="max-h-[90svh] gap-4 overflow-y-auto rounded-t-2xl px-4 pb-[calc(1.25rem+env(safe-area-inset-bottom))] md:hidden"
        >
            <SheetHeader class="px-0 pr-8 pb-0 text-left">
                <SheetTitle class="text-xl">More</SheetTitle>
                <SheetDescription class="sr-only"
                    >Other pages and your account</SheetDescription
                >
            </SheetHeader>

            <nav
                v-for="group in moreNavGroups"
                :key="group.title ?? ''"
                :aria-label="group.title ?? undefined"
                class="space-y-1.5"
            >
                <h3
                    class="text-xs font-bold tracking-wide text-muted-foreground uppercase"
                >
                    {{ group.title }}
                </h3>
                <div class="divide-y overflow-hidden rounded-xl border bg-card">
                    <Link
                        v-for="item in group.items"
                        :key="item.title"
                        :href="item.href"
                        :aria-current="
                            isSectionActive(item.href) ? 'page' : undefined
                        "
                        :class="[
                            rowClass,
                            isSectionActive(item.href) ? 'bg-accent' : '',
                        ]"
                        @click="moreOpen = false"
                    >
                        <component
                            :is="item.icon"
                            class="size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="font-semibold">{{ item.title }}</span>
                            <span
                                v-if="item.hint"
                                class="text-xs text-muted-foreground"
                                >{{ item.hint }}</span
                            >
                        </span>
                        <PremiumBadge
                            v-if="item.premium && !page.props.auth.premium"
                            icon-only
                        />
                        <ChevronRight
                            class="size-4.5 text-muted-foreground"
                            aria-hidden="true"
                        />
                    </Link>
                </div>
            </nav>

            <div class="space-y-3 border-t pt-4">
                <UserInfo :user="page.props.auth.user" :show-email="true" />
                <div class="grid grid-cols-2 gap-2">
                    <Link
                        :href="profileEdit()"
                        :class="accountClass"
                        @click="moreOpen = false"
                    >
                        <Settings class="size-4.5" aria-hidden="true" />
                        Settings
                    </Link>
                    <Link
                        :href="billing()"
                        :class="accountClass"
                        @click="moreOpen = false"
                    >
                        <Crown class="size-4.5" aria-hidden="true" />
                        Plan & billing
                    </Link>
                    <Link
                        :href="feedback({ query: { from: page.url } })"
                        :class="accountClass"
                        @click="moreOpen = false"
                    >
                        <MessageSquare class="size-4.5" aria-hidden="true" />
                        Feedback
                    </Link>
                    <Link
                        :href="logout()"
                        as="button"
                        :class="[
                            accountClass,
                            'text-destructive hover:bg-destructive/10',
                        ]"
                        @click="handleLogout"
                    >
                        <LogOut class="size-4.5" aria-hidden="true" />
                        Log out
                    </Link>
                    <Link
                        v-if="page.props.auth.user.is_admin"
                        :href="adminDashboard()"
                        :class="[accountClass, 'col-span-2']"
                        @click="moreOpen = false"
                    >
                        <Shield class="size-4.5" aria-hidden="true" />
                        Admin
                    </Link>
                </div>

                <button
                    v-if="installPrompt"
                    type="button"
                    class="flex min-h-12 w-full items-center justify-center gap-2 rounded-lg bg-primary px-3 text-sm font-bold text-primary-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="installApp"
                >
                    <Download class="size-5" aria-hidden="true" />
                    Install BloodlineHub on this phone
                </button>
                <div
                    v-else-if="isIos"
                    class="flex items-start gap-3 rounded-lg border bg-muted/60 p-3 text-sm"
                >
                    <Share
                        class="mt-0.5 size-5 shrink-0 text-primary"
                        aria-hidden="true"
                    />
                    <p>
                        To install BloodlineHub, tap Share and then Add to Home
                        Screen.
                    </p>
                </div>
            </div>
        </SheetContent>
    </Sheet>
</template>
