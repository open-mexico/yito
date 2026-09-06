<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    LControl,
    LControlZoom,
    LMap,
    LMarker,
    LPolygon,
    LPopup,
    LTileLayer,
    LIcon,
} from '@vue-leaflet/vue-leaflet';
import * as h3 from 'h3-js';
import 'leaflet/dist/leaflet.css';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Badge } from '@/components/ui/badge';
import {
    Sheet,
    SheetContent,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard, login, register } from '@/routes';

// const isDev = process.env.NODE_ENV === 'development';
const isDev = false;

type BackendTree = {
    id: string;
    specie: string | null;
    trunk_width: number;
    height: number | null;
    status: { name: string; value: string } | string;
    created_at: string;
    location: { type: string; coordinates: [number, number] };
};

type Tree = {
    id: string;
    specie: string;
    trunk_width: number;
    height: number | null;
    status: string;
    created_at: string;
    coords: [number, number];
    visualSize: number;
    svgHtml: string;
};

type H3Cell = {
    id: string;
    boundary: h3.CoordPair[];
};

type LeafletMap = {
    getZoom: () => number;
    getBounds: () => {
        pad: (bufferRatio: number) => {
            getNorthWest: () => { lat: number; lng: number };
            getNorthEast: () => { lat: number; lng: number };
            getSouthEast: () => { lat: number; lng: number };
            getSouthWest: () => { lat: number; lng: number };
        };
    };
    on: (event: string, callback: () => void) => void;
    setView: (coords: [number, number], zoomLevel: number) => void;
};

type MapRef = {
    leafletObject: LeafletMap;
};

const props = withDefaults(
    defineProps<{
        treesFromBackend?: BackendTree[];
        speciesOptions?: string[];
    }>(),
    {
        treesFromBackend: () => [],
        speciesOptions: () => [],
    },
);

const zocaloCoords: [number, number] = [19.432608, -99.133209];

const mapRef = ref<MapRef | null>(null);
const zoom = ref(16);
const center = ref(zocaloCoords);

const fetchedTrees = ref<Tree[]>([]);
const h3Cells = ref<H3Cell[]>([]);
const userLocationMarker = ref<[number, number] | null>(null);
const isLoading = ref(false);
const mapHasMoved = ref(false);
const wasZoomChange = ref(false);
const lastSearchZoom = ref(zoom.value);

const liveZoom = ref(zoom.value);
const liveRes = computed(() => getH3Resolution(liveZoom.value));
const lastSentCellCount = ref(0);
const lastSentCells = ref<string[]>([]);

const filterWidth = ref('');
const filterSpecies = ref('');
const selectedTree = ref<Tree | null>(null);

const page = usePage();
const isAuthenticated = computed(() => !!page.props.auth?.user);

const visibleTrees = computed(() => {
    return fetchedTrees.value.filter((tree) => {
        let matchWidth = true;

        if (filterWidth.value === '<15') {
            matchWidth = tree.trunk_width < 15;
        } else if (filterWidth.value === '15-30') {
            matchWidth = tree.trunk_width >= 15 && tree.trunk_width <= 30;
        } else if (filterWidth.value === '30-46') {
            matchWidth = tree.trunk_width > 30 && tree.trunk_width <= 46;
        } else if (filterWidth.value === '46-61') {
            matchWidth = tree.trunk_width > 46 && tree.trunk_width <= 61;
        } else if (filterWidth.value === '61-76') {
            matchWidth = tree.trunk_width > 61 && tree.trunk_width <= 76;
        } else if (filterWidth.value === '>76') {
            matchWidth = tree.trunk_width > 76;
        }

        let matchSpecies = true;

        if (filterSpecies.value !== '') {
            matchSpecies = tree.specie === filterSpecies.value;
        }

        return matchWidth && matchSpecies;
    });
});

