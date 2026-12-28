<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>WageWatchers</title>
    <script defer src="/choose.js"></script>
    <style>body{display:grid;place-items:center;min-height:90vh;font:600 1.25rem system-ui}a{color:#5946e7;display:flex;align-items:center;gap:12px}</style>
</head>
<body>
    <a id="continue" href="/{{ $locale }}/{{ $path }}" data-languages="{{ implode(',', $languages) }}">
        <img alt="" src="/prism.webp" width="49" height="36"> WageWatchers →
    </a>
</body>
</html>
