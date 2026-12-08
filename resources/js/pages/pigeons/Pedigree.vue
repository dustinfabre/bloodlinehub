<script setup lang="ts">
import NotableRelatives from '@/components/pedigree/NotableRelatives.vue';
import PedigreeBreedingReport from '@/components/pedigree/PedigreeBreedingReport.vue';
import PedigreeChart from '@/components/pedigree/PedigreeChart.vue';
import PedigreeExportActions from '@/components/pedigree/PedigreeExportActions.vue';
import PedigreePhotos from '@/components/pedigree/PedigreePhotos.vue';
import PedigreeSharingPanel from '@/components/pedigree/PedigreeSharingPanel.vue';
import PedigreeViewer from '@/components/pedigree/PedigreeViewer.vue';
import PedigreeWalk from '@/components/pedigree/PedigreeWalk.vue';
import PremiumBadge from '@/components/PremiumBadge.vue';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/AppLayout.vue';
import { percent } from '@/lib/lineage';
import { MAX_DEPTH, pedigreeFilename } from '@/lib/pedigree';
import { GENERATED_AT, usePremium } from '@/lib/premium';
import { index as billing } from '@/routes/billing';
import { edit as editPedigreeDetails } from '@/routes/pedigree-details';
import {
    editPedigree,
    edit as editPigeon,
    index as indexRoute,
    pedigree as pedigreeRoute,
    printPedigree,
    show as showRoute,
} from '@/routes/pigeons';
import { type BreadcrumbItem } from '@/types';
import type {
    BirdSummary,
    Family,
    PairingAnalysisReport,
} from '@/types/lineage';
import type {
    PedigreeMeta,
    PedigreeNode,
    PedigreeReportLinks,
    PedigreeSharing,
    PedigreeVisibility,
} from '@/types/pedigree';
import { Head, Link } from '@inertiajs/vue3';
import {
    Contact,
    ImageDown,
    Mail,
    MapPin,
    Pencil,
    Phone,
    Printer,
    QrCode,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface Pigeon {
    id: number;
    name: string | null;
    ring_number: string | null;
    personal_number: string | null;
}

const props = defineProps<{
    pigeon: Pigeon;
    // The owner has Premium: Save image, sharing online, contact details, COI and Pairing Analysis
    premium: boolean;
    tree: PedigreeNode;
    meta: PedigreeMeta;
    sharing: PedigreeSharing;
    // Any phone, email or address entered in Pedigree details, whether shown or hidden
    hasContactDetails: boolean;
    // Below the photos: the Pairing Analysis of the bird's parents (null unless both are recorded) and its Lineage
    analysis: PairingAnalysisReport | null;
    generations: number;
    lineage: { bird: BirdSummary; family: Family };
    descendantGenerations: number;
    ownerLinks: PedigreeReportLinks;
}>();

const pigeonLabel = computed(
    () =>
        props.pigeon.name ||
        props.pigeon.ring_number ||
        props.pigeon.personal_number ||
        `Pigeon #${props.pigeon.id}`,
);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Pigeons', href: indexRoute().url },
    {
        title: pigeonLabel.value,
        href: showRoute({ pigeon: props.pigeon.id }).url,
    },
    { title: 'Pedigree', href: pedigreeRoute({ pigeon: props.pigeon.id }).url },
];

const { featureUrl } = usePremium();

// The sheet to export for Save image
const chart = ref<InstanceType<typeof PedigreeChart> | null>(null);
const filename = computed(() =>
    pedigreeFilename(props.pigeon.ring_number, props.meta.serial),
);

// Phones walk the pedigree a bird at a time; the full chart (still mounted, for Save image) opens on request
const showChart = ref(false);

const ancestorCount = computed(() => {
    let known = 0;
    let total = 0;
    const count = (node: PedigreeNode | null, depth: number) => {
        if (depth > MAX_DEPTH) return;
        if (depth > 0) {
            total++;
            if (node) known++;
        }
        count(node?.sire ?? null, depth + 1);
        count(node?.dam ?? null, depth + 1);
    };
    count(props.tree, 0);
    return { known, total };
});

const VISIBILITY: Record<PedigreeVisibility, string> = {
    private: 'Private',
    password: 'With a password',
    public: 'Public',
};

const summaryLine = computed(() =>
    [
        `${ancestorCount.value.known} of ${ancestorCount.value.total} ancestors`,
        props.premium ? VISIBILITY[props.meta.visibility] : null,
        `No. ${props.meta.serial}`,
    ]
        .filter(Boolean)
        .join(' · '),
);

