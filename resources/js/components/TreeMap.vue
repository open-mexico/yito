<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import {
    LControl,
    LControlZoom,
    LMap,
    LMarker,
    LPopup,
    LPolygon,
    LTileLayer,
} from '@vue-leaflet/vue-leaflet';
import * as h3 from 'h3-js';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, ref, watch } from 'vue';

type Tree = {
    id: number | string;
    specie: string;
    width: number;
    coords: [number, number];
    icon: unknown;
};

type BackendTree = {
    id: number | string;
    specie?: string | null;
    width: number;
    geojson: string;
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
    }>(),
    {
        treesFromBackend: () => [],
    },
);

// === 1. CONFIGURACIÓN GLOBAL ===
const IS_DEV_MODE = ref(true);
const USE_MOCK_DATA = ref(true);
const zocaloCoords: [number, number] = [19.432608, -99.133209];

// === 2. ESTADO REACTIVO ===
const mapRef = ref<MapRef | null>(null);
const zoom = ref(16);
const center = ref(zocaloCoords);

// Estado de Datos
const fetchedTrees = ref<Tree[]>([]); // Todos los árboles obtenidos (Mock/Backend)
const h3Cells = ref<H3Cell[]>([]);
const userLocationMarker = ref<[number, number] | null>(null);
const apiLog = ref('INFO FRONTLINE JS VUE:\nEsperando inicialización...');

// === NUEVO: Estado de Filtros ===
const filterWidth = ref('');
const filterSpecies = ref('');

// Opciones de especies basadas en los datos simulados
const speciesOptions = [
    'Fresno CDMX',
    'Jacaranda',
    'Pino Real',
    'Palmera Urbana',
];

// === NUEVO: Propiedad Computada para Filtrar Árboles ===
// Vue re-calculará esto automáticamente cada vez que los filtros o los árboles cambien
const visibleTrees = computed(() => {
    return fetchedTrees.value.filter((tree) => {
        // 1. Filtro de Ancho
        let matchWidth = true;

        if (filterWidth.value === '<15') {
            matchWidth = tree.width < 15;
        } else if (filterWidth.value === '15-30') {
            matchWidth = tree.width >= 15 && tree.width <= 30;
        } else if (filterWidth.value === '30-46') {
            matchWidth = tree.width > 30 && tree.width <= 46;
        } else if (filterWidth.value === '46-61') {
            matchWidth = tree.width > 46 && tree.width <= 61;
        } else if (filterWidth.value === '61-76') {
            matchWidth = tree.width > 61 && tree.width <= 76;
        } else if (filterWidth.value === '>76') {
            matchWidth = tree.width > 76;
        }

        // 2. Filtro de Especie
        let matchSpecies = true;

        if (filterSpecies.value !== '') {
            matchSpecies = tree.specie === filterSpecies.value;
        }

        return matchWidth && matchSpecies;
    });
});

