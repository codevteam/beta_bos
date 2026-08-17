<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter, RouteRecordRaw } from 'vue-router';
import { t } from './i18n';
import { api, isUnauthorized, getStoredApiKey, getStoredTenantSlug, setStoredTenantSlug, clearAppAuth } from './http';
import type { StoreInfo } from './types';

const route = useRoute();
const router = useRouter();

const menuOpen = ref(false);
const isAuthenticated = ref(false);
const checkingAuth = ref(true);
const storeInfo = ref<StoreInfo | null>(null);

const MENU_ITEMS: Array<{ path: string; labelKey: string; auth: boolean }> = [
    { path: '/', labelKey: 'nav.home', auth: false },
    { path: '/products', labelKey: 'nav.products', auth: false },
    { path: '/categories', labelKey: 'nav.categories', auth: false },
    { path: '/cart', labelKey: 'nav.cart', auth: false },
];

const visibleMenuItems = computed(() => {
    if (checkingAuth.value) {
        return [];
    }
    return MENU_ITEMS;
});

function hasBootstrap(): boolean {
    return getStoredApiKey() !== null;
}

async function checkStoreInfo(): Promise<StoreInfo> {
    const response = await api.get('/store/info');
    return response.data as StoreInfo;
}

async function ensureSession(): Promise<boolean> {
    try {
        await api.get('/me');
        return true;
    } catch {
        return false;
    }
}

async function bootstrap(): Promise<void> {
    checkingAuth.value = true;
    isAuthenticated.value = false;
    storeInfo.value = null;

    try {
        if (!hasBootstrap()) {
            return;
        }

        storeInfo.value = await checkStoreInfo();
        const slug = storeInfo.value.slug;
        if (slug) {
            setStoredTenantSlug(slug);
        }
    } catch {
        storeInfo.value = null;
        await clearAppAuth();
    } finally {
        checkingAuth.value = false;
    }
}

async function logout(): Promise<void> {
    try {
        await storefrontLogout();
    } catch {
        // Ignore logout errors
    } finally {
        isAuthenticated.value = false;
        storeInfo.value = null;
        await clearAppAuth();
        await router.push('/');
    }
}

onMounted(async () => {
    document.title = t('app.title');
    await bootstrap();
});

watch(
    () => route.fullPath,
    async () => {
        if (hasBootstrap() && storeInfo.value === null) {
            try {
                storeInfo.value = await checkStoreInfo();
            } catch {
                // handled in bootstrap
            }
        }
    }
);

router.beforeEach(async (to) => {
    const expectedHost = (import.meta.env.VITE_APP_HOST || 'beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
    const actualHost = typeof window !== 'undefined' ? window.location.hostname : '';
    if (actualHost && actualHost !== expectedHost && !actualHost.endsWith('.' + expectedHost)) {
        return { path: '/', query: { error: 'invalid_host' } };
    }

    const requiresAuth = to.matched.some((record) => (record.meta as Record<string, unknown>).requiresAuth);
    const isSetup = to.path === '/setup';
    const isLogin = to.path === '/login';

    // 1. Setup gating
    if (!hasBootstrap() && !isSetup) {
        return { path: '/setup' };
    }

    // 2. Setup redirect
    if (isSetup && hasBootstrap()) {
        return '/';
    }

    // 3. Session gating
    if (requiresAuth) {
        const authed = await ensureSession();
        if (!authed) {
            return { path: '/login', query: { redirect: to.fullPath } };
        }
        isAuthenticated.value = true;
    }

    // 4. Login redirect
    if (isLogin) {
        const authed = await ensureSession();
        if (authed) {
            return '/';
        }
    }

    return true;
});
</script>

<template>
    <div class="min-h-screen bg-white flex flex-col">
        <header class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/" class="text-xl font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>

                <nav v-if="checkingAuth" class="hidden md:flex items-center gap-6 text-sm">
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                </nav>

                <nav v-else class="hidden md:flex items-center gap-6 text-sm">
                    <template v-for="item in visibleMenuItems" :key="item.path">
                        <RouterLink
                            :to="item.path"
                            class="text-gray-700 hover:text-gray-900"
                            active-class="text-gray-900 font-medium"
                        >
                            {{ t(item.labelKey) }}
                        </RouterLink>
                    </template>
                    <template v-if="isAuthenticated">
                        <button
                            type="button"
                            class="text-gray-500 hover:text-gray-700"
                            @click="logout"
                        >
                            {{ t('auth.logout') }}
                        </button>
                    </template>
                </nav>

                <button
                    type="button"
                    class="md:hidden text-gray-500"
                    aria-label="menu"
                    @click="menuOpen = !menuOpen"
                >
                    ☰
                </button>
            </div>

            <nav v-if="menuOpen" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm">
                <template v-if="checkingAuth">
                    <div class="h-4 w-20 bg-gray-200 rounded animate-pulse"></div>
                </template>
                <template v-else>
                    <template v-for="item in visibleMenuItems" :key="item.path">
                        <RouterLink
                            :to="item.path"
                            class="text-gray-700"
                            active-class="text-gray-900 font-medium"
                            @click="menuOpen = false"
                        >
                            {{ t(item.labelKey) }}
                        </RouterLink>
                    </template>
                    <template v-if="isAuthenticated">
                        <button type="button" class="text-left text-gray-500" @click="logout">
                            {{ t('auth.logout') }}
                        </button>
                    </template>
                </template>
            </nav>
        </header>

        <main class="flex-1">
            <RouterView />
        </main>

        <footer class="bg-gray-50 border-t border-gray-200 py-6 mt-auto">
            <div class="mx-auto max-w-7xl px-4 text-center text-sm text-gray-500">
                {{ t('footer.rights') }}
            </div>
        </footer>
    </div>
</template>
