/*
 * Service worker: caches only static, content-hashed assets (build output,
 * icons) so the app shell loads fast. HTML, Inertia and API responses are
 * never cached because they hold tenant-specific financial data.
 * Bump CACHE_VERSION to invalidate old caches.
 */
const CACHE_VERSION = 'v2';
const STATIC_CACHE = `static-${CACHE_VERSION}`;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/icons/icon-192.png?v=2', '/icons/icon-512.png?v=2'];

/*
 * Launch splash shell (iOS black-screen experiment). A cold PWA launch waits
 * on the network for the first HTML byte, and iOS shows black meanwhile. For
 * a launch of exactly "/" we answer instantly from here with a tiny logo
 * page that then navigates to "/?sw=0" (a bypass URL this worker lets
 * through to the network). The browser keeps showing the shell until the
 * real page is ready, so there is no black gap. Set to false to turn the
 * experiment off (a redeployed sw.js replaces the old worker on next launch).
 */
const LAUNCH_SHELL_ENABLED = true;
const LAUNCH_BYPASS_PARAM = 'sw';

function isAppLaunch(request, url) {
    return LAUNCH_SHELL_ENABLED && request.mode === 'navigate' && url.origin === self.location.origin && url.pathname === '/' && url.search === '';
}

// Keep the splash CSS in step with the #app:empty splash in resources/views/app.blade.php.
function launchShell() {
    const target = `/?${LAUNCH_BYPASS_PARAM}=0`;
    const html = `<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#52758A"><meta name="color-scheme" content="light"><title>AR finance</title>
<style>
html,body{margin:0;background:#fff}
body{position:fixed;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:16px}
.logo{width:96px;height:96px;background:url("/icons/icon-192.png?v=2") center/contain no-repeat;animation:pulse 1.2s ease-in-out infinite}
.name{text-align:center;font:600 20px/26px -apple-system,"Segoe UI",system-ui,sans-serif;color:#52758A}
.retry{position:fixed;left:0;right:0;bottom:12vh;text-align:center;font:500 15px -apple-system,system-ui,sans-serif;color:#52758A;visibility:hidden}
@keyframes pulse{0%,100%{opacity:.55;transform:scale(.96)}50%{opacity:1;transform:scale(1)}}
</style></head>
<body><div class="logo"></div><div class="name">Ava Rewase<br>Finance</div><a class="retry" id="retry" href="${target}">Tap to continue</a>
<script>location.replace(${JSON.stringify(target)});setTimeout(function(){document.getElementById('retry').style.visibility='visible'},8000);</script>
<noscript><meta http-equiv="refresh" content="0;url=${target}"></noscript>
</body></html>`;

    return new Response(html, { headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' } });
}

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== STATIC_CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);

    if (request.mode === 'navigate') {
        if (isAppLaunch(request, url)) {
            event.respondWith(launchShell());

            return;
        }

        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));

        return;
    }

    const isStatic = url.origin === self.location.origin && (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/'));
    const isFont = url.hostname === 'fonts.bunny.net';

    if (!isStatic && !isFont) {
        return;
    }

    event.respondWith(
        caches.match(request).then(
            (cached) =>
                cached ||
                fetch(request).then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                    }

                    return response;
                }),
        ),
    );
});
