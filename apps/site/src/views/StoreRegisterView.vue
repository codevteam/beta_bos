<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('register.title') }}</h1>
        <p v-if="success" class="text-green-600 text-sm mb-4 text-center" role="status" aria-live="polite">{{ success }}</p>
        <div v-if="apiKey" class="bg-amber-50 border border-amber-200 rounded p-4 mb-4 text-sm">
            <p class="font-medium mb-2">{{ t('register.credentials') }}</p>
            <p><strong>{{ t('register.slug') }}:</strong> {{ tenantSlug }}</p>
            <p class="break-all"><strong>{{ t('register.api_key') }}:</strong> {{ apiKey }}</p>
        </div>
        <p v-if="error" class="text-red-600 text-sm mb-4 text-center" role="alert">{{ error }}</p>
        <form @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="store_name" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.store_name') }}</label>
                <input id="store_name" v-model="storeName" type="text" autocomplete="organization" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="first_name" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.first_name') }}</label>
                <input id="first_name" v-model="firstName" type="text" autocomplete="given-name" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="last_name" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.last_name') }}</label>
                <input id="last_name" v-model="lastName" type="text" autocomplete="family-name" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.email') }}</label>
                <input id="email" v-model="email" type="email" autocomplete="email" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.password') }}</label>
                <input id="password" v-model="password" type="password" autocomplete="new-password" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <div class="mb-4">
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1">{{ t('register.password') }}</label>
                <input id="password_confirmation" v-model="passwordConfirmation" type="password" autocomplete="new-password" required class="w-full border border-gray-300 rounded px-3 py-2" />
            </div>
            <button type="submit" :disabled="loading" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50">
                {{ loading ? t('register.loading') : t('register.submit') }}
            </button>
        </form>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { api, fetchCsrf } from '../http';

const router = useRouter();

const storeName = ref('');
const firstName = ref('');
const lastName = ref('');
const email = ref('');
const password = ref('');
const passwordConfirmation = ref('');
const loading = ref(false);
const success = ref('');
const error = ref('');
const apiKey = ref('');
const tenantSlug = ref('');

async function submit(): Promise<void> {
    loading.value = true;
    success.value = '';
    error.value = '';
    try {
        await fetchCsrf();
        const response = await api.post('/store/register', {
            store_name: storeName.value,
            manager_first_name: firstName.value,
            manager_last_name: lastName.value,
            email: email.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
        });
        apiKey.value = response.data.api_key;
        tenantSlug.value = response.data.tenant.slug;
        success.value = t('register.success');
    } catch {
        error.value = t('register.error');
    } finally {
        loading.value = false;
    }
}
</script>
