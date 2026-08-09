<template>
    <div class="mx-auto max-w-sm">
        <form class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="submit">
            <h2 class="mb-4 text-lg font-bold text-slate-900">ورود به پنل</h2>
            <ErrorAlert :error="error" @dismiss="error = null" />
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">ایمیل</label>
                <input
                    v-model="email"
                    type="email"
                    :class="fieldClass('email')"
                    autocomplete="email"
                />
                <p v-if="fieldErrors.email" class="mt-1 text-xs text-red-600">{{ fieldErrors.email }}</p>
            </div>
            <div class="mb-4">
                <label class="mb-1 block text-sm font-medium text-slate-700">رمز عبور</label>
                <input
                    v-model="password"
                    type="password"
                    :class="fieldClass('password')"
                    autocomplete="current-password"
                />
                <p v-if="fieldErrors.password" class="mt-1 text-xs text-red-600">{{ fieldErrors.password }}</p>
            </div>
            <button
                type="submit"
                :disabled="loading"
                class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
            >
                <span v-if="loading">در حال ورود...</span>
                <span v-else>ورود</span>
            </button>
            <p class="mt-3 text-center text-xs text-slate-600">
                <RouterLink to="/panel/forgot-password" class="text-slate-900 underline">
                    فراموشی رمز عبور
                </RouterLink>
            </p>
        </form>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useRouter, useRoute } from 'vue-router';
import { auth } from '@/stores/auth';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';

const router = useRouter();
const route = useRoute();

const email = ref('');
const password = ref('');
const loading = ref(false);
const error = ref<string | null>(null);
const fieldErrors: Record<string, string> = {};
const touched: Record<string, boolean> = {};

function fieldClass(field: string): string {
    if (!touched[field]) {
        return 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none';
    }
    if (fieldErrors[field]) {
        return 'w-full rounded-md border border-red-500 px-3 py-2 text-sm focus:border-red-700 focus:outline-none';
    }
    return 'w-full rounded-md border border-green-500 px-3 py-2 text-sm focus:border-green-700 focus:outline-none';
}

function markTouched(field: string): void {
    touched[field] = true;
}

function clearErrors(): void {
    error.value = null;
    fieldErrors.email = '';
    fieldErrors.password = '';
}

async function submit(): Promise<void> {
    clearErrors();
    markTouched('email');
    markTouched('password');
    loading.value = true;
    try {
        await auth.login(email.value, password.value);
        const redirect = String(route.query.redirect ?? '/dashboard');
        router.push(redirect);
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { code?: string; errors?: Array<{ field: string; code: string }> } }).apiError;
        if (apiError?.code === 'auth.invalid_credentials') {
            error.value = translate(apiError.code);
        } else if (apiError?.errors) {
            for (const err of apiError.errors) {
                fieldErrors[err.field] = translate(err.code, err.params);
            }
            error.value = 'لطفاً خطاهای فرم را بررسی کنید.';
        } else {
            error.value = translate(apiError?.code ?? 'server.error');
        }
    } finally {
        loading.value = false;
    }
}
</script>
