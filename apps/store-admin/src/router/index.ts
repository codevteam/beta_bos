import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { api, isUnauthorized } from '../http';

function getAppHost(): string {
    return (import.meta.env.VITE_APP_HOST || 'panel.beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
}

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/login' },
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
        path: '/settings',
        component: () => import('../views/SetupView.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/profile',
        component: () => import('../views/ProfileView.vue'),
        meta: { requiresAuth: true },
    },
    { path: '/host-error', component: () => import('../views/HostErrorView.vue') },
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
        return { path: '/host-error' };
    }

    const requiresAuth = to.matched.some((record) => (record.meta as Record<string, unknown>).requiresAuth);
    const isSetup = to.path === '/setup';
    const isLogin = to.path === '/login';
    const isForgotPassword = to.path === '/forgot-password';
    const isResetPassword = to.path === '/reset-password';
    const isPublic = isSetup || isLogin || isForgotPassword || isResetPassword;

    // T-527-Remediation: session-based auth only. No API key in localStorage.
    // Protected routes require an active session; unauthenticated users go to login.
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

    // Already authenticated on auth pages → go to products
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