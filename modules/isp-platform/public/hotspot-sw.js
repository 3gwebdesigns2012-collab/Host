/* RemitOva captive-portal service worker (master feature set: installable portal, works on the walled garden).
   Strategy: network first for the portal shell (stylesheet + scripts) and for pages, with the cached copy as the
   fallback when the gateway blocks the internet before login. The shell is requested as /assets/portal/<file>?v=<content
   hash> and is cached under that full URL, so a release reaches a phone on its next visit — never one visit late.
   (The path moved from /assets/hotspot.* on purpose: workers up to v6 answered those paths from their cache and could
   not be replaced for up to a day, so a phone kept showing the release it had first opened the portal with.) */
const CACHE = 'remitova-portal-v7';
const SHELL = ['/isp/assets/portal/hotspot.css', '/isp/assets/portal/hotspot.js', '/isp/assets/portal/hotspot-templates.js', '/isp/assets/logo.svg'];
/* A gateway that silently drops packets must not hold the page hostage: fall back to the cache after this long. */
const TIMEOUT_MS = 2500;
const DEADLINE_MS = 8000;
self.addEventListener('install', (event) => { event.waitUntil(self.skipWaiting()); });
self.addEventListener('activate', (event) => { event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim())); });
/* The network copy is stored only when it really is the file we asked for: a gateway that answers a script request
   with its own (HTML) login page must never end up in the shell cache. */
function fromNetwork(req, key, type) {
  return fetch(req).then((res) => {
    const ok = res && res.ok && (!type || String(res.headers.get('content-type') || '').indexOf(type) >= 0);
    if (ok) { const copy = res.clone(); caches.open(CACHE).then((c) => c.put(key, copy)).catch(() => {}); }
    return res;
  });
}
function fromCache(key) {
  return caches.open(CACHE).then((c) => c.match(key).then((hit) => hit || (key.indexOf('?') > 0 ? c.match(key.split('?')[0]) : null)));
}
function networkFirst(req, key, type) {
  const net = fromNetwork(req, key, type).catch(() => null);
  const late = net.then((res) => res || Response.error());
  const timer = new Promise((resolve) => setTimeout(() => resolve(null), TIMEOUT_MS));
  // Nothing cached and a gateway that never answers: fail like the network would instead of hanging the page.
  const deadline = new Promise((resolve) => setTimeout(() => resolve(Response.error()), DEADLINE_MS));
  return Promise.race([net, timer]).then((res) => res || fromCache(key).then((hit) => hit || Promise.race([late, deadline])));
}
self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') { return; }
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }
  if (SHELL.includes(url.pathname)) {
    const type = url.pathname.endsWith('.css') ? 'text/css' : (url.pathname.endsWith('.js') ? 'javascript' : '');
    event.respondWith(networkFirst(req, url.pathname + url.search, type));
    return;
  }
  if (req.mode === 'navigate') {
    // One cached page per portal path, so a device that opens the portal again without internet still sees it.
    event.respondWith(networkFirst(req, url.pathname, 'text/html'));
  }
});
