<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import {fetchCsrf, webAuth, validationErrors, serverErrorMessage, setStoredApiKey, setStoredTenantSlug} from '../http';

const router = useRouter();

const storeName = ref('');
// const slug = ref('');
const managerFirstName = ref('');
const managerLastName = ref('');
const email = ref('');
const password = ref('');
const passwordConfirmation = ref('');
const errors = ref<Record<string, string>>({});
const formError = ref('');
const loading = ref(false);
const registeredApiKey = ref('');
const registeredSlug = ref('');

function validateForm(): boolean {
    errors.value = {};
    if (!storeName.value.trim()) {
        errors.value.store_name = 'validation.required';
    }
    /*if (!slug.value.trim()) {
        errors.value.slug = 'validation.required';
    }*/
    if (!managerFirstName.value.trim()) {
        errors.value.manager_first_name = 'validation.required';
    }
    if (!managerLastName.value.trim()) {
        errors.value.manager_last_name = 'validation.required';
    }
    if (!email.value.trim()) {
        errors.value.email = 'validation.required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
        errors.value.email = 'validation.email';
    }
    if (!password.value) {
        errors.value.password = 'validation.required';
    } else if (password.value.length < 8) {
        errors.value.password = 'password.min_length';
    }
    if (password.value !== passwordConfirmation.value) {
        errors.value.password_confirmation = 'password.confirmed';
    }
    return Object.keys(errors.value).length === 0;
}

async function submit(): Promise<void> {
    if (!validateForm()) {
        return;
    }
    loading.value = true;
    errors.value = {};
    formError.value = '';
    registeredApiKey.value = '';
    registeredSlug.value = '';

    try {
        await fetchCsrf();
        const response = await webAuth.post('/api/v1/store/register', {
            store_name: storeName.value,
            // slug: slug.value.trim(),
            manager_first_name: managerFirstName.value,
            manager_last_name: managerLastName.value,
            email: email.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
        });

        const apiKey = response.data?.api_key as string | undefined;
        if (apiKey) {
            setStoredApiKey(apiKey);
            registeredApiKey.value = apiKey;
        }

        const slug = response.data?.tenant?.slug as string | undefined;
        if (slug) {
            setStoredTenantSlug(slug);
            registeredSlug.value = slug;
        }
    } catch (error) {
        const fieldErrors = validationErrors(error);
        if (Object.keys(fieldErrors).length > 0) {
            errors.value = fieldErrors;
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

        <form v-if="!registeredApiKey" @submit.prevent="submit" novalidate>
            <div class="mb-4">
                <label for="store_name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.store_name') }}
                </label>
                <input
                    id="store_name"
                    v-model.trim="storeName"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="errors.store_name" class="text-red-600 text-sm mt-1">{{ t(errors.store_name) }}</p>
            </div>

<!--            <div class="mb-4">
                <label for="slug" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.slug') }}
                </label>
                <input
                    id="slug"
                    v-model.trim="slug"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="errors.slug" class="text-red-600 text-sm mt-1">{{ t(errors.slug) }}</p>
            </div>-->

            <div class="mb-4">
                <label for="manager_first_name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.manager_first_name') }}
                </label>
                <input
                    id="manager_first_name"
                    v-model.trim="managerFirstName"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="errors.manager_first_name" class="text-red-600 text-sm mt-1">{{ t(errors.manager_first_name) }}</p>
            </div>

            <div class="mb-4">
                <label for="manager_last_name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.manager_last_name') }}
                </label>
                <input
                    id="manager_last_name"
                    v-model.trim="managerLastName"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="errors.manager_last_name" class="text-red-600 text-sm mt-1">{{ t(errors.manager_last_name) }}</p>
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
                <p v-if="errors.email" class="text-red-600 text-sm mt-1">{{ t(errors.email) }}</p>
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
                <p v-if="errors.password" class="text-red-600 text-sm mt-1">{{ t(errors.password) }}</p>
            </div>

            <div class="mb-4">
                <label for="password_confirmation" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.password_confirmation') }}
                </label>
                <input
                    id="password_confirmation"
                    v-model="passwordConfirmation"
                    type="password"
                    autocomplete="new-password"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
                <p v-if="errors.password_confirmation" class="text-red-600 text-sm mt-1">
                    {{ t(errors.password_confirmation) }}
                </p>
            </div>

            <p v-if="formError" class="text-red-600 text-sm mb-3">{{ t(formError) }}</p>

            <button
                type="submit"
                :disabled="loading"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
            >
                {{ loading ? t('auth.register.loading') : t('auth.register.submit') }}
            </button>
        </form>

        <div v-else>
            <p class="text-green-700 text-sm mb-4">{{ t('auth.register.success') }}</p>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('api_keys.key_generated') }}
                </label>
                <div class="flex items-center gap-2">
                    <input
                        :value="registeredApiKey"
                        readonly
                        class="w-full border border-gray-300 rounded px-3 py-2 bg-gray-50"
                    />
                    <button
                        type="button"
                        @click="navigator.clipboard.writeText(registeredApiKey)"
                        class="whitespace-nowrap bg-gray-100 hover:bg-gray-200 border border-gray-300 rounded px-3 py-2 text-sm"
                    >
                        {{ t('api_keys.copy') }}
                    </button>
                </div>
                <p class="text-red-600 text-sm mt-2">{{ t('api_keys.key_warning') }}</p>
            </div>

            <button
                type="button"
                @click="router.push('/login')"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2"
            >
                {{ t('auth.login.submit') }}
            </button>
        </div>
    </div>
</template>
