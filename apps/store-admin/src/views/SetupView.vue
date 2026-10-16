<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { webAuth, validationErrors, serverErrorMessage, isUnauthorized } from '../http';

const router = useRouter();

const email = ref('');
const password = ref('');
const formError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const loading = ref(false);

async function submit(): Promise<void> {
    if (!email.value.trim() || !password.value.trim()) {
        formError.value = 'validation.required';
        return;
    }

    loading.value = true;
    formError.value = '';
    fieldErrors.value = {};

    try {
        await webAuth.post('/api/v1/store/auth/login', {
            email: email.value.trim(),
            password: password.value,
        });

        await router.push('/products');
    } catch (error) {
        if (isUnauthorized(error)) {
            formError.value = 'auth.invalid_credentials';
            return;
        }
        const errs = validationErrors(error);
        if (Object.keys(errs).length > 0) {
            fieldErrors.value = errs;
            return;
        }
        formError.value = serverErrorMessage(error);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('app.brand') }}</h1>
        <p class="text-sm text-gray-600 mb-4 text-center">
            {{ t('login.description') }}
        </p>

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
                <p v-if="fieldErrors.email" class="text-red-600 text-xs mt-1">{{ fieldErrors.email }}</p>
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
                <p v-if="fieldErrors.password" class="text-red-600 text-xs mt-1">{{ fieldErrors.password }}</p>
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">{{ t(formError) }}</p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('common.loading') : t('login.submit') }}
            </button>
        </form>
    </div>
</template>