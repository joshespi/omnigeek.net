const CACHE = 'omnigeek-v4';
const OFFLINE_URL = '/offline.html';
// Everything offline.html needs to render, precached together.
const PRECACHE = [OFFLINE_URL, '/theme-vars.css', '/status-page.css', '/theme.js'];

self.addEventListener('install', e => {
    e.waitUntil(caches.open(CACHE).then(c => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', e => {
    // Drop caches from older versions of this worker.
    e.waitUntil(
        caches.keys()
            .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', e => {
    // Pages are always network-first; the offline page is only the fallback when the
    // network is unreachable (a cached copy of '/' would be stale or empty anyway).
    // offline.html's own assets: fresh when online, the precached copy when not.
    if (e.request.method === 'GET' && PRECACHE.includes(new URL(e.request.url).pathname)) {
        e.respondWith(fetch(e.request).catch(() => caches.match(e.request).then(r => r || Response.error())));
        return;
    }
    if (e.request.method !== 'GET' || e.request.mode !== 'navigate') return;
    e.respondWith(fetch(e.request).catch(() => caches.match(OFFLINE_URL).then(r => r || Response.error())));
});
