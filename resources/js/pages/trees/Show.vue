<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MapPin, Pencil } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import DeleteTreeDialog from '@/components/DeleteTreeDialog.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { edit, index } from '@/routes/trees';
import { LMap, LMarker, LTileLayer } from '@vue-leaflet/vue-leaflet';
import 'leaflet/dist/leaflet.css';
import { ref } from 'vue';

type Tree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: string;
    location: { type: string; coordinates: [number, number] } | null;
    created_at: string;
    deletable: boolean;
};

const props = defineProps<{
    tree: Tree;
}>();

defineOptions({
    layout: AppLayout,
});

const mapCenter = ref<[number, number]>(
    props.tree.location
        ? [
              props.tree.location.coordinates[1],
              props.tree.location.coordinates[0],
          ]
        : [19.432608, -99.133209],
);

const markerCoords = ref<[number, number] | null>(
    props.tree.location
        ? [
              props.tree.location.coordinates[1],
              props.tree.location.coordinates[0],
          ]
        : null,
);

function formatDate(dateString: string): string {
    return new Intl.DateTimeFormat('es-MX', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    }).format(new Date(dateString));
}

function statusLabel(status: string): string {
    return (
        {
            healthy: 'Saludable',
            pruned: 'Podado',
            cut_down: 'Talado',
        }[status] ?? status
    );
}

function statusVariant(status: string): 'success' | 'warning' | 'destructive' {
    if (status === 'healthy') {
        return 'success';
    }

    return status === 'pruned' ? 'warning' : 'destructive';
}
</script>

<template>
    <Head :title="tree.specie ?? 'Detalle de árbol'" />

    <div
        class="mx-auto flex h-full w-full max-w-7xl flex-1 flex-col gap-8 px-6 py-6 md:px-8 md:py-8"
    >
        <header
            class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between"
        >
            <div class="space-y-1">
                <p class="text-sm font-medium text-steel">Inventario urbano</p>
                <h1 class="text-2xl font-semibold text-ink">
                    {{ tree.specie || 'Árbol sin especie registrada' }}
                </h1>
                <p class="text-sm text-steel">
                    Registro creado el {{ formatDate(tree.created_at) }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" size="sm" as-child>
                    <Link :href="index()">Volver al inventario</Link>
                </Button>
                <Button size="sm" as-child>
                    <Link :href="edit(tree.id)"><Pencil />Editar</Link>
                </Button>
            </div>
        </header>

        <div class="grid gap-6 lg:grid-cols-2">
            <Card
                class="rounded-xl border border-hairline bg-card p-6 shadow-none"
            >
                <dl class="space-y-4">
                    <div>
                        <dt class="text-sm font-medium text-steel">Especie</dt>
                        <dd class="mt-1 text-lg text-ink">
                            {{ tree.specie || 'Sin registrar' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-steel">
                            Grosor del tronco
                        </dt>
                        <dd class="mt-1 text-lg text-ink">
                            {{ tree.trunk_width }} cm
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-steel">Altura</dt>
                        <dd class="mt-1 text-lg text-ink">
                            {{
                                tree.height
                                    ? `${tree.height} m`
                                    : 'Sin registrar'
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-steel">Estado</dt>
                        <dd class="mt-1">
                            <Badge :variant="statusVariant(tree.status)">
                                {{ statusLabel(tree.status) }}
                            </Badge>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-steel">
                            Fecha de registro
                        </dt>
                        <dd class="mt-1 text-ink">
                            {{ formatDate(tree.created_at) }}
                        </dd>
                    </div>
                </dl>

                <div
                    v-if="tree.deletable"
                    class="mt-6 border-t border-hairline-soft pt-4"
                >
                    <DeleteTreeDialog
                        :tree-id="tree.id"
                        :tree-name="tree.specie"
                    />
                </div>
            </Card>

            <Card
                class="rounded-xl border border-hairline bg-card p-4 shadow-none"
            >
                <div
                    class="flex items-center gap-2 px-2 pb-3 text-sm font-medium text-steel"
                >
                    <MapPin class="size-4" />
                    Ubicación registrada
                </div>
                <div class="h-80 overflow-hidden rounded-md">
                    <l-map
                        :zoom="18"
                        :center="mapCenter"
                        :minZoom="16"
                        :maxZoom="19"
                        :zoomControl="true"
                    >
                        <l-tile-layer
                            url="https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png"
                            layer-type="base"
                            name="CARTODB Positron"
                            attribution="&copy; OpenStreetMap &copy; CARTO"
                        />
                        <l-marker v-if="markerCoords" :lat-lng="markerCoords" />
                    </l-map>
                </div>
            </Card>
        </div>
    </div>
</template>
