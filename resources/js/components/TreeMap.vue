<script setup>
import { ref, onMounted, watch } from 'vue';
// Importamos los estilos de Leaflet nativo
import 'leaflet/dist/leaflet.css';
// Importamos Leaflet nativo de forma estática (Ya no es necesario el import dinámico ya que NO es SSR)
import L from 'leaflet';

// Importamos los componentes de Vue-Leaflet
import {
    LMap,
    LTileLayer,
    LMarker,
    LPopup,
    LPolygon,
    LControl,
    LControlZoom,
} from '@vue-leaflet/vue-leaflet';

// Importamos H3
import * as h3 from 'h3-js';

// Importamos router de Inertia (Para cuando USE_MOCK_DATA sea false)
import { router } from '@inertiajs/vue3';

// Definimos las props que Inertia pasará desde el Controller
const props = defineProps({
    treesFromBackend: {
        type: Array,
        default: () => [],
    },
});

// === 1. CONFIGURACIÓN GLOBAL ===
// true: Muestra polígonos H3 y panel de log.
const IS_DEV_MODE = ref(true);

// === VARIABLE CLAVE: MOCK / INERTIA ===
// true: Usa datos simulados localmente para pruebas de UX.
// false: Intenta conectar con Laravel vía Inertia.
const USE_MOCK_DATA = ref(true);

const zocaloCoords = [19.432608, -99.133209];

// === 2. ESTADO REACTIVO ===
const mapRef = ref(null);
const zoom = ref(16);
const center = ref(zocaloCoords);
const visibleTrees = ref([]); // Árboles procesados listos para dibujar
const h3Cells = ref([]); // Polígonos H3 visibles (Modo Dev)
const userLocationMarker = ref(null);

// Texto para el panel de depuración
const apiLog = ref(
    'INFO FRONTLINE JS VUE:\nEsperando inicialización del mapa...',
);

// === 3. LÓGICA VISUAL (SVG DINÁMICO) ===
function getTreeSVG(width) {
    const visualSize = width * 3;
    return `
        <svg width="${visualSize}px" height="${visualSize}px" viewBox="0 0 100 100" class="custom-tree-icon" xmlns="http://www.w3.org/2000/svg">
            <path d="M 50 10 C 70 10, 80 25, 85 40 C 95 45, 95 65, 80 75 C 80 90, 60 95, 50 90 C 40 95, 20 90, 20 75 C 5 65, 5 45, 15 40 C 20 25, 30 10, 50 10 Z" fill="#22c55e" stroke="#14532d" stroke-width="4"/>
            <circle cx="40" cy="35" r="10" fill="#4ade80" opacity="0.6"/>
            <circle cx="65" cy="55" r="8" fill="#4ade80" opacity="0.6"/>
        </svg>
    `;
}

function getH3Resolution(zoomLevel) {
    if (zoomLevel === 16) return 8;
    if (zoomLevel === 17) return 9;
    return 10;
}

// === 4. LÓGICA DE MOCK MEJORADA (DISTRIBUCIÓN REALISTA) ===
// Genera árboles aleatorios distribuidos dentro de los hexágonos visibles
function generateMockTreesForCells(cells, resolution) {
    const mockTrees = [];

    // Obtenemos el radio promedio de la celda para esta resolución en grados
    // Esto asegura que la dispersión sea correcta en cualquier zoom
    const cellRadiusDeg = h3.getHexagonEdgeLengthAvg(resolution, 'm') / 111000;
    const treeScaleFactor = 3; // Escalado visual del SVG

    cells.forEach((cell, index) => {
        // Obtenemos el centro exacto del hexágono
        const cellCenter = h3.cellToLatLng(cell);

        // Generamos de 1 a 4 árboles por hexágono
        const numTrees = Math.floor(Math.random() * 4) + 1;

        for (let i = 0; i < numTrees; i++) {
            // Añadimos un desplazamiento aleatorio dentro del radio de la celda
            // (Usamos sqrt para una distribución más uniforme en área)
            const radius = cellRadiusDeg * Math.sqrt(Math.random());
            const angle = Math.random() * 2 * Math.PI;

            const lat = cellCenter[0] + radius * Math.cos(angle);
            const lng = cellCenter[1] + radius * Math.sin(angle);

            const width = Math.floor(Math.random() * 10) + 3;
            const visualSize = width * treeScaleFactor;

            mockTrees.push({
                id: `mock-${cell}-${index}-${i}`,
                specie: [
                    'Fresno CDMX',
                    'Jacaranda',
                    'Pino Real',
                    'Palmera Urbana',
                ][Math.floor(Math.random() * 4)],
                width: width,
                coords: [lat, lng],
                icon: L.divIcon({
                    className: 'custom-tree-div-icon',
                    html: getTreeSVG(width),
                    iconSize: [visualSize, visualSize],
                    iconAnchor: [visualSize / 2, visualSize / 2],
                }),
            });
        }
    });
    return mockTrees;
}

