<template>
    <div class="mx-auto max-w-sm">
        <form class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="submit">
            <h2 class="mb-4 text-lg font-bold text-slate-900">رمز عبور جدید</h2>
            <ErrorAlert :error="error" @dismiss="error = null" />
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">ایمیل</label>
                <input
                    v-model="email"
                    type="email"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    autocomplete="email"
                />
                <p v-if="fieldErrors.email" class="mt-1 text-xs text-red-600">{{ fieldErrors.email }}</p>
            </div>
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">توکن</label>
                <input
                    v-model="token"
                    type="text"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                />
                <p v-if="fieldErrors.token" class="mt-1 text-xs text-red-600">{{ fieldErrors.token }}</p>
            </div>
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">رمز عبور جدید</label>
                <input
                    v-model="password"
                    type="password"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    autocomplete="new-password"
                />
                <p v-if="fieldErrors.password" class="mt-1 text-xs text-red-600">{{ fieldErrors.password }}</p>
            </div>
            <div class="mb-4">
                <label class="mb-1 block text-sm font-medium text-slate-700">تکرار رمز عبور جدید</label>
                <input
                    v-model="password_confirmation"
                    type="password"
                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none"
                    autocomplete="new-password"
                />
                <p v-if="fieldErrors.password_confirmation" class="mt-1 text-xs text-red-600">{{ fieldErrors.password_confirmation }}</p>
            </div>
            <button
                type="submit"
                :disabled="loading"
                class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
            >
                <span v-if="loading">در حال تغییر...</span>
                <span v-else>تغییر رمز عبور</span>
            </button>
            <p class="mt-3 text-center text-xs text-slate-600">
                <RouterLink to="/panel/login" class="text-slate-900 underline">
                    بازگشت به ورود
                </RouterLink>
            </p>
        </form>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';

const router = useRouter();

const email = ref('');
const token = ref('');
const password = ref('');
const password_confirmation = ref('');
const loading = ref(false);
const error = ref<string | null>(null);
const fieldErrors: Record<string, string> = {};

function clearErrors(): void {
    error.value = null;
    fieldErrors.email = '';
    fieldErrors.token = '';
    fieldErrors.password = '';
    fieldErrors.password_confirmation = '';
}

async function submit(): Promise<void> {
    clearErrors();
    loading.value = true;
    try {
        await fetch('/reset-password', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({
                email: email.value,
                token: token.value,
                password: password.value,
                password_confirmation: password_confirmation.value,
            }),
        });
        error.value = 'رمز عبور با موفقیت تغییر کرد.';
        setTimeout(() => router.push({ name: 'login' }), 1500);
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { code?: string; errors?: Array<{ field: string; code: string }> } }).apiError;
        if (apiError?.errors) {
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
