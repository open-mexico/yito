<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import TreeMap from '@/components/TreeMap.vue';

defineProps<{
    speciesOptions: string[];
    treesFromBackend?: Array<{
        id: string;
        specie: string | null;
        trunk_width: number;
        height: number | null;
        status: { name: string; value: string } | string;
        created_at: string;
        location: { type: string; coordinates: [number, number] };
    }>;
}>();
</script>

<template>
    <Head title="Yito">
        <link rel="preconnect" href="https://rsms.me/" />
        <link rel="stylesheet" href="https://rsms.me/inter/inter.css" />
    </Head>
    <TreeMap
        :species-options="speciesOptions"
        :trees-from-backend="treesFromBackend"
    />
</template>
