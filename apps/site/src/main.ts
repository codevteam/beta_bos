import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import { api } from './http';
import { t, setLocale } from './i18n';
import App from './App.vue';
import LandingView from './views/LandingView.vue';
import StoreRegisterView from './views/StoreRegisterView.vue';
import StoreRecoverView from './views/StoreRecoverView.vue';
import DocsIndexView from './views/DocsIndexView.vue';
import './styles.css';

const routes = [
    { path: '/', component: LandingView },
    { path: '/store-register', component: StoreRegisterView },
    { path: '/store-recover', component: StoreRecoverView },
    { path: '/docs', component: DocsIndexView },
    { path: '/docs/openapi', component: DocsIndexView },
];

const router = createRouter({
    history: createWebHistory('/'),
    routes,
});

const locale = (localStorage.getItem('locale') as 'fa' | 'en') || 'fa';
setLocale(locale);

const app = createApp(App);
app.use(router);
app.config.globalProperties.$t = t;
app.mount('#app');

export { api, router };
