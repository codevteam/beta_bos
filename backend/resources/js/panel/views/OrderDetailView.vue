<template>
    <section class="space-y-6">
        <div class="flex items-center justify-between">
            <h2 class="text-lg font-bold text-slate-900">
                {{ translate('orders.detail') }} — #{{ order?.id ?? route.params.id }}
            </h2>
            <RouterLink to="/orders" class="text-sm text-slate-600 hover:text-slate-900">
                {{ translate('orders.back') }}
            </RouterLink>
        </div>
        <ErrorAlert :error="error" @dismiss="error = null" />

        <div v-if="loading" class="py-10 text-center text-sm text-slate-500">{{ translate('orders.loading') }}</div>

        <template v-else-if="order">
            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.customer') }}</p>
                        <p class="font-semibold text-slate-900">{{ order.customer_name }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.customer_email') }}</p>
                        <p class="font-semibold text-slate-900" dir="ltr">{{ order.customer_email }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.status') }}</p>
                        <p class="font-semibold text-slate-900">{{ statusLabel(order.status) }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.date') }}</p>
                        <p class="font-semibold text-slate-900">{{ formatDate(order.created_at) }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.total_amount') }}</p>
                        <p class="font-semibold text-slate-900">{{ formatNumber(order.total_amount) }} {{ order.currency }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-slate-500">{{ translate('orders.shipping_fee') }}</p>
                        <p class="font-semibold text-slate-900">{{ formatNumber(order.shipping_fee) }} {{ order.currency }}</p>
                    </div>
                    <div v-if="order.payment">
                        <p class="text-xs text-slate-500">{{ translate('orders.payment') }}</p>
                        <p class="font-semibold text-slate-900">{{ paymentStatusLabel(order.payment.status) }}</p>
                    </div>
                    <div v-if="order.paid_at">
                        <p class="text-xs text-slate-500">{{ translate('order.status.paid') }}</p>
                        <p class="font-semibold text-slate-900">{{ formatDate(order.paid_at) }}</p>
                    </div>
                    <div v-if="order.cancelled_at">
                        <p class="text-xs text-slate-500">{{ translate('order.status.cancelled') }}</p>
                        <p class="font-semibold text-slate-900">{{ formatDate(order.cancelled_at) }}</p>
                    </div>
                </div>
                <div v-if="order.shipping_address" class="mt-4">
                    <p class="text-xs text-slate-500">{{ translate('orders.shipping_address') }}</p>
                    <p class="text-sm text-slate-700">{{ formatAddress(order.shipping_address) }}</p>
                </div>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <h3 class="mb-4 text-base font-bold text-slate-900">{{ translate('orders.items') }}</h3>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-right text-xs text-slate-500">
                            <th class="pb-2 font-medium">{{ translate('orders.name') }}</th>
                            <th class="pb-2 font-medium">{{ translate('orders.sku') }}</th>
                            <th class="pb-2 font-medium">{{ translate('orders.price') }}</th>
                            <th class="pb-2 font-medium">{{ translate('orders.quantity') }}</th>
                            <th class="pb-2 font-medium">{{ translate('orders.line_total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in order.items" :key="item.id" class="border-b border-slate-100">
                            <td class="py-2 font-medium text-slate-900">{{ item.name }}</td>
                            <td class="py-2 text-slate-500" dir="ltr">{{ item.sku }}</td>
                            <td class="py-2 text-slate-700">{{ formatNumber(item.price) }}</td>
                            <td class="py-2 text-slate-700">{{ formatNumber(item.quantity) }}</td>
                            <td class="py-2 font-semibold text-slate-900">{{ formatNumber(item.total_amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="canCancel" class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm">
                <button
                    type="button"
                    :disabled="cancelling"
                    class="rounded-md bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                    @click="handleCancel"
                >
                    <span v-if="cancelling">{{ translate('orders.loading') }}</span>
                    <span v-else>{{ translate('orders.cancel') }}</span>
                </button>
            </div>
        </template>
    </section>
</template>

<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { useRoute, RouterLink } from 'vue-router';
import { fetchOrder, cancelOrder, type Order } from '@/api/client';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';

const route = useRoute();

const order = ref<Order | null>(null);
const loading = ref(true);
const cancelling = ref(false);
const error = ref<string | null>(null);

const canCancel = computed(() => order.value?.status === 'pending_payment');

function statusLabel(status: string): string {
    return translate(`order.status.${status}`);
}

function paymentStatusLabel(status: string): string {
    return translate(`payment.status.${status}`);
}

function formatNumber(value: number): string {
    return new Intl.NumberFormat('fa-IR').format(value);
}

function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat('fa-IR').format(new Date(value));
}

function formatAddress(address: Record<string, unknown>): string {
    const parts = [address.line1, address.city, address.postal_code, address.country].filter(Boolean);
    return parts.join('، ');
}

onMounted(async () => {
    try {
        order.value = await fetchOrder(route.params.id as string | number);
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        error.value = apiError?.message ?? translate('orders.error.load_detail');
    } finally {
        loading.value = false;
    }
});

async function handleCancel(): Promise<void> {
    if (!order.value || !window.confirm(translate('orders.cancel_confirm'))) return;
    cancelling.value = true;
    error.value = null;
    try {
        order.value = await cancelOrder(order.value.id);
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { message?: string } }).apiError;
        error.value = apiError?.message ?? translate('orders.error.cancel');
    } finally {
        cancelling.value = false;
    }
}
</script>
