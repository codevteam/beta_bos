import { defineConfig, loadEnv } from 'vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const proxyTarget = env.VITE_PROXY_TARGET || 'http://127.0.0.1:8000';

    return {
        base: '/',
        plugins: [vue()],
        resolve: {
            alias: {
                '@': '/src',
            },
        },
        server: {
            host: '0.0.0.0',
            port: 5173,
            allowedHosts: ['store1.test', '.store1.test'],
            proxy: {
                '/api': {
                    target: proxyTarget,
                    cookieDomainRewrite: (originalDomain, incomingRequest) => incomingRequest.headers.host,
                },
                '/sanctum': {
                    target: proxyTarget,
                    cookieDomainRewrite: (originalDomain, incomingRequest) => incomingRequest.headers.host,
                },
            },
        },
    };
});
