// Sanket SaaS service worker: cache the app shell for offline read-only use.
// Payments, attendance saves and marks submission need internet (per the spec).
const CACHE = 'sanket-v13';
const SHELL = ['index.php', 'assets/style.css', 'assets/app.js', 'assets/react.production.min.js', 'assets/react-dom.production.min.js', 'manifest.json'];
self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).catch(() => {}));
  self.skipWaiting();
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))));
  self.clients.claim();
});
self.addEventListener('fetch', (e) => {
  if (e.request.method !== 'GET') return; // never cache POST (payments/marks/attendance)
  e.respondWith(
    fetch(e.request).then((res) => {
      const copy = res.clone();
      caches.open(CACHE).then((c) => c.put(e.request, copy)).catch(() => {});
      return res;
    }).catch(() => caches.match(e.request))
  );
});
