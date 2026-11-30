const CACHE = 'piz-v3-shell-v2';
const ASSETS = ['/v3/', '/v3/assets/v3.css', '/v3/assets/base.css', '/assets/icons/icon-192.png'];
self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(ASSETS)).catch(() => null));
    self.skipWaiting();
});
self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))));
    self.clients.claim();
});
self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    const url = new URL(event.request.url);
    if (url.origin !== location.origin || !url.pathname.startsWith('/v3/')) return;
    event.respondWith(fetch(event.request).then((response) => {
        const copy = response.clone();
        caches.open(CACHE).then((cache) => cache.put(event.request, copy));
        return response;
    }).catch(() => caches.match(event.request).then((cached) => cached || caches.match('/v3/'))));
});
