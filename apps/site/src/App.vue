<template>
    <div class="min-h-screen bg-white flex flex-col">
        <header class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/" class="text-xl font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>
                <button
                    type="button"
                    class="md:hidden rounded p-2 text-gray-600"
                    :aria-label="t('nav.menu')"
                    :aria-expanded="menuOpen"
                    aria-controls="site-mobile-menu"
                    @click="menuOpen = !menuOpen"
                >
                    <span aria-hidden="true">☰</span>
                </button>
                <nav class="hidden md:flex items-center gap-6 text-sm" :aria-label="t('nav.primary')">
                    <RouterLink to="/" class="text-gray-700 hover:text-gray-900" @click="closeMenu">{{ t('nav.home') }}</RouterLink>
                    <RouterLink to="/store-register" class="text-gray-700 hover:text-gray-900" @click="closeMenu">{{ t('nav.register') }}</RouterLink>
                    <RouterLink to="/store-recover" class="text-gray-700 hover:text-gray-900" @click="closeMenu">{{ t('nav.recover') }}</RouterLink>
                    <RouterLink to="/docs" class="text-gray-700 hover:text-gray-900" @click="closeMenu">{{ t('nav.docs') }}</RouterLink>
                </nav>
            </div>
            <nav
                v-if="menuOpen"
                id="site-mobile-menu"
                class="md:hidden border-t border-gray-200 px-4 py-3 flex flex-col gap-2 text-sm"
                :aria-label="t('nav.mobile')"
            >
                <RouterLink to="/" class="rounded px-2 py-2 text-gray-700 hover:bg-gray-50" @click="closeMenu">{{ t('nav.home') }}</RouterLink>
                <RouterLink to="/store-register" class="rounded px-2 py-2 text-gray-700 hover:bg-gray-50" @click="closeMenu">{{ t('nav.register') }}</RouterLink>
                <RouterLink to="/store-recover" class="rounded px-2 py-2 text-gray-700 hover:bg-gray-50" @click="closeMenu">{{ t('nav.recover') }}</RouterLink>
                <RouterLink to="/docs" class="rounded px-2 py-2 text-gray-700 hover:bg-gray-50" @click="closeMenu">{{ t('nav.docs') }}</RouterLink>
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

<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, RouterView } from 'vue-router';
import { t } from './i18n';

const menuOpen = ref(false);

function closeMenu(): void {
    menuOpen.value = false;
}
</script>
