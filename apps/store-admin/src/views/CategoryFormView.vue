<script setup lang="ts">
import { ref, onMounted, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { api, serverErrorMessage } from '../http';
import type { Category } from '../types';

const route = useRoute();
const router = useRouter();
const isEdit = computed(() => route.params.id !== undefined);

const name = ref('');
const slug = ref('');
const description = ref('');
const parentId = ref<number | null>(null);
const sortOrder = ref(0);
const status = ref('active');
const saving = ref(false);
const error = ref('');
const categories = ref<Category[]>([]);
const suggested = ref<Category[]>([]);
const loadingSuggestions = ref(false);

async function loadCategories(): Promise<void> {
    try {
        const response = await api.get<{ categories: Category[] }>('/store/categories');
        categories.value = response.data.categories;
    } catch (loadError) {
        console.error('Failed to load categories', loadError);
    }
}

async function loadCategory(): Promise<void> {
    if (!route.params.id) {
        return;
    }
    try {
        const response = await api.get<Category>(`/store/categories/${route.params.id}`);
        const category = response.data;
        name.value = category.name;
        slug.value = category.slug;
        description.value = category.description ?? '';
        parentId.value = category.parent_id;
        sortOrder.value = category.sort_order;
        status.value = category.status;
    } catch (loadError) {
        error.value = serverErrorMessage(loadError);
    }
}

async function loadSuggested(): Promise<void> {
    loadingSuggestions.value = true;
    try {
        const response = await api.get<{ suggested: Category[] }>('/store/categories/suggested');
        suggested.value = response.data.suggested;
    } catch (loadError) {
        console.error('Failed to load suggestions', loadError);
    } finally {
        loadingSuggestions.value = false;
    }
}

function useSuggestion(category: Category): void {
    name.value = category.name;
    slug.value = category.slug;
}

onMounted(async () => {
    await loadCategories();
    if (isEdit.value) {
        await loadCategory();
    }
});

async function submit(): Promise<void> {
    saving.value = true;
    error.value = '';

    try {
        const payload = {
            name: name.value,
            slug: slug.value || undefined,
            description: description.value || undefined,
            parent_id: parentId.value,
            sort_order: sortOrder.value,
            status: status.value,
        };

        if (isEdit.value && route.params.id) {
            await api.patch(`/store/categories/${route.params.id}`, payload);
        } else {
            await api.post('/store/categories', payload);
        }

        await router.push('/categories');
    } catch (submitError) {
        error.value = serverErrorMessage(submitError);
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="max-w-2xl mx-auto">
        <h1 class="text-2xl font-bold mb-4">
            {{ isEdit ? t('categories.edit_title') : t('categories.create_title') }}
        </h1>

        <form @submit.prevent="submit" novalidate class="bg-white border border-gray-200 rounded-lg p-6">
            <div class="mb-4">
                <label for="name" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.category') }}
                </label>
                <input
                    id="name"
                    v-model.trim="name"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <div class="mb-4">
                <label for="slug" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.slug') }}
                </label>
                <input
                    id="slug"
                    v-model.trim="slug"
                    type="text"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <div class="mb-4">
                <label for="description" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.description') }}
                </label>
                <textarea
                    id="description"
                    v-model.trim="description"
                    rows="3"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                ></textarea>
            </div>

            <div class="mb-4">
                <label for="parent_id" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('categories.parent') }}
                </label>
                <select
                    id="parent_id"
                    v-model.number="parentId"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                >
                    <option :value="null">{{ t('categories.no_parent') }}</option>
                    <option v-for="category in categories" :key="category.id" :value="category.id">
                        {{ category.name }}
                    </option>
                </select>
            </div>

            <div class="mb-4">
                <label for="sort_order" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.sort_order') }}
                </label>
                <input
                    id="sort_order"
                    v-model.number="sortOrder"
                    type="number"
                    min="0"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                />
            </div>

            <div class="mb-4">
                <label for="status" class="block text-sm font-medium text-gray-700 mb-1">
                    {{ t('fields.status') }}
                </label>
                <select
                    id="status"
                    v-model="status"
                    class="w-full border border-gray-300 rounded px-3 py-2"
                >
                    <option value="active">Active</option>
                    <option value="draft">Draft</option>
                    <option value="archived">Archived</option>
                </select>
            </div>

            <p v-if="error" class="text-red-600 text-sm mb-3">{{ error }}</p>

            <div class="flex items-center gap-3">
                <button
                    type="submit"
                    :disabled="saving"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
                >
                    {{ saving ? t('categories.saving') : t('categories.save') }}
                </button>
                <RouterLink to="/categories" class="text-gray-600 hover:text-gray-800">
                    {{ t('categories.back') }}
                </RouterLink>
            </div>
        </form>

        <div class="mt-8 bg-white border border-gray-200 rounded-lg p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold">{{ t('categories.suggested') }}</h2>
                <button
                    type="button"
                    class="text-sm text-blue-600 hover:text-blue-700"
                    :disabled="loadingSuggestions"
                    @click="loadSuggested"
                >
                    {{ loadingSuggestions ? '...' : t('categories.load_suggested') }}
                </button>
            </div>

            <div v-if="suggested.length === 0" class="text-sm text-gray-500">
                Click "Load suggestions" to see unique category names from other stores.
            </div>

            <ul v-else class="space-y-2">
                <li v-for="item in suggested" :key="item.id" class="flex items-center justify-between text-sm">
                    <span>{{ item.name }} <span class="text-gray-400">({{ item.slug }})</span></span>
                    <button
                        type="button"
                        class="text-blue-600 hover:text-blue-700"
                        @click="useSuggestion(item)"
                    >
                        {{ t('categories.use_suggestion') }}
                    </button>
                </li>
            </ul>
        </div>
    </div>
</template>
