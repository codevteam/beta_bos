<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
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
        const response = await api.get<{ products: Product[] }>('/public/products');
        // Filter client-side since backend doesn't support query params yet
        let filtered = response.data.products;
        if (selectedCategory.value !== 'all') {
            filtered = filtered.filter(p => p.category_id === categories.value.find(c => c.slug === selectedCategory.value)?.id);
        }
        if (searchQuery.value) {
            const q = searchQuery.value.toLowerCase();
            filtered = filtered.filter(p => p.name.toLowerCase().includes(q) || (p.description?.toLowerCase().includes(q) ?? false));
        }
        products.value = filtered;
    } catch (loadError) {
        error.value = t('common.error');
    } finally {
        loading.value = false;
    }
}

watch([selectedCategory, searchQuery], () => {
    loadProducts();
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
                        :placeholder="t('product.list.empty')"
                        class="w-full border border-gray-300 rounded-lg px-4 py-2 pr-10"
                    />
                </div>
                <select
                    v-model="selectedCategory"
                    class="w-full md:w-48 border border-gray-300 rounded-lg px-4 py-2"
                >
                    <option value="all">{{ t('nav.categories') }}</option>
                    <option v-for="cat in categories" :key="cat.id" :value="cat.slug">
                        {{ cat.name }}
                    </option>
                </select>
            </div>

            <p v-if="error" class="text-red-600 text-sm mb-4">{{ error }}</p>

            <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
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
                        <div v-else class="w-full h-full flex items-center justify-center text-gray-400">
                            📷
                        </div>
                    </div>
                    <div class="p-4">
                        <RouterLink :to="`/products/${product.slug}`">
                            <h3 class="font-medium text-gray-900 line-clamp-2 mb-2">{{ product.name }}</h3>
                        </RouterLink>
                        <p class="text-green-600 font-semibold">
                            {{ product.variants[0] ? (product.variants[0].price / 10).toLocaleString('fa-IR') + ' تومان' : '—' }}
                        </p>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>