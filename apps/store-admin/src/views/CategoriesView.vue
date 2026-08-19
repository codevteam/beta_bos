<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { api, serverErrorMessage } from '../http';
import type { Category } from '../types';

const router = useRouter();
const categories = ref<Category[]>([]);
const loading = ref(true);
const error = ref('');

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ categories: Category[] }>('/store/categories');
        categories.value = response.data.categories;
    } catch (loadError) {
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

function editCategory(id: number): void {
    router.push(`/categories/${id}`);
}

function deleteCategory(category: Category): void {
    if (!confirm(t('categories.confirm_delete'))) {
        return;
    }

    api.delete(`/store/categories/${category.id}`).then(() => {
        categories.value = categories.value.filter((c) => c.id !== category.id);
    }).catch((deleteError) => {
        alert(serverErrorMessage(deleteError));
    });
}

onMounted(load);
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold">{{ t('categories.title') }}</h1>
            <RouterLink
                to="/categories/new"
                class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded px-4 py-2"
            >
                {{ t('categories.new') }}
            </RouterLink>
        </div>

        <div v-if="error" class="mb-4 flex flex-wrap items-center gap-3" role="alert">
            <p class="text-red-600 text-sm">{{ t(error) }}</p>
            <button type="button" class="text-sm font-medium text-blue-600 hover:underline" @click="load">
                {{ t('common.retry') }}
            </button>
        </div>

        <p v-if="loading" class="text-gray-500" role="status" aria-busy="true">{{ t('orders.loading') }}</p>

        <div v-else-if="categories.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500" role="status">
            {{ t('categories.empty') }}
        </div>

        <div v-else class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="bg-gray-50 text-gray-600 text-left">
                    <tr>
                        <th class="px-4 py-3">{{ t('fields.category_name') }}</th>
                        <th class="px-4 py-3">{{ t('fields.slug') }}</th>
                        <th class="px-4 py-3">{{ t('fields.sort_order') }}</th>
                        <th class="px-4 py-3">{{ t('fields.status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="category in categories" :key="category.id" class="border-t border-gray-100">
                        <td class="px-4 py-3 font-medium">{{ category.name }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ category.slug }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ category.sort_order }}</td>
                        <td class="px-4 py-3">{{ t(`status.${category.status}`) }}</td>
                        <td class="px-4 py-3 flex gap-3">
                            <button
                                type="button"
                                class="text-blue-600 hover:underline"
                                @click="editCategory(category.id)"
                            >
                                {{ t('categories.edit') }}
                            </button>
                            <button
                                type="button"
                                class="text-red-600 hover:underline"
                                @click="deleteCategory(category)"
                            >
                                {{ t('categories.delete') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>
    </div>
</template>
