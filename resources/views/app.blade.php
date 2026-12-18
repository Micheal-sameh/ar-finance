<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="theme-color" content="#52758A">
        <meta name="color-scheme" content="light">
        <style>
            /* Instant splash: painted from the HTML alone, before the JS bundle loads, so the PWA never shows a blank/black screen. */
            html, body { background: #fff; margin: 0; }
            #app:empty { position: fixed; inset: 0; display: flex; align-items: center; justify-content: center; background: #fff; }
            #app:empty::before { content: ""; width: 96px; height: 96px; background: url("/icons/icon-192.png?v=2") center / contain no-repeat; animation: app-splash-pulse 1.2s ease-in-out infinite; }
            @keyframes app-splash-pulse { 0%, 100% { opacity: .55; transform: scale(.96); } 50% { opacity: 1; transform: scale(1); } }
        </style>
        <link rel="icon" href="/favicon.ico?v=2" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png?v=2">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png?v=2">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="AR finance">

        <title inertia>{{ config('app.name', 'Avarewase Finance') }}</title>

        {{-- Fonts load without blocking first paint, so the splash above shows instantly even on a slow link. --}}
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" media="print" onload="this.media='all'">
        <noscript><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap"></noscript>

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
