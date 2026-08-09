<template>
    <div class="mx-auto max-w-sm">
        <form class="rounded-xl border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="submit">
            <h2 class="mb-4 text-lg font-bold text-slate-900">ثبت‌نام فروشگاه</h2>
            <ErrorAlert :error="error" @dismiss="error = null" />
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">نام فروشگاه</label>
                <input
                    v-model="storeName"
                    type="text"
                    :class="fieldClass('store_name')"
                    autocomplete="organization"
                />
                <p v-if="fieldErrors.store_name" class="mt-1 text-xs text-red-600">{{ fieldErrors.store_name }}</p>
            </div>
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">نام مدیر</label>
                <input
                    v-model="managerFirstName"
                    type="text"
                    :class="fieldClass('manager_first_name')"
                    autocomplete="given-name"
                />
                <p v-if="fieldErrors.manager_first_name" class="mt-1 text-xs text-red-600">{{ fieldErrors.manager_first_name }}</p>
            </div>
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">نام خانوادگی مدیر</label>
                <input
                    v-model="managerLastName"
                    type="text"
                    :class="fieldClass('manager_last_name')"
                    autocomplete="family-name"
                />
                <p v-if="fieldErrors.manager_last_name" class="mt-1 text-xs text-red-600">{{ fieldErrors.manager_last_name }}</p>
            </div>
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
            <div class="mb-3">
                <label class="mb-1 block text-sm font-medium text-slate-700">رمز عبور</label>
                <input
                    v-model="password"
                    type="password"
                    :class="fieldClass('password')"
                    autocomplete="new-password"
                    @focus="showPasswordRules = true"
                    @blur="showPasswordRules = false"
                />
                <div
                    v-if="showPasswordRules"
                    class="z-10 mt-1 rounded-md border border-slate-200 bg-white p-3 shadow-sm"
                >
                    <ul class="space-y-1 text-xs">
                        <li :class="passwordRules.minLength ? 'text-green-700' : 'text-red-600'">حداقل ۸ کاراکتر</li>
                        <li :class="passwordRules.uppercase ? 'text-green-700' : 'text-red-600'">حداقل یک حرف بزرگ</li>
                        <li :class="passwordRules.lowercase ? 'text-green-700' : 'text-red-600'">حداقل یک حرف کوچک</li>
                        <li :class="passwordRules.number ? 'text-green-700' : 'text-red-600'">حداقل یک عدد</li>
                        <li :class="passwordRules.special ? 'text-green-700' : 'text-red-600'">حداقل یک کارکتر خاص</li>
                    </ul>
                </div>
                <p v-if="fieldErrors.password" class="mt-1 text-xs text-red-600">{{ fieldErrors.password }}</p>
            </div>
            <div class="mb-4">
                <label class="mb-1 block text-sm font-medium text-slate-700">تکرار رمز عبور</label>
                <input
                    v-model="password_confirmation"
                    type="password"
                    :class="fieldClass('password_confirmation')"
                    autocomplete="new-password"
                />
                <p v-if="fieldErrors.password_confirmation" class="mt-1 text-xs text-red-600">{{ fieldErrors.password_confirmation }}</p>
            </div>
            <button
                type="submit"
                :disabled="loading || !isFormValid"
                class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
            >
                <span v-if="loading">در حال ثبت‌نام...</span>
                <span v-else>ثبت‌نام فروشگاه</span>
            </button>
            <p class="mt-3 text-center text-xs text-slate-600">
                حساب دارید؟
                <RouterLink to="/panel/login" class="text-slate-900 underline">
                    وارد شوید
                </RouterLink>
            </p>
        </form>
    </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue';
import { useRouter } from 'vue-router';
import { register as apiRegister } from '@/api/client';
import { translate } from '@/i18n/fa';
import ErrorAlert from '@/components/ErrorAlert.vue';

const router = useRouter();

const storeName = ref('');
const managerFirstName = ref('');
const managerLastName = ref('');
const email = ref('');
const password = ref('');
const password_confirmation = ref('');
const loading = ref(false);
const showPasswordRules = ref(false);
const error = ref<string | null>(null);
const fieldErrors: Record<string, string> = {};
const touched: Record<string, boolean> = {};

const passwordRules = computed(() => ({
    minLength: password.value.length >= 8,
    uppercase: /[A-Z]/.test(password.value),
    lowercase: /[a-z]/.test(password.value),
    number: /[0-9]/.test(password.value),
    special: /[^A-Za-z0-9]/.test(password.value),
}));

const isFormValid = computed(() => {
    return (
        storeName.value.trim().length > 0 &&
        managerFirstName.value.trim().length > 0 &&
        managerLastName.value.trim().length > 0 &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value) &&
        passwordRules.value.minLength &&
        passwordRules.value.uppercase &&
        passwordRules.value.lowercase &&
        passwordRules.value.number &&
        passwordRules.value.special &&
        password.value === password_confirmation.value
    );
});

function fieldClass(field: string): string {
    if (!touched[field]) {
        return 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none';
    }
    if (fieldErrors[field]) {
        return 'w-full rounded-md border border-red-500 px-3 py-2 text-sm focus:border-red-700 focus:outline-none';
    }
    if (field === 'password' && password.value) {
        const rules = passwordRules.value;
        if (rules.minLength && rules.uppercase && rules.lowercase && rules.number && rules.special) {
            return 'w-full rounded-md border border-green-500 px-3 py-2 text-sm focus:border-green-700 focus:outline-none';
        }
    }
    if (field === 'email' && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value)) {
        return 'w-full rounded-md border border-green-500 px-3 py-2 text-sm focus:border-green-700 focus:outline-none';
    }
    if (field === 'password_confirmation' && password.value && password.value === password_confirmation.value) {
        return 'w-full rounded-md border border-green-500 px-3 py-2 text-sm focus:border-green-700 focus:outline-none';
    }
    return 'w-full rounded-md border border-red-500 px-3 py-2 text-sm focus:border-red-700 focus:outline-none';
}

function markTouched(field: string): void {
    touched[field] = true;
}

function clearErrors(): void {
    error.value = null;
    fieldErrors.store_name = '';
    fieldErrors.manager_first_name = '';
    fieldErrors.manager_last_name = '';
    fieldErrors.email = '';
    fieldErrors.password = '';
    fieldErrors.password_confirmation = '';
}

async function submit(): Promise<void> {
    clearErrors();
    ['store_name', 'manager_first_name', 'manager_last_name', 'email', 'password', 'password_confirmation'].forEach(markTouched);
    loading.value = true;
    try {
        await apiRegister(storeName.value, managerFirstName.value, managerLastName.value, email.value, password.value);
        router.push({ name: 'dashboard' });
    } catch (e: unknown) {
        const apiError = (e as { apiError?: { code?: string; errors?: Array<{ field: string; code: string; params?: Record<string, unknown> }> } }).apiError;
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
