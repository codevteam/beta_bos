<template>
    <section class="space-y-6">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900">
                {{ isEdit ? 'ویرایش محصول' : 'محصول جدید' }}
            </h2>
            <RouterLink to="/dashboard" class="text-sm text-slate-600 hover:text-slate-900">
                بازگشت به فهرست
            </RouterLink>
        </div>

        <ErrorAlert :error="error" @dismiss="error = null" />

        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <form class="grid gap-4" @submit.prevent="submitProduct">
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">نام محصول</label>
                    <input v-model="form.name" type="text" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" />
                    <p v-if="fieldErrors.name" class="mt-1 text-xs text-red-600">{{ fieldErrors.name }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">شناسه یکتا (slug)</label>
                    <input v-model="form.slug" type="text" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">توضیحات</label>
                    <textarea v-model="form.description" rows="3" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">دسته‌بندی</label>
                    <select v-model="form.category_id" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                        <option :value="null">بدون دسته‌بندی</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">وضعیت</label>
                    <select v-model="form.status" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm">
                        <option value="draft">پیش‌نویس</option>
                        <option value="active">فعال</option>
                        <option value="archived">آرشیو</option>
                    </select>
                    <p v-if="publishError" class="mt-1 text-xs text-red-600">{{ publishError }}</p>
                </div>
                <div class="flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="loading"
                        class="rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                    >
                        <span v-if="loading">در حال ذخیره...</span>
                        <span v-else>ذخیره محصول</span>
                    </button>
                </div>
            </form>
        </div>

        <div v-if="isEdit" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="mb-4 text-base font-bold text-slate-900">تنوع‌ها</h3>
            <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submitVariant">
                <input v-model="variantForm.sku" placeholder="SKU" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model="variantForm.name" placeholder="نام تنوع" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model.number="variantForm.price" type="number" placeholder="قیمت (تومان)" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model.number="variantForm.compare_at_price" type="number" placeholder="قیمت قبلی (اختیاری)" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <input v-model.number="variantForm.stock_quantity" type="number" placeholder="موجودی" class="rounded-md border border-slate-300 px-3 py-2 text-sm" />
                <select v-model="variantForm.status" class="rounded-md border border-slate-300 px-3 py-2 text-sm">
                    <option value="draft">پیش‌نویس</option>
                    <option value="active">فعال</option>
                    <option value="archived">آرشیو</option>
                </select>
                <button
                    type="submit"
                    :disabled="variantLoading"
                    class="rounded-md bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    <span v-if="variantLoading">...</span>
                    <span v-else>افزودن تنوع</span>
                </button>
                <p v-if="variantError" class="sm:col-span-2 text-xs text-red-600">{{ variantError }}</p>
            </form>

            <ul v-if="product.variants.length" class="mt-4 space-y-2">
                <li v-for="v in product.variants" :key="v.id" class="flex items-center justify-between rounded-md border border-slate-100 p-3 text-sm">
                    <span class="font-medium">{{ v.name || v.sku }}</span>
                    <span class="text-slate-500">قیمت: {{ v.price }} | موجودی: {{ v.stock_quantity ?? '-' }}</span>
                </li>
            </ul>
        </div>

        <div v-if="isEdit" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="mb-4 text-base font-bold text-slate-900">رسانه‌ها</h3>
            <ErrorAlert :error="mediaError" @dismiss="mediaError = null" />
            <form class="flex items-center gap-3" @submit.prevent="submitMedia">
                <input
                    type="file"
                    accept="image/*"
                    class="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    @change="(e) => (mediaFile = (e.target as HTMLInputElement).files?.[0] ?? null)"
                />
                <select v-model="mediaVisibility" class="rounded-md border border-slate-300 px-3 py-2 text-sm">
                    <option value="public">عمومی</option>
                    <option value="private">خصوصی</option>
                </select>
                <button
                    type="submit"
                    :disabled="mediaLoading"
                    class="rounded-md bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                >
                    <span v-if="mediaLoading">...</span>
                    <span v-else>آپلود</span>
                </button>
            </form>

            <div v-if="product.media.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div v-for="item in product.media" :key="item.id" class="relative rounded-md border border-slate-200 p-2">
                    <img :src="item.uuid ? `/api/v1/media/${item.uuid}` : ''" class="h-24 w-full rounded object-cover" />
                    <button
                        type="button"
                        class="absolute left-2 top-2 rounded-full bg-red-600 px-2 py-0.5 text-xs text-white hover:bg-red-700"
                        @click="removeMedia(item.id)"
                    >
                        حذف
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
    fetchProduct,
    createProduct,
    updateProduct,
    createVariant,
    fetchCategories,
    fetchMedia,
    uploadMedia,
    detachMedia,
    reorderMedia,
    type ProductSummary,
    type MediaSummary,
} from '@/api/client';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';
import { auth } from '@/stores/auth';

const route = useRoute();
const router = useRouter();

