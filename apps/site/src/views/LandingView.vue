<template>
    <div>
        <section class="bg-gray-50 py-20">
            <div class="mx-auto max-w-7xl px-4 text-center">
                <h1 class="text-4xl font-bold text-gray-900 mb-4">{{ t('landing.hero.title') }}</h1>
                <p class="text-xl text-gray-600 mb-8">{{ t('landing.hero.subtitle') }}</p>
                <div class="flex items-center justify-center gap-4">
                    <RouterLink to="/store-register" class="inline-block bg-blue-600 hover:bg-blue-700 text-white font-medium rounded px-8 py-3">
                        {{ t('landing.cta.register') }}
                    </RouterLink>
                    <RouterLink to="/docs" class="inline-block bg-white border border-gray-300 hover:border-gray-400 text-gray-700 font-medium rounded px-8 py-3">
                        {{ t('landing.cta.docs') }}
                    </RouterLink>
                </div>
            </div>
        </section>

        <section class="py-16">
            <div class="mx-auto max-w-7xl px-4">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 md:gap-8">
                    <div class="bg-white border border-gray-200 rounded-lg p-6">
                        <h2 class="text-xl font-bold text-gray-900 mb-2">{{ t('landing.features.independent.title') }}</h2>
                        <p class="text-gray-600">{{ t('landing.features.independent.description') }}</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-6">
                        <h2 class="text-xl font-bold text-gray-900 mb-2">{{ t('landing.features.onboarding.title') }}</h2>
                        <p class="text-gray-600">{{ t('landing.features.onboarding.description') }}</p>
                    </div>
                    <div class="bg-white border border-gray-200 rounded-lg p-6">
                        <h2 class="text-xl font-bold text-gray-900 mb-2">{{ t('landing.features.secure.title') }}</h2>
                        <p class="text-gray-600">{{ t('landing.features.secure.description') }}</p>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { t } from '../i18n';
</script>
