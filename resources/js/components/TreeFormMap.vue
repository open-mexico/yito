<script setup lang="ts">
import { LCircle, LMap, LMarker, LTileLayer } from '@vue-leaflet/vue-leaflet';
import * as h3 from 'h3-js';
import * as L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import {  ref, watch , onBeforeUnmount } from 'vue';

type LeafletMap = {
    getZoom: () => number;
    setView: (coords: [number, number], zoomLevel: number) => void;
    latLngToContainerPoint: (latlng: { lat: number; lng: number }) => { x: number; y: number };
    containerPointToLatLng: (point: { x: number; y: number }) => { lat: number; lng: number };
    on: (event: string, callback: (e: { latlng: { lat: number; lng: number } }) => void) => void;
};

type MapRef = {
    leafletObject: LeafletMap;
};

const props = defineProps<{
    initialLat?: number;
    initialLng?: number;
}>();

const emit = defineEmits<{
    (e: 'location-selected', lat: number, lng: number, h3Index: string): void;
}>();

const zocaloCoords: [number, number] = [19.432608, -99.133209];

const mapRef = ref<MapRef | null>(null);
const zoom = ref(17);
const center = ref<[number, number]>(zocaloCoords);
const userLocation = ref<[number, number] | null>(null);
const selectedLocation = ref<[number, number] | null>(null);
const locationError = ref('');

function getDistanceMeters(
    lat1: number,
    lng1: number,
    lat2: number,
    lng2: number
): number {
    const R = 6371000;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLng = ((lng2 - lng1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) *
            Math.cos((lat2 * Math.PI) / 180) *
            Math.sin(dLng / 2) *
            Math.sin(dLng / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

    return R * c;
}

function requestUserLocation(): void {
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
                userLocation.value = coords;
                center.value = coords;
                leafletMap.setView(coords, 18);
            },
            () => {
                locationError.value = 'Could not access your location.';
            }
        );
    } else {
        locationError.value = 'Geolocation is not supported.';
    }
}

function onMapClick(e: { latlng: { lat: number; lng: number } }): void {
    if (!userLocation.value) {
        locationError.value = 'Please get your location first.';

        return;
    }

    const distance = getDistanceMeters(
        userLocation.value[0],
        userLocation.value[1],
        e.latlng.lat,
        e.latlng.lng
    );

    if (distance > 50) {
        locationError.value = `Tree must be within 50m of your location. Selected: ${Math.round(distance)}m`;

        return;
    }

    locationError.value = '';
    selectedLocation.value = [e.latlng.lat, e.latlng.lng];
    const h3Index = h3.latLngToCell(e.latlng.lat, e.latlng.lng, 8);
    emit('location-selected', e.latlng.lat, e.latlng.lng, h3Index);
}

function onMapReady(leafletMap: LeafletMap): void {
    leafletMap.on('click', onMapClick);

    if (props.initialLat && props.initialLng) {
        selectedLocation.value = [props.initialLat, props.initialLng];
        center.value = [props.initialLat, props.initialLng];
        leafletMap.setView([props.initialLat, props.initialLng], 18);
    } else {
        requestUserLocation();
    }
}

watch(
    () => [props.initialLat, props.initialLng],
    ([lat, lng]) => {
        if (lat && lng && mapRef.value) {
            selectedLocation.value = [lat, lng];
            center.value = [lat, lng];
            mapRef.value.leafletObject.setView([lat, lng], 18);
        }
    }
);
</script>

<template>
    <div class="relative h-80 w-full overflow-hidden rounded-md border">
        <l-map
            ref="mapRef"
            :zoom="zoom"
            :center="center"
            :minZoom="16"
            :maxZoom="19"
            @ready="onMapReady"
            :zoomControl="true"
        >
            <l-tile-layer
                url="https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png"
                layer-type="base"
                name="CARTODB Positron"
                attribution="&copy; OpenStreetMap &copy; CARTO"
            />

            <l-circle
                v-if="userLocation"
                :lat-lng="userLocation"
                :radius="50"
                color="#3b82f6"
                fillColor="#3b82f6"
                :fillOpacity="0.15"
                :weight="2"
            />

            <l-marker v-if="selectedLocation" :lat-lng="selectedLocation" />
        </l-map>

        <div v-if="locationError" class="absolute bottom-2 left-2 right-2 rounded bg-red-100 p-2 text-sm text-red-700">
            {{ locationError }}
        </div>

        <button
            v-if="!userLocation"
            type="button"
            @click="requestUserLocation"
            class="absolute bottom-2 right-2 rounded bg-white px-3 py-2 text-sm font-medium shadow hover:bg-gray-50"
        >
            Get My Location
        </button>
    </div>
</template>
