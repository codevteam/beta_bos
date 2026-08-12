<script setup lang="ts">
import { onMounted, ref, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api, serverErrorMessage } from '../http';
import type { Product, ProductVariant } from '../types';

const route = useRoute();
const router = useRouter();
const slug = route.params.slug as string;

const product = ref<Product | null>(null);
const loading = ref(true);
const error = ref('');
const selectedVariant = ref<ProductVariant | null>(null);
const addingToCart = ref(false);
const cartMessage = ref('');

async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<Product>(`/public/products/${slug}`);
        product.value = response.data;
        if (response.data.variants.length > 0) {
            selectedVariant.value = response.data.variants.find(v => v.status === 'active') || response.data.variants[0];
        }
    } catch (loadError) {
        error.value = t('common.not_found');
    } finally {
        loading.value = false;
    }
}

const priceDisplay = computed(() => {
    if (!selectedVariant.value) return '—';
    return formatPrice(selectedVariant.value.price);
});

const comparePriceDisplay = computed(() => {
    if (!selectedVariant.value || !selectedVariant.value.compare_at_price) return null;
    return formatPrice(selectedVariant.value.compare_at_price);
});

async function addToCart(): Promise<void> {
    if (!selectedVariant.value) return;
    addingToCart.value = true;
    cartMessage.value = '';
    try {
        await api.post('/cart/items', {
            variant_id: selectedVariant.value.id,
            quantity: 1,
        });
        cartMessage.value = t('cart.added');
    } catch (addError) {
        cartMessage.value = serverErrorMessage(addError);
    } finally {
        addingToCart.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4">
            <p v-if="error" class="text-red-600 text-center py-8">{{ error }}</p>

            <div v-else-if="loading" class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="aspect-square bg-gray-100 rounded-lg animate-pulse" />
                <div class="space-y-4">
                    <div class="h-8 bg-gray-100 rounded w-3/4 animate-pulse" />
                    <div class="h-10 bg-gray-100 rounded w-1/2 animate-pulse" />
                    <div class="h-6 bg-gray-100 rounded w-full animate-pulse" />
                    <div class="h-6 bg-gray-100 rounded w-full animate-pulse" />
                </div>
            </div>

            <article v-else-if="product" class="grid grid-cols-1 md:grid-cols-2 gap-8">
                <div class="space-y-4">
                    <div class="aspect-square bg-gray-100 rounded-lg overflow-hidden">
                        <img
                            v-if="product.media.length > 0"
                            :src="product.media[0].preview_url"
                            :alt="product.name"
                            class="w-full h-full object-cover"
                        />
                        <div v-else class="w-full h-full flex items-center justify-center text-gray-400">
                            📷
                        </div>
                    </div>
                    <div v-if="product.media.length > 1" class="flex gap-2 overflow-x-auto">
                        <button
                            v-for="(media, index) in product.media"
                            :key="media.id"
                            :class="['w-20 h-20 flex-shrink-0 rounded-lg overflow-hidden border-2 transition-colors', index === 0 ? 'border-blue-500' : 'border-transparent hover:border-gray-300']"
                        >
                            <img :src="media.preview_url" :alt="media.original_name" class="w-full h-full object-cover" />
                        </button>
                    </div>
                </div>

                <div>
                    <h1 class="text-3xl font-bold text-gray-900 mb-2">{{ product.name }}</h1>

                    <div class="flex items-center gap-4 mb-4">
                        <span class="text-2xl font-bold text-green-600">{{ priceDisplay }}</span>
                        <span v-if="comparePriceDisplay" class="text-gray-400 line-through text-lg">
                            {{ comparePriceDisplay }}
                        </span>
                    </div>

                    <div v-if="product.description" class="prose prose-gray mb-6">
                        <h3 class="font-semibold mb-2">{{ t('product.detail.description') }}</h3>
                        <p class="text-gray-600 whitespace-pre-wrap">{{ product.description }}</p>
                    </div>

                    <div v-if="product.variants.length > 1" class="mb-6">
                        <h3 class="font-semibold mb-3">{{ t('product.detail.variants') }}</h3>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="variant in product.variants"
                                :key="variant.id"
                                :class="['px-4 py-2 rounded-lg border text-sm font-medium transition-colors', selectedVariant?.id === variant.id ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-gray-300 hover:border-gray-400']"
                                @click="selectedVariant = variant"
                                :disabled="variant.status !== 'active'"
                            >
                                {{ variant.name || t('product.detail.sku') + ': ' + variant.sku }}
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center gap-4 mb-6">
                        <div class="flex items-center gap-2">
                            <label class="text-sm font-medium text-gray-700">{{ t('product.detail.stock') }}:</label>
                            <span class="text-sm" :class="selectedVariant?.stock_quantity && selectedVariant.stock_quantity > 0 ? 'text-green-600' : 'text-red-600'">
                                {{ selectedVariant?.stock_quantity && selectedVariant.stock_quantity > 0 ? t('status.in_stock') : t('status.out_of_stock') }}
                            </span>
                        </div>
                    </div>

                    <button
                        type="button"
                        class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium rounded-lg px-6 py-3 disabled:opacity-50"
                        :disabled="!selectedVariant || selectedVariant.status !== 'active' || !selectedVariant.stock_quantity || selectedVariant.stock_quantity <= 0 || addingToCart"
                        @click="addToCart"
                    >
                        {{ addingToCart ? t('common.loading') : t('product.detail.add_to_cart') }}
                    </button>

                    <p v-if="cartMessage" class="mt-2 text-sm" :class="cartMessage === t('cart.added') ? 'text-green-600' : 'text-red-600'">
                        {{ cartMessage }}
                    </p>

                    <div v-if="selectedVariant" class="mt-6 text-sm text-gray-500">
                        <p>{{ t('product.detail.sku') }}: {{ selectedVariant.sku }}</p>
                        <p v-if="selectedVariant.name">{{ t('product.detail.variants') }}: {{ selectedVariant.name }}</p>
                    </div>
                </div>
            </article>
        </div>
    </div>
</template>