const CACHE_NAME = 'savi-pwa-v1';
const DYNAMIC_CACHE_NAME = 'savi-dynamic-v1';

// Risorse statiche da mettere in cache subito (App Shell)
const STATIC_ASSETS = [
    '/',
    '/index.html',
    '/menu.html',
    '/style.css',
    '/js/main.js',
    '/js/api.js',
    '/js/ui.js',
    '/js/config.js',
    '/js/translations.js',
    '/js/analytics.js',
    '/favicon.png',
    'https://cdn.tailwindcss.com',
    'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css',
    'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js'
];

// Installa il Service Worker e pre-cacha gli asset statici
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME).then(cache => {
            console.log('[SW] Pre-caching offline page');
            return cache.addAll(STATIC_ASSETS);
        })
    );
    // Forza l'attivazione immediata del nuovo SW
    self.skipWaiting();
});

// Pulisce cache vecchie
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(keys => {
            return Promise.all(
                keys.filter(key => key !== CACHE_NAME && key !== DYNAMIC_CACHE_NAME)
                    .map(key => caches.delete(key))
            );
        })
    );
    self.clients.claim();
});

// Strategia di fetching
self.addEventListener('fetch', event => {
    const req = event.request;
    const url = new URL(req.url);

    // 1. Ignoriamo richieste non GET e file amministrativi (.php)
    if (req.method !== 'GET' || url.pathname.endsWith('.php') || url.pathname.includes('/api/')) {
        return; // Lascia che il browser faccia la richiesta normale (Network Only)
    }

    // 2. Dati Dinamici (menu.json, hero.json, categories.json)
    // Strategia: Network First, fallback to Cache
    // Prova prima la rete per avere i dati freschi, se fallisce o sei offline usa la cache
    if (url.pathname.endsWith('.json') && !url.pathname.includes('manifest.json')) {
        event.respondWith(
            fetch(req)
                .then(res => {
                    const resClone = res.clone();
                    caches.open(DYNAMIC_CACHE_NAME).then(cache => cache.put(req, resClone));
                    return res;
                })
                .catch(() => caches.match(req))
        );
        return;
    }

    // 3. Immagini caricate dagli utenti (upload_img/...)
    // Strategia: Cache First (con fallback a Rete e salvataggio in cache)
    if (url.pathname.includes('/upload_img/') || req.destination === 'image') {
        event.respondWith(
            caches.match(req).then(cachedRes => {
                return cachedRes || fetch(req).then(fetchRes => {
                    return caches.open(DYNAMIC_CACHE_NAME).then(cache => {
                        cache.put(req, fetchRes.clone());
                        return fetchRes;
                    });
                });
            })
        );
        return;
    }

    // 4. Per il resto (HTML, JS, CSS) -> Cache First
    event.respondWith(
        caches.match(req).then(cachedRes => {
            return cachedRes || fetch(req).then(fetchRes => {
                return caches.open(DYNAMIC_CACHE_NAME).then(cache => {
                    cache.put(req, fetchRes.clone());
                    return fetchRes;
                });
            });
        })
    );
});
