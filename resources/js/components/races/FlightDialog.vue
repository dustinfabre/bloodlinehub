<script setup lang="ts">
// Add or edit a flight (training, race, hotspot, final or derby lap)
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useToast } from '@/composables/useToast';
import {
    store as flightsStore,
    update as flightsUpdate,
} from '@/routes/races/flights';
import type { Flight, FlightType, Option, RaceKindOption } from '@/types/races';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps<{
    raceId: number;
    kind: RaceKindOption;
    raceTypes: Option[];
    // Editing this flight; a new one otherwise
    flight?: Flight | null;
    defaultName?: string;
    defaultType?: FlightType;
}>();

const open = defineModel<boolean>('open', { required: true });

const { success } = useToast();

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const form = useForm({
    name: '',
    type: 'regular' as FlightType,
    flown_on: '',
    release_point: '',
    distance: '',
    distance_unit: 'km',
    release_time: '',
    birds_released: '' as string | number,
    weather: '',
    wind: '',
    notes: '',
});

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    const flight = props.flight;
    form.defaults({
        name: flight?.name ?? props.defaultName ?? '',
        type: flight?.type ?? props.defaultType ?? 'regular',
        flown_on: flight?.flown_on ?? '',
        release_point: flight?.release_point ?? '',
        distance: flight?.distance ? String(Number(flight.distance)) : '',
        distance_unit: flight?.distance_unit ?? 'km',
        release_time: flight?.release_time ?? '',
        birds_released: flight?.birds_released ?? '',
        weather: flight?.weather ?? '',
        wind: flight?.wind ?? '',
        notes: flight?.notes ?? '',
    });
    form.reset();
});

const word = computed(() => props.kind.flight_word.toLowerCase());

const submit = () => {
    const options = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false;
            success(
                props.flight
                    ? `${props.kind.flight_word} saved.`
                    : `${props.kind.flight_word} added.`,
            );
        },
    };

    // Empty fields reach the server as null (ConvertEmptyStringsToNull)
    if (props.flight) {
        form.patch(
            flightsUpdate({ race: props.raceId, flight: props.flight.id }).url,
            options,
        );
    } else {
        form.post(flightsStore({ race: props.raceId }).url, options);
    }
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    flight ? `Edit ${flight.name}` : `Add a ${word}`
                }}</DialogTitle>
                <DialogDescription v-if="!flight && kind.baskets"
                    >Next you pick the birds you basketed.</DialogDescription
                >
                <DialogDescription v-else-if="!flight"
                    >Every bird still in the race flies it.</DialogDescription
                >
            </DialogHeader>

            <form id="flight-form" class="grid gap-4" @submit.prevent="submit">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="flight-name">Name</Label>
                        <Input
                            id="flight-name"
                            v-model="form.name"
                            required
                            maxlength="255"
                        />
                        <InputError :message="form.errors.name" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="flight-type">Type</Label>
                        <select
                            id="flight-type"
                            v-model="form.type"
                            :class="selectClass"
                        >
                            <option
                                v-for="type in raceTypes"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </select>
                        <InputError :message="form.errors.type" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="flight-date">Date flown</Label>
                        <Input
                            id="flight-date"
                            v-model="form.flown_on"
                            type="date"
                        />
                        <InputError :message="form.errors.flown_on" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="flight-release-time">Released at</Label>
                        <Input
                            id="flight-release-time"
                            v-model="form.release_time"
                            type="time"
                            step="1"
                        />
                        <InputError :message="form.errors.release_time" />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="flight-point">Release point</Label>
                    <Input
                        id="flight-point"
                        v-model="form.release_point"
                        maxlength="255"
                    />
                    <InputError :message="form.errors.release_point" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="flight-distance">Distance</Label>
                        <div class="flex gap-2">
                            <Input
                                id="flight-distance"
                                v-model="form.distance"
                                type="number"
                                min="0"
                                step="0.01"
                                inputmode="decimal"
                            />
                            <select
                                v-model="form.distance_unit"
                                aria-label="Distance unit"
                                :class="[selectClass, 'w-20']"
                            >
                                <option value="km">km</option>
                                <option value="mi">mi</option>
                            </select>
                        </div>
                        <InputError :message="form.errors.distance" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="flight-birds">{{
                            kind.published
                                ? 'Birds in this flight'
                                : 'Birds released'
                        }}</Label>
                        <Input
                            id="flight-birds"
                            v-model="form.birds_released"
                            type="number"
                            min="1"
                            inputmode="numeric"
                        />
                        <InputError :message="form.errors.birds_released" />
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="flight-weather">Weather</Label>
                        <Input
                            id="flight-weather"
                            v-model="form.weather"
                            maxlength="255"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="flight-wind">Wind</Label>
                        <Input
                            id="flight-wind"
                            v-model="form.wind"
                            maxlength="255"
                        />
                    </div>
                </div>

                <div class="grid gap-1.5">
                    <Label for="flight-notes">Notes</Label>
                    <Textarea
                        id="flight-notes"
                        v-model="form.notes"
                        rows="2"
                        maxlength="5000"
                    />
                </div>
            </form>

            <DialogFooter>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button
                    type="submit"
                    form="flight-form"
                    :disabled="form.processing"
                    >{{ flight ? 'Save' : `Add ${word}` }}</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
