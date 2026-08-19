<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { t } from './i18n';

const menuOpen = ref(false);
const checkingAuth = ref(true);

const MENU_ITEMS: Array<{ path: string; labelKey: string }> = [
    { path: '/', labelKey: 'nav.home' },
    { path: '/products', labelKey: 'nav.products' },
    { path: '/categories', labelKey: 'nav.categories' },
];

const visibleMenuItems = computed(() => {
    if (checkingAuth.value) {
        return [];
    }
    return MENU_ITEMS;
});

onMounted(() => {
    document.title = t('app.title');
    checkingAuth.value = false;
});
</script>

<template>
    <div class="min-h-screen bg-white flex flex-col">
        <header class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
                <RouterLink to="/" class="text-xl font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>

                <nav v-if="checkingAuth" class="hidden md:flex items-center gap-6 text-sm" :aria-label="t('nav.primary')" aria-busy="true">
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                    <div class="h-4 w-16 bg-gray-200 rounded animate-pulse"></div>
                </nav>

                <nav v-else class="hidden md:flex items-center gap-6 text-sm" :aria-label="t('nav.primary')">
                    <template v-for="item in visibleMenuItems" :key="item.path">
                        <RouterLink
                            :to="item.path"
                            class="text-gray-700 hover:text-gray-900"
                            active-class="text-gray-900 font-medium"
                        >
                            {{ t(item.labelKey) }}
                        </RouterLink>
                    </template>
                    <RouterLink
                        to="/login"
                        class="text-gray-700 hover:text-gray-900"
                        active-class="text-gray-900 font-medium"
                    >
                        {{ t('nav.login') }}
                    </RouterLink>
                </nav>

                <button
                    type="button"
                    class="md:hidden text-gray-500"
                    :aria-label="t('nav.menu')"
                    :aria-expanded="menuOpen"
                    aria-controls="storefront-mobile-menu"
                    @click="menuOpen = !menuOpen"
                >
                    ☰
                </button>
            </div>

            <nav v-if="menuOpen" id="storefront-mobile-menu" class="md:hidden border-t border-gray-200 px-4 py-2 flex flex-col gap-2 text-sm" :aria-label="t('nav.menu')">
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
                    <RouterLink
                        to="/login"
                        class="text-gray-700"
                        active-class="text-gray-900 font-medium"
                        @click="menuOpen = false"
                    >
                        {{ t('nav.login') }}
                    </RouterLink>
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