function getTreeSVG(widthInCm: number): string {
    const baseSize = Math.sqrt(widthInCm) * 4;
    const visualSize = Math.min(45, Math.max(20, baseSize));

    return `
        <svg width="${visualSize}px" height="${visualSize}px" viewBox="0 0 100 100" class="custom-tree-icon" xmlns="http://www.w3.org/2000/svg" style="pointer-events: none;">
            <path d="M 50 10 C 70 10, 80 25, 85 40 C 95 45, 95 65, 80 75 C 80 90, 60 95, 50 90 C 40 95, 20 90, 20 75 C 5 65, 5 45, 15 40 C 20 25, 30 10, 50 10 Z" fill="#22c55e" stroke="#14532d" stroke-width="4" style="pointer-events: none;"/>
            <circle cx="40" cy="35" r="10" fill="#4ade80" opacity="0.6" style="pointer-events: none;"/>
            <circle cx="65" cy="55" r="8" fill="#4ade80" opacity="0.6" style="pointer-events: none;"/>
        </svg>
    `;
}

function getH3Resolution(zoomLevel: number): number {
    if (zoomLevel === 16) {
        return 8;
    }

    if (zoomLevel === 17) {
        return 9;
    }

    return 10;
}

function normalizeStatus(
    status: { name: string; value: string } | string | null | undefined,
): string {
    if (!status) {
        return 'unknown';
    }

    if (typeof status === 'string') {
        return status;
    }

    return status.value ?? status.name;
}

function processBackendTrees(rawTrees: BackendTree[]): Tree[] {
    return rawTrees.map((tree) => {
        const baseSize = Math.sqrt(tree.trunk_width) * 4;
        const visualSize = Math.min(45, Math.max(20, baseSize));

        return {
            id: tree.id,
            specie: tree.specie || 'Unknown species',
            trunk_width: tree.trunk_width,
            height: tree.height,
            status: normalizeStatus(tree.status),
            created_at: tree.created_at,
            coords: [
                tree.location.coordinates[1],
                tree.location.coordinates[0],
            ],
            visualSize,
            svgHtml: getTreeSVG(tree.trunk_width),
        };
    });
}

watch(
    () => props.treesFromBackend,
    (newTrees) => {
        fetchedTrees.value = processBackendTrees(newTrees ?? []);
    },
    { immediate: true },
);

async function updateVisibleZones(): Promise<void> {
    if (!mapRef.value) {
        return;
    }

    const leafletMap = mapRef.value.leafletObject;
    const currentZoom = leafletMap.getZoom();
    const res = getH3Resolution(currentZoom);
    const bounds = leafletMap.getBounds().pad(0.1);

    const boundingBox: h3.CoordPair[] = [
        [bounds.getNorthWest().lat, bounds.getNorthWest().lng],
        [bounds.getNorthEast().lat, bounds.getNorthEast().lng],
        [bounds.getSouthEast().lat, bounds.getSouthEast().lng],
        [bounds.getSouthWest().lat, bounds.getSouthWest().lng],
        [bounds.getNorthWest().lat, bounds.getNorthWest().lng],
    ];

    const cells = h3.polygonToCells(boundingBox, res);

    h3Cells.value = cells.map((cell) => ({
        id: cell,
        boundary: h3.cellToBoundary(cell),
    }));

    // Normalize to resolution 8 (the only resolution stored in the DB) before
    // sending. h3.cellToParent errors if called on a cell already at the target
    // resolution, so skip the conversion when res is already 8.
    const res8Cells =
        res === 8 ? cells : cells.map((cell) => h3.cellToParent(cell, 8));
    const limitedCells = [...new Set(res8Cells)].slice(0, 30);
    lastSentCellCount.value = limitedCells.length;
    lastSentCells.value = limitedCells;
    router.cancelAll();

    router.reload({
        only: ['treesFromBackend'],
        data: { h3_indices: limitedCells },
        onStart: () => {
            isLoading.value = true;
        },
        onError: (errors) => {
            console.error('Error fetching trees:', errors);
        },
        onFinish: () => {
            isLoading.value = false;
            mapHasMoved.value = false;
            lastSearchZoom.value = currentZoom;
        },
    });
}

