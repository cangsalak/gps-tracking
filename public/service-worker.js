/**
 * PWA Service Worker for Offline Assets Caching.
 * Caches application shell (HTML, CSS, JS, Leaflet assets) for 100% offline startup.
 */

const CACHE_NAME = 'gps-tracker-v4-cache';
const THEME_ASSETS = [
    './assets/vendor/sb-admin/styles.css',
    './assets/vendor/bootstrap-icons.min.css',
    './assets/vendor/fonts/bootstrap-icons.woff2',
    './assets/css/gps-sb-admin.css',
    './assets/vendor/bootstrap.bundle.min.js',
    './assets/vendor/sweetalert2.all.min.js'
];
const STATIC_ASSETS = [
    './',
    './login.php',
    './tracker.php',
    './assets/css/app.css',
    './assets/js/idb_storage.js',
    './assets/js/network_manager.js',
    './assets/js/sync_engine.js',
    './assets/js/tracker_pwa.js',
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
    'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js'
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(async (cache) => {
            await cache.addAll(THEME_ASSETS);
            await cache.addAll(STATIC_ASSETS).catch((err) => {
                console.warn('[SW] Non-critical asset cache warning:', err);
            });
        })
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) => {
            return Promise.all(
                keys.map((key) => {
                    if (key !== CACHE_NAME) {
                        return caches.delete(key);
                    }
                })
            );
        })
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    // Bypass Service Worker cache for dynamic API calls
    if (url.pathname.includes('/api/')) {
        event.respondWith(fetch(event.request));
        return;
    }

    // Network-First with Cache Fallback for HTML documents and static assets
    event.respondWith(
        fetch(event.request)
            .then((networkResponse) => {
                if (networkResponse && networkResponse.status === 200 && event.request.method === 'GET') {
                    const responseClone = networkResponse.clone();
                    caches.open(CACHE_NAME).then((cache) => {
                        cache.put(event.request, responseClone);
                    });
                }
                return networkResponse;
            })
            .catch(() => {
                return caches.match(event.request, { ignoreSearch: true }).then((cached) => {
                    return cached || new Response('Offline - asset not cached', { status: 503 });
                });
            })
    );
});
