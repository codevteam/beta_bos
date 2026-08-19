<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter, RouteRecordRaw } from 'vue-router';
import { t } from './i18n';
import { webAuth, api, getStoredApiKey, getStoredTenantSlug, setStoredTenantSlug, clearAppAuth } from './http';
import type { StoreInfo, User } from './types';

const route = useRoute();
const router = useRouter();

const menuOpen = ref(false);
const loggingOut = ref(false);
const isAuthenticated = ref(false);
const checkingAuth = ref(true);
const storeInfo = ref<StoreInfo | null>(null);
const currentUser = ref<User | null>(null);

const MENU_ITEMS: Array<{ path: string; labelKey: string; auth: boolean; exact?: boolean }> = [
    { path: '/home', labelKey: 'nav.home', auth: false, exact: true },
    { path: '/login', labelKey: 'nav.login', auth: false },
    { path: '/register', labelKey: 'nav.register', auth: false },
    { path: '/products', labelKey: 'product.list.title', auth: true },
    { path: '/categories', labelKey: 'categories.title', auth: true },
    { path: '/setup', labelKey: 'nav.settings', auth: false , exact: true},
    { path: '/profile', labelKey: 'nav.profile', auth: true },
];

const visibleMenuItems = computed(() => {
    if (checkingAuth.value) {
        return [];
    }

    return MENU_ITEMS.filter((item) => {
        if (item.auth) {
            return isAuthenticated.value;
        }
        if (item.path === '/login' || item.path === '/register') {
            return !isAuthenticated.value;
        }
        return true;
    });
});

function hasBootstrap(): boolean {
    return getStoredApiKey() !== null;
}

async function checkStoreInfo(): Promise<StoreInfo> {
    const response = await api.get('/store/info');
    return response.data as StoreInfo;
}

async function ensureSession(): Promise<User | null> {
    try {
        const response = await api.get('/me');
        return response.data as User;
    } catch {
        return null;
    }
}

async function bootstrap(): Promise<void> {
    checkingAuth.value = true;
    isAuthenticated.value = false;
    currentUser.value = null;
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

        const user = await ensureSession();
        if (user) {
            isAuthenticated.value = true;
            currentUser.value = user;
        }
    } catch {
        storeInfo.value = null;
        await clearAppAuth();
    } finally {
        checkingAuth.value = false;
    }
}

async function login(): Promise<void> {
    isAuthenticated.value = false;
    currentUser.value = null;

    const user = await ensureSession();
    if (user) {
        isAuthenticated.value = true;
        currentUser.value = user;
    }
}

async function logout(): Promise<void> {
    loggingOut.value = true;
    try {
        await webAuth.post('/api/v1/store/auth/logout');
    } finally {
        loggingOut.value = false;
        isAuthenticated.value = false;
        currentUser.value = null;
        storeInfo.value = null;
        await clearAppAuth();
        await router.push('/login');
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
    const expectedHost = (import.meta.env.VITE_APP_HOST || 'panel.beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
    const actualHost = typeof window !== 'undefined' ? window.location.hostname : '';
    if (actualHost && actualHost !== expectedHost && !actualHost.endsWith('.' + expectedHost)) {
        return { path: '/', query: { error: 'invalid_host' } };
    }

    const requiresAuth = to.matched.some((record) => (record.meta as Record<string, unknown>).requiresAuth);
    const isSetup = to.path === '/setup';
    const isLogin = to.path === '/login';
    const isRegister = to.path === '/register';
    const isHome = to.path === '/home';
    const isForgotPassword = to.path === '/forgot-password';
    const isResetPassword = to.path === '/reset-password';
    const isPublic = isSetup || isRegister || isHome || isLogin || isForgotPassword || isResetPassword;

    if (!hasBootstrap() && !isPublic) {
        return { path: '/setup' };
    }

    if (isSetup && hasBootstrap() && !isAuthenticated.value) {
        return '/login';
    }

    if (requiresAuth) {
        const user = await ensureSession();
        if (user === null) {
            return { path: '/login', query: { redirect: to.fullPath } };
        }
        isAuthenticated.value = true;
        currentUser.value = user;
    }

    if (isLogin || isForgotPassword || isResetPassword) {
        const user = await ensureSession();
        if (user !== null) {
            return '/products';
        }
    }

    return true;
});
</script>

<template>
    <div class="min-h-screen bg-gray-50">
        <header class="bg-white border-b border-gray-200">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <button
                        type="button"
                        class="md:hidden text-gray-500"
                        :aria-label="t('nav.menu')"
                        :aria-expanded="menuOpen"
                        aria-controls="store-admin-mobile-menu"
                        @click="menuOpen = !menuOpen"
                    >
                        ☰
                    </button>
                    <RouterLink to="/" class="text-lg font-bold text-gray-900">
                        {{ t('app.brand') }}
                    </RouterLink>
                    <span v-if="isAuthenticated && storeInfo?.name" class="hidden md:inline text-sm text-gray-500">
                        {{ storeInfo.name }}
                    </span>
                </div>

                <nav v-if="checkingAuth" class="hidden md:flex items-center gap-6 text-sm">
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-12 bg-gray-200 rounded animate-pulse"></div>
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
                        <div class="flex items-center gap-3">
                            <RouterLink to="/profile" class="flex items-center gap-2 text-gray-700 hover:text-gray-900">
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                </svg>
                                <span>{{ currentUser?.name }}</span>
                            </RouterLink>
                        </div>
                        <button
                            type="button"
                            class="text-gray-500 hover:text-gray-700"
                            :disabled="loggingOut"
                            @click="logout"
                        >
                            {{ t('auth.logout') }}
                        </button>
                    </template>
                </nav>
            </div>

            <nav v-if="menuOpen" id="store-admin-mobile-menu" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm" :aria-label="t('nav.menu')">
                <template v-if="checkingAuth">
                    <div class="h-4 w-20 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-24 bg-gray-200 rounded animate-pulse"></div>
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
                        <RouterLink to="/profile" class="text-gray-700" @click="menuOpen = false">
                            {{ currentUser?.name }}
                        </RouterLink>
                        <button type="button" class="text-left text-gray-500" :disabled="loggingOut" @click="logout">
                            {{ t('auth.logout') }}
                        </button>
                    </template>
                </template>
            </nav>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6">
            <RouterView />
        </main>
    </div>
</template>