function pedirUbicacion(): void {
    if (!mapRef.value) {
        return;
    }

    const leafletMap = mapRef.value.leafletObject;

    if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const coords: [number, number] = [
                    position.coords.latitude,
                    position.coords.longitude,
                ];
                leafletMap.setView(coords, 17);
                userLocationMarker.value = coords;
            },
            () => alert('Could not access your location.'),
        );
    } else {
        alert('Geolocation is not supported.');
    }
}

function onMapReady(leafletMap: LeafletMap): void {
    liveZoom.value = leafletMap.getZoom();

    leafletMap.on('zoomstart', () => {
        wasZoomChange.value = true;
    });

    leafletMap.on('moveend', () => {
        liveZoom.value = leafletMap.getZoom();

        if (wasZoomChange.value) {
            wasZoomChange.value = false;

            if (leafletMap.getZoom() > lastSearchZoom.value) {
                return;
            }
        }

        mapHasMoved.value = true;
    });

    void updateVisibleZones();
}

onBeforeUnmount(() => {
    router.cancelAll();
});

function toggleMenu(): void {
    alert('Open menu...');
}

function onTreeClick(tree: Tree): void {
    selectedTree.value = tree;
}

function onMarkerReady(marker: any, tree: Tree): void {
    marker.on('click', () => onTreeClick(tree));
}

function formatStatus(status: string): string {
    return status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
}

function formatDate(dateStr: string): string {
    return new Date(dateStr).toLocaleDateString('es-MX', {
        year: 'numeric',
        month: 'long',
        day: 'numeric',
    });
}
</script>

