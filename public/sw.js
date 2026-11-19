/*
 * UrbanBnB service worker. Deliberately minimal: it never caches pages, so
 * prices, availability and bookings are always live. Its only job is a
 * friendly screen when the phone has no connection, instead of Chrome's error.
 */
const OFFLINE_HTML = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title>You're offline</title>
<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;text-align:center;color:#1A1A1A}
button{margin-top:16px;padding:12px 22px;border:0;border-radius:999px;background:#16C047;color:#04280F;font-weight:700;font-size:15px}</style></head>
<body><div><h1 style="font-size:20px">You're offline</h1><p style="color:#6A6A6A">Check your internet connection and try again.</p>
<button onclick="location.reload()">Try again</button></div></body></html>`;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') return;
  event.respondWith(
    fetch(event.request).catch(() => new Response(OFFLINE_HTML, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }))
  );
});
