<script setup>
import 'leaflet/dist/leaflet.css';
import {
    LMap,
    LTileLayer,
    LMarker,
    LPopup,
    LPolygon,
    LControl,
} from '@vue-leaflet/vue-leaflet';
import axios from 'axios';
import * as h3 from 'h3-js';
import { ref, onMounted, watch } from 'vue';

// === CONFIGURACIÓN ===
const IS_DEV_MODE = ref(process.env.NODE_ENV === 'development'); // Toggle para ver H3/Panel
const LARAVEL_API_URL = 'http://127.0.0.1:8000/api'; // URL de tu backend
const zocaloCoords = [19.432608, -99.133209];

// === ESTADO REACTIVO ===
const mapRef = ref(null);
const zoom = ref(16);
const center = ref(zocaloCoords);
const trees = ref([]); // Árboles reales del backend
const h3Cells = ref([]); // Polígonos H3 visibles
const apiLog = ref('Esperando movimiento del mapa...');

// === LÓGICA DE ICONOS SVG DINÁMICOS ===
function getTreeSVG(width) {
    const visualSize = width * 3;
    return `
        <svg width="${visualSize}px" height="${visualSize}px" viewBox="0 0 100 100" class="custom-tree-icon">
            <path d="M 50 10 C 70 10, 80 25, 85 40 C 95 45, 95 65, 80 75 C 80 90, 60 95, 50 90 C 40 95, 20 90, 20 75 C 5 65, 5 45, 15 40 C 20 25, 30 10, 50 10 Z" fill="#22c55e" stroke="#14532d" stroke-width="4"/>
        </svg>
    `;
}

// === LÓGICA DE H3 Y API LARAVEL ===
function getH3Resolution(zoomLevel) {
    if (zoomLevel === 16) return 8;
    if (zoomLevel === 17) return 9;
    return 10;
}

async function updateVisibleZones() {
    if (!mapRef.value) return;

    const leafletMap = mapRef.value.leafletObject;
    const currentZoom = leafletMap.getZoom();
    const res = getH3Resolution(currentZoom);
    const bounds = leafletMap.getBounds().pad(0.1); // Pequeño pad para bordes

    const nw = bounds.getNorthWest();
    const se = bounds.getSouthEast();

    const boundingBox = [
        [nw.lat, nw.lng],
        [bounds.getNorthEast().lat, bounds.getNorthEast().lng],
        [se.lat, se.lng],
        [bounds.getSouthWest().lat, bounds.getSouthWest().lng],
        [nw.lat, nw.lng],
    ];

    try {
        // 1. Calculamos zonas visibles en Frontend
        const cells = h3.polygonToCells(boundingBox, res);

        // 2. Si es modo dev, dibujamos polígonos
        if (IS_DEV_MODE.value) {
            h3Cells.value = cells.map((cell) => ({
                id: cell,
                boundary: h3.cellToBoundary(cell),
            }));
        } else {
            h3Cells.value = [];
        }

        // 3. Petición al Backend Laravel (Axios)
        apiLog.value = `Enviando ${cells.length} zonas H3 res ${res} a Laravel...`;
        const response = await axios.post(
            `${LARAVEL_API_URL}/trees/fetch-zones`,
            {
                h3_indices: cells,
            },
        );

        // 4. Procesamos árboles devueltos
        trees.value = response.data.map((tree) => {
            const geometry = JSON.parse(tree.geojson);
            return {
                id: tree.id,
                specie: tree.specie || 'Desconocida',
                width: tree.width,
                coords: [geometry.coordinates[1], geometry.coordinates[0]], // GeoJSON es [lng, lat]
                svg: getTreeSVG(tree.width),
            };
        });

        apiLog.value += ` | Recibidos ${trees.value.length} árboles reales.`;
    } catch (error) {
        console.error('Error al actualizar zonas:', error);
        apiLog.value = 'Error en comunicación con API Laravel.';
    }
}

// Escuchamos el movimiento del mapa para actualizar
function onMapReady(leafletMap) {
    leafletMap.on('moveend', updateVisibleZones);
    updateVisibleZones(); // Ejecución inicial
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
        >
            <l-tile-layer
                url="https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png"
                layer-type="base"
                name="CARTODB Positron"
            />

            <l-polygon
                v-for="cell in h3Cells"
                :key="cell.id"
                :lat-lngs="cell.boundary"
                :color="'#94a3b8'"
                :weight="1.5"
                :fillOpacity="0.05"
                :dashArray="'4'"
            />

            <l-marker
                v-for="tree in trees"
                :key="tree.id"
                :lat-lngs="tree.coords"
            >
                <l-popup>
                    🌳 <strong>{{ tree.specie }}</strong
                    ><br />Ancho: {{ tree.width }}m
                </l-popup>
                <l-div-icon
                    :iconSize="[0, 0]"
                    class-name="custom-tree-div-icon"
                >
                    <div v-html="tree.svg"></div>
                </l-div-icon>
            </l-marker>
        </l-map>

        <div class="title-panel">Censo de Arbolado (Laravel/Vue)</div>

        <div v-if="IS_DEV_MODE" class="dev-panel">
            <h3>Backend API Log</h3>
            <textarea readonly :value="apiLog"></textarea>
            <button @click="IS_DEV_MODE = !IS_DEV_MODE">Ocultar Dev</button>
        </div>
    </div>
</template>

<style>
.map-wrapper {
    position: relative;
    height: 100vh; /* Full screen UX */
    width: 100vw;
}

.title-panel {
    position: absolute;
    top: 10px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(255, 255, 255, 0.8);
    padding: 5px 15px;
    border-radius: 20px;
    box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    z-index: 1000;
    font-weight: 300;
    font-size: 18px;
    color: #2c3e50;
}

.dev-panel {
    position: absolute;
    bottom: 20px;
    left: 20px;
    width: 300px;
    background: rgba(255, 255, 255, 0.9);
    padding: 10px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    z-index: 1000;
}
.dev-panel h3 {
    margin: 0 0 10px 0;
    font-size: 14px;
}
.dev-panel textarea {
    width: 100%;
    height: 80px;
    font-family: monospace;
    font-size: 12px;
    resize: none;
}
.dev-panel button {
    margin-top: 5px;
    padding: 2px 5px;
}

/* Estilos para el divIcon de Leaflet para que no tenga fondo */
.custom-tree-div-icon {
    background: transparent !important;
    border: none !important;
}
</style>
