<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { api, validationErrors, serverErrorMessage } from '../http';

interface ApiKey {
    id: number;
    name: string;
    key_prefix: string;
    scopes: string[];
    is_active: boolean;
    last_used_at: string | null;
    expires_at: string | null;
    created_at: string;
}

const keys = ref<ApiKey[]>([]);
const loading = ref(true);
const error = ref('');

const creating = ref(false);
const createError = ref('');
const createSuccess = ref('');
const newKey = ref('');
const name = ref('');
const scopes = ref<string[]>(['public_read', 'catalog_read']);
const expiresAt = ref('');
const fieldErrors = ref<Record<string, string>>({});

const availableScopes = [
    'public_read',
    'catalog_read',
    'catalog_write',
    'orders_read',
    'orders_write',
    'media_read',
    'media_write',
];

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ api_keys: ApiKey[] }>('/store/api-keys');
        keys.value = response.data.api_keys;
    } catch (loadError) {
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

async function create(): Promise<void> {
    creating.value = true;
    createError.value = '';
    createSuccess.value = '';
    newKey.value = '';
    fieldErrors.value = {};

    if (!name.value.trim()) {
        fieldErrors.value.name = 'validation.required';
        creating.value = false;
        return;
    }

    try {
        const response = await api.post<{ api_key: ApiKey & { key: string } }>('/store/api-keys', {
            name: name.value,
            scopes: scopes.value,
            expires_at: expiresAt.value || null,
        });
        createSuccess.value = t('api_keys.created');
        newKey.value = response.data.api_key.key;
        name.value = '';
        scopes.value = ['public_read', 'catalog_read'];
        expiresAt.value = '';
        await load();
    } catch (createErr) {
        const errors = validationErrors(createErr);
        if (Object.keys(errors).length > 0) {
            createError.value = Object.values(errors)[0];
        } else {
            createError.value = serverErrorMessage(createErr);
        }
    } finally {
        creating.value = false;
    }
}

async function revoke(key: ApiKey): Promise<void> {
    if (!confirm(t('api_keys.confirm_revoke'))) {
        return;
    }
    try {
        await api.delete(`/store/api-keys/${key.id}`);
        await load();
    } catch (err) {
        error.value = serverErrorMessage(err);
    }
}

onMounted(load);
</script>

<template>
    <div class="max-w-4xl mx-auto">
        <h1 class="text-2xl font-bold mb-4">{{ t('api_keys.title') }}</h1>

        <p v-if="error" class="text-red-600 text-sm mb-4">{{ t(error) }}</p>
        <p v-if="loading" class="text-gray-500">{{ t('orders.loading') }}</p>

        <div v-else-if="keys.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500 mb-6">
            {{ t('api_keys.empty') }}
        </div>

        <div v-else class="bg-white border border-gray-200 rounded-lg overflow-hidden mb-6">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-gray-600 text-left">
                    <tr>
                        <th class="px-4 py-3">{{ t('api_keys.name') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.prefix') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.scopes') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.status') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.last_used') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.expires') }}</th>
                        <th class="px-4 py-3">{{ t('api_keys.created_at') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="key in keys" :key="key.id" class="border-t border-gray-100">
                        <td class="px-4 py-3 font-medium">{{ key.name }}</td>
                        <td class="px-4 py-3 font-mono text-sm">{{ key.key_prefix }}...</td>
                        <td class="px-4 py-3">
                            <span v-for="scope in key.scopes" :key="scope" class="inline-block bg-blue-50 text-blue-700 text-xs px-2 py-0.5 rounded mr-1 mb-1">
                                {{ scope }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <span :class="key.is_active ? 'text-green-600' : 'text-red-600'">
                                {{ key.is_active ? t('status.active') : t('status.archived') }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ key.last_used_at ? new Date(key.last_used_at).toLocaleDateString('fa-IR') : t('common.not_available') }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ key.expires_at ? new Date(key.expires_at).toLocaleDateString('fa-IR') : t('api_keys.never') }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ new Date(key.created_at).toLocaleDateString('fa-IR') }}</td>
                        <td class="px-4 py-3">
                            <button
                                type="button"
                                class="text-red-600 hover:underline text-sm"
                                @click="revoke(key)"
                                :disabled="creating"
                            >
                                {{ t('api_keys.revoke') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="bg-white border border-gray-200 rounded-lg p-6">
            <h2 class="text-lg font-bold mb-4">{{ t('api_keys.create_new') }}</h2>

            <p v-if="createSuccess" class="text-green-600 text-sm mb-3">{{ createSuccess }}</p>
            <p v-if="createError" class="text-red-600 text-sm mb-3">{{ t(createError) }}</p>

            <div v-if="newKey" class="bg-gray-50 border border-gray-200 rounded p-4 mb-4">
                <p class="text-sm font-medium text-gray-700 mb-2">{{ t('api_keys.key_generated') }}</p>
                <div class="flex gap-2">
                    <input
                        type="text"
                        :value="newKey"
                        readonly
                        class="flex-1 font-mono text-sm bg-white border border-gray-300 rounded px-3 py-2"
                    />
                    <button
                        type="button"
                        class="text-sm bg-blue-600 hover:bg-blue-700 text-white rounded px-3 py-2"
                        @click="navigator.clipboard.writeText(newKey)"
                    >
                        {{ t('api_keys.copy') }}
                    </button>
                </div>
                <p class="text-xs text-gray-500 mt-2">{{ t('api_keys.key_warning') }}</p>
            </div>

            <form @submit.prevent="create" novalidate>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="key_name" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.key_name') }}
                        </label>
                        <input
                            id="key_name"
                            v-model.trim="name"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.name" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.name) }}</p>
                    </div>

                    <div>
                        <label for="key_expires" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.expires_at') }}
                        </label>
                        <input
                            id="key_expires"
                            v-model="expiresAt"
                            type="date"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        {{ t('fields.scopes') }}
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="scope in availableScopes" :key="scope" class="flex items-center gap-1">
                            <input
                                type="checkbox"
                                :value="scope"
                                v-model="scopes"
                                class="rounded border-gray-300"
                            />
                            <span class="text-sm">{{ scope }}</span>
                        </label>
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="creating"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
                >
                    {{ creating ? t('api_keys.creating') : t('api_keys.create') }}
                </button>
            </form>
        </div>
    </div>
</template>
