<template>
    <div class="min-h-screen bg-white flex flex-col">
        <header class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/" class="text-xl font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>
                <nav class="hidden md:flex items-center gap-6 text-sm">
                    <RouterLink to="/" class="text-gray-700 hover:text-gray-900">{{ t('nav.home') }}</RouterLink>
                    <RouterLink to="/store-register" class="text-gray-700 hover:text-gray-900">{{ t('nav.register') }}</RouterLink>
                    <RouterLink to="/store-recover" class="text-gray-700 hover:text-gray-900">{{ t('nav.recover') }}</RouterLink>
                    <RouterLink to="/docs" class="text-gray-700 hover:text-gray-900">{{ t('nav.docs') }}</RouterLink>
                </nav>
            </div>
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
import { RouterLink, RouterView } from 'vue-router';
import { t } from './i18n';
</script>
