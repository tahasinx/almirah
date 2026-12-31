<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#7e2233">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    <script nonce="{{ Vite::cspNonce() }}">try{const t=localStorage.getItem('theme');if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.dataset.theme='dark'}catch{}</script>
    @viteReactRefresh
    @vite('resources/js/app.tsx')
    <meta name="description" content="Files for a team, on your own server.">
    <title data-inertia="">{{ config('app.name') }}</title>
    @inertiaHead
</head>
<body>
    @inertia
    <script nonce="{{ Vite::cspNonce() }}">window.__APP_NAME = "almirah";</script>
    <script src="/js/ping.js" defer></script>
    <script src="/js/thedev.js" defer></script>
</body>
</html>
