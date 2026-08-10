import { createRouter, createWebHistory } from 'vue-router';
import type { RouteRecordRaw } from 'vue-router';
import LoginView from '@/views/LoginView.vue';
import RegisterView from '@/views/RegisterView.vue';
import ForgotPasswordView from '@/views/ForgotPasswordView.vue';
import ResetPasswordView from '@/views/ResetPasswordView.vue';
import DashboardView from '@/views/DashboardView.vue';
import ProductFormView from '@/views/ProductFormView.vue';
import OrdersView from '@/views/OrdersView.vue';
import OrderDetailView from '@/views/OrderDetailView.vue';

const routes: RouteRecordRaw[] = [
    {
        path: '/login',
        name: 'login',
        component: LoginView,
        meta: { guest: true },
    },
    {
        path: '/register',
        name: 'register',
        component: RegisterView,
        meta: { guest: true },
    },
    {
        path: '/forgot-password',
        name: 'forgot-password',
        component: ForgotPasswordView,
        meta: { guest: true },
    },
    {
        path: '/reset-password',
        name: 'reset-password',
        component: ResetPasswordView,
        meta: { guest: true },
    },
    {
        path: '/',
        redirect: '/dashboard',
    },
    {
        path: '/dashboard',
        name: 'dashboard',
        component: DashboardView,
        meta: { requiresAuth: true },
    },
    {
        path: '/products/create',
        name: 'products.create',
        component: ProductFormView,
        meta: { requiresAuth: true },
    },
    {
        path: '/products/:id',
        name: 'products.edit',
        component: ProductFormView,
        meta: { requiresAuth: true },
        props: true,
    },
    {
        path: '/products/:id/media',
        name: 'products.media',
        component: ProductFormView,
        meta: { requiresAuth: true },
        props: (route) => ({ ...route.params, mediaTab: true }),
    },
    {
        path: '/orders',
        name: 'orders',
        component: OrdersView,
        meta: { requiresAuth: true },
    },
    {
        path: '/orders/:id',
        name: 'orders.show',
        component: OrderDetailView,
        meta: { requiresAuth: true },
        props: true,
    },
    {
        path: '/:pathMatch(.*)*',
        redirect: '/dashboard',
    },
];

const router = createRouter({
    history: createWebHistory('/panel'),
    routes,
});

router.beforeEach(async (to) => {
    const { auth } = await import('@/stores/auth');
    if (!auth.initialized.value) {
        await auth.init();
    }
    if (to.meta.requiresAuth && !auth.isAuthenticated.value) {
        return { name: 'login', query: { redirect: to.fullPath } };
    }
    if (to.meta.guest && auth.isAuthenticated.value) {
        return { name: 'dashboard' };
    }
});

export default router;
