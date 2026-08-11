<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { t } from './i18n';
import { webAuth, api } from './http';

const route = useRoute();
const router = useRouter();

const menuOpen = ref(false);
const loggingOut = ref(false);

async function logout(): Promise<void> {
    loggingOut.value = true;
    try {
        await webAuth.post('/logout');
    } finally {
        loggingOut.value = false;
        await router.push('/login');
    }
}

onMounted(() => {
    document.title = t('app.title');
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
                        aria-label="menu"
                        @click="menuOpen = !menuOpen"
                    >
                        ☰
                    </button>
                    <RouterLink to="/products" class="text-lg font-bold text-gray-900">
                        {{ t('app.brand') }}
                    </RouterLink>
                </div>

                <nav class="hidden md:flex items-center gap-6 text-sm">
                    <RouterLink to="/products" class="text-gray-700 hover:text-gray-900">
                        {{ t('product.list.title') }}
                    </RouterLink>
                    <RouterLink to="/api-keys" class="text-gray-700 hover:text-gray-900">
                        {{ t('api_keys.title') }}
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

            <nav v-if="menuOpen" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm">
                <RouterLink to="/products" class="text-gray-700" @click="menuOpen = false">
                    {{ t('product.list.title') }}
                </RouterLink>
                <RouterLink to="/api-keys" class="text-gray-700" @click="menuOpen = false">
                    {{ t('api_keys.title') }}
                </RouterLink>
                <button type="button" class="text-left text-gray-500" :disabled="loggingOut" @click="logout">
                    {{ t('auth.logout') }}
                </button>
            </nav>
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6">
            <RouterView />
        </main>
    </div>
</template>