// === 5. PROCESAMIENTO DE DATOS REALES (INERTIA/BACKEND) ===
function processBackendTrees(rawTrees) {
    const treeScaleFactor = 3;
    return rawTrees.map((tree) => {
        const geometry = JSON.parse(tree.geojson);
        const visualSize = tree.width * treeScaleFactor;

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

// Watcher para Inertia props
watch(
    () => props.treesFromBackend,
    (newTrees) => {
        if (!USE_MOCK_DATA.value) {
            visibleTrees.value = processBackendTrees(newTrees);
            apiLog.value += `\n<< Inertia: Recibidos ${visibleTrees.value.length} árboles reales.`;
        }
    },
);

// === 6. NÚCLEO DE LA LÓGICA (H3 Y CONEXIÓN) ===
async function updateVisibleZones() {
    if (!mapRef.value) return;

    const leafletMap = mapRef.value.leafletObject;

    // --- A. Captura de datos desde el frente ---
    const currentZoom = leafletMap.getZoom();
    const res = getH3Resolution(currentZoom);
    const bounds = leafletMap.getBounds().pad(0.1);

    const boundingBox = [
        [bounds.getNorthWest().lat, bounds.getNorthWest().lng],
        [bounds.getNorthEast().lat, bounds.getNorthEast().lng],
        [bounds.getSouthEast().lat, bounds.getSouthEast().lng],
        [bounds.getSouthWest().lat, bounds.getSouthWest().lng],
        [bounds.getNorthWest().lat, bounds.getNorthWest().lng],
    ];

    // --- B. Cálculo de H3 ---
    const cells = h3.polygonToCells(boundingBox, res);

    // --- C. Actualización del Log ---
    let logText = `INFO FRONTLINE JS VUE (Calculado en navegador):\n`;
    logText += `- Zoom actual: ${currentZoom} | H3 Res: ${res}\n`;
    logText += `- Zonas H3 visibles: ${cells.length}\n`;
    logText += `- Modo actual: ${USE_MOCK_DATA.value ? 'MOCK (Local)' : 'INERTIA (Backend)'}\n`;
    logText += `- IDs de zonas:\n[ ${cells.slice(0, 5).join(', ')}... ]\n`;

    apiLog.value = logText;

    // Dibujamos la cuadrícula sutil (Modo Dev)
    if (IS_DEV_MODE.value) {
        h3Cells.value = cells.map((cell) => ({
            id: cell,
            boundary: h3.cellToBoundary(cell),
        }));
    } else {
        h3Cells.value = [];
    }

    // --- D. OBTENCIÓN DE ÁRBOLES (MOCK vs INERTIA) ---
    if (USE_MOCK_DATA.value) {
        // --- MODO MOCK (Fijado el spread aleatorio) ---
        apiLog.value += `\n>> Generando datos MOCK locales distribuidos...`;

        // Simulación de retraso de red
        setTimeout(() => {
            // Pasamos la resolución para que el spread aleatorio sea proporcional a la celda
            visibleTrees.value = generateMockTreesForCells(cells, res);
            apiLog.value += `\n<< MOCK: Generados ${visibleTrees.value.length} árboles distribuidos.`;
        }, 150);
    } else {
        // --- MODO INERTIA (Requiere implementar backend Route/Controller) ---
        apiLog.value += `\n>> Inertia: Solicitando árboles reales para ${cells.length} zonas...`;

        router.reload({
            only: ['treesFromBackend'],
            data: {
                h3_indices: cells,
                resolution: res,
            },
            onError: (errors) => {
                console.error('Error Inertia GIS:', errors);
                apiLog.value += `\n\n[ERROR INERTIA] Implementa la Route/Controller o activa MOCK.`;
            },
        });
    }
}

// === 7. HERRAMIENTAS DE USUARIO ===
function pedirUbicacion() {
    if (!mapRef.value) return;
    const leafletMap = mapRef.value.leafletObject;

    if ('geolocation' in navigator) {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                const coords = [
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

function onMapReady(leafletMap) {
    leafletMap.on('moveend', updateVisibleZones);
    setTimeout(updateVisibleZones, 100);
}

// Placeholders
function toggleMenu() {
    alert('Abrir menú...');
}
function login() {
    alert('Login...');
}
function register() {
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
                    ><br />Ancho estimado: {{ tree.width }} metros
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
                    MOCK locales distribuidos
                </label>
            </div>
            <textarea readonly :value="apiLog"></textarea>
            <button @click="IS_DEV_MODE = false" class="btn-hide-dev">
                Cerrar Panel
            </button>
        </div>
    </div>
</template>

<style>
/* Reset global */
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

/* UI: Menú */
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

/* UI: Auth */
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

/* === UI: Navegación (Solo se aplica a los controles inferiores derechos) === */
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

/* UI: Panel Dev */
.dev-panel {
    position: absolute;
    bottom: 20px;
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

.custom-tree-div-icon {
    background: transparent !important;
    border: none !important;
}
</style>