const product = reactive<ProductSummary>({
    id: 0,
    category_id: null,
    name: '',
    slug: '',
    description: '',
    status: 'draft',
    sort_order: 0,
    variants: [],
    media: [],
    created_at: null,
    updated_at: null,
});
const categories = ref<Array<{ id: number; name: string; slug: string; status: string }>>([]);
const loading = ref(false);
const variantLoading = ref(false);
const mediaLoading = ref(false);
const error = ref<string | null>(null);
const variantError = ref<string | null>(null);
const mediaError = ref<string | null>(null);
const fieldErrors: Record<string, string> = {};
const publishError = ref<string | null>(null);

const form = reactive({
    name: '',
    slug: '',
    description: '',
    category_id: null as number | null,
    sort_order: 0,
    status: 'draft',
});

const variantForm = reactive({
    sku: '',
    name: '',
    price: 0,
    compare_at_price: null as number | null,
    stock_quantity: null as number | null,
    status: 'active',
    sort_order: 0,
});

const mediaFile = ref<File | null>(null);
const mediaVisibility = ref('public');

const isEdit = computed(() => typeof route.params.id === 'string' || typeof route.params.id === 'number');

function clearForm(): void {
    form.name = '';
    form.slug = '';
    form.description = '';
    form.category_id = null;
    form.sort_order = 0;
    form.status = 'draft';
}

function clearFieldErrors(): void {
    fieldErrors.name = '';
    fieldErrors.description = '';
    fieldErrors.status = '';
}

function fillForm(p: ProductSummary): void {
    form.name = p.name;
    form.slug = p.slug;
    form.description = p.description ?? '';
    form.category_id = p.category_id;
    form.sort_order = p.sort_order;
    form.status = p.status;
    product.id = p.id;
    product.variants = p.variants;
    product.media = p.media;
}

onMounted(async () => {
    categories.value = await fetchCategories();
    if (isEdit.value) {
        loading.value = true;
        try {
            const data = await fetchProduct(route.params.id as string | number);
            fillForm(data);
        } catch (e: unknown) {
            const apiError = (e as { apiError?: { message?: string } }).apiError;
            error.value = apiError?.message ?? 'خطا در بارگذاری محصول.';
        } finally {
            loading.value = false;
        }
    }
});

async function submitProduct(): Promise<void> {
    clearFieldErrors();
    error.value = null;
    publishError.value = null;
    loading.value = true;
    try {
        if (isEdit.value) {
            const data = await updateProduct(product.id, {
                name: form.name,
                slug: form.slug || undefined,
                description: form.description || undefined,
                category_id: form.category_id ?? null,
                sort_order: form.sort_order,
                status: form.status,
            });
            fillForm(data);
        } else {
            const data = await createProduct({
                name: form.name,
                slug: form.slug || undefined,
                description: form.description || undefined,
                category_id: form.category_id ?? undefined,
                sort_order: form.sort_order,
                status: form.status,
            });
            fillForm(data);
            router.replace({ name: 'products.edit', params: { id: String(data.id) } });
        }
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { code?: string; message?: string; errors?: Array<{ field: string; code: string }> } }).apiError;
        if (apiError?.errors) {
            for (const err of apiError.errors) {
                fieldErrors[err.field] = translate(err.code, err.params);
            }
            error.value = 'لطفاً خطاهای فرم را بررسی کنید.';
        } else {
            error.value = apiError?.message ?? translate(apiError?.code ?? 'server.error');
        }
        publishError.value = apiError?.message ?? null;
    } finally {
        loading.value = false;
    }
}

async function submitVariant(): Promise<void> {
    if (!isEdit.value) return;
    variantError.value = null;
    variantLoading.value = true;
    try {
        const data = await createVariant(product.id, {
            sku: variantForm.sku,
            name: variantForm.name || undefined,
            price: variantForm.price,
            compare_at_price: variantForm.compare_at_price ?? null,
            stock_quantity: variantForm.stock_quantity ?? null,
            status: variantForm.status,
            sort_order: variantForm.sort_order,
        });
        product.variants.push(data);
        variantForm.sku = '';
        variantForm.name = '';
        variantForm.price = 0;
        variantForm.compare_at_price = null;
        variantForm.stock_quantity = null;
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        variantError.value = apiError?.message ?? 'خطا در افزودن تنوع.';
    } finally {
        variantLoading.value = false;
    }
}

async function submitMedia(): Promise<void> {
    if (!isEdit.value || !mediaFile.value) return;
    mediaError.value = null;
    mediaLoading.value = true;
    try {
        const data = await uploadMedia(product.id, mediaFile.value, mediaVisibility.value);
        product.media.push(data);
        mediaFile.value = null;
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        mediaError.value = apiError?.message ?? 'خطا در آپلود رسانه.';
    } finally {
        mediaLoading.value = false;
    }
}

async function removeMedia(mediaId: number | string): Promise<void> {
    if (!isEdit.value) return;
    mediaError.value = null;
    try {
        await detachMedia(product.id, mediaId);
        product.media = product.media.filter((m: MediaSummary) => m.id !== mediaId);
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        mediaError.value = apiError?.message ?? 'خطا در حذف رسانه.';
    }
}
</script>
