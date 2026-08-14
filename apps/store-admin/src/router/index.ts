import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { api, isUnauthorized } from '../http';

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/products' },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    { path: '/register', component: () => import('../views/RegisterView.vue') },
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
        path: '/api-keys',
        component: () => import('../views/ApiKeysView.vue'),
        meta: { requiresAuth: true },
    },
    { path: '/:pathMatch(.*)*', component: () => import('../views/ErrorView.vue') },
];

export const router = createRouter({
    history: createWebHistory('/panel/'),
    routes,
});

router.beforeEach(async (to) => {
    const requiresAuth = to.matched.some((record) => record.meta.requiresAuth);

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

    if (to.path === '/login' || to.path === '/register') {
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
