<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api } from '../http';
import type { Product, Category } from '../types';

const featuredProducts = ref<Product[]>([]);
const categories = ref<Category[]>([]);
const loading = ref(true);
const error = ref('');

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const [productsRes, categoriesRes] = await Promise.all([
            api.get<{ products: Product[] }>('/public/products'),
            api.get<{ categories: Category[] }>('/public/categories'),
        ]);
        featuredProducts.value = productsRes.data.products;
        categories.value = categoriesRes.data.categories;
    } catch (loadError) {
        error.value = t('common.error');
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div>
        <section class="bg-gray-50 py-16">
            <div class="mx-auto max-w-7xl px-4 text-center">
                <h1 class="text-4xl font-bold text-gray-900 mb-4">{{ t('home.hero.title') }}</h1>
                <p class="text-xl text-gray-600 mb-8">{{ t('home.hero.subtitle') }}</p>
                <RouterLink to="/products" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-8 py-3">
                    {{ t('home.view_all') }}
                </RouterLink>
            </div>
        </section>

        <section class="py-12">
            <div class="mx-auto max-w-7xl px-4">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-2xl font-bold">{{ t('home.featured') }}</h2>
                    <RouterLink to="/products" class="text-blue-600 hover:underline text-sm">
                        {{ t('home.view_all') }}
                    </RouterLink>
                </div>

                <div v-if="error" class="mb-4 flex flex-wrap items-center gap-3" role="alert">
                    <p class="text-red-600 text-sm">{{ error }}</p>
                    <button type="button" class="text-sm font-medium text-blue-600 hover:underline" @click="load">
                        {{ t('common.retry') }}
                    </button>
                </div>

                <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6" role="status" aria-busy="true" :aria-label="t('common.loading')">
                    <div v-for="i in 4" :key="i" class="bg-gray-100 rounded-lg h-64 animate-pulse" />
                </div>

                <div v-else-if="featuredProducts.length === 0" class="text-center text-gray-500 py-8">
                    {{ t('product.list.empty') }}
                </div>

                <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <article
                        v-for="product in featuredProducts"
                        :key="product.id"
                        class="bg-white border border-gray-200 rounded-lg overflow-hidden hover:shadow-lg transition-shadow"
                    >
                        <div class="aspect-square bg-gray-100 relative overflow-hidden">
                            <img
                                v-if="product.media.length > 0"
                                :src="product.media[0].preview_url"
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
            </div>
        </section>

        <section v-if="categories.length > 0" class="bg-gray-50 py-12">
            <div class="mx-auto max-w-7xl px-4">
                <h2 class="text-2xl font-bold mb-6">{{ t('category.list.title') }}</h2>
                <div class="flex flex-wrap gap-3">
                    <RouterLink
                        v-for="category in categories"
                        :key="category.id"
                        :to="`/categories/${category.slug}`"
                        class="px-4 py-2 bg-white border border-gray-200 rounded-full text-gray-700 hover:bg-blue-50 hover:border-blue-200 text-sm"
                    >
                        {{ category.name }}
                    </RouterLink>
                </div>
            </div>
        </section>
    </div>
</template>
