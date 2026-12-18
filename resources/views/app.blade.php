<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <meta name="theme-color" content="#52758A">
        <meta name="color-scheme" content="light">
        <style>
            /* Instant splash: painted from the HTML alone, before the JS bundle loads, so the PWA never shows a blank/black screen. */
            html, body { background: #fff; margin: 0; }
            #app:empty { position: fixed; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px; background: #fff; }
            #app:empty::before { content: ""; width: 96px; height: 96px; background: url("/icons/icon-192.png?v=2") center / contain no-repeat; animation: app-splash-pulse 1.2s ease-in-out infinite; }
            #app:empty::after { content: "Ava Rewase\A Finance"; white-space: pre; text-align: center; font: 600 20px/26px -apple-system, "Segoe UI", system-ui, sans-serif; color: #52758A; }
            @keyframes app-splash-pulse { 0%, 100% { opacity: .55; transform: scale(.96); } 50% { opacity: 1; transform: scale(1); } }
        </style>
        <link rel="icon" href="/favicon.ico?v=2" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png?v=2">
        <link rel="manifest" href="/manifest.webmanifest">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png?v=2">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        {{-- iOS shows these (not the page) while a home-screen app launches; without them it is a black screen. Generated: white + centred logo, one per device size (css width, css height, pixel ratio). --}}
        @foreach ([[440, 956, 3], [402, 874, 3], [430, 932, 3], [393, 852, 3], [428, 926, 3], [390, 844, 3], [375, 812, 3], [414, 896, 3], [414, 896, 2], [414, 736, 3], [375, 667, 2], [320, 568, 2], [834, 1194, 2], [1024, 1366, 2], [820, 1180, 2], [810, 1080, 2], [768, 1024, 2], [834, 1112, 2]] as [$width, $height, $ratio])
        @foreach (['light', 'dark'] as $mode)
            <link rel="apple-touch-startup-image" href="/splash/splash-{{ $width * $ratio }}x{{ $height * $ratio }}.png" media="(device-width: {{ $width }}px) and (device-height: {{ $height }}px) and (-webkit-device-pixel-ratio: {{ $ratio }}) and (orientation: portrait) and (prefers-color-scheme: {{ $mode }})">
        @endforeach
        @endforeach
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
