<script setup lang="ts">
defineProps<{
    message?: string;
}>();
</script>

<template>
    <div v-show="message">
        <p class="text-sm text-[#d45656] dark:text-[#ff6b6b]">
            {{ message }}
        </p>
    </div>
</template>
