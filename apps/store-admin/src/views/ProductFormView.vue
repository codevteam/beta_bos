<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { api, validationErrors, serverErrorMessage } from '../http';
import type { Category, Product, ProductMedia, VariantPayload, VariantStatus } from '../types';

interface VariantRow {
    id?: number;
    sku: string;
    name: string;
    price: string;
    compare_at_price: string;
    stock_quantity: string;
    status: VariantStatus;
    sort_order: number;
}

const props = defineProps<{ id?: string }>();

const router = useRouter();
const isEdit = computed(() => props.id != null && props.id !== 'new');

const name = ref('');
const slug = ref('');
const description = ref('');
const categoryId = ref<number | null>(null);
const status = ref<'active' | 'draft' | 'archived'>('draft');
const sortOrder = ref(0);

const categories = ref<Category[]>([]);
const variants = ref<VariantRow[]>([]);
const media = ref<ProductMedia[]>([]);

const loading = ref(isEdit.value);
const saving = ref(false);
const formError = ref('');
const fieldErrors = ref<Record<string, string>>({});
const variantFieldErrors = ref<Record<string, string>>({});
const variantError = ref('');
const uploadError = ref('');
const uploading = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);

function validateProduct(): boolean {
    fieldErrors.value = {};
    if (!name.value.trim()) {
        fieldErrors.value.name = 'validation.required';
    }
    if (slug.value && !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug.value)) {
        fieldErrors.value.slug = 'validation.regex';
    }
    return Object.keys(fieldErrors.value).length === 0;
}

function validateVariant(row: VariantRow): boolean {
    variantFieldErrors.value = {};
    if (!row.sku.trim()) {
        variantFieldErrors.value.sku = 'validation.required';
    }
    if (row.price === '' || Number(row.price) < 0) {
        variantFieldErrors.value.price = 'validation.numeric';
    }
    if (row.compare_at_price !== '' && Number(row.compare_at_price) < 0) {
        variantFieldErrors.value.compare_at_price = 'validation.numeric';
    }
    return Object.keys(variantFieldErrors.value).length === 0;
}

function emptyVariant(): VariantRow {
    return {
        sku: '',
        name: '',
        price: '',
        compare_at_price: '',
        stock_quantity: '',
        status: 'draft',
        sort_order: variants.value.length + 1,
    };
}

async function loadCategories(): Promise<void> {
    try {
        const response = await api.get<{ categories: Category[] }>('/store/categories');
        categories.value = response.data.categories;
    } catch (error) {
        formError.value = serverErrorMessage(error);
    }
}

async function loadProduct(): Promise<void> {
    if (!isEdit.value) {
        return;
    }
    loading.value = true;
    formError.value = '';
    try {
        const response = await api.get<Product>(`/store/products/${props.id}`);
        const product = response.data;
        name.value = product.name;
        slug.value = product.slug;
        description.value = product.description ?? '';
        categoryId.value = product.category_id;
        status.value = product.status;
        sortOrder.value = product.sort_order;
        variants.value = product.variants.map((variant) => ({
            id: variant.id,
            sku: variant.sku,
            name: variant.name ?? '',
            price: String(variant.price),
            compare_at_price: variant.compare_at_price != null ? String(variant.compare_at_price) : '',
            stock_quantity: variant.stock_quantity != null ? String(variant.stock_quantity) : '',
            status: variant.status,
            sort_order: variant.sort_order,
        }));
        media.value = product.media;
    } catch (error) {
        formError.value = serverErrorMessage(error);
    } finally {
        loading.value = false;
    }
}

async function saveProduct(): Promise<void> {
    saving.value = true;
    formError.value = '';
    fieldErrors.value = {};

    if (!validateProduct()) {
        saving.value = false;
        return;
    }

    try {
        const payload = {
            name: name.value,
            slug: slug.value || undefined,
            description: description.value || null,
            category_id: categoryId.value,
            sort_order: sortOrder.value,
            status: status.value,
        };

        let productId = props.id;
        if (isEdit.value) {
            await api.patch(`/store/products/${props.id}`, payload);
        } else {
            const response = await api.post<Product>('/store/products', payload);
            productId = String(response.data.id);
            await router.replace(`/products/${productId}`);
        }

        if (productId) {
            await loadProduct();
        }
    } catch (error) {
        const errors = validationErrors(error);
        if (Object.keys(errors).length > 0) {
            fieldErrors.value = errors;
        } else {
            formError.value = serverErrorMessage(error);
        }
    } finally {
        saving.value = false;
    }
}

