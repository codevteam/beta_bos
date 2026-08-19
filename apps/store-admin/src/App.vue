<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from './i18n';
import { webAuth, api, getStoredApiKey, getStoredTenantSlug, setStoredTenantSlug, clearAppAuth } from './http';
import type { StoreInfo, User } from './types';

const route = useRoute();
const router = useRouter();

const menuOpen = ref(false);
const sidebarOpen = ref(false);
const loggingOut = ref(false);
const isAuthenticated = ref(false);
const checkingAuth = ref(true);
const storeInfo = ref<StoreInfo | null>(null);
const currentUser = ref<User | null>(null);

// P1-9: Sidebar navigation items for authenticated staff
const SIDEBAR_ITEMS: Array<{ path: string; labelKey: string; icon: string }> = [
    { path: '/products', labelKey: 'product.list.title', icon: '📦' },
    { path: '/categories', labelKey: 'categories.title', icon: '🏷️' },
    { path: '/settings', labelKey: 'nav.settings', icon: '⚙️' },
    { path: '/profile', labelKey: 'nav.profile', icon: '👤' },
];

// P1-9: Storefront link
const storefrontUrl = computed(() => {
    const slug = storeInfo.value?.slug;
    if (!slug) return null;
    const baseDomain = import.meta.env.VITE_BASE_DOMAIN || 'beta-bos.test';
    return `http://${slug}.${baseDomain}`;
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

// P1-7: Re-check store info when navigating (handles fresh login)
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
</script>

<template>
    <div class="min-h-screen bg-gray-50 flex">
        <!-- P1-9: Left sidebar navigation for authenticated staff -->
        <aside
            v-if="isAuthenticated && storeInfo"
            class="hidden md:flex flex-col w-56 bg-white border-r border-gray-200 min-h-screen"
        >
            <div class="px-4 py-4 border-b border-gray-100">
                <RouterLink to="/products" class="text-lg font-bold text-gray-900 block">
                    {{ t('app.brand') }}
                </RouterLink>
                <!-- P1-7: Always show resolved store name -->
                <p class="text-xs text-gray-500 mt-1 truncate" :title="storeInfo?.name ?? ''">
                    {{ storeInfo?.name }}
                </p>
            </div>
            <nav class="flex-1 px-2 py-3" :aria-label="t('nav.menu')">
                <RouterLink
                    v-for="item in SIDEBAR_ITEMS"
                    :key="item.path"
                    :to="item.path"
                    class="flex items-center gap-2 px-3 py-2 rounded text-sm text-gray-700 hover:bg-gray-50 mb-1"
                    active-class="bg-blue-50 text-blue-700 font-medium"
                    :exact="item.path === '/products'"
                >
                    <span class="text-base" aria-hidden="true">{{ item.icon }}</span>
                    {{ t(item.labelKey) }}
                </RouterLink>
            </nav>
            <div class="px-2 py-3 border-t border-gray-100">
                <!-- P1-9: Storefront link -->
                <a
                    v-if="storefrontUrl"
                    :href="storefrontUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex items-center gap-2 px-3 py-2 rounded text-sm text-gray-500 hover:text-gray-700 hover:bg-gray-50 mb-1"
                >
                    <span class="text-base" aria-hidden="true">🌐</span>
                    {{ t('nav.storefront') }}
                </a>
                <button
                    type="button"
                    class="w-full flex items-center gap-2 px-3 py-2 rounded text-sm text-gray-500 hover:text-gray-700 hover:bg-gray-50"
                    :disabled="loggingOut"
                    @click="logout"
                >
                    <span class="text-base" aria-hidden="true">🚪</span>
                    {{ t('auth.logout') }}
                </button>
            </div>
        </aside>

        <!-- Main content area -->
        <div class="flex-1 flex flex-col min-h-screen">
            <header class="bg-white border-b border-gray-200">
                <div class="px-4 py-3 flex items-center justify-between">
                    <div class="flex items-center gap-4">
                        <!-- Mobile sidebar toggle -->
                        <button
                            v-if="isAuthenticated"
                            type="button"
                            class="md:hidden text-gray-500"
                            :aria-label="t('nav.menu')"
                            :aria-expanded="sidebarOpen"
                            @click="sidebarOpen = !sidebarOpen"
                        >
                            ☰
                        </button>
                        <RouterLink to="/" class="text-lg font-bold text-gray-900 md:hidden">
                            {{ t('app.brand') }}
                        </RouterLink>
                        <!-- P1-7: Store name in header for mobile -->
                        <span v-if="isAuthenticated && storeInfo?.name" class="hidden md:inline text-sm text-gray-500">
                            {{ storeInfo.name }}
                        </span>
                    </div>

                    <nav v-if="checkingAuth" class="hidden md:flex items-center gap-6 text-sm">
                        <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    </nav>

                    <nav v-else class="hidden md:flex items-center gap-4 text-sm">
                        <template v-if="isAuthenticated">
                            <RouterLink to="/profile" class="flex items-center gap-2 text-gray-700 hover:text-gray-900">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                </svg>
                                <span>{{ currentUser?.name }}</span>
                            </RouterLink>
                        </template>
                    </nav>
                </div>

                <!-- Mobile navigation -->
                <nav v-if="sidebarOpen && isAuthenticated" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm" :aria-label="t('nav.menu')">
                    <RouterLink
                        v-for="item in SIDEBAR_ITEMS"
                        :key="item.path"
                        :to="item.path"
                        class="text-gray-700"
                        active-class="text-gray-900 font-medium"
                        @click="sidebarOpen = false"
                    >
                        {{ item.icon }} {{ t(item.labelKey) }}
                    </RouterLink>
                    <a
                        v-if="storefrontUrl"
                        :href="storefrontUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-gray-700"
                    >
                        🌐 {{ t('nav.storefront') }}
                    </a>
                    <button type="button" class="text-left text-gray-500" :disabled="loggingOut" @click="logout">
                        🚪 {{ t('auth.logout') }}
                    </button>
                </nav>
            </header>

            <main class="flex-1 px-4 py-6">
                <RouterView />
            </main>
        </div>
    </div>
</template>
