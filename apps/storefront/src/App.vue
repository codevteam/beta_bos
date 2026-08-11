<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from './i18n';

const router = useRouter();
const menuOpen = ref(false);

onMounted(() => {
    document.title = t('app.title');
});
</script>

<template>
    <div class="min-h-screen bg-white flex flex-col">
        <header class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/" class="text-xl font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>

                <nav class="hidden md:flex items-center gap-6 text-sm">
                    <RouterLink to="/" class="text-gray-700 hover:text-gray-900">{{ t('nav.home') }}</RouterLink>
                    <RouterLink to="/products" class="text-gray-700 hover:text-gray-900">{{ t('nav.products') }}</RouterLink>
                    <RouterLink to="/categories" class="text-gray-700 hover:text-gray-900">{{ t('nav.categories') }}</RouterLink>
                    <button type="button" class="text-gray-500 hover:text-gray-700" disabled>
                        {{ t('nav.cart') }}
                    </button>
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
                <RouterLink to="/" class="text-gray-700" @click="menuOpen = false">{{ t('nav.home') }}</RouterLink>
                <RouterLink to="/products" class="text-gray-700" @click="menuOpen = false">{{ t('nav.products') }}</RouterLink>
                <RouterLink to="/categories" class="text-gray-700" @click="menuOpen = false">{{ t('nav.categories') }}</RouterLink>
                <button type="button" class="text-gray-500" disabled>{{ t('nav.cart') }}</button>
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