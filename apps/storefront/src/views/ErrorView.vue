<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { t } from '../i18n';

const route = useRoute();
const status = computed(() => {
    const value = Number(route.query.status || 404);

    return [401, 403, 404, 500].includes(value) ? value : 404;
});
const title = computed(() => {
    switch (status.value) {
        case 401:
            return t('error.unauthorized');
        case 403:
            return t('error.forbidden');
        case 500:
            return t('error.server_error');
        default:
            return t('error.page_not_found');
    }
});
const detail = computed(() => {
    switch (status.value) {
        case 401:
            return t('error.unauthorized_detail');
        case 403:
            return t('error.forbidden_detail');
        case 500:
            return t('error.server_error_detail');
        default:
            return t('error.page_not_found_detail');
    }
});
</script>

<template>
    <main class="min-h-screen flex items-center justify-center bg-gray-50" role="alert" :aria-labelledby="`error-title-${status}`">
        <div class="text-center px-4">
            <p class="text-6xl font-bold text-gray-900 mb-4" aria-hidden="true">{{ status }}</p>
            <h1 :id="`error-title-${status}`" class="text-2xl font-semibold text-gray-700 mb-2">{{ title }}</h1>
            <p class="text-gray-500 mb-6">{{ detail }}</p>
            <RouterLink to="/" class="text-blue-600 hover:underline">
                {{ t('common.back') }}
            </RouterLink>
        </div>
    </main>
</template>
