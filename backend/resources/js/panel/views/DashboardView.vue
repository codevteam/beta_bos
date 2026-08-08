<template>
    <section>
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900">محصولات</h2>
            <RouterLink
                to="/products/create"
                class="rounded-md bg-slate-900 px-3 py-1.5 text-sm font-semibold text-white hover:bg-slate-800"
            >
                محصول جدید
            </RouterLink>
        </div>
        <ErrorAlert :error="error" @dismiss="error = null" />

        <div v-if="loading" class="py-10 text-center text-sm text-slate-500">در حال بارگذاری...</div>
        <div v-else-if="products.length === 0" class="rounded-lg border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500">
            محصولی ثبت نشده است. اولین محصول را ایجاد کنید.
        </div>
        <ul v-else class="space-y-3">
            <li
                v-for="product in products"
                :key="product.id"
                class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-4"
            >
                <div>
                    <p class="font-semibold text-slate-900">{{ product.name }}</p>
                    <p class="text-xs text-slate-500">وضعیت: {{ statusLabel(product.status) }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <RouterLink
                        :to="`/products/${product.id}`"
                        class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        ویرایش
                    </RouterLink>
                    <RouterLink
                        :to="`/products/${product.id}/media`"
                        class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        رسانه
                    </RouterLink>
                </div>
            </li>
        </ul>
    </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import { fetchProducts } from '@/api/client';
import ErrorAlert from '@/components/ErrorAlert.vue';
import type { ProductSummary } from '@/api/client';

const products = ref<ProductSummary[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);

function statusLabel(status: string): string {
    return status === 'active' ? 'فعال' : status === 'draft' ? 'پیش‌نویس' : status;
}

onMounted(async () => {
    try {
        products.value = await fetchProducts();
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        error.value = apiError?.message ?? 'خطا در بارگذاری محصولات.';
    } finally {
        loading.value = false;
    }
});
</script>
