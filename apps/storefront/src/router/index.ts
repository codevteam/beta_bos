import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { api, isUnauthorized, getStoredApiKey } from '../http';

function getStorefrontHost(): string {
    return (import.meta.env.VITE_APP_HOST || 'beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
}

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/home' },
    { path: '/home', component: () => import('../views/HomeView.vue') },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    { path: '/setup', component: () => import('../views/SetupView.vue') },
    { path: '/cart', component: () => import('../views/CartView.vue') },
    {
        path: '/checkout',
        component: () => import('../views/CheckoutView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/orders',
        component: () => import('../views/OrdersView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/orders/:id',
        component: () => import('../views/OrderDetailView.vue'),
        meta: { requiresAuth: true },
        props: true,
    },
    { path: '/products', component: () => import('../views/ProductsView.vue') },
    { path: '/products/:slug', component: () => import('../views/ProductDetailView.vue'), props: true },
    { path: '/categories', component: () => import('../views/CategoriesView.vue') },
    { path: '/categories/:slug', component: () => import('../views/CategoryProductsView.vue'), props: true },
    { path: '/:pathMatch(.*)*', component: () => import('../views/ErrorView.vue') },
];

export const router = createRouter({
    history: createWebHistory('/'),
    routes,
    scrollBehavior() {
        return { top: 0 };
    },
});

router.beforeEach(async (to) => {
    const expectedHost = getStorefrontHost();
    const actualHost = typeof window !== 'undefined' ? window.location.hostname : '';
    if (actualHost && actualHost !== expectedHost && !actualHost.endsWith('.' + expectedHost)) {
        return { path: '/', query: { error: 'invalid_host' } };
    }

    const requiresAuth = to.matched.some((record) => (record.meta as Record<string, unknown>).requiresAuth);
    const isSetup = to.path === '/setup';
    const isLogin = to.path === '/login';

    // 1. Setup gating
    if (!getStoredApiKey() && !isSetup) {
        return { path: '/setup' };
    }

    // 2. Setup redirect
    if (isSetup && getStoredApiKey()) {
        return '/';
    }

    // 3. Session gating
    if (requiresAuth) {
        try {
            await api.get('/me');
        } catch (error) {
            if (isUnauthorized(error)) {
                return { path: '/login', query: { redirect: to.fullPath } };
            }
            throw error;
        }
    }

    // 4. Login redirect
    if (isLogin) {
        try {
            await api.get('/me');
            return '/';
        } catch (error) {
            if (!isUnauthorized(error)) {
                throw error;
            }
        }
    }

    return true;
});
