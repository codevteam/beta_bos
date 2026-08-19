<template>
    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">
            <h1 class="text-3xl font-bold mb-4">{{ t('docs.title') }}</h1>
            <p class="text-gray-600 mb-6">{{ t('docs.description') }}</p>

            <div
                v-if="loading"
                class="rounded-lg border border-gray-200 bg-white p-6 text-gray-500"
                role="status"
                aria-busy="true"
            >
                {{ t('docs.loading') }}
            </div>

            <div v-else-if="error" class="rounded-lg border border-red-200 bg-red-50 p-6" role="alert">
                <p class="text-red-700 mb-4">{{ t('docs.error') }}</p>
                <button
                    type="button"
                    class="rounded border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-100"
                    @click="loadDocs"
                >
                    {{ t('docs.retry') }}
                </button>
            </div>

            <div v-else class="bg-white border border-gray-200 rounded-lg p-6">
                <p class="text-sm text-gray-500 mb-4">
                    {{ t('docs.openapi') }}:
                    <a :href="openApiUrl" class="text-blue-600 hover:underline break-all">{{ openApiUrl }}</a>
                </p>
                <pre class="bg-gray-50 p-4 rounded overflow-auto text-sm" tabindex="0">{{ JSON.stringify(docs, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { api } from '../http';

const docs = ref<Record<string, unknown> | null>(null);
const loading = ref(true);
const error = ref(false);
const openApiUrl = `${api.defaults.baseURL}/docs/openapi`;

async function loadDocs(): Promise<void> {
    loading.value = true;
    error.value = false;
    try {
        const response = await api.get<Record<string, unknown>>('/docs/openapi');
        docs.value = response.data;
    } catch {
        docs.value = null;
        error.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(loadDocs);
</script>
