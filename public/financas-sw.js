// Service worker do app de finanças (escopo /financas/app).
// - Casca /financas/app e /financas/app/resumo: rede primeiro; sem rede (PC desligado), usa a última cópia.
// - Ícones e manifest: cache primeiro.
// - Lançamentos (POST) nunca passam pelo cache.

const CACHE = 'financas-app-v1';
const SHELL = '/financas/app';
const RESUMO = '/financas/app/resumo';
const STATIC = ['/financas.webmanifest', '/img/financas/icon-192.png', '/img/financas/icon-512.png'];
const NETWORK_TIMEOUT_MS = 5000;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll(STATIC)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        const keys = await caches.keys();
        await Promise.all(keys.filter((k) => k.startsWith('financas-app-') && k !== CACHE).map((k) => caches.delete(k)));
        await self.clients.claim();
    })());
});

function withTimeout(promise, ms) {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('timeout')), ms);
        promise.then((v) => { clearTimeout(timer); resolve(v); }, (e) => { clearTimeout(timer); reject(e); });
    });
}

async function networkFirst(request, key) {
    const cache = await caches.open(CACHE);
    const network = fetch(request);
    try {
        const response = await withTimeout(network, NETWORK_TIMEOUT_MS);
        if (response.ok && !response.redirected) {
            await cache.put(key, response.clone());
        }
        return response;
    } catch {
        const cached = await cache.match(key);
        if (cached) {
            network.then((r) => r.ok && !r.redirected && cache.put(key, r)).catch(() => {});
            return cached;
        }
        return network;
    }
}

async function cacheFirst(request) {
    const cache = await caches.open(CACHE);
    const cached = await cache.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok) cache.put(request, response.clone());
    return response;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;

    if (request.mode === 'navigate' && (url.pathname === SHELL || url.pathname === SHELL + '/')) {
        event.respondWith(networkFirst(request, SHELL));
    } else if (url.pathname === RESUMO) {
        event.respondWith(networkFirst(request, RESUMO));
    } else if (STATIC.includes(url.pathname)) {
        event.respondWith(cacheFirst(request));
    }
});
