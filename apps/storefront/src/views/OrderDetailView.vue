<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api, isUnauthorized, serverErrorMessage } from '../http';
import type { Order } from '../types';

const route = useRoute();
const router = useRouter();
const orderId = route.params.id as string;

const order = ref<Order | null>(null);
const loading = ref(true);
const error = ref('');

async function loadOrder(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<Order>(`/orders/${orderId}`);
        order.value = response.data;
    } catch (loadError) {
        if (isUnauthorized(loadError)) {
            await router.push({ path: '/login', query: { redirect: `/orders/${orderId}` } });
            return;
        }
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

onMounted(loadOrder);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-4xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('orders.detail') }}</h1>

            <p v-if="error" class="text-red-600 text-sm mb-4">{{ t(error) }}</p>

            <div v-if="loading" class="text-gray-500">{{ t('common.loading') }}</div>

            <div v-else-if="order" class="space-y-6">
                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-500">{{ t('orders.status') }}</p>
                            <p class="font-medium">{{ order.status }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ t('checkout.subtotal') }}</p>
                            <p class="font-medium">{{ formatPrice(order.total_amount - order.shipping_fee) }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ t('checkout.shipping') }} ({{ order.shipping_method }})</p>
                            <p class="font-medium">{{ formatPrice(order.shipping_fee) }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ t('orders.total') }}</p>
                            <p class="font-medium">{{ formatPrice(order.total_amount) }}</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('checkout.shipping_address') }}</h2>
                    <div class="text-sm text-gray-700 space-y-1">
                        <p>{{ order.shipping_address.line1 }}</p>
                        <p v-if="order.shipping_address.line2">{{ order.shipping_address.line2 }}</p>
                        <p>{{ order.shipping_address.city }}, {{ order.shipping_address.postal_code }}</p>
                        <p>{{ order.shipping_address.country }}</p>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('orders.items') }}</h2>
                    <div class="divide-y divide-gray-100">
                        <div v-for="item in order.items" :key="item.id" class="py-3 flex items-center justify-between">
                            <div>
                                <p class="font-medium">{{ item.name }}</p>
                                <p class="text-sm text-gray-500">{{ item.sku }} × {{ item.quantity }}</p>
                            </div>
                            <p class="font-medium">{{ formatPrice(item.total_amount) }}</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-6">
                    <h2 class="text-lg font-bold mb-4">{{ t('orders.payment') }}</h2>
                    <div v-if="order.payment" class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-500">{{ t('orders.status') }}</p>
                            <p class="font-medium">{{ order.payment.status }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ t('orders.total') }}</p>
                            <p class="font-medium">{{ formatPrice(order.payment.amount) }}</p>
                        </div>
                    </div>
                    <div v-else class="text-gray-500">
                        {{ t('orders.empty') }}
                    </div>
                </div>

                <RouterLink to="/orders" class="text-blue-600 hover:underline">
                    {{ t('orders.back') }}
                </RouterLink>
            </div>
        </div>
    </div>
</template>
