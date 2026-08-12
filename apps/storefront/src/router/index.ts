import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
    { path: '/', component: () => import('../views/HomeView.vue') },
    { path: '/login', component: () => import('../views/LoginView.vue') },
    { path: '/cart', component: () => import('../views/CartView.vue') },
    { path: '/checkout', component: () => import('../views/CheckoutView.vue'), meta: { requiresAuth: true } },
    { path: '/orders', component: () => import('../views/OrdersView.vue'), meta: { requiresAuth: true } },
    { path: '/orders/:id', component: () => import('../views/OrderDetailView.vue'), meta: { requiresAuth: true }, props: true },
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