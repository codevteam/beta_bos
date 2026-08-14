<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { fetchCsrf, webAuth, serverErrorMessage } from '../http';

const router = useRouter();

const email = ref('');
const formError = ref('');
const success = ref(false);
const loading = ref(false);

async function submit(): Promise<void> {
    loading.value = true;
    formError.value = '';
    success.value = false;

    try {
        await fetchCsrf();
        await webAuth.post('/api/v1/forgot-password', { email: email.value });
        success.value = true;
    } catch (error) {
        formError.value = serverErrorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('auth.forgot_password.title') }}</h1>

        <p v-if="success" class="text-green-600 text-sm mb-4">
            {{ t('auth.forgot_password.success') }}
        </p>

        <form v-else @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="email" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.email') }}
                </label>
                <input
                    id="email"
                    v-model.trim="email"
                    type="email"
                    autocomplete="email"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">
                {{ t(formError) }}
            </p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('auth.forgot_password.loading') : t('auth.forgot_password.submit') }}
            </button>
        </form>

        <p class="text-sm text-center mt-4">
            <RouterLink to="/login" class="text-blue-600 hover:underline">
                {{ t('auth.login.submit') }}
            </RouterLink>
        </p>
    </div>
</template>
