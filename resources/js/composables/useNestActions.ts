// The quick nest steps on Home and the breeding board: eggs laid, hatched, eggs clear, weaned, ring them. Each saves
// where the user is (return_to=back) and offers an Undo, since these are tapped in the loft, often one-handed.
import {
    destroy as clutchDestroy,
    store as clutchStore,
    update as clutchUpdate,
} from '@/routes/pairings/clutches';
import { create as pigeonCreate } from '@/routes/pigeons';
import type { NestClutch } from '@/types/dashboard';
import type { Page } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

const failed = () => toast.error('That didn’t save. Try again.');

export function useNestActions() {
    // The action being saved, to show it busy and block a second tap
    const busy = ref<string | null>(null);

    const saveClutch = (
        key: string,
        pairingId: number,
        clutch: NestClutch,
        data: Partial<Pick<NestClutch, 'hatched_date' | 'status'>>,
        done: string,
    ) => {
        const url = clutchUpdate({ pairing: pairingId, clutch: clutch.id }).url;
        // The laid date goes along: the hatch date is checked against it
        const before = {
            eggs_laid_date: clutch.eggs_laid_date,
            hatched_date: clutch.hatched_date,
            status: clutch.status,
        };

        busy.value = key;
        router.patch(
            url,
            { ...before, ...data, return_to: 'back' },
            {
                preserveScroll: true,
                onFinish: () => (busy.value = null),
                onSuccess: () =>
                    toast.success(done, {
                        action: {
                            label: 'Undo',
                            onClick: () =>
                                router.patch(
                                    url,
                                    { ...before, return_to: 'back' },
                                    { preserveScroll: true },
                                ),
                        },
                    }),
                onError: failed,
            },
        );
    };

    // A new round. Undo removes the clutch again; newClutchId finds it in the page that comes back
    const eggsLaid = (
        key: string,
        pairingId: number,
        today: string,
        done: string,
        newClutchId: (page: Page) => number | null | undefined,
    ) => {
        busy.value = key;
        router.post(
            clutchStore(pairingId).url,
            { eggs_laid_date: today, return_to: 'back' },
            {
                preserveScroll: true,
                onFinish: () => (busy.value = null),
                onSuccess: (page) => {
                    const clutchId = newClutchId(page);
                    toast.success(
                        done,
                        clutchId
                            ? {
                                  action: {
                                      label: 'Undo',
                                      onClick: () =>
                                          router.delete(
                                              clutchDestroy(
                                                  {
                                                      pairing: pairingId,
                                                      clutch: clutchId,
                                                  },
                                                  {
                                                      query: {
                                                          return_to: 'back',
                                                      },
                                                  },
                                              ).url,
                                              { preserveScroll: true },
                                          ),
                                  },
                              }
                            : undefined,
                    );
                },
                onError: failed,
            },
        );
    };

    const hatchedToday = (
        pairingId: number,
        clutch: NestClutch,
        today: string,
        name: string,
    ) =>
        saveClutch(
            `hatch-${clutch.id}`,
            pairingId,
            clutch,
            { hatched_date: today, status: 'pending' },
            `${name} marked hatched`,
        );

    const markClear = (pairingId: number, clutch: NestClutch, name: string) =>
        saveClutch(
            `clear-${clutch.id}`,
            pairingId,
            clutch,
            { status: 'unsuccessful' },
            `${name}: eggs marked clear`,
        );

    const markWeaned = (pairingId: number, clutch: NestClutch, name: string) =>
        saveClutch(
            `wean-${clutch.id}`,
            pairingId,
            clutch,
            { status: 'successful' },
            `${name}: youngsters weaned`,
        );

    // The Add page's nest mode, opened on this clutch
    const ringHref = (
        pair: { id: number; sire_id?: number | null; dam_id?: number | null },
        clutch: NestClutch,
    ) =>
        pigeonCreate({
            query: {
                mode: 'nest',
                pairing_id: pair.id,
                clutch_id: clutch.id,
                sire_id: pair.sire_id ?? undefined,
                dam_id: pair.dam_id ?? undefined,
                hatch_date: clutch.hatched_date ?? undefined,
            },
        }).url;

    return {
        busy,
        saveClutch,
        eggsLaid,
        hatchedToday,
        markClear,
        markWeaned,
        ringHref,
    };
}
