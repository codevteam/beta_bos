<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { t } from '../i18n';
import { api } from '../http';
import type { Category } from '../types';

const categories = ref<Category[]>([]);
const loading = ref(true);
const error = ref('');

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ categories: Category[] }>('/public/categories');
        categories.value = response.data.categories;
    } catch (loadError) {
        error.value = t('common.error');
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('category.list.title') }}</h1>

            <div v-if="error" class="mb-4 flex flex-wrap items-center gap-3" role="alert">
                <p class="text-red-600 text-sm">{{ error }}</p>
                <button type="button" class="text-sm font-medium text-blue-600 hover:underline" @click="load">
                    {{ t('common.retry') }}
                </button>
            </div>

            <div v-if="loading" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6" role="status" aria-busy="true" :aria-label="t('common.loading')">
                <div v-for="i in 6" :key="i" class="bg-gray-100 rounded-lg h-40 animate-pulse" />
            </div>

            <div v-else-if="categories.length === 0" class="text-center text-gray-500 py-12">
                {{ t('category.list.empty') }}
            </div>

            <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <article
                    v-for="category in categories"
                    :key="category.id"
                    class="bg-white border border-gray-200 rounded-lg p-6 hover:shadow-lg transition-shadow"
                >
                    <h2 class="text-xl font-bold text-gray-900 mb-2">{{ category.name }}</h2>
                    <p v-if="category.description" class="text-gray-600 mb-4 line-clamp-3">
                        {{ category.description }}
                    </p>
                    <RouterLink
                        :to="`/categories/${category.slug}`"
                        class="text-blue-600 hover:underline text-sm font-medium"
                    >
                        {{ t('nav.products') }} →
                    </RouterLink>
                </article>
            </div>
        </div>
    </div>
</template>
