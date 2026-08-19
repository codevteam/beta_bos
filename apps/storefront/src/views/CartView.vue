<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api, isUnauthorized, serverErrorMessage } from '../http';
import type { Cart, CartItem } from '../types';

const router = useRouter();

const cart = ref<Cart | null>(null);
const loading = ref(true);
const error = ref('');
const removing = ref<Set<number>>(new Set());
const updating = ref<Set<number>>(new Set());

async function loadCart(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ cart: Cart }>('/cart');
        cart.value = response.data.cart;
    } catch (loadError) {
        if (isUnauthorized(loadError)) {
            await router.push({ path: '/login', query: { redirect: '/cart' } });
            return;
        }
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

async function updateQuantity(item: CartItem, quantity: number): Promise<void> {
    if (quantity < 0) return;
    updating.value.add(item.id);
    try {
        await api.patch(`/cart/items/${item.id}`, { quantity });
        await loadCart();
    } catch (updateError) {
        if (isUnauthorized(updateError)) {
            await router.push({ path: '/login', query: { redirect: '/cart' } });
            return;
        }
        error.value = serverErrorMessage(updateError);
    } finally {
        updating.value.delete(item.id);
    }
}

async function removeItem(item: CartItem): Promise<void> {
    removing.value.add(item.id);
    try {
        await api.delete(`/cart/items/${item.id}`);
        await loadCart();
    } catch (removeError) {
        if (isUnauthorized(removeError)) {
            await router.push({ path: '/login', query: { redirect: '/cart' } });
            return;
        }
        error.value = serverErrorMessage(removeError);
    } finally {
        removing.value.delete(item.id);
    }
}

async function clearCart(): Promise<void> {
    try {
        await api.delete('/cart');
        await loadCart();
    } catch (clearError) {
        if (isUnauthorized(clearError)) {
            await router.push({ path: '/login', query: { redirect: '/cart' } });
            return;
        }
        error.value = serverErrorMessage(clearError);
    }
}

function checkout(): void {
    router.push('/checkout');
}

onMounted(loadCart);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-4xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('cart.title') }}</h1>

            <p v-if="error" class="text-red-600 text-sm mb-4">{{ t(error) }}</p>

            <div v-if="loading" class="text-gray-500">{{ t('common.loading') }}</div>

            <div v-else-if="!cart || cart.items.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500">
                {{ t('cart.empty') }}
                <RouterLink to="/products" class="inline-block mt-4 text-blue-600 hover:underline">
                    {{ t('cart.continue_shopping') }}
                </RouterLink>
            </div>

            <div v-else class="bg-white border border-gray-200 rounded-lg overflow-hidden">
                <div class="divide-y divide-gray-100">
                    <div v-for="item in cart.items" :key="item.id" class="p-4 flex items-center gap-4">
                        <div class="flex-1">
                            <p class="font-medium text-gray-900">{{ item.name }}</p>
                            <p class="text-sm text-gray-500">{{ item.sku }}</p>
                            <p class="text-sm text-gray-500">{{ formatPrice(item.price) }} × {{ item.quantity }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                :disabled="updating.has(item.id) || item.quantity <= 1"
                                @click="updateQuantity(item, item.quantity - 1)"
                                class="w-8 h-8 flex items-center justify-center border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50"
                            >
                                -
                            </button>
                            <span class="w-8 text-center">{{ item.quantity }}</span>
                            <button
                                type="button"
                                :disabled="updating.has(item.id)"
                                @click="updateQuantity(item, item.quantity + 1)"
                                class="w-8 h-8 flex items-center justify-center border border-gray-300 rounded hover:bg-gray-50 disabled:opacity-50"
                            >
                                +
                            </button>
                        </div>
                        <div class="w-24 text-left font-medium">
                            {{ formatPrice(item.total_amount) }}
                        </div>
                        <button
                            type="button"
                            :disabled="removing.has(item.id)"
                            @click="removeItem(item)"
                            class="text-sm text-red-600 hover:underline disabled:opacity-50"
                        >
                            {{ t('product.form.remove_media') }}
                        </button>
                    </div>
                </div>

                <div class="p-4 bg-gray-50 flex items-center justify-between">
                    <div>
                        <p class="text-sm text-gray-500">{{ t('cart.items_count', { count: cart.items_count }) }}</p>
                        <p class="text-xl font-bold text-gray-900">{{ t('cart.total') }} {{ formatPrice(cart.total_amount) }}</p>
                    </div>
                    <div class="flex gap-3">
                        <button
                            type="button"
                            @click="clearCart"
                            class="px-4 py-2 border border-gray-300 rounded hover:bg-gray-100"
                        >
                            {{ t('cart.cleared') }}
                        </button>
                        <button
                            type="button"
                            @click="checkout"
                            class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded"
                        >
                            {{ t('cart.checkout') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
