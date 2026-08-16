<script setup lang="ts">
import { ref, onMounted } from 'vue';
import { api } from '../http';
import { t } from '../i18n';

const user = ref<{
    id: number;
    name: string;
    email: string;
    mobile: string | null;
    is_platform_admin: boolean;
} | null>(null);

onMounted(async () => {
    const response = await api.get('/me');
    user.value = response.data;
});
</script>

<template>
    <div class="max-w-2xl mx-auto">
        <h1 class="text-2xl font-bold mb-6">{{ t('profile.title') }}</h1>

        <div v-if="user" class="bg-white border border-gray-200 rounded-lg p-6">
            <div class="flex items-center gap-4 mb-6">
                <div class="w-16 h-16 rounded-full bg-gray-200 flex items-center justify-center">
                    <svg class="w-10 h-10 text-gray-400" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-lg font-medium">{{ user.name }}</p>
                    <p class="text-sm text-gray-500">{{ user.email }}</p>
                </div>
            </div>

            <div class="space-y-3">
                <div class="flex justify-between py-2 border-b border-gray-100">
                    <span class="text-gray-600">{{ t('profile.user_id') }}</span>
                    <span class="font-mono">{{ user.id }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-gray-100">
                    <span class="text-gray-600">{{ t('profile.email') }}</span>
                    <span>{{ user.email }}</span>
                </div>
                <div class="flex justify-between py-2 border-b border-gray-100">
                    <span class="text-gray-600">{{ t('profile.mobile') }}</span>
                    <span>{{ user.mobile || '-' }}</span>
                </div>
                <div class="flex justify-between py-2">
                    <span class="text-gray-600">{{ t('profile.platform_admin') }}</span>
                    <span>{{ user.is_platform_admin ? t('common.yes') : t('common.no') }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
