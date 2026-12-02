/* Another Level Operations Portal - Scoped PWA Service Worker (/panel/ ONLY) */
const CACHE_NAME = 'al-panel-pwa-v1';
const STATIC_ASSETS = [
  '/panel/manifest.webmanifest',
  '/panel/icons/icon-192.png',
  '/panel/icons/icon-512.png',
  '/panel/icons/apple-touch-icon.png'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Only handle same-origin GET requests inside /panel/
  if (req.method !== 'GET' || url.origin !== self.location.origin || !url.pathname.startsWith('/panel/')) {
    return;
  }

  // Static icons & manifest: cache-first
  if (url.pathname.startsWith('/panel/icons/') || url.pathname.endsWith('manifest.webmanifest')) {
    event.respondWith(
      caches.match(req).then((cached) => cached || fetch(req).then((resp) => {
        if (resp && resp.ok) {
          const clone = resp.clone();
          caches.open(CACHE_NAME).then((c) => c.put(req, clone));
        }
        return resp;
      }))
    );
    return;
  }

  // Dynamic PHP pages & CSS: network-first (always fresh leads, bookings & sessions)
  event.respondWith(
    fetch(req).catch(() => {
      if (req.mode === 'navigate') {
        return new Response(
          `<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline — Another Level Portal</title><style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#10161A;color:#fff;font-family:-apple-system,BlinkMacSystemFont,sans-serif;padding:24px;text-align:center}.card{max-width:340px;background:#1A2228;border:1px solid rgba(255,255,255,.1);border-radius:14px;padding:28px 24px}h1{font-size:20px;margin:0 0 8px}p{font-size:14px;color:#94A3B8;line-height:1.5;margin:0 0 20px}button{background:#4F6B42;color:#fff;border:none;padding:12px 24px;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;width:100%}</style></head><body><div class="card"><h1>No Internet Connection</h1><p>Please check your Wi-Fi or mobile data to load the latest bookings and leads.</p><button onclick="location.reload()">Try Again</button></div></body></html>`,
          { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
        );
      }
      return caches.match(req);
    })
  );
});
