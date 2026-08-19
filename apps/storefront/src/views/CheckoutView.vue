<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api, isUnauthorized, serverErrorMessage } from '../http';
import type { Cart, CheckoutPayload, Order } from '../types';

const router = useRouter();

const cart = ref<Cart | null>(null);
const loading = ref(true);
const submitting = ref(false);
const error = ref('');
const successOrder = ref<Order | null>(null);
const shippingFee = ref(20000); // Default flat rate from config

const form = ref<CheckoutPayload>({
    customer_name: '',
    customer_email: '',
    shipping_address: {
        line1: '',
        line2: '',
        city: '',
        postal_code: '',
        country: 'IR',
    },
    notes: '',
});

async function loadCart(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ cart: Cart }>('/cart');
        cart.value = response.data.cart;
        if (cart.value.items.length === 0) {
            router.push('/cart');
        }
    } catch (loadError) {
        if (isUnauthorized(loadError)) {
            await router.push({ path: '/login', query: { redirect: '/checkout' } });
            return;
        }
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

async function submitOrder(): Promise<void> {
    if (!cart.value || cart.value.items.length === 0) {
        return;
    }

    submitting.value = true;
    error.value = '';
    try {
        const response = await api.post<{ order: Order }>('/checkout', {
            ...form.value,
            customer_email: form.value.customer_email,
        }, {
            headers: {
                'Idempotency-Key': 'checkout-' + Date.now() + '-' + Math.random().toString(36).slice(2, 8),
            },
        });
        successOrder.value = response.data.order;
    } catch (submitError) {
        if (isUnauthorized(submitError)) {
            await router.push({ path: '/login', query: { redirect: '/checkout' } });
            return;
        }
        error.value = serverErrorMessage(submitError);
    } finally {
        submitting.value = false;
    }
}

onMounted(loadCart);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-4xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('checkout.title') }}</h1>

            <p v-if="error" class="text-red-600 text-sm mb-4">{{ t(error) }}</p>

            <div v-if="loading" class="text-gray-500">{{ t('common.loading') }}</div>

            <div v-else-if="successOrder" class="bg-white border border-gray-200 rounded-lg p-8">
                <p class="text-green-600 text-lg font-medium mb-4">{{ t('checkout.success') }}</p>
                <div class="space-y-2 mb-6">
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">{{ t('orders.detail') }}</span>
                        <span class="font-medium">#{{ successOrder.id }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">{{ t('orders.status') }}</span>
                        <span class="font-medium">{{ successOrder.status }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">{{ t('orders.payment') }}</span>
                        <span class="font-medium">{{ successOrder.payment?.status ?? t('common.loading') }}</span>
                    </div>
                    <div class="flex justify-between text-sm">
                        <span class="text-gray-600">{{ t('checkout.shipping') }}</span>
                        <span>{{ formatPrice(successOrder.shipping_fee) }}</span>
                    </div>
                    <div class="flex justify-between text-lg font-bold mt-2 pt-2 border-t border-gray-200">
                        <span>{{ t('checkout.total') }}</span>
                        <span>{{ formatPrice(successOrder.total_amount) }}</span>
                    </div>
                </div>
                <RouterLink to="/orders" class="text-blue-600 hover:underline">
                    {{ t('orders.title') }}
                </RouterLink>
            </div>

            <div v-else-if="cart" class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('checkout.customer_name') }}</h2>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.customer_name') }}</label>
                            <input v-model="form.customer_name" type="text" class="w-full border border-gray-300 rounded px-3 py-2" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.customer_email') }}</label>
                            <input v-model="form.customer_email" type="email" class="w-full border border-gray-300 rounded px-3 py-2" />
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('checkout.shipping_address') }}</h2>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.line1') }}</label>
                            <input v-model="form.shipping_address.line1" type="text" class="w-full border border-gray-300 rounded px-3 py-2" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.line2') }}</label>
                            <input v-model="form.shipping_address.line2" type="text" class="w-full border border-gray-300 rounded px-3 py-2" />
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.city') }}</label>
                                <input v-model="form.shipping_address.city" type="text" class="w-full border border-gray-300 rounded px-3 py-2" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.postal_code') }}</label>
                                <input v-model="form.shipping_address.postal_code" type="text" class="w-full border border-gray-300 rounded px-3 py-2" />
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.country') }}</label>
                            <input v-model="form.shipping_address.country" type="text" maxlength="2" class="w-full border border-gray-300 rounded px-3 py-2" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">{{ t('checkout.notes') }}</label>
                            <textarea v-model="form.notes" rows="3" class="w-full border border-gray-300 rounded px-3 py-2"></textarea>
                        </div>
                    </div>
                </div>

                <div class="md:col-span-2 bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('cart.title') }}</h2>
                    <div class="divide-y divide-gray-100">
                        <div v-for="item in cart.items" :key="item.id" class="py-3 flex items-center justify-between">
                            <div>
                                <p class="font-medium">{{ item.name }}</p>
                                <p class="text-sm text-gray-500">{{ item.sku }} × {{ item.quantity }}</p>
                            </div>
                            <p class="font-medium">{{ formatPrice(item.total_amount) }}</p>
                        </div>
                    </div>
                    <div class="mt-4 pt-4 border-t border-gray-200">
                        <div class="flex justify-between text-sm text-gray-600 mb-2">
                            <span>{{ t('checkout.subtotal') }}</span>
                            <span>{{ formatPrice(cart.total_amount) }}</span>
                        </div>
                        <div class="flex justify-between text-sm text-gray-600 mb-2">
                            <span>{{ t('checkout.shipping') }}</span>
                            <span>{{ formatPrice(shippingFee) }}</span>
                        </div>
                        <div class="flex justify-between text-xl font-bold mt-2 pt-2 border-t border-gray-200">
                            <span>{{ t('checkout.total') }}</span>
                            <span>{{ formatPrice(cart.total_amount + shippingFee) }}</span>
                        </div>
                        <button
                            type="button"
                            :disabled="submitting"
                            @click="submitOrder"
                            class="w-full mt-4 px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded disabled:opacity-50"
                        >
                            {{ submitting ? t('common.loading') : t('checkout.place_order') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
