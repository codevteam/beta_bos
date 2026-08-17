import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { api, isUnauthorized, getStoredApiKey } from '../http';

function getAppHost(): string {
    return (import.meta.env.VITE_APP_HOST || 'panel.beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
}

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/home' },
    { path: '/home', component: () => import('../views/HomeView.vue') },
    { path: '/register', component: () => import('../views/RegisterView.vue') },
    { path: '/setup', component: () => import('../views/SetupView.vue') },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    { path: '/forgot-password', component: () => import('../views/ForgotPasswordView.vue') },
    { path: '/reset-password', component: () => import('../views/ResetPasswordView.vue') },
    {
        path: '/products',
        component: () => import('../views/ProductsView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/products/new',
        component: () => import('../views/ProductFormView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/products/:id',
        component: () => import('../views/ProductFormView.vue'),
        meta: { requiresAuth: true },
        props: true,
    },
    {
        path: '/categories',
        component: () => import('../views/CategoriesView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/categories/new',
        component: () => import('../views/CategoryFormView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/categories/:id',
        component: () => import('../views/CategoryFormView.vue'),
        meta: { requiresAuth: true },
        props: true,
    },
    {
        path: '/profile',
        component: () => import('../views/ProfileView.vue'),
        meta: { requiresAuth: true },
    },
    { path: '/:pathMatch(.*)*', component: () => import('../views/ErrorView.vue') },
];

export const router = createRouter({
    history: createWebHistory('/'),
    routes,
});

router.beforeEach(async (to) => {
    const expectedHost = getAppHost();
    const actualHost = typeof window !== 'undefined' ? window.location.hostname : '';
    if (actualHost && actualHost !== expectedHost && !actualHost.endsWith('.' + expectedHost)) {
        return { path: '/', query: { error: 'invalid_host' } };
    }

    const requiresAuth = to.matched.some((record) => (record.meta as Record<string, unknown>).requiresAuth);
    const isSetup = to.path === '/setup';
    const isLogin = to.path === '/login';
    const isRegister = to.path === '/register';
    const isHome = to.path === '/home';
    const isForgotPassword = to.path === '/forgot-password';
    const isResetPassword = to.path === '/reset-password';
    const isPublic = isSetup || isRegister || isHome || isLogin || isForgotPassword || isResetPassword;

    // 1. Setup gating: if no api_key, only public/setup routes are accessible
    if (!getStoredApiKey() && !isPublic) {
        return { path: '/setup' };
    }

    // 2. Setup redirect: if already has api_key, don't stay on setup
    if (isSetup && getStoredApiKey()) {
        return '/home';
    }

    // 3. Session gating: for session-required routes, verify /me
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

    // 4. Login redirect: if already authenticated, away from auth pages
    if (isLogin || isForgotPassword || isResetPassword) {
        try {
            await api.get('/me');
            return '/products';
        } catch (error) {
            if (!isUnauthorized(error)) {
                throw error;
            }
        }
    }

    return true;
});
