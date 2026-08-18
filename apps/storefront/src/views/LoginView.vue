<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { storefrontLogin, storefrontLogout, validationErrors, serverErrorMessage } from '../http';

const route = useRoute();
const router = useRouter();

const email = ref('');
const password = ref('');
const formError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const loading = ref(false);

function validateForm(): boolean {
    fieldErrors.value = {};
    if (!email.value.trim()) {
        fieldErrors.value.email = 'auth.login.error.email_required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        fieldErrors.value.email = 'auth.login.error.email_invalid';
    }
    if (!password.value) {
        fieldErrors.value.password = 'auth.login.error.password_required';
    }
    return Object.keys(fieldErrors.value).length === 0;
}

async function submit(): Promise<void> {
    if (!validateForm()) {
        return;
    }
    loading.value = true;
    formError.value = '';

    try {
        await storefrontLogin(email.value, password.value);
        const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/';
        await router.push(redirect);
    } catch (error) {
        const errors = validationErrors(error);
        if (Object.keys(errors).length > 0) {
            fieldErrors.value = errors;
        } else {
            formError.value = serverErrorMessage(error);
        }
    } finally {
        loading.value = false;
    }
}

async function handleLogout(): Promise<void> {
    try {
        await storefrontLogout();
        await router.push('/');
    } catch {
        // Ignore logout errors
    }
}
</script>

<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('auth.login.title') }}</h1>

        <form @submit.prevent="submit" novalidate>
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
                <p v-if="fieldErrors.email" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.email) }}</p>
            </div>

            <div class="mb-4">
                <label for="password" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.password') }}
                </label>
                <input
                    id="password"
                    v-model="password"
                    type="password"
                    autocomplete="current-password"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="fieldErrors.password" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.password) }}</p>
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">
                {{ formError === 'auth.invalid_credentials' ? t('auth.invalid_credentials') : formError }}
            </p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('auth.login.loading') : t('auth.login.submit') }}
            </button>

            <p class="mt-4 text-center text-sm text-gray-600">
                {{ t('auth.login.no_account') }}
                <RouterLink to="/register" class="text-blue-600 hover:underline">
                    {{ t('auth.login.register_link') }}
                </RouterLink>
            </p>
        </form>
    </div>
</template>
