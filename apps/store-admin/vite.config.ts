import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const proxyTarget = env.VITE_PROXY_TARGET || 'http://127.0.0.1:8000';

    return {
        base: '/panel/',
        plugins: [vue()],
        resolve: {
            alias: {
                '@': '/src',
            },
        },
        server: {
            port: 5173,
            proxy: {
                '/api': { target: proxyTarget, changeOrigin: true },
                '/sanctum': { target: proxyTarget, changeOrigin: true },
                '/login': { target: proxyTarget, changeOrigin: true },
                '/logout': { target: proxyTarget, changeOrigin: true },
                '/register': { target: proxyTarget, changeOrigin: true },
                '/forgot-password': { target: proxyTarget, changeOrigin: true },
                '/reset-password': { target: proxyTarget, changeOrigin: true },
            },
        },
    };
});