<template>
    <div class="map-wrapper">
        <l-map
            ref="mapRef"
            :zoom="zoom"
            :center="center"
            :minZoom="16"
            :maxZoom="18"
            @ready="onMapReady"
            :zoomControl="false"
            class="map-grayscale-tiles"
        >
            <l-tile-layer
                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                layer-type="base"
                name="OpenStreetMap"
                attribution="&copy; <a href='https://www.openstreetmap.org/copyright'>OpenStreetMap</a> contributors"
            />

            <l-polygon
                v-if="isDev"
                v-for="cell in h3Cells"
                :key="cell.id"
                :lat-lngs="cell.boundary"
                :color="'#94a3b8'"
                :weight="1"
                :fillOpacity="0.05"
                :fillColor="'#cbd5e1'"
                :dashArray="'4'"
            />

            <l-marker
                v-for="tree in visibleTrees"
                :key="tree.id"
                :lat-lng="tree.coords"
                @ready="(marker: any) => onMarkerReady(marker, tree)"
            >
                <l-icon
                    :icon-size="[tree.visualSize, tree.visualSize]"
                    :icon-anchor="[tree.visualSize / 2, tree.visualSize / 2]"
                    class-name="custom-tree-div-icon"
                >
                    <div v-html="tree.svgHtml"></div>
                </l-icon>
            </l-marker>

            <l-marker v-if="userLocationMarker" :lat-lng="userLocationMarker">
                <l-popup>You are here</l-popup>
            </l-marker>

            <l-control position="topleft" class="menu-control">
                <div class="menu-header">
                    <button class="menu-btn" @click="toggleMenu">
                        <svg
                            width="20"
                            height="20"
                            viewBox="0 0 100 100"
                            xmlns="http://www.w3.org/2000/svg"
                        >
                            <rect
                                width="100"
                                height="20"
                                y="10"
                                rx="10"
                                fill="#2c3e50"
                            />
                            <rect
                                width="100"
                                height="20"
                                y="40"
                                rx="10"
                                fill="#2c3e50"
                            />
                            <rect
                                width="100"
                                height="20"
                                y="70"
                                rx="10"
                                fill="#2c3e50"
                            />
                        </svg>
                    </button>
                    <span class="logo-text"
                        >🌳 Yito CDMX
                        <p x-text="isDev ? 'DEV' : 'No nooo'"></p>
                    </span>
                </div>
            </l-control>

            <l-control position="topright" class="auth-control">
                <div class="auth-buttons">
                    <template v-if="isAuthenticated">
                        <Link :href="dashboard()" class="btn-action"
                            >Dashboard</Link
                        >
                    </template>
                    <template v-else>
                        <Link :href="login()" class="btn-clear">Login</Link>
                        <Link :href="register()" class="btn-action"
                            >Register</Link
                        >
                    </template>
                </div>
            </l-control>

            <l-control position="topright" class="filters-control">
                <div class="filters-panel">
                    <h4 class="filters-title">Search Filters</h4>

                    <div class="filter-group">
                        <label>Trunk Width:</label>
                        <select v-model="filterWidth" class="filter-select">
                            <option value="">All sizes</option>
                            <option value="<15">Less than 15 cm</option>
                            <option value="15-30">15 to 30 cm</option>
                            <option value="30-46">30 to 46 cm</option>
                            <option value="46-61">46 to 61 cm</option>
                            <option value="61-76">61 to 76 cm</option>
                            <option value=">76">More than 76 cm</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label>Species:</label>
                        <select v-model="filterSpecies" class="filter-select">
                            <option value="">All species</option>
                            <option
                                v-for="specie in speciesOptions"
                                :key="specie"
                                :value="specie"
                            >
                                {{ specie }}
                            </option>
                        </select>
                    </div>

                    <div class="filter-results">
                        Showing {{ visibleTrees.length }} of
                        {{ fetchedTrees.length }} trees
                    </div>
                </div>
            </l-control>

            <l-control-zoom position="bottomright" class="nav-control-zoom" />

            <l-control position="bottomright" class="nav-control-location">
                <div class="location-btn-wrapper leaflet-bar">
                    <button class="custom-location-btn" @click="pedirUbicacion">
                        &#8853;
                    </button>
                </div>
            </l-control>
        </l-map>

        <Sheet
            :open="!!selectedTree"
            @update:open="
                (val: boolean) => {
                    if (!val) selectedTree = null;
                }
            "
        >
            <SheetContent side="left" class="w-[340px] sm:max-w-sm">
                <SheetHeader>
                    <SheetTitle class="flex items-center gap-2">
                        <span class="text-2xl">🌳</span>
                        {{ selectedTree?.specie }}
                    </SheetTitle>
                </SheetHeader>

                <div v-if="selectedTree" class="space-y-4 px-1">
                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-muted-foreground"
                                >Trunk width</span
                            >
                            <span class="text-sm font-semibold"
                                >{{ selectedTree.trunk_width }} cm</span
                            >
                        </div>
                        <div
                            v-if="selectedTree.height"
                            class="flex items-center justify-between"
                        >
                            <span class="text-sm text-muted-foreground"
                                >Height</span
                            >
                            <span class="text-sm font-semibold"
                                >{{ selectedTree.height }} m</span
                            >
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-muted-foreground"
                                >Status</span
                            >
                            <Badge
                                :variant="
                                    selectedTree.status === 'healthy'
                                        ? 'default'
                                        : 'secondary'
                                "
                            >
                                {{ formatStatus(selectedTree.status) }}
                            </Badge>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-muted-foreground"
                                >Registered</span
                            >
                            <span class="text-sm font-semibold">{{
                                formatDate(selectedTree.created_at)
                            }}</span>
                        </div>
                    </div>

                    <div v-if="isAuthenticated" class="pt-2">
                        <Link
                            :href="`/trees/${selectedTree.id}`"
                            class="inline-flex w-full items-center justify-center rounded-md bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-emerald-700"
                        >
                            View details
                        </Link>
                    </div>
                </div>
            </SheetContent>
        </Sheet>

        <button
            v-if="mapHasMoved && !isLoading"
            class="search-zone-btn"
            @click="() => void updateVisibleZones()"
        >
            Buscar en esta zona
        </button>

        <div v-if="isLoading" class="map-loading-indicator">
            Updating trees...
        </div>

        <div v-if="isDev" class="dev-panel">
            <div class="dev-panel-title">🛠 Dev</div>
            <table class="dev-panel-table">
                <tbody>
                    <tr>
                        <td>Zoom</td>
                        <td>{{ liveZoom }}</td>
                    </tr>
                    <tr>
                        <td>H3 res</td>
                        <td>{{ liveRes }}</td>
                    </tr>
                    <tr>
                        <td>Viewport cells (raw)</td>
                        <td>{{ h3Cells.length }}</td>
                    </tr>
                    <tr>
                        <td>Cells sent (res 8)</td>
                        <td>{{ lastSentCellCount }}</td>
                    </tr>
                    <tr>
                        <td>Trees loaded</td>
                        <td>{{ fetchedTrees.length }}</td>
                    </tr>
                    <tr>
                        <td>Last search zoom</td>
                        <td>{{ lastSearchZoom }}</td>
                    </tr>
                    <tr>
                        <td>Map moved</td>
                        <td>{{ mapHasMoved }}</td>
                    </tr>
                    <tr>
                        <td>Loading</td>
                        <td>{{ isLoading }}</td>
                    </tr>
                </tbody>
            </table>
            <div v-if="lastSentCells.length > 0" class="dev-panel-cells">
                <div class="dev-panel-cells-label">Sent cell IDs</div>
                <div class="dev-panel-cells-list">
                    <div
                        v-for="cell in lastSentCells"
                        :key="cell"
                        class="dev-panel-cell-id"
                    >
                        {{ cell }}
                    </div>
                </div>
            </div>
        </div>

        <footer class="map-footer">Made with 💚 by OpenMexico</footer>
    </div>
