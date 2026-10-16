<script setup lang="ts">
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';

const route = useRoute();
const router = useRouter();
const host = typeof window !== 'undefined' ? window.location.hostname : '';
const expectedHost = (import.meta.env.VITE_APP_HOST || 'panel.store1.test').replace(/^https?:\/\//, '').replace(/\/$/, '');

function goBack(): void {
    router.push('/');
}
</script>

<template>
    <main class="min-h-screen flex items-center justify-center bg-gray-50">
        <div class="text-center px-4">
            <h1 class="text-2xl font-semibold text-gray-700 mb-2">{{ t('error.invalid_host') }}</h1>
            <p class="text-gray-500 mb-6">{{ t('error.invalid_host_detail', { host, expected: expectedHost }) }}</p>
            <button type="button" @click="goBack" class="text-blue-600 hover:underline">
                {{ t('common.back') }}
            </button>
        </div>
    </main>
</template>
