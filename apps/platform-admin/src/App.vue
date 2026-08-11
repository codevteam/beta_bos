<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { t } from './i18n';
import { webAuth, api } from './http';

const router = useRouter();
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
                <RouterLink to="/tenants" class="text-lg font-bold text-gray-900">
                    {{ t('app.brand') }}
                </RouterLink>

                <nav class="flex items-center gap-6 text-sm">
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
