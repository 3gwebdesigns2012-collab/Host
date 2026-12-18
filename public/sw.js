const CACHE_NAME = 'remitova-pwa-v1';
const OFFLINE_URL = '/offline.html';
const PRECACHE_URLS = [OFFLINE_URL, '/manifest.json', '/images/remitova-og.jpg', '/images/logos/remitova-favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE_NAME).then((cache) => cache.addAll(PRECACHE_URLS).catch(() => null)));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))));
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    const privatePrefixes = ['/admin', '/install', '/api', '/account', '/orders', '/billing', '/invoices', '/quotes', '/support', '/profile', '/portal'];
    if (privatePrefixes.some((prefix) => url.pathname === prefix || url.pathname.startsWith(prefix + '/'))) return;

    // Never cache HTML navigations: authenticated headers and tenant-specific pages must stay private.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    if (url.pathname.startsWith('/images/') || url.pathname.startsWith('/css/')) {
        event.respondWith(caches.match(request).then((cached) => cached || fetch(request).then((response) => {
            if (response.ok) caches.open(CACHE_NAME).then((cache) => cache.put(request, response.clone())).catch(() => null);
            return response;
        })));
    }
});