// === 3. LÓGICA VISUAL (SVG DINÁMICO) ===
function getTreeSVG(widthInCm: number): string {
    // Escalamos el tamaño visual para que un árbol de 80cm no ocupe toda la pantalla
    // Asignamos un mínimo de 15px y escalamos suavemente
    const visualSize = Math.max(15, widthInCm * 0.6);

    return `
        <svg width="${visualSize}px" height="${visualSize}px" viewBox="0 0 100 100" class="custom-tree-icon" xmlns="http://www.w3.org/2000/svg">
            <path d="M 50 10 C 70 10, 80 25, 85 40 C 95 45, 95 65, 80 75 C 80 90, 60 95, 50 90 C 40 95, 20 90, 20 75 C 5 65, 5 45, 15 40 C 20 25, 30 10, 50 10 Z" fill="#22c55e" stroke="#14532d" stroke-width="4"/>
            <circle cx="40" cy="35" r="10" fill="#4ade80" opacity="0.6"/>
            <circle cx="65" cy="55" r="8" fill="#4ade80" opacity="0.6"/>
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

// === 4. LÓGICA DE MOCK (DISTRIBUCIÓN Y CENTÍMETROS) ===
function generateMockTreesForCells(
    cells: string[],
    resolution: number,
): Tree[] {
    const mockTrees: Tree[] = [];
    const cellRadiusDeg = h3.getHexagonEdgeLengthAvg(resolution, 'm') / 111000;

    cells.forEach((cell, index) => {
        const cellCenter = h3.cellToLatLng(cell);
        const numTrees = Math.floor(Math.random() * 4) + 1;

        for (let i = 0; i < numTrees; i++) {
            const radius = cellRadiusDeg * Math.sqrt(Math.random());
            const angle = Math.random() * 2 * Math.PI;

            const lat = cellCenter[0] + radius * Math.cos(angle);
            const lng = cellCenter[1] + radius * Math.sin(angle);

            // Generamos anchos aleatorios entre 10 cm y 90 cm
            const widthCm = Math.floor(Math.random() * 80) + 10;
            const visualSize = Math.max(15, widthCm * 0.6);

            mockTrees.push({
                id: `mock-${cell}-${index}-${i}`,
                specie: speciesOptions[
                    Math.floor(Math.random() * speciesOptions.length)
                ],
                width: widthCm, // Ahora en cm
                coords: [lat, lng],
                icon: L.divIcon({
                    className: 'custom-tree-div-icon',
                    html: getTreeSVG(widthCm),
                    iconSize: [visualSize, visualSize],
                    iconAnchor: [visualSize / 2, visualSize / 2],
                }),
            });
        }
    });

    return mockTrees;
}

// === 5. PROCESAMIENTO DE DATOS REALES ===
function processBackendTrees(rawTrees: BackendTree[]): Tree[] {
    return rawTrees.map((tree) => {
        const geometry = JSON.parse(tree.geojson) as {
            coordinates: [number, number];
        };
        // Asumimos que la base de datos también devuelve el width en cm
        const visualSize = Math.max(15, tree.width * 0.6);

        return {
            id: tree.id,
            specie: tree.specie || 'Especie Registrada',
            width: tree.width,
            coords: [geometry.coordinates[1], geometry.coordinates[0]],
            icon: L.divIcon({
                className: 'custom-tree-div-icon',
                html: getTreeSVG(tree.width),
                iconSize: [visualSize, visualSize],
                iconAnchor: [visualSize / 2, visualSize / 2],
            }),
        };
    });
}

watch(
    () => props.treesFromBackend,
    (newTrees) => {
        if (!USE_MOCK_DATA.value) {
            fetchedTrees.value = processBackendTrees(newTrees);
            apiLog.value += `\n<< Inertia: Recibidos ${fetchedTrees.value.length} árboles reales.`;
        }
    },
);

// === 6. NÚCLEO DE LA LÓGICA (H3) ===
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

    let logText = `INFO FRONTLINE JS VUE (Calculado en navegador):\n`;
    logText += `- Zoom actual: ${currentZoom} | H3 Res: ${res}\n`;
    logText += `- Zonas H3 visibles: ${cells.length}\n`;
    logText += `- Modo: ${USE_MOCK_DATA.value ? 'MOCK' : 'INERTIA'}\n`;
    apiLog.value = logText;

    if (IS_DEV_MODE.value) {
        h3Cells.value = cells.map((cell) => ({
            id: cell,
            boundary: h3.cellToBoundary(cell),
        }));
    } else {
        h3Cells.value = [];
    }

    if (USE_MOCK_DATA.value) {
        apiLog.value += `\n>> Generando datos MOCK locales distribuidos...`;
        setTimeout(() => {
            // Asignamos a fetchedTrees (los filtros se encargarán del resto)
            fetchedTrees.value = generateMockTreesForCells(cells, res);
            apiLog.value += `\n<< MOCK: Generados ${fetchedTrees.value.length} árboles distribuidos.`;
        }, 150);
    } else {
        apiLog.value += `\n>> Inertia: Solicitando árboles para ${cells.length} zonas...`;
        router.reload({
            only: ['treesFromBackend'],
            data: { h3_indices: cells, resolution: res },
            onError: (errors) => {
                console.error('Error Inertia GIS:', errors);
                apiLog.value += `\n\n[ERROR INERTIA] Revisa consola.`;
            },
        });
    }
}

// === 7. HERRAMIENTAS DE USUARIO ===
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
            () => alert('No se pudo obtener acceso a tu ubicación.'),
        );
    } else {
        alert('La geolocalización no es soportada.');
    }
}

function onMapReady(leafletMap: LeafletMap): void {
    leafletMap.on('moveend', updateVisibleZones);
    setTimeout(updateVisibleZones, 100);
}

function toggleMenu(): void {
    alert('Abrir menú...');
}
function login(): void {
    alert('Login...');
}
function register(): void {
    alert('Registro...');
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
        >
            <l-tile-layer
                url="https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png"
                layer-type="base"
                name="CARTODB Positron"
                attribution="&copy; OpenStreetMap &copy; CARTO"
            />

            <l-polygon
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
                :icon="tree.icon"
            >
                <l-popup>
                    🌳 <strong>{{ tree.specie }}</strong
                    ><br />Ancho estimado: {{ tree.width }} cm
                </l-popup>
            </l-marker>

            <l-marker v-if="userLocationMarker" :lat-lng="userLocationMarker">
                <l-popup>Estás aquí</l-popup>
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
                    <span class="logo-text">🌳 Censo CDMX</span>
                </div>
            </l-control>

            <l-control position="topright" class="auth-control">
                <div class="auth-buttons">
                    <button class="btn-clear" @click="login">
                        Iniciar Sesión
                    </button>
                    <button class="btn-action" @click="register">
                        Registrarse
                    </button>
                </div>
            </l-control>

            <l-control position="topright" class="filters-control">
                <div class="filters-panel">
                    <h4 class="filters-title">Filtros de Búsqueda</h4>

                    <div class="filter-group">
                        <label>Ancho del Tronco/Copa:</label>
                        <select v-model="filterWidth" class="filter-select">
                            <option value="">Todos los tamaños</option>
                            <option value="<15">Menos de 15 cm</option>
                            <option value="15-30">15 a 30 cm</option>
                            <option value="30-46">30 a 46 cm</option>
                            <option value="46-61">46 a 61 cm</option>
                            <option value="61-76">61 a 76 cm</option>
                            <option value=">76">Más de 76 cm</option>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label>Especie:</label>
                        <select v-model="filterSpecies" class="filter-select">
                            <option value="">Todas las especies</option>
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
                        Mostrando {{ visibleTrees.length }} de
                        {{ fetchedTrees.length }} árboles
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

        <div v-if="IS_DEV_MODE" class="dev-panel">
            <h3>Panel de Control (GIS H3)</h3>
            <div class="mode-switcher">
                <label>
                    <input type="checkbox" v-model="USE_MOCK_DATA" /> Usar datos
                    MOCK locales
                </label>
            </div>
            <textarea readonly :value="apiLog"></textarea>
            <button @click="IS_DEV_MODE = false" class="btn-hide-dev">
                Cerrar Panel
            </button>
        </div>

        <footer class="map-footer">Hecho con 💚 por OpenMexico</footer>
    </div>
</template>

<style>
body {
    margin: 0;
    padding: 0;
    overflow: hidden;
}
.map-wrapper {
    position: relative;
    height: 100vh;
    width: 100vw;
    margin: 0;
    padding: 0;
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

/* === ESTILOS DEL NUEVO PANEL DE FILTROS === */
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

.dev-panel {
    position: absolute;
    bottom: 64px;
    left: 20px;
    width: 320px;
    background: rgba(255, 255, 255, 0.95);
    padding: 12px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    z-index: 1001;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
}
.dev-panel h3 {
    margin: 0 0 8px 0;
    font-size: 13px;
    color: #0f172a;
    font-weight: 600;
}
.mode-switcher {
    margin-bottom: 8px;
    font-size: 12px;
    color: #475569;
}
.dev-panel textarea {
    width: 100%;
    height: 160px;
    font-family: 'Courier New', Courier, monospace;
    font-size: 11px;
    resize: none;
    background: #1e293b;
    border: 1px solid #cbd5e1;
    color: #e2e8f0;
    padding: 8px;
    box-sizing: border-box;
}
.btn-hide-dev {
    margin-top: 8px;
    padding: 4px 10px;
    font-size: 11px;
    cursor: pointer;
    background: #ef4444;
    color: white;
    border: none;
    border-radius: 4px;
    width: 100%;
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

.custom-tree-div-icon {
    background: transparent !important;
    border: none !important;
}
</style>
