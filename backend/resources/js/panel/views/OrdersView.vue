<template>
    <section>
        <div class="mb-4">
            <h2 class="text-lg font-bold text-slate-900">{{ translate('orders.title') }}</h2>
        </div>
        <ErrorAlert :error="error" @dismiss="error = null" />

        <div v-if="loading" class="py-10 text-center text-sm text-slate-500">{{ translate('orders.loading') }}</div>
        <div
            v-else-if="orders.length === 0"
            class="rounded-lg border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500"
        >
            {{ translate('orders.empty') }}
        </div>
        <ul v-else class="space-y-3">
            <li
                v-for="order in orders"
                :key="order.id"
                class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-4"
            >
                <div>
                    <p class="font-semibold text-slate-900">#{{ order.id }} — {{ order.customer_name }}</p>
                    <p class="text-xs text-slate-500">
                        {{ statusLabel(order.status) }} · {{ formatNumber(order.total_amount) }} {{ order.currency }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span v-if="order.payment" class="text-xs text-slate-500">{{ paymentStatusLabel(order.payment.status) }}</span>
                    <RouterLink
                        :to="`/orders/${order.id}`"
                        class="rounded-md border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                    >
                        {{ translate('orders.view') }}
                    </RouterLink>
                </div>
            </li>
        </ul>
    </section>
</template>

<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { RouterLink } from 'vue-router';
import { fetchOrders, type Order } from '@/api/client';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';

const orders = ref<Order[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);

function statusLabel(status: string): string {
    return translate(`order.status.${status}`);
}

function paymentStatusLabel(status: string): string {
    return translate(`payment.status.${status}`);
}

function formatNumber(value: number): string {
    return new Intl.NumberFormat('fa-IR').format(value);
}

onMounted(async () => {
    try {
        orders.value = await fetchOrders();
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        error.value = apiError?.message ?? translate('orders.error.load');
    } finally {
        loading.value = false;
    }
});
</script>
