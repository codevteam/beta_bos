<script setup lang="ts">
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { fetchCsrf, webAuth, validationErrors, serverErrorMessage } from '../http';

const route = useRoute();
const router = useRouter();

const email = ref('');
const password = ref('');
const formError = ref('');
const loading = ref(false);

async function submit(): Promise<void> {
    loading.value = true;
    formError.value = '';

    try {
        await fetchCsrf();
        await webAuth.post('/store/auth/login', {
            email: email.value,
            password: password.value,
        });
        const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/products';
        await router.push(redirect);
    } catch (error) {
        const fieldErrors = validationErrors(error);
        if (Object.keys(fieldErrors).length > 0) {
            formError.value = 'auth.invalid_credentials';
        } else {
            formError.value = serverErrorMessage(error);
        }
    } finally {
        loading.value = false;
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
        </form>

        <p class="text-sm text-center mt-4">
            {{ t('auth.register.have_account') }}
            <RouterLink to="/register" class="text-blue-600 hover:underline">
                {{ t('auth.register.login_link') }}
            </RouterLink>
        </p>
    </div>
</template>
