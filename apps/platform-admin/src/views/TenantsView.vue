<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { api, validationErrors, serverErrorMessage } from '../http';
import type { Tenant, TenantPayload } from '../types';

const tenants = ref<Tenant[]>([]);
const loading = ref(true);
const listError = ref('');

const slug = ref('');
const name = ref('');
const storeName = ref('');
const ownerEmail = ref('');
const timezone = ref('Asia/Tehran');
const locale = ref('fa');
const creating = ref(false);
const createError = ref('');
const createSuccess = ref('');
const fieldErrors = ref<Record<string, string>>({});

function validateTenant(): boolean {
    fieldErrors.value = {};
    if (!name.value.trim()) {
        fieldErrors.value.name = 'validation.required';
    }
    if (!slug.value.trim()) {
        fieldErrors.value.slug = 'validation.required';
    } else if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug.value.trim())) {
        fieldErrors.value.slug = 'validation.regex';
    }
    if (!storeName.value.trim()) {
        fieldErrors.value.store_name = 'validation.required';
    }
    if (!ownerEmail.value.trim()) {
        fieldErrors.value.owner_email = 'validation.required';
    } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(ownerEmail.value.trim())) {
        fieldErrors.value.owner_email = 'validation.email';
    }
    return Object.keys(fieldErrors.value).length === 0;
}

async function load(): Promise<void> {
    loading.value = true;
    listError.value = '';
    try {
        const response = await api.get<{ tenants?: Tenant[] }>('/platform/tenants');
        tenants.value = response.data.tenants ?? [];
    } catch (error) {
        listError.value = serverErrorMessage(error);
        tenants.value = [];
    } finally {
        loading.value = false;
    }
}

async function create(): Promise<void> {
    creating.value = true;
    createError.value = '';
    createSuccess.value = '';
    fieldErrors.value = {};

    if (!validateTenant()) {
        creating.value = false;
        return;
    }

    const payload: TenantPayload = {
        slug: slug.value,
        name: name.value,
        owner_email: ownerEmail.value,
        store_name: storeName.value,
        timezone: timezone.value,
        locale: locale.value,
    };

    try {
        await api.post('/platform/tenants', payload);
        createSuccess.value = t('tenants.created');
        slug.value = '';
        name.value = '';
        storeName.value = '';
        ownerEmail.value = '';
        await load();
    } catch (error) {
        const errors = validationErrors(error);
        if (Object.keys(errors).length > 0) {
            fieldErrors.value = errors;
        } else {
            createError.value = serverErrorMessage(error);
        }
    } finally {
        creating.value = false;
    }
}

onMounted(() => {
    load();
});
</script>

<template>
    <div class="max-w-4xl mx-auto">
        <h1 class="text-2xl font-bold mb-4">{{ t('tenants.title') }}</h1>

        <p v-if="listError" class="text-red-600 text-sm mb-4">{{ listError }}</p>
        <p v-if="loading" class="text-gray-500 mb-4">{{ t('auth.login.loading') }}</p>

        <div v-else-if="tenants.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500 mb-6">
            {{ t('tenants.empty') }}
        </div>

        <div v-else class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 text-left">
                    <tr>
                        <th class="px-4 py-3">{{ t('tenants.name') }}</th>
                        <th class="px-4 py-3">{{ t('tenants.slug') }}</th>
                        <th class="px-4 py-3">{{ t('tenants.status') }}</th>
                        <th class="px-4 py-3">{{ t('tenants.date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="tenant in tenants" :key="tenant.id" class="border-t border-gray-100">
                        <td class="px-4 py-3 font-medium">{{ tenant.name }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ tenant.slug }}</td>
                        <td class="px-4 py-3">{{ t(`status.${tenant.status}`) }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ tenant.created_at ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg p-6">
            <h2 class="text-lg font-bold mb-4">{{ t('tenants.create_title') }}</h2>

            <p v-if="createSuccess" class="text-green-600 text-sm mb-3">{{ createSuccess }}</p>
            <p v-if="createError" class="text-red-600 text-sm mb-3">{{ createError }}</p>

            <form @submit.prevent="create" novalidate>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="tenant_name" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.tenant_name') }}
                        </label>
                        <input
                            id="tenant_name"
                            v-model.trim="name"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.name" class="text-red-600 text-sm mt-1">{{ fieldErrors.name }}</p>
                    </div>

                    <div>
                        <label for="tenant_slug" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.tenant_slug') }}
                        </label>
                        <input
                            id="tenant_slug"
                            v-model.trim="slug"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.slug" class="text-red-600 text-sm mt-1">{{ fieldErrors.slug }}</p>
                    </div>

                    <div>
                        <label for="store_name" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.store_name') }}
                        </label>
                        <input
                            id="store_name"
                            v-model.trim="storeName"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.store_name" class="text-red-600 text-sm mt-1">{{ fieldErrors.store_name }}</p>
                    </div>

                    <div>
                        <label for="owner_email" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.owner_email') }}
                        </label>
                        <input
                            id="owner_email"
                            v-model.trim="ownerEmail"
                            type="email"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.owner_email" class="text-red-600 text-sm mt-1">{{ fieldErrors.owner_email }}</p>
                    </div>

                    <div>
                        <label for="timezone" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.timezone') }}
                        </label>
                        <input
                            id="timezone"
                            v-model.trim="timezone"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.timezone" class="text-red-600 text-sm mt-1">{{ fieldErrors.timezone }}</p>
                    </div>

                    <div>
                        <label for="locale" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.locale') }}
                        </label>
                        <select id="locale" v-model="locale" class="w-full border border-gray-300 rounded px-3 py-2">
                            <option value="fa">{{ t('locales.fa') }}</option>
                            <option value="en">{{ t('locales.en') }}</option>
                        </select>
                        <p v-if="fieldErrors.locale" class="text-red-600 text-sm mt-1">{{ fieldErrors.locale }}</p>
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="creating"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
                >
                    {{ creating ? t('tenants.creating') : t('tenants.create') }}
                </button>
            </form>
        </div>
    </div>
</template>
