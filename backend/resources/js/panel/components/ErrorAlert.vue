<template>
    <div v-if="error" class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        <div class="flex items-center justify-between">
            <span>{{ error }}</span>
            <button type="button" class="text-red-600 hover:text-red-800" @click="$emit('dismiss')">بستن</button>
        </div>
    </div>
</template>

<script setup lang="ts">
defineProps<{ error: string | null }>();
defineEmits<{ dismiss: [] }>();
</script>
