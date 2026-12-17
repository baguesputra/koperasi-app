import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import { VitePWA } from 'vite-plugin-pwa';

const vitePort = Number(process.env.VITE_PORT) || 5173;

export default defineConfig({
    server: {
        host: '127.0.0.1',
        port: vitePort,
        strictPort: true,
        hmr: {
            host: '127.0.0.1',
            port: vitePort,
        },
        watch: {
            ignored: [
                '**/storage/**',
                '**/vendor/**',
                '**/public/build/**',
                '**/database/**',
                '**/test-results/**',
                '**/baileys-service/**',
            ],
        },
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.jsx'],
            refresh: true,
        }),
        react(),
        VitePWA({
            registerType: 'autoUpdate',
            injectRegister: false,
            outDir: 'public',
            buildBase: '/',
            scope: '/',
            includeAssets: ['favicon.ico', 'favicon_custom.ico', 'images/logo-192.png', 'images/logo-512.png'],
            manifest: {
                name: 'Koperasi App',
                short_name: 'Koperasi',
                description: 'Aplikasi Koperasi Simpan Pinjam',
                theme_color: '#f8fafc',
                background_color: '#f8fafc',
                display: 'standalone',
                display_override: ['fullscreen', 'standalone', 'minimal-ui'],
                orientation: 'portrait',
                scope: '/',
                start_url: '/',
                icons: [
                    {
                        src: '/images/logo-192.png',
                        sizes: '192x192',
                        type: 'image/png',
                        purpose: 'any maskable'
                    },
                    {
                        src: '/images/logo-512.png',
                        sizes: '512x512',
                        type: 'image/png',
                        purpose: 'any maskable'
                    }
                ],
            },
            workbox: {
                globDirectory: 'public',
                globPatterns: [
                    'build/assets/*.css',
                    'build/assets/app-*.js',
                    'build/assets/vendor-*.js',
                    'images/logo-*.png',
                    'favicon.ico',
                    'favicon_custom.ico',
                ],
                dontCacheBustURLsMatching: /^build\/assets\//,
                skipWaiting: true,
                clientsClaim: true,
                cleanupOutdatedCaches: true,
                navigateFallback: null,
                navigateFallbackDenylist: [/^\/auth\/sso/, /^\/api\//],
                runtimeCaching: [
                    {
                        urlPattern: /^https?.*\/(?:build\/assets|images)\/.*\.(?:js|css|png|jpg|jpeg|svg|woff2?)$/,
                        handler: 'CacheFirst',
                        options: {
                            cacheName: 'static-assets',
                            expiration: {
                                maxEntries: 100,
                                maxAgeSeconds: 60 * 60 * 24 * 30,
                            },
                        },
                    },
                    {
                        urlPattern: /^https?.*\/api\/.*/,
                        handler: 'NetworkOnly',
                    },
                ],
            },
        }),
    ],
    build: {
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (id.includes('node_modules')) {
                        if (id.includes('recharts')) {
                            return 'vendor-charts';
                        }
                        if (id.includes('lucide-react')) {
                            return 'vendor-icons';
                        }
                        if (id.includes('react') || id.includes('react-dom') || id.includes('@inertiajs')) {
                            return 'vendor-core';
                        }
                    }
                },
            },
        },
        chunkSizeWarningLimit: 600,
    },
});
