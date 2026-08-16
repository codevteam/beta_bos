<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { setStoredApiKey, setStoredTenantSlug, clearAppAuth, getStoredApiKey, getStoredTenantSlug, api } from '../http';
import type { StoreInfo } from '../types';

const router = useRouter();

const apiKey = ref('');
const slug = ref('');
const formError = ref('');
const loading = ref(false);
const isSetup = ref(true);
const storeInfo = ref<StoreInfo | null>(null);

onMounted(() => {
    const stored = getStoredApiKey();
    if (stored !== null) {
        apiKey.value = stored;
        isSetup.value = false;
    }

    const storedSlug = getStoredTenantSlug();
    if (storedSlug !== null) {
        slug.value = storedSlug;
    }
});

async function submit(): Promise<void> {
    if (!apiKey.value.trim() || !slug.value.trim()) {
        formError.value = 'validation.required';
        return;
    }

    loading.value = true;
    formError.value = '';

    try {
        const key = apiKey.value.trim();
        const tenantSlug = slug.value.trim();
        setStoredApiKey(key);
        setStoredTenantSlug(tenantSlug);

        const response = await api.get('/store/info');
        const data = response.data as StoreInfo;
        storeInfo.value = data;
        setStoredTenantSlug(data.slug);

        await router.push('/home');
    } catch {
        clearAppAuth();
        storeInfo.value = null;
        formError.value = 'server.error';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('app.brand') }}</h1>
        <p class="text-sm text-gray-600 mb-4 text-center">
            {{ isSetup ? t('setup.description') : t('setup.change_description') }}
        </p>

        <form @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="slug" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.slug') }}
                </label>
                <input
                    id="slug"
                    v-model.trim="slug"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <div class="mb-4">
                <label for="api_key" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.api_key') }}
                </label>
                <input
                    id="api_key"
                    v-model.trim="apiKey"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">{{ t(formError) }}</p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('setup.loading') : (isSetup ? t('setup.submit') : t('setup.update')) }}
            </button>
        </form>
    </div>
</template>
