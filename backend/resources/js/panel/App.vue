<template>
    <div class="min-h-screen bg-slate-50" dir="rtl" lang="fa">
        <ErrorAlert :error="globalError" @dismiss="globalError = null" />
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-3">
                <div class="flex items-center gap-2">
                    <h1 class="text-lg font-bold text-slate-900">پنل مالک</h1>
                </div>
                <nav class="flex items-center gap-3 text-sm">
                    <RouterLink to="/dashboard" class="text-slate-600 hover:text-slate-900">
                        محصولات
                    </RouterLink>
                    <RouterLink to="/orders" class="text-slate-600 hover:text-slate-900">
                        سفارش‌ها
                    </RouterLink>
                    <template v-if="auth.isAuthenticated">
                        <button
                            type="button"
                            class="rounded-md bg-slate-900 px-3 py-1.5 text-white hover:bg-slate-800"
                            @click="handleLogout"
                        >
                            خروج
                        </button>
                    </template>
                    <template v-else>
                        <RouterLink to="/panel/register" class="text-slate-600 hover:text-slate-900">
                            ثبت‌نام
                        </RouterLink>
                        <RouterLink to="/panel/forgot-password" class="text-slate-600 hover:text-slate-900">
                            فراموشی رمز عبور
                        </RouterLink>
                    </template>
                </nav>
            </div>
        </header>
        <main class="mx-auto max-w-5xl px-4 py-6">
            <RouterView />
        </main>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { auth } from '@/stores/auth';
import ErrorAlert from '@/components/ErrorAlert.vue';

const router = useRouter();
const globalError = ref<string | null>(null);

async function handleLogout(): Promise<void> {
    await auth.logout();
    router.push({ name: 'login' });
}

window.addEventListener('unhandledrejection', (event: PromiseRejectionEvent) => {
    const apiError = event.reason?.apiError;
    if (apiError?.message) {
        globalError.value = apiError.message;
    }
});
</script>