</template>

<style>
.map-wrapper {
    position: relative;
    height: 100vh;
    width: 100vw;
    margin: 0;
    padding: 0;
}
.map-grayscale-tiles .leaflet-tile-pane {
    filter: grayscale(100%) opacity(60%) brightness(120%);
}
.leaflet-control {
    margin: 10px !important;
    z-index: 1000;
}

.menu-control {
    display: flex;
    align-items: center;
    z-index: 1001;
}
.menu-header {
    display: flex;
    align-items: center;
    gap: 10px;
    background: rgba(255, 255, 255, 0.95);
    padding: 5px 15px 5px 5px;
    border-radius: 30px;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.15);
}
.menu-btn {
    background: transparent;
    border: none;
    cursor: pointer;
    width: 35px;
    height: 35px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    transition: background-color 0.2s;
}
.menu-btn:hover {
    background: #e2e8f0;
}
.logo-text {
    font-weight: 500;
    font-size: 15px;
    color: #1e293b;
}

.auth-control {
    z-index: 1001;
}
.auth-buttons {
    display: flex;
    gap: 8px;
    align-items: center;
}
.btn-clear {
    background: rgba(255, 255, 255, 0.9);
    border: none;
    cursor: pointer;
    color: #334155;
    font-size: 14px;
    padding: 8px 14px;
    font-weight: 600;
    border-radius: 20px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}
