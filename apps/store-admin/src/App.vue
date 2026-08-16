<script setup lang="ts">
import { ref, onMounted, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from './i18n';
import { webAuth, api, getStoredApiKey } from './http';

const route = useRoute();
const router = useRouter();

const menuOpen = ref(false);
const loggingOut = ref(false);
const isAuthenticated = ref(false);
const checkingAuth = ref(true);
const storeName = ref('');
const userName = ref('');

async function checkStoreInfo(): Promise<void> {
    try {
        const response = await api.get('/store/info');
        storeName.value = response.data.name ?? '';
    } catch {
        storeName.value = '';
    }
}

async function checkUser(): Promise<void> {
    try {
        const response = await api.get('/me');
        isAuthenticated.value = true;
        userName.value = response.data.name ?? '';
    } catch {
        isAuthenticated.value = false;
        userName.value = '';
    }
}

async function checkAuth(): Promise<void> {
    checkingAuth.value = true;
    await checkStoreInfo();
    if (getStoredApiKey() !== null) {
        await checkUser();
    } else {
        isAuthenticated.value = false;
    }
    checkingAuth.value = false;
}

async function logout(): Promise<void> {
    loggingOut.value = true;
    try {
        await webAuth.post('/api/v1/store/auth/logout');
    } finally {
        loggingOut.value = false;
        isAuthenticated.value = false;
        storeName.value = '';
        userName.value = '';
        await router.push('/login');
    }
}

onMounted(() => {
    document.title = t('app.title');
    checkAuth();
});

watch(
    () => route.fullPath,
    async () => {
        await checkStoreInfo();
    }
);
</script>

<template>
    <div class="min-h-screen bg-gray-50">
        <header class="bg-white border-b border-gray-200">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <button
                        type="button"
                        class="md:hidden text-gray-500"
                        aria-label="menu"
                        @click="menuOpen = !menuOpen"
                    >
                        ☰
                    </button>
                    <RouterLink to="/" class="text-lg font-bold text-gray-900">
                        {{ t('app.brand') }}
                    </RouterLink>
                    <span v-if="isAuthenticated && storeName" class="hidden md:inline text-sm text-gray-500">
                        {{ storeName }}
                    </span>
                </div>

                <nav v-if="checkingAuth" class="hidden md:flex items-center gap-6 text-sm">
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-12 bg-gray-200 rounded animate-pulse"></div>
                </nav>

                <nav v-else-if="isAuthenticated" class="hidden md:flex items-center gap-6 text-sm">
                    <RouterLink to="/home" class="text-gray-700 hover:text-gray-900">
                        {{ t('nav.home') }}
                    </RouterLink>
                    <RouterLink to="/products" class="text-gray-700 hover:text-gray-900">
                        {{ t('product.list.title') }}
                    </RouterLink>
                    <RouterLink to="/categories" class="text-gray-700 hover:text-gray-900">
                        {{ t('categories.title') }}
                    </RouterLink>
                    <RouterLink to="/setup" class="text-gray-700 hover:text-gray-900">
                        {{ t('nav.settings') }}
                    </RouterLink>
                    <div class="flex items-center gap-3">
                        <RouterLink to="/profile" class="flex items-center gap-2 text-gray-700 hover:text-gray-900">
                            <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                            </svg>
                            <span>{{ userName }}</span>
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
                </nav>

                <nav v-else class="hidden md:flex items-center gap-6 text-sm">
                    <RouterLink to="/home" class="text-gray-700 hover:text-gray-900">
                        {{ t('nav.home') }}
                    </RouterLink>
                    <RouterLink to="/login" class="text-gray-700 hover:text-gray-900">
                        {{ t('auth.login.submit') }}
                    </RouterLink>
                    <RouterLink to="/register" class="text-blue-600 hover:text-blue-700">
                        {{ t('auth.register.submit') }}
                    </RouterLink>
                    <RouterLink to="/setup" class="text-gray-700 hover:text-gray-900">
                        {{ t('nav.settings') }}
                    </RouterLink>
                </nav>
            </div>

                <nav v-if="menuOpen" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm">
                <template v-if="checkingAuth">
                    <div class="h-4 w-20 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-24 bg-gray-200 rounded animate-pulse"></div>
                </template>
                <template v-else-if="isAuthenticated">
                    <div class="text-sm text-gray-500 mb-1">
                        {{ storeName }}
                    </div>
                    <RouterLink to="/home" class="text-gray-700" @click="menuOpen = false">
                        {{ t('nav.home') }}
                    </RouterLink>
                    <RouterLink to="/products" class="text-gray-700" @click="menuOpen = false">
                        {{ t('product.list.title') }}
                    </RouterLink>
                    <RouterLink to="/categories" class="text-gray-700" @click="menuOpen = false">
                        {{ t('categories.title') }}
                    </RouterLink>
                    <RouterLink to="/setup" class="text-gray-700" @click="menuOpen = false">
                        {{ t('nav.settings') }}
                    </RouterLink>
                    <RouterLink to="/profile" class="text-gray-700" @click="menuOpen = false">
                        {{ userName }}
                    </RouterLink>
                    <button type="button" class="text-left text-gray-500" :disabled="loggingOut" @click="logout">
                        {{ t('auth.logout') }}
                    </button>
                </template>
                <template v-else>
                    <RouterLink to="/home" class="text-gray-700" @click="menuOpen = false">
                        {{ t('nav.home') }}
                    </RouterLink>
                    <RouterLink to="/login" class="text-gray-700" @click="menuOpen = false">
                        {{ t('auth.login.submit') }}
                    </RouterLink>
                    <RouterLink to="/register" class="text-blue-600" @click="menuOpen = false">
                        {{ t('auth.register.submit') }}
                    </RouterLink>
                    <RouterLink to="/setup" class="text-gray-700" @click="menuOpen = false">
                        {{ t('nav.settings') }}
                    </RouterLink>
                </template>
            </nav>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6">
            <RouterView />
        </main>
    </div>
</template>
