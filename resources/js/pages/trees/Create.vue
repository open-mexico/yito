<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TreeFormMap from '@/components/TreeFormMap.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/AppLayout.vue';

defineProps<{
    speciesOptions: string[];
}>();

defineOptions({
    layout: AppLayout,
});

const latitude = ref<number | null>(null);
const longitude = ref<number | null>(null);
const h3Index8 = ref<string>('');

function onLocationSelected(lat: number, lng: number, h3Index: string): void {
    latitude.value = lat;
    longitude.value = lng;
    h3Index8.value = h3Index;
}
</script>

<template>
    <Head title="Create Tree" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">Create Tree</h1>
            <Link href="/trees" class="text-sm text-gray-600 hover:text-gray-900">
                Back to Trees
            </Link>
        </div>

        <div class="max-w-2xl rounded-lg border bg-white p-6 shadow">
            <Form action="/trees" method="post" #default="{ errors, processing }">
                <div class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="specie">Species</Label>
                        <Input
                            id="specie"
                            name="specie"
                            placeholder="e.g., Jacaranda"
                            list="species-list"
                        />
                        <datalist id="species-list">
                            <option v-for="specie in speciesOptions" :key="specie" :value="specie" />
                        </datalist>
                        <InputError :message="errors.specie" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="trunk_width">Trunk Width (cm)</Label>
                        <Input
                            id="trunk_width"
                            name="trunk_width"
                            type="number"
                            min="1"
                            placeholder="e.g., 25"
                            required
                        />
                        <InputError :message="errors.trunk_width" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="height">Height (m)</Label>
                        <Input
                            id="height"
                            name="height"
                            type="number"
                            step="0.1"
                            min="0"
                            placeholder="e.g., 5.5"
                        />
                        <InputError :message="errors.height" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="status">Status</Label>
                        <Select name="status" default-value="healthy">
                            <SelectTrigger>
                                <SelectValue placeholder="Select status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="healthy">Healthy</SelectItem>
                                <SelectItem value="pruned">Pruned</SelectItem>
                                <SelectItem value="cut_down">Cut Down</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.status" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Location</Label>
                        <p class="text-sm text-gray-500">
                            Click on the map to place the tree. It must be within 50m of your location.
                        </p>
                        <TreeFormMap @location-selected="onLocationSelected" />
                        <InputError :message="errors.latitude" />
                        <InputError :message="errors.longitude" />
                    </div>

                    <input type="hidden" name="latitude" :value="latitude ?? ''" />
                    <input type="hidden" name="longitude" :value="longitude ?? ''" />
                    <input type="hidden" name="h3_index_8" :value="h3Index8" />

                    <div class="flex items-center gap-4">
                        <Button type="submit" :disabled="processing || latitude === null">
                            {{ processing ? 'Creating...' : 'Create Tree' }}
                        </Button>
                    </div>
                </div>
            </Form>
        </div>
    </div>
</template>
