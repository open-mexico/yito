<script setup lang="ts">
import { Monitor, Moon, Sun } from '@lucide/vue';
import { useAppearance } from '@/composables/useAppearance';

const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, label: 'Light' },
    { value: 'dark', Icon: Moon, label: 'Dark' },
    { value: 'system', Icon: Monitor, label: 'System' },
] as const;
</script>

<template>
    <div
        class="inline-flex gap-1 rounded-full border border-hairline bg-surface p-1 dark:border-hairline-dark dark:bg-surface-code"
    >
        <button
            v-for="{ value, Icon, label } in tabs"
            :key="value"
            @click="updateAppearance(value)"
            :class="[
                'flex items-center rounded-full px-4 py-1.5 text-sm font-medium transition-colors',
                appearance === value
                    ? 'bg-white text-ink shadow-xs dark:bg-charcoal dark:text-white'
                    : 'text-steel hover:bg-surface-soft hover:text-ink dark:text-muted dark:hover:bg-surface-code dark:hover:text-white',
            ]"
        >
            <component :is="Icon" class="-ml-1 h-4 w-4" />
            <span class="ml-1.5 text-sm">{{ label }}</span>
        </button>
    </div>
</template>
