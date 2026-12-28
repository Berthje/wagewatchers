<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" type="image/webp" href="/prism.webp">
    <script src="/appearance.js"></script>
    @vite(['resources/js/app.ts', 'resources/js/pages/'.$page['component'].'.vue'])
    @inertiaHead
</head>
<body>
    @include('no-script', ['component' => $page['component']])
    @inertia
</body>
</html>
