import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';

function getStorefrontHost(): string {
    return (import.meta.env.VITE_APP_HOST || 'beta-bos.test').replace(/^https?:\/\//, '').replace(/\/$/, '');
}

const routes: RouteRecordRaw[] = [
    { path: '/', redirect: '/home' },
    { path: '/home', component: () => import('../views/HomeView.vue') },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    { path: '/register', component: () => import('../views/RegisterView.vue') },
    { path: '/products', component: () => import('../views/ProductsView.vue') },
    { path: '/products/:slug', component: () => import('../views/ProductDetailView.vue'), props: true },
    { path: '/categories', component: () => import('../views/CategoriesView.vue') },
    { path: '/categories/:slug', component: () => import('../views/CategoryProductsView.vue'), props: true },
    { path: '/cart', component: () => import('../views/CartView.vue') },
    { path: '/checkout', component: () => import('../views/CheckoutView.vue') },
    { path: '/orders', component: () => import('../views/OrdersView.vue') },
    { path: '/orders/:id', component: () => import('../views/OrderDetailView.vue'), props: true },
    { path: '/host-error', component: () => import('../views/HostErrorView.vue') },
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
        return { path: '/host-error' };
    }

    return true;
});
