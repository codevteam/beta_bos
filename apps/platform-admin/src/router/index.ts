import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { api, isUnauthorized } from '../http';

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/tenants' },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    {
        path: '/tenants',
        component: () => import('../views/TenantsView.vue'),
        meta: { requiresAuth: true },
    },
    { path: '/:pathMatch(.*)*', component: () => import('../views/ErrorView.vue') },
];

export const router = createRouter({
    history: createWebHistory('/admin/'),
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

    if (to.path === '/login') {
        try {
            await api.get('/me');
            return '/tenants';
        } catch (error) {
            if (!isUnauthorized(error)) {
                throw error;
            }
        }
    }

    return true;
});