async function saveVariant(row: VariantRow): Promise<void> {
    variantError.value = '';
    variantFieldErrors.value = {};

    if (!validateVariant(row)) {
        return;
    }

    const payload: VariantPayload = {
        sku: row.sku,
        name: row.name || null,
        price: row.price === '' ? undefined : Number(row.price),
        compare_at_price: row.compare_at_price === '' ? null : Number(row.compare_at_price),
        stock_quantity: row.stock_quantity === '' ? null : Number(row.stock_quantity),
        status: row.status,
        sort_order: row.sort_order,
    };

    try {
        if (row.id) {
            await api.patch(`/store/products/${props.id}/variants/${row.id}`, payload);
        } else {
            await api.post(`/store/products/${props.id}/variants`, payload);
        }
        await loadProduct();
    } catch (error) {
        const errors = validationErrors(error);
        if (Object.keys(errors).length > 0) {
            variantFieldErrors.value = errors;
            variantError.value = Object.values(errors)[0];
        } else {
            variantError.value = serverErrorMessage(error);
        }
    }
}

async function deleteVariant(row: VariantRow): Promise<void> {
    if (!row.id) {
        variants.value = variants.value.filter((item) => item !== row);
        return;
    }
    variantError.value = '';
    try {
        await api.delete(`/store/products/${props.id}/variants/${row.id}`);
        await loadProduct();
    } catch (error) {
        variantError.value = serverErrorMessage(error);
    }
}

async function computeSha256(file: File): Promise<string> {
    const buffer = await file.arrayBuffer();
    const hashBuffer = await crypto.subtle.digest('SHA-256', buffer);
    const hashArray = Array.from(new Uint8Array(hashBuffer));
    return hashArray.map((b) => b.toString(16).padStart(2, '0')).join('');
}

async function uploadFile(): Promise<void> {
    const input = fileInput.value;
    const file = input?.files?.[0];
    if (!file) {
        return;
    }

    uploading.value = true;
    uploadError.value = '';
    try {
        const sha256 = await computeSha256(file);

        const intent = await api.post(`/store/products/${props.id}/media/upload-intent`, {
            sha256,
            size: file.size,
            mime_type: file.type,
            visibility: 'public',
        });

        const { object_id, upload_url, headers } = intent.data;

        const form = new FormData();
        form.append('file', file);

        const bridgeResponse = await fetch(upload_url, {
            method: 'POST',
            headers: headers as Record<string, string>,
            body: form,
        });

        if (!bridgeResponse.ok) {
            const errorData = await bridgeResponse.json().catch(() => ({}));
            throw new Error(errorData.code || errorData.message || 'media.upload_failed');
        }

        const bridgeMetadata = (await bridgeResponse.json()) as {
            object_id: string;
            sha256: string;
            size: number;
            mime_type: string;
            version: number;
            signature: string;
        };

        await api.post(`/store/products/${props.id}/media/finalize`, {
            object_id: bridgeMetadata.object_id,
            sha256: bridgeMetadata.sha256,
            size: bridgeMetadata.size,
            mime_type: bridgeMetadata.mime_type,
            version: bridgeMetadata.version,
            signature: bridgeMetadata.signature,
            visibility: 'public',
        });

        await loadProduct();
        if (input) {
            input.value = '';
        }
    } catch (error) {
        const errors = validationErrors(error);
        if (Object.keys(errors).length > 0) {
            uploadError.value = Object.values(errors)[0];
        } else {
            uploadError.value = serverErrorMessage(error);
        }
    } finally {
        uploading.value = false;
    }
}

async function removeMedia(asset: ProductMedia): Promise<void> {
    uploadError.value = '';
    try {
        await api.delete(`/store/products/${props.id}/media/${asset.id}`);
        await loadProduct();
    } catch (error) {
        uploadError.value = serverErrorMessage(error);
    }
}

