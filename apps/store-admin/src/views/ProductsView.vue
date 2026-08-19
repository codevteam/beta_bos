<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { t } from '../i18n';
import { api, serverErrorMessage } from '../http';
import type { Product } from '../types';

const products = ref<Product[]>([]);
const loading = ref(true);
const error = ref('');

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ products: Product[] }>('/store/products');
        products.value = response.data.products;
    } catch (loadError) {
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div>
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold">{{ t('product.list.title') }}</h1>
            <RouterLink
                to="/products/new"
                class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded px-4 py-2"
            >
                {{ t('product.list.create') }}
            </RouterLink>
        </div>

        <div v-if="error" class="mb-4 flex flex-wrap items-center gap-3" role="alert">
            <p class="text-red-600 text-sm">{{ t(error) }}</p>
            <button type="button" class="text-sm font-medium text-blue-600 hover:underline" @click="load">
                {{ t('common.retry') }}
            </button>
        </div>

        <p v-if="loading" class="text-gray-500" role="status" aria-busy="true">{{ t('orders.loading') }}</p>

        <div v-else-if="products.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500" role="status">
            {{ t('product.list.empty') }}
        </div>

        <div v-else class="bg-white border border-gray-200 rounded-lg overflow-hidden">
            <div class="overflow-x-auto">
            <table class="w-full min-w-[640px] text-sm">
                <thead class="bg-gray-50 text-gray-600 text-left">
                    <tr>
                        <th class="px-4 py-3">{{ t('fields.product_name') }}</th>
                        <th class="px-4 py-3">{{ t('fields.slug') }}</th>
                        <th class="px-4 py-3">{{ t('fields.status') }}</th>
                        <th class="px-4 py-3">{{ t('product.form.variants_title') }}</th>
                        <th class="px-4 py-3">{{ t('product.form.media_title') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="product in products" :key="product.id" class="border-t border-gray-100">
                        <td class="px-4 py-3 font-medium">{{ product.name }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ product.slug }}</td>
                        <td class="px-4 py-3">{{ t(`status.${product.status}`) }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ product.variants.length }}</td>
                        <td class="px-4 py-3 text-gray-500">{{ product.media.length }}</td>
                        <td class="px-4 py-3">
                            <RouterLink
                                :to="`/products/${product.id}`"
                                class="text-blue-600 hover:underline"
                            >
                                {{ t('product.list.edit') }}
                            </RouterLink>
                        </td>
                    </tr>
                </tbody>
            </table>
            </div>
        </div>
    </div>
</template>
