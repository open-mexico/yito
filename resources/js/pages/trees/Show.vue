<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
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
        ? [props.tree.location.coordinates[1], props.tree.location.coordinates[0]]
        : [19.432608, -99.133209]
);

const markerCoords = ref<[number, number] | null>(
    props.tree.location
        ? [props.tree.location.coordinates[1], props.tree.location.coordinates[0]]
        : null
);

function formatDate(dateString: string): string {
    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}

function confirmDelete(e: Event): void {
    if (!confirm('Are you sure you want to delete this tree? This action cannot be undone.')) {
        e.preventDefault();
    }
}
</script>

<template>
    <Head title="Tree Details" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold">Tree Details</h1>
            <div class="flex gap-3">
                <Button variant="outline" as-child><Link href="/trees">
                    Back to Trees
                </Link></Button>
                <Button as-child><Link :href="`/trees/${tree.id}/edit`">
                    Edit
                </Link></Button>
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="rounded-lg border bg-white p-6 shadow">
                <dl class="space-y-4">
                    <div>
                        <dt class="text-sm font-medium text-gray-500">Species</dt>
                        <dd class="mt-1 text-lg text-gray-900">
                            {{ tree.specie || 'Unknown' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">Trunk Width</dt>
                        <dd class="mt-1 text-lg text-gray-900">{{ tree.trunk_width }} cm</dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">Height</dt>
                        <dd class="mt-1 text-lg text-gray-900">
                            {{ tree.height ? `${tree.height} m` : 'Not recorded' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">Status</dt>
                        <dd class="mt-1">
                            <span
                                class="inline-flex rounded-full px-3 py-1 text-sm font-semibold"
                                :class="{
                                    'bg-green-100 text-green-800': tree.status === 'healthy',
                                    'bg-yellow-100 text-yellow-800': tree.status === 'pruned',
                                    'bg-red-100 text-red-800': tree.status === 'cut_down',
                                }"
                            >
                                {{ tree.status.replace('_', ' ') }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500">Created</dt>
                        <dd class="mt-1 text-gray-900">{{ formatDate(tree.created_at) }}</dd>
                    </div>
                </dl>

                <div v-if="tree.deletable" class="mt-6 border-t pt-4">
                    <Form
                        :action="`/trees/${tree.id}`"
                        method="delete"
                        as="button"
                        @submit="confirmDelete"
                        class="inline-flex items-center justify-center rounded-md bg-destructive px-4 py-2 text-sm font-medium text-white hover:bg-destructive/90"
                    >
                        Delete Tree
                    </Form>
                </div>
            </div>

            <div class="rounded-lg border bg-white p-4 shadow">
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
            </div>
        </div>
    </div>
</template>
