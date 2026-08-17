<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { t } from './i18n';
import { api, isUnauthorized } from './http';

const router = useRouter();
const loggingOut = ref(false);
const isAuthenticated = ref(false);
const checkingAuth = ref(true);
const currentUser = ref<{ id: number; name: string; email: string; mobile?: string | null; is_platform_admin: boolean } | null>(null);

async function bootstrap(): Promise<void> {
    checkingAuth.value = true;
    isAuthenticated.value = false;
    currentUser.value = null;

    try {
        const response = await api.get('/me');
        isAuthenticated.value = true;
        currentUser.value = response.data;
    } catch {
        isAuthenticated.value = false;
        currentUser.value = null;
    } finally {
        checkingAuth.value = false;
    }
}

async function logout(): Promise<void> {
    loggingOut.value = true;
    try {
        await api.post('/platform/auth/logout');
    } finally {
        loggingOut.value = false;
        isAuthenticated.value = false;
        currentUser.value = null;
        await router.push('/login');
    }
}

onMounted(() => {
    document.title = t('app.title');
    bootstrap();
});
</script>

<template>
    <div class="min-h-screen bg-gray-50">
        <header class="bg-white border-b border-gray-200">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/tenants" class="text-lg font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>

                <nav v-if="checkingAuth" class="flex items-center gap-6 text-sm">
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                </nav>

                <nav v-else-if="isAuthenticated" class="flex items-center gap-6 text-sm">
                    <RouterLink to="/tenants" class="text-gray-700 hover:text-gray-900">
                        {{ t('tenants.title') }}
                    </RouterLink>
                    <button
                        type="button"
                        class="text-gray-500 hover:text-gray-700"
                        :disabled="loggingOut"
                        @click="logout"
                    >
                        {{ t('auth.logout') }}
                    </button>
                </nav>
            </div>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6">
            <RouterView />
        </main>
    </div>
</template>
