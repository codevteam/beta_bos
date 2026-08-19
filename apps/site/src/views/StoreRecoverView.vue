<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('recover.title') }}</h1>
        <p v-if="success" class="text-green-600 text-sm mb-4 text-center" role="status" aria-live="polite">{{ success }}</p>
        <p v-if="error" class="text-red-600 text-sm mb-4 text-center" role="alert">{{ error }}</p>
        <form @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">{{ t('recover.email') }}</label>
                <input id="email" v-model="email" type="email" autocomplete="email" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">{{ t('recover.password') }}</label>
                <input id="password" v-model="password" type="password" autocomplete="current-password" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <button type="submit" :disabled="loading" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50">
                {{ loading ? t('recover.loading') : t('recover.submit') }}
            </button>
        </form>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { t } from '../i18n';
import { api } from '../http';

const email = ref('');
const password = ref('');
const loading = ref(false);
const success = ref('');
const error = ref('');

async function submit(): Promise<void> {
    loading.value = true;
    success.value = '';
    error.value = '';
    try {
        const response = await api.post('/store/auth/recover', {
            email: email.value,
            password: password.value,
        });
        success.value = t('recover.success');
    } catch {
        error.value = t('recover.error');
    } finally {
        loading.value = false;
    }
}
</script>