// What stands out, under the walk on a phone
const highlights = computed(() => {
    const rows: { label: string; value: string }[] = [];
    const coi = props.meta.coi;
    if (coi) {
        rows.push({
            label: 'Inbreeding (COI)',
            value: `${percent(coi.coefficient)} · ${coi.assessment.label.toLowerCase()}`,
        });
        const top = coi.common_ancestors[0];
        if (top)
            rows.push({
                label: 'In both lines',
                value:
                    [top.ring_number, top.name].filter(Boolean).join(' ') ||
                    'Unknown',
            });
    }
    const relative = props.meta.notable_relatives[0];
    if (relative)
        rows.push({
            label: 'Notable relatives',
            value: [
                relative.name || relative.ring_number,
                relative.merits[0]?.short,
            ]
                .filter(Boolean)
                .join(' · '),
        });
    return rows;
});

const toSharing = () =>
    document
        .getElementById('pedigree-sharing')
        ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
</script>

<template>
    <Head :title="`Pedigree - ${pigeonLabel}`" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-4 p-4 sm:gap-6 sm:p-6">
            <div
                class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h1 class="text-2xl font-bold sm:text-3xl">Pedigree</h1>
                        <p class="text-muted-foreground max-md:hidden">
                            {{ pigeonLabel }} ·
                            <span class="font-mono">{{ meta.serial }}</span>
                        </p>
                        <p class="text-[13px] text-muted-foreground md:hidden">
                            {{ summaryLine }}
                        </p>
                    </div>
                    <Link
                        :href="editPedigree({ pigeon: pigeon.id }).url"
                        class="flex h-11 shrink-0 items-center rounded-lg px-3.5 text-[15px] font-bold hover:bg-accent md:hidden"
                    >
                        Edit
                    </Link>
                </div>
                <!-- On a phone these go with the full chart -->
                <div
                    class="flex flex-wrap gap-2"
                    :class="{ 'max-md:hidden': !showChart }"
                >
                    <Button variant="outline" as-child>
                        <Link :href="editPedigree({ pigeon: pigeon.id }).url">
                            <Pencil class="mr-2 h-4 w-4" />
                            Edit pedigree
                        </Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="editPedigreeDetails().url">
                            <Contact class="mr-2 h-4 w-4" />
                            Contact details
                        </Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <a
                            :href="printPedigree({ pigeon: pigeon.id }).url"
                            target="_blank"
                            rel="noopener"
                        >
                            <Printer class="mr-2 h-4 w-4" />
                            Print
                        </a>
                    </Button>
                    <!-- Save image only: the PDF download was taken off; Print can still save a PDF -->
                    <PedigreeExportActions
                        v-if="premium"
                        :target="chart?.paper"
                        :filename="filename"
                        :pdf="false"
                    />
                    <Button v-else variant="outline" as-child>
                        <Link :href="featureUrl('pedigree-export')">
                            <ImageDown class="mr-2 h-4 w-4" />
                            Save image
                            <PremiumBadge icon-only class="ml-1" />
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Phones: walk the pedigree a bird at a time -->
            <template v-if="!showChart">
                <div class="flex flex-col gap-2.5 md:hidden">
                    <PedigreeWalk
                        :tree="tree"
                        :root-label="pigeon.ring_number || pigeonLabel"
                        :add-href="editPedigree({ pigeon: pigeon.id }).url"
                        linkable
                    />
                    <section
                        v-if="highlights.length"
                        aria-labelledby="pedigree-highlights"
                        class="flex flex-col gap-2 rounded-[14px] border bg-card px-3.5 py-3"
                    >
                        <h2
                            id="pedigree-highlights"
                            class="text-base font-bold"
                        >
                            From this pedigree
                        </h2>
                        <div
                            v-for="row in highlights"
                            :key="row.label"
                            class="flex justify-between gap-3 border-t pt-2 text-sm first-of-type:border-t-0 first-of-type:pt-0"
                        >
                            <span class="shrink-0 text-muted-foreground">{{
                                row.label
                            }}</span>
                            <b class="truncate text-right">{{ row.value }}</b>
                        </div>
                    </section>
                </div>
            </template>
            <div class="grid grid-cols-3 gap-2 md:hidden">
                <button
                    type="button"
                    class="h-12 rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                    @click="showChart = !showChart"
                >
                    {{ showChart ? 'Walk view' : 'Full chart' }}
                </button>
                <a
                    :href="printPedigree({ pigeon: pigeon.id }).url"
                    target="_blank"
                    rel="noopener"
                    class="flex h-12 items-center justify-center rounded-[10px] border bg-card text-sm font-semibold hover:bg-accent"
                >
                    Print
                </a>
                <button
                    type="button"
                    class="h-12 rounded-[10px] bg-primary text-sm font-bold text-primary-foreground hover:bg-primary/90"
                    @click="toSharing"
                >
                    Share
                </button>
            </div>

            <!-- The pedigree, then the photos, certificates and notable relatives that go with it, then the Pairing
                 Analysis of its parents and its Lineage. On wider screens it sits below the sharing panel (order);
                 on a phone it opens from "Full chart". -->
            <div
                class="flex flex-col gap-2 md:order-1"
                :class="{ 'max-md:hidden': !showChart }"
            >
                <PedigreeViewer>
                    <PedigreeChart
                        ref="chart"
                        :tree="tree"
                        :meta="meta"
                        linkable
                    />
                </PedigreeViewer>
                <p class="text-xs text-muted-foreground">
                    Click a ring number to open that pigeon. Remarks appear on
                    the pedigree; notes stay private. Use Edit pedigree to fill
                    in missing ancestors.
                </p>
            </div>

            <PedigreeSharingPanel
                v-if="premium"
                id="pedigree-sharing"
                class="scroll-mt-20"
                :pigeon-id="pigeon.id"
                :pigeon-label="pigeon.ring_number || pigeonLabel"
                :share-url="meta.share_url"
                :sharing="sharing"
            />

            <!-- Without Premium: what the pedigree is missing, in one place -->
            <div
                v-else
                id="pedigree-sharing"
                class="flex scroll-mt-20 flex-col gap-3 rounded-lg border border-amber-500/30 bg-amber-500/5 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-3">
                    <QrCode
                        class="mt-0.5 size-5 shrink-0 text-amber-600 dark:text-amber-300"
                        aria-hidden="true"
                    />
                    <div class="text-sm">
                        <p
                            class="flex flex-wrap items-center gap-2 font-medium"
                        >
                            Share it online with a QR code
                            <PremiumBadge />
                        </p>
                        <p class="text-muted-foreground">
                            With Premium every pedigree gets a QR code and its
                            own page online, your contact details and the bird's
                            inbreeding (COI), and you can save it as an image.
                            Without it the pedigree says "Generated at
                            {{ GENERATED_AT }}".
                        </p>
                    </div>
                </div>
                <Button size="sm" class="shrink-0" as-child>
                    <Link :href="billing()">Get Premium</Link>
                </Button>
            </div>

            <div
                v-if="premium && !hasContactDetails"
                class="flex flex-col gap-3 rounded-lg border bg-muted/40 p-4 sm:flex-row sm:items-center sm:justify-between"
            >
                <div class="flex items-start gap-3">
                    <div
                        class="flex shrink-0 gap-1 pt-0.5 text-muted-foreground"
                        aria-hidden="true"
                    >
                        <Phone class="size-4" />
                        <Mail class="size-4" />
                        <MapPin class="size-4" />
                    </div>
                    <div class="text-sm">
                        <p class="font-medium">
                            No contact details on this pedigree yet
                        </p>
                        <p class="text-muted-foreground">
                            Add your phone number, email and address once in
                            Pedigree details and they appear at the bottom of
                            all your pedigrees, so buyers know how to reach you.
                        </p>
                    </div>
                </div>
                <Button size="sm" class="shrink-0" as-child>
                    <Link :href="editPedigreeDetails().url">
                        Add contact details
                    </Link>
                </Button>
            </div>

            <!-- After the chart on wider screens, as before -->
            <div class="flex flex-col gap-4 sm:gap-6 md:order-1">
                <PedigreePhotos
                    :tree="tree"
                    :photos="meta.photos"
                    :relative-photos="meta.relative_photos"
                    :documents="meta.documents"
                    :add-photos-href="editPigeon({ pigeon: pigeon.id }).url"
                />

                <NotableRelatives
                    :relatives="meta.notable_relatives"
                    linkable
                    :choose-href="`${editPedigree({ pigeon: pigeon.id }).url}#notable-relatives`"
                />

                <PedigreeBreedingReport
                    :analysis="analysis"
                    :generations="generations"
                    :lineage="lineage"
                    :descendant-generations="descendantGenerations"
                    :links="ownerLinks"
                />
            </div>
        </div>
    </AppLayout>
</template>
