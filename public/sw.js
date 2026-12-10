/*
 * Minimal service worker: makes the app installable and lets the UI shell open offline.
 * It never touches /api (live data, cookies, CSRF) and never caches non-GET requests.
 * Bump VERSION to drop old caches after changing this file.
 */
const VERSION = 'v2';
const SHELL_CACHE = `shell-${VERSION}`;
const ASSET_CACHE = `assets-${VERSION}`;

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => ![SHELL_CACHE, ASSET_CACHE].includes(k)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const req = event.request;
    const url = new URL(req.url);

    if (req.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.pathname.startsWith('/api/') || url.pathname === '/up') return;

    // Vite build output has content-hashed names, so cache-first is safe. Icons and logos are not hashed:
    // change them => bump VERSION above, so every phone drops the old copies.
    if (url.pathname.startsWith('/build/assets/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/brand/')) {
        event.respondWith(
            caches.open(ASSET_CACHE).then(async (cache) => {
                const hit = await cache.match(req);
                if (hit) return hit;
                const res = await fetch(req);
                if (res.ok) cache.put(req, res.clone());
                return res;
            }),
        );
        return;
    }

    // Page navigations: network first, fall back to the last shell we saw when offline.
    if (req.mode === 'navigate') {
        event.respondWith(
            fetch(req)
                .then((res) => {
                    if (res.ok) caches.open(SHELL_CACHE).then((c) => c.put('/', res.clone()));
                    return res;
                })
                .catch(() => caches.match('/')),
        );
    }
});