.btn-action {
    padding: 8px 16px;
    font-size: 14px;
    cursor: pointer;
    background-color: #10b981;
    color: white;
    border: none;
    border-radius: 20px;
    font-weight: 600;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.filters-control {
    clear: both;
    margin-top: 15px !important;
}
.filters-panel {
    background: rgba(255, 255, 255, 0.95);
    padding: 15px;
    border-radius: 10px;
    box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    width: 220px;
    border: 1px solid #e2e8f0;
}
.filters-title {
    margin: 0 0 12px 0;
    font-size: 14px;
    color: #1e293b;
    font-weight: 600;
}
.filter-group {
    margin-bottom: 12px;
}
.filter-group label {
    display: block;
    font-size: 12px;
    color: #64748b;
    margin-bottom: 4px;
    font-weight: 500;
}
.filter-select {
    width: 100%;
    padding: 6px;
    font-size: 13px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    color: #334155;
    background-color: white;
    outline: none;
    transition: border-color 0.2s;
}
.filter-select:focus {
    border-color: #10b981;
}
.filter-results {
    margin-top: 10px;
    font-size: 11px;
    color: #94a3b8;
    text-align: center;
    border-top: 1px solid #e2e8f0;
    padding-top: 8px;
}

.nav-control-zoom {
    margin-bottom: 55px !important;
    z-index: 1000;
}
.nav-control-location {
    margin-top: 5px !important;
    z-index: 1000;
}
.custom-location-btn {
    background: #ffffff;
    border: 2px solid rgba(0, 0, 0, 0.2);
    border-radius: 4px;
    cursor: pointer;
    width: 30px;
    height: 30px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3em;
    color: #333;
    font-weight: bold;
    padding: 0;
}
.location-btn-wrapper.leaflet-bar {
    border: none;
    box-shadow: 0 1px 5px rgba(0, 0, 0, 0.2);
}

.map-footer {
    position: absolute;
    bottom: 16px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 1001;
    padding: 8px 14px;
    border: 1px solid #dbeafe;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.94);
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.14);
    color: #1e293b;
    font-size: 13px;
    font-weight: 600;
    pointer-events: none;
    white-space: nowrap;
}

.search-zone-btn {
    position: absolute;
    bottom: 56px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 1001;
    padding: 9px 18px;
    border: none;
    border-radius: 999px;
    background: #10b981;
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.35);
    color: white;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    white-space: nowrap;
    transition:
        background-color 0.15s,
        box-shadow 0.15s;
}
.search-zone-btn:hover {
    background: #059669;
    box-shadow: 0 4px 16px rgba(16, 185, 129, 0.5);
}

.map-loading-indicator {
    position: absolute;
    bottom: 56px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 1001;
    padding: 8px 14px;
    border: 1px solid #bbf7d0;
    border-radius: 999px;
    background: rgba(240, 253, 244, 0.96);
    box-shadow: 0 4px 12px rgba(20, 83, 45, 0.14);
    color: #166534;
    font-size: 12px;
    font-weight: 700;
    pointer-events: none;
    white-space: nowrap;
}

.custom-tree-div-icon {
    background: transparent !important;
    border: none !important;
}

.dev-panel {
    position: absolute;
    bottom: 56px;
    left: 16px;
    z-index: 1001;
    background: rgba(15, 23, 42, 0.88);
    border: 1px solid rgba(99, 102, 241, 0.4);
    border-radius: 8px;
    padding: 10px 14px;
    color: #e2e8f0;
    font-family: ui-monospace, 'Cascadia Code', 'Fira Mono', monospace;
    font-size: 11px;
    line-height: 1.6;
    pointer-events: none;
    backdrop-filter: blur(4px);
    min-width: 190px;
}
.dev-panel-title {
    font-size: 11px;
    font-weight: 700;
    color: #a5b4fc;
    margin-bottom: 6px;
    letter-spacing: 0.05em;
    text-transform: uppercase;
}
.dev-panel-table {
    border-collapse: collapse;
    width: 100%;
}
.dev-panel-table td {
    padding: 1px 0;
}
.dev-panel-table td:first-child {
    color: #94a3b8;
    padding-right: 12px;
    white-space: nowrap;
}
.dev-panel-table td:last-child {
    color: #f1f5f9;
    font-weight: 600;
    text-align: right;
}
.dev-panel-cells {
    margin-top: 8px;
    border-top: 1px solid rgba(99, 102, 241, 0.25);
    padding-top: 6px;
}
.dev-panel-cells-label {
    color: #94a3b8;
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 4px;
}
.dev-panel-cells-list {
    max-height: 120px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 1px;
}
.dev-panel-cell-id {
    color: #a5b4fc;
    font-size: 10px;
    letter-spacing: 0.02em;
}
</style>
