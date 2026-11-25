/* E-Moriawase service worker — makes the station pages installable as full-screen apps.
 * Data must always be live, so NOTHING is cached: every request goes to the network.
 * Only when a page can't be loaded at all (network down) a small "offline" page is shown
 * that retries by itself, instead of the browser's error screen. */
'use strict';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

const OFFLINE_HTML = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Offline · E-Moriawase</title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#F7F7F8;
font:16px/1.5 system-ui,sans-serif;color:#111113;text-align:center}div{padding:24px}
b{display:block;font-size:22px;margin-bottom:8px}span{color:#6E6E76}</style></head>
<body><div><b>No connection to the server</b><span>Retrying automatically…</span></div>
<script>setTimeout(function(){location.reload()},5000)</script></body></html>`;

self.addEventListener('fetch', (e) => {
  if (e.request.mode !== 'navigate') return;   // API calls, scripts, styles: browser default (network)
  e.respondWith(
    fetch(e.request).catch(() => new Response(OFFLINE_HTML, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }))
  );
});
