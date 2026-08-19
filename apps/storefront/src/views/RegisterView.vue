<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { storefrontRegister, validationErrors, serverErrorMessage } from '../http';

const router = useRouter();

const firstName = ref('');
const lastName = ref('');
const email = ref('');
const password = ref('');
const formError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const loading = ref(false);

function validateForm(): boolean {
    fieldErrors.value = {};
    if (!firstName.value.trim()) {
        fieldErrors.value.first_name = 'validation.required';
    }
    if (!lastName.value.trim()) {
        fieldErrors.value.last_name = 'validation.required';
    }
    if (!email.value.trim()) {
        fieldErrors.value.email = 'auth.login.error.email_required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        fieldErrors.value.email = 'auth.login.error.email_invalid';
    }
    if (!password.value) {
        fieldErrors.value.password = 'auth.login.error.password_required';
    } else if (password.value.length < 8) {
        fieldErrors.value.password = 'validation.min.password';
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
        await storefrontRegister({
            first_name: firstName.value.trim(),
            last_name: lastName.value.trim(),
            email: email.value.trim(),
            password: password.value,
        });
        await router.push('/');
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
</script>

<template>
    <div class="max-w-md mx-auto mt-10 bg-white border border-gray-200 rounded-lg p-6">
        <h1 class="text-xl font-bold mb-4 text-center">{{ t('auth.register.title') }}</h1>

        <form @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="first_name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.first_name') }}
                </label>
                <input
                    id="first_name"
                    v-model.trim="firstName"
                    type="text"
                    autocomplete="given-name"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="fieldErrors.first_name" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.first_name) }}</p>
            </div>

            <div class="mb-4">
                <label for="last_name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.last_name') }}
                </label>
                <input
                    id="last_name"
                    v-model.trim="lastName"
                    type="text"
                    autocomplete="family-name"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="fieldErrors.last_name" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.last_name) }}</p>
            </div>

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
                    autocomplete="new-password"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="fieldErrors.password" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.password) }}</p>
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">
                {{ t(formError) }}
            </p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('auth.register.loading') : t('auth.register.submit') }}
            </button>

            <p class="mt-4 text-center text-sm text-gray-600">
                {{ t('auth.register.has_account') }}
                <RouterLink to="/login" class="text-blue-600 hover:underline">
                    {{ t('auth.register.login_link') }}
                </RouterLink>
            </p>
        </form>
    </div>
</template>
