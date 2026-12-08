<script setup lang="ts">
// Add prize money or a pool won by a bird, in one flight or for the whole race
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
import { useToast } from '@/composables/useToast';
import { store as winningsStore } from '@/routes/races/winnings';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

const props = defineProps<{
    raceId: number;
    birds: { id: number; label: string }[];
    // Flights to choose from; leave out to add the win to flightId
    flights?: { id: number; label: string }[];
    flightId?: number | null;
}>();

const open = defineModel<boolean>('open', { required: true });

const { success } = useToast();

const selectClass =
    'flex h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const form = useForm({
    pigeon_id: '' as number | '',
    race_flight_id: '' as number | '',
    label: '',
    place: '' as number | '',
    amount: '' as number | '',
});

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    form.defaults({
        pigeon_id: '',
        race_flight_id: props.flightId ?? '',
        label: '',
        place: '',
        amount: '',
    });
    form.reset();
});

const submit = () => {
    form.post(winningsStore({ race: props.raceId }).url, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            open.value = false;
            success('Win added.');
        },
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <DialogHeader>
                <DialogTitle>Add a win</DialogTitle>
                <DialogDescription
                    >Prize money, a pool, or the race prize.</DialogDescription
                >
            </DialogHeader>

            <form id="winning-form" class="grid gap-4" @submit.prevent="submit">
                <div class="grid gap-1.5">
                    <Label for="winning-bird">Bird</Label>
                    <select
                        id="winning-bird"
                        v-model="form.pigeon_id"
                        required
                        :class="selectClass"
                    >
                        <option value="" disabled>Pick a bird</option>
                        <option
                            v-for="bird in birds"
                            :key="bird.id"
                            :value="bird.id"
                        >
                            {{ bird.label }}
                        </option>
                    </select>
                    <InputError :message="form.errors.pigeon_id" />
                </div>

                <div v-if="flights" class="grid gap-1.5">
                    <Label for="winning-flight">Won in</Label>
                    <select
                        id="winning-flight"
                        v-model="form.race_flight_id"
                        :class="selectClass"
                    >
                        <option value="">The whole race</option>
                        <option
                            v-for="flight in flights"
                            :key="flight.id"
                            :value="flight.id"
                        >
                            {{ flight.label }}
                        </option>
                    </select>
                    <InputError :message="form.errors.race_flight_id" />
                </div>

                <div class="grid gap-1.5">
                    <Label for="winning-label">What for</Label>
                    <Input
                        id="winning-label"
                        v-model="form.label"
                        maxlength="255"
                        placeholder="₱100 pool, Ace bird, Prize"
                    />
                    <InputError :message="form.errors.label" />
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div class="grid gap-1.5">
                        <Label for="winning-place">Place</Label>
                        <Input
                            id="winning-place"
                            v-model="form.place"
                            type="number"
                            min="1"
                            inputmode="numeric"
                            placeholder="1"
                        />
                        <InputError :message="form.errors.place" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="winning-amount">Amount (₱)</Label>
                        <Input
                            id="winning-amount"
                            v-model="form.amount"
                            type="number"
                            min="0"
                            step="0.01"
                            inputmode="decimal"
                            required
                        />
                        <InputError :message="form.errors.amount" />
                    </div>
                </div>
            </form>

            <DialogFooter>
                <Button variant="outline" @click="open = false">Cancel</Button>
                <Button
                    type="submit"
                    form="winning-form"
                    :disabled="form.processing"
                    >Add win</Button
                >
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
