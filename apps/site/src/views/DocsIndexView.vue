<template>
    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">
            <h1 class="text-3xl font-bold mb-4">{{ t('docs.title') }}</h1>
            <p class="text-gray-600 mb-6">{{ t('docs.description') }}</p>
            <div class="bg-white border border-gray-200 rounded-lg p-6">
                <p class="text-sm text-gray-500 mb-4">OpenAPI JSON: <a :href="openApiUrl" class="text-blue-600 hover:underline">{{ openApiUrl }}</a></p>
                <pre class="bg-gray-50 p-4 rounded overflow-auto text-sm">{{ docs }}</pre>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { t } from '../i18n';
import { api } from '../http';

const docs = ref<any>(null);
const openApiUrl = `${api.defaults.baseURL}/docs/openapi`;

onMounted(async () => {
    try {
        const response = await api.get('/docs/openapi');
        docs.value = response.data;
    } catch {
        docs.value = { error: 'Failed to load docs' };
    }
});
</script>
