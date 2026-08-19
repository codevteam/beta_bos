<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api } from '../http';
import type { Product, Category } from '../types';

const route = useRoute();
const router = useRouter();

const products = ref<Product[]>([]);
const categories = ref<Category[]>([]);
const loading = ref(true);
const error = ref('');

const selectedCategory = ref<string>('all');
const searchQuery = ref('');
const pagination = ref({
    current_page: 1,
    last_page: 1,
    per_page: 12,
    total: 0,
});

async function loadCategories(): Promise<void> {
    try {
        const response = await api.get<{ categories: Category[] }>('/public/categories');
        categories.value = response.data.categories;
    } catch {
        // ignore
    }
}

async function loadProducts(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        let url = `/public/products?per_page=12&page=${pagination.value.current_page}`;
        if (selectedCategory.value !== 'all') {
            url += `&category=${selectedCategory.value}`;
        }
        if (searchQuery.value) {
            url += `&search=${encodeURIComponent(searchQuery.value)}`;
        }
        const response = await api.get<{ products: Product[]; pagination: { current_page: number; last_page: number; per_page: number; total: number } }>(url);
        products.value = response.data.products;
        pagination.value = response.data.pagination;
    } catch (loadError) {
        error.value = t('common.error');
    } finally {
        loading.value = false;
    }
}

watch([selectedCategory, searchQuery], () => {
    pagination.value.current_page = 1;
    loadProducts();
}, { deep: true });

watch(() => route.query.page, (newPage) => {
    if (newPage) {
        pagination.value.current_page = parseInt(newPage as string, 10);
        loadProducts();
    }
}, { deep: true });

onMounted(() => {
    loadCategories();
    loadProducts();
});
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('product.list.title') }}</h1>

            <div class="flex flex-col md:flex-row gap-4 mb-6">
                <div class="flex-1 relative">
                    <input
                        v-model="searchQuery"
                        type="text"
                        :placeholder="t('product.list.search')"
                        :aria-label="t('product.list.search')"
                        class="w-full border border-gray-300 rounded-lg px-4 py-2 pr-10"
                    />
                </div>
                <select
                    v-model="selectedCategory"
                    class="w-full md:w-48 border border-gray-300 rounded-lg px-4 py-2"
                >
                    <option value="all">{{ t('product.list.category') }}</option>
                    <option v-for="cat in categories" :key="cat.id" :value="cat.slug">
                        {{ cat.name }}
                    </option>
                </select>
            </div>

            <div v-if="error" class="mb-4 flex flex-wrap items-center gap-3" role="alert">
                <p class="text-red-600 text-sm">{{ error }}</p>
                <button type="button" class="text-sm font-medium text-blue-600 hover:underline" @click="loadProducts">
                    {{ t('common.retry') }}
                </button>
            </div>

            <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" role="status" aria-busy="true" :aria-label="t('common.loading')">
                <div v-for="i in 12" :key="i" class="bg-gray-100 rounded-lg h-72 animate-pulse" />
            </div>

            <div v-else-if="products.length === 0" class="text-center text-gray-500 py-12">
                {{ t('product.list.empty') }}
            </div>

            <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                <article
                    v-for="product in products"
                    :key="product.id"
                    class="bg-white border border-gray-200 rounded-lg overflow-hidden hover:shadow-lg transition-shadow"
                >
                    <div class="aspect-square bg-gray-100 relative overflow-hidden">
                        <img
                            v-if="product.media.length > 0"
                            :src="`/api/v1/media/${product.media[0].id}`"
                            :alt="product.name"
                            class="w-full h-full object-cover"
                        />
                        <div v-else class="w-full h-full flex items-center justify-center text-gray-400" role="img" :aria-label="t('media.no_preview')">
                            {{ t('media.no_preview') }}
                        </div>
                    </div>
                    <div class="p-4">
                        <RouterLink :to="`/products/${product.slug}`">
                            <h3 class="font-medium text-gray-900 line-clamp-2 mb-2">{{ product.name }}</h3>
                        </RouterLink>
                        <p class="text-green-600 font-semibold">
                            {{ product.variants[0] ? formatPrice(product.variants[0].price) : t('common.not_available') }}
                        </p>
                    </div>
                </article>
            </div>

            <div v-if="pagination.last_page > 1" class="flex justify-center gap-2 mt-8">
                <button
                    type="button"
                    :disabled="pagination.current_page === 1"
                    @click="pagination.current_page--; loadProducts()"
                    class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    {{ t('common.previous') }}
                </button>
                <span class="flex items-center px-4 text-gray-600">
                    {{ t('common.page') }} {{ pagination.current_page }} {{ t('common.of') }} {{ pagination.last_page }}
                </span>
                <button
                    type="button"
                    :disabled="pagination.current_page === pagination.last_page"
                    @click="pagination.current_page++; loadProducts()"
                    class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    {{ t('common.next') }}
                </button>
            </div>
        </div>
    </div>
</template>
