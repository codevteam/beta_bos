<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from '../i18n';
import { formatPrice } from '../format';
import { api, isUnauthorized, serverErrorMessage } from '../http';
import type { Order } from '../types';

const router = useRouter();

const orders = ref<Order[]>([]);
const loading = ref(true);
const error = ref('');

async function loadOrders(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const response = await api.get<{ orders: Order[] }>('/orders');
        orders.value = response.data.orders;
    } catch (loadError) {
        if (isUnauthorized(loadError)) {
            await router.push({ path: '/login', query: { redirect: '/orders' } });
            return;
        }
        error.value = serverErrorMessage(loadError);
    } finally {
        loading.value = false;
    }
}

function viewOrder(order: Order): void {
    router.push(`/orders/${order.id}`);
}

onMounted(loadOrders);
</script>

<template>
    <div class="py-8">
        <div class="mx-auto max-w-4xl px-4">
            <h1 class="text-3xl font-bold mb-6">{{ t('orders.title') }}</h1>

            <p v-if="error" class="text-red-600 text-sm mb-4">{{ t(error) }}</p>

            <div v-if="loading" class="text-gray-500">{{ t('common.loading') }}</div>

            <div v-else-if="orders.length === 0" class="bg-white border border-gray-200 rounded-lg p-8 text-center text-gray-500">
                {{ t('orders.empty') }}
                <RouterLink to="/products" class="inline-block mt-4 text-blue-600 hover:underline">
                    {{ t('cart.continue_shopping') }}
                </RouterLink>
            </div>

            <div v-else class="space-y-4">
                <div v-for="order in orders" :key="order.id" class="bg-white border border-gray-200 rounded-lg p-4 flex items-center justify-between cursor-pointer hover:shadow-md transition-shadow" @click="viewOrder(order)">
                    <div>
                        <p class="font-medium">Order #{{ order.id }}</p>
                        <p class="text-sm text-gray-500">{{ t('orders.status') }}: {{ order.status }}</p>
                        <p class="text-sm text-gray-500">{{ t('orders.total') }}: {{ formatPrice(order.total_amount) }}</p>
                    </div>
                    <div class="text-left">
                        <p class="text-sm text-gray-500">{{ order.created_at }}</p>
                        <p class="text-blue-600 text-sm hover:underline">{{ t('orders.view') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