async function moveMedia(asset: ProductMedia, direction: 'up' | 'down'): Promise<void> {
    const index = media.value.findIndex((item) => item.id === asset.id);
    const target = direction === 'up' ? index - 1 : index + 1;
    if (target < 0 || target >= media.value.length) {
        return;
    }

    const ids = [...media.value.map((item) => item.id)];
    const [current] = ids.splice(index, 1);
    ids.splice(target, 0, current);

    try {
        const response = await api.patch<{ media: ProductMedia[] }>(`/store/products/${props.id}/media/reorder`, {
            media_asset_ids: ids,
        });
        media.value = response.data.media;
    } catch (error) {
        uploadError.value = serverErrorMessage(error);
    }
}

onMounted(() => {
    loadCategories();
    loadProduct();
});
</script>

<template>
    <div class="max-w-4xl mx-auto">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold">{{ isEdit ? t('product.form.edit_title') : t('product.form.create_title') }}</h1>
            <RouterLink to="/products" class="text-sm text-gray-600 hover:underline">
                {{ t('product.form.back') }}
            </RouterLink>
        </div>

        <p v-if="formError" class="text-red-600 text-sm mb-4">{{ t(formError) }}</p>

        <div v-if="loading" class="text-gray-500">{{ t('orders.loading') }}</div>

        <div v-else class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <form @submit.prevent="saveProduct" novalidate>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label for="product_name" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.product_name') }}
                        </label>
                        <input
                            id="product_name"
                            v-model.trim="name"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.name" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.name) }}</p>
                    </div>

                    <div>
                        <label for="product_slug" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.slug') }}
                        </label>
                        <input
                            id="product_slug"
                            v-model.trim="slug"
                            type="text"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                        <p v-if="fieldErrors.slug" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.slug) }}</p>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="product_description" class="block text-sm font-medium text-gray-700 mb-1">
                        {{ t('fields.description') }}
                    </label>
                    <textarea
                        id="product_description"
                        v-model="description"
                        rows="3"
                        class="w-full border border-gray-300 rounded px-3 py-2"
                    ></textarea>
                    <p v-if="fieldErrors.description" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.description) }}</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label for="product_category" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.category') }}
                        </label>
                        <select
                            id="product_category"
                            v-model="categoryId"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        >
                            <option :value="null">{{ t('fields.no_category') }}</option>
                            <option v-for="category in categories" :key="category.id" :value="category.id">
                                {{ category.name }}
                            </option>
                        </select>
                        <p v-if="fieldErrors.category_id" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.category_id) }}</p>
                    </div>

                    <div>
                        <label for="product_status" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.status') }}
                        </label>
                        <select id="product_status" v-model="status" class="w-full border border-gray-300 rounded px-3 py-2">
                            <option value="draft">{{ t('status.draft') }}</option>
                            <option value="active">{{ t('status.active') }}</option>
                            <option value="archived">{{ t('status.archived') }}</option>
                        </select>
                        <p v-if="fieldErrors.status" class="text-red-600 text-sm mt-1">{{ t(fieldErrors.status) }}</p>
                    </div>

                    <div>
                        <label for="product_sort" class="block text-sm font-medium text-gray-700 mb-1">
                            {{ t('fields.sort_order') }}
                        </label>
                        <input
                            id="product_sort"
                            v-model.number="sortOrder"
                            type="number"
                            min="0"
                            class="w-full border border-gray-300 rounded px-3 py-2"
                        />
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="saving"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-4 py-2 disabled:opacity-50"
                >
                    {{ saving ? t('product.form.saving') : t('product.form.save') }}
                </button>
            </form>
        </div>

        <div v-if="isEdit" class="bg-white border border-gray-200 rounded-lg p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-bold">{{ t('product.form.variants_title') }}</h2>
            </div>

            <p v-if="variantError" class="text-red-600 text-sm mb-3">{{ t(variantError) }}</p>

            <div v-if="variants.length === 0" class="text-gray-500 text-sm mb-4">
                {{ t('product.form.no_variants') }}
            </div>

            <div
                v-for="(variant, index) in variants"
                :key="variant.id ?? `new-${index}`"
                class="border border-gray-200 rounded p-4 mb-3"
            >
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.sku') }}</label>
                        <input v-model.trim="variant.sku" type="text" class="w-full border border-gray-300 rounded px-3 py-1.5" />
                        <p v-if="variantFieldErrors.sku" class="text-red-600 text-xs mt-1">{{ t(variantFieldErrors.sku) }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.variant_name') }}</label>
                        <input v-model.trim="variant.name" type="text" class="w-full border border-gray-300 rounded px-3 py-1.5" />
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 mb-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.price') }}</label>
                        <input v-model="variant.price" type="number" min="0" class="w-full border border-gray-300 rounded px-3 py-1.5" />
                        <p v-if="variantFieldErrors.price" class="text-red-600 text-xs mt-1">{{ t(variantFieldErrors.price) }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.compare_at_price') }}</label>
                        <input v-model="variant.compare_at_price" type="number" min="0" class="w-full border border-gray-300 rounded px-3 py-1.5" />
                        <p v-if="variantFieldErrors.compare_at_price" class="text-red-600 text-xs mt-1">{{ t(variantFieldErrors.compare_at_price) }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.stock_quantity') }}</label>
                        <input v-model="variant.stock_quantity" type="number" class="w-full border border-gray-300 rounded px-3 py-1.5" />
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">{{ t('fields.status') }}</label>
                        <select v-model="variant.status" class="w-full border border-gray-300 rounded px-3 py-1.5">
                            <option value="draft">{{ t('status.draft') }}</option>
                            <option value="active">{{ t('status.active') }}</option>
                            <option value="archived">{{ t('status.archived') }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex gap-2">
                    <button
                        type="button"
                        class="text-sm bg-blue-600 hover:bg-blue-700 text-white rounded px-3 py-1.5"
                        @click="saveVariant(variant)"
                    >
                        {{ t('product.form.save') }}
                    </button>
                    <button
                        type="button"
                        class="text-sm border border-gray-300 text-red-600 rounded px-3 py-1.5"
                        @click="deleteVariant(variant)"
                    >
                        {{ t('product.form.remove_media') }}
                    </button>
                </div>
            </div>

            <button
                type="button"
                class="mt-2 text-sm border border-gray-300 text-gray-700 rounded px-3 py-1.5"
                @click="variants.push(emptyVariant())"
            >
                {{ t('product.form.add_variant') }}
            </button>
        </div>

        <div v-if="isEdit" class="bg-white border border-gray-200 rounded-lg p-6">
            <h2 class="text-lg font-bold mb-4">{{ t('product.form.media_title') }}</h2>

            <p v-if="uploadError" class="text-red-600 text-sm mb-3">{{ t(uploadError) }}</p>

            <div class="flex items-center gap-3 mb-4">
                <input ref="fileInput" type="file" class="text-sm" />
                <button
                    type="button"
                    :disabled="uploading"
                    class="bg-blue-600 hover:bg-blue-700 text-white text-sm rounded px-3 py-1.5 disabled:opacity-50"
                    @click="uploadFile"
                >
                    {{ uploading ? t('orders.loading') : t('product.form.upload') }}
                </button>
            </div>

            <div v-if="media.length === 0" class="text-gray-500 text-sm">
                {{ t('product.form.no_media') }}
            </div>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                <div v-for="(asset, index) in media" :key="asset.id" class="border border-gray-200 rounded p-2">
                    <img
                        v-if="asset.preview_url"
                        :src="asset.preview_url"
                        :alt="asset.original_name"
                        class="w-full h-24 object-cover rounded"
                    />
                    <div v-else class="w-full h-24 flex items-center justify-center text-gray-400 text-xs text-center px-2">
                        {{ t('product.form.private_media') }}
                    </div>
                    <p class="text-xs text-gray-500 mt-1 truncate">{{ asset.original_name }}</p>
                    <div class="flex items-center justify-between mt-1">
                        <div class="flex gap-1">
                            <button
                                type="button"
                                class="text-xs text-gray-600 border border-gray-300 rounded px-1.5 py-0.5 disabled:opacity-40"
                                :disabled="index === 0"
                                @click="moveMedia(asset, 'up')"
                            >
                                ↑
                            </button>
                            <button
                                type="button"
                                class="text-xs text-gray-600 border border-gray-300 rounded px-1.5 py-0.5 disabled:opacity-40"
                                :disabled="index === media.length - 1"
                                @click="moveMedia(asset, 'down')"
                            >
                                ↓
                            </button>
                        </div>
                        <button type="button" class="text-xs text-red-600" @click="removeMedia(asset)">
                            {{ t('product.form.remove_media') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
