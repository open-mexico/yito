<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import * as h3 from 'h3-js';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import TreeFormMap from '@/components/TreeFormMap.vue';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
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
import { update } from '@/actions/App/Http/Controllers/TreeController';
import { show } from '@/routes/trees';

type Tree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: string;
    location: { type: string; coordinates: [number, number] } | null;
};

const props = defineProps<{
    tree: Tree;
    speciesOptions: string[];
}>();

defineOptions({
    layout: AppLayout,
});

const initialLat = props.tree.location?.coordinates[1];
const initialLng = props.tree.location?.coordinates[0];
const initialH3 =
    initialLat && initialLng ? h3.latLngToCell(initialLat, initialLng, 8) : '';

const latitude = ref<number | null>(initialLat ?? null);
const longitude = ref<number | null>(initialLng ?? null);
const h3Index8 = ref<string>(initialH3);

function onLocationSelected(lat: number, lng: number, h3Index: string): void {
    latitude.value = lat;
    longitude.value = lng;
    h3Index8.value = h3Index;
}
</script>

<template>
    <Head title="Editar árbol" />

    <div
        class="mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-8 px-6 py-6 md:px-8 md:py-8"
    >
        <header
            class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="space-y-1">
                <p class="text-sm font-medium text-steel">Inventario urbano</p>
                <h1 class="text-2xl font-semibold text-ink">Editar árbol</h1>
                <p class="text-sm text-steel">
                    Actualiza los datos y la ubicación del registro.
                </p>
            </div>
            <Button variant="outline" size="sm" as-child>
                <Link :href="show(tree.id)">Volver al detalle</Link>
            </Button>
        </header>

        <Card
            class="max-w-3xl rounded-xl border border-hairline bg-card p-6 shadow-none"
        >
            <Form
                v-bind="update.form(tree.id)"
                #default="{ errors, processing }"
            >
                <div class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="specie">Especie</Label>
                        <Input
                            id="specie"
                            name="specie"
                            :default-value="tree.specie ?? ''"
                            placeholder="Ej. Jacaranda"
                            list="species-list"
                        />
                        <datalist id="species-list">
                            <option
                                v-for="specie in speciesOptions"
                                :key="specie"
                                :value="specie"
                            />
                        </datalist>
                        <InputError :message="errors.specie" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="trunk_width">Grosor del tronco (cm)</Label>
                        <Input
                            id="trunk_width"
                            name="trunk_width"
                            type="number"
                            min="1"
                            :default-value="tree.trunk_width"
                            required
                        />
                        <InputError :message="errors.trunk_width" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="height">Altura (m)</Label>
                        <Input
                            id="height"
                            name="height"
                            type="number"
                            step="0.1"
                            min="0"
                            :default-value="tree.height ?? ''"
                        />
                        <InputError :message="errors.height" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="status">Estado</Label>
                        <Select name="status" :default-value="tree.status">
                            <SelectTrigger aria-label="Estado del árbol">
                                <SelectValue
                                    placeholder="Selecciona un estado"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="healthy"
                                    >Saludable</SelectItem
                                >
                                <SelectItem value="pruned">Podado</SelectItem>
                                <SelectItem value="cut_down">Talado</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="errors.status" />
                    </div>

                    <div class="grid gap-2">
                        <Label>Ubicación</Label>
                        <p class="text-sm text-steel">
                            Selecciona una nueva posición en el mapa. Debe estar
                            a menos de 50 m de tu ubicación.
                        </p>
                        <TreeFormMap
                            :initial-lat="initialLat"
                            :initial-lng="initialLng"
                            @location-selected="onLocationSelected"
                        />
                        <InputError :message="errors.latitude" />
                        <InputError :message="errors.longitude" />
                    </div>

                    <input
                        type="hidden"
                        name="latitude"
                        :value="latitude ?? ''"
                    />
                    <input
                        type="hidden"
                        name="longitude"
                        :value="longitude ?? ''"
                    />
                    <input type="hidden" name="h3_index_8" :value="h3Index8" />

                    <div class="flex items-center gap-4">
                        <Button type="submit" :disabled="processing">
                            {{
                                processing ? 'Guardando...' : 'Guardar cambios'
                            }}
                        </Button>
                    </div>
                </div>
            </Form>
        </Card>
    </div>
</template>
