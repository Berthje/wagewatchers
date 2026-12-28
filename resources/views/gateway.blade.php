@php
    $code = $status ?? null;
    $column = ['en' => 0, 'nl' => 1, 'fr' => 2, 'de' => 3][$locale] ?? 0;
    $heading = match ($code) {
        null => ['Welcome', 'Welkom', 'Bienvenue', 'Willkommen'],
        400, 422 => ['This link has an invalid filter', 'Deze link bevat een ongeldig filter', 'Un filtre de ce lien est invalide', 'Dieser Link enthält einen ungültigen Filter'],
        404, 410 => ['Page not found', 'Pagina niet gevonden', 'Page introuvable', 'Seite nicht gefunden'],
        419 => ['Your session expired', 'Je sessie is verlopen', 'Votre session a expiré', 'Deine Sitzung ist abgelaufen'],
        429 => ['Please try again shortly', 'Probeer het straks opnieuw', 'Réessayez dans un instant', 'Versuche es gleich noch einmal'],
        default => ['This page is unavailable', 'Deze pagina is niet beschikbaar', 'Cette page est indisponible', 'Diese Seite ist nicht verfügbar'],
    };
    $message = match ($code) {
        null => ['Compare pay across Europe.', 'Vergelijk lonen in Europa.', 'Comparez les salaires en Europe.', 'Vergleiche Gehälter in Europa.'],
        400, 422 => [
            'Start a new comparison and choose your filters again.',
            'Start een nieuwe vergelijking en kies je filters opnieuw.',
            'Relancez la comparaison et sélectionnez vos filtres.',
            'Starte einen neuen Vergleich und wähle deine Filter erneut.',
        ],
        404, 410 => [
            'The link may have changed, or this edition may not be out yet.',
            'De link kan gewijzigd zijn of deze editie is nog niet verschenen.',
            'Le lien a peut-être changé ou cette édition n’est pas encore parue.',
            'Der Link hat sich eventuell geändert oder diese Ausgabe ist noch nicht erschienen.',
        ],
        419 => [
            'Open WageWatchers again to start a new session.',
            'Open WageWatchers opnieuw om een nieuwe sessie te starten.',
            'Ouvrez à nouveau WageWatchers pour démarrer une session.',
            'Öffne WageWatchers erneut, um eine Sitzung zu starten.',
        ],
        429 => [
            'Too many requests arrived at once. Wait a moment before reloading.',
            'Er zijn te veel verzoeken tegelijk. Wacht even voor je de pagina vernieuwt.',
            'Trop de requêtes simultanées. Patientez avant de recharger la page.',
            'Zu viele Anfragen auf einmal. Warte kurz, bevor du die Seite neu lädst.',
        ],
        default => [
            'Please try again in a few minutes.',
            'Probeer het over enkele minuten opnieuw.',
            'Réessayez dans quelques minutes.',
            'Bitte versuche es in ein paar Minuten erneut.',
        ],
    };
    $cta = $code
        ? ['Explore pay', 'Bekijk lonen', 'Explorer les salaires', 'Gehälter ansehen']
        : ['Continue', 'Verder', 'Continuer', 'Weiter'];
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex,nofollow">
    <meta name="color-scheme" content="light dark">
    <title>{{ $heading[$column] }} · WageWatchers</title>
    <link rel="icon" type="image/webp" href="/prism.webp">
    <script src="/appearance.js"></script>
    @unless($code)<script defer src="/choose.js"></script>@endunless
    <style>
        :root { color-scheme:light dark; font-family:system-ui,sans-serif; color:light-dark(#171732,#f3f3ff) }
        :root[data-appearance=light] { color-scheme:light }
        :root[data-appearance=dark] { color-scheme:dark }
        body {
            margin:0; display:grid; min-height:100vh; min-height:100svh; place-items:center;
            background:radial-gradient(ellipse at 9% 80%,light-dark(#e2f0ff,#142940),transparent 44%),
                radial-gradient(ellipse at 78% 12%,light-dark(#ede5ff,#31255c),transparent 46%),
                light-dark(#fcfcff,#141424);
        }
        main { padding:clamp(22px,6vw,80px); max-width:32rem; text-align:center }
        .brand { display:flex; align-items:center; justify-content:center; gap:9px; font-size:1.26rem; font-weight:750; letter-spacing:-.05em; margin-bottom:clamp(3rem,9vh,6rem) }
        .code { color:light-dark(#5642df,#b4abff); font-size:.94rem; font-weight:700; letter-spacing:.12em }
        h1 { font-size:clamp(2rem,4vw,3rem); line-height:1.12; letter-spacing:-.05em; text-wrap:balance; margin:.75rem 0 }
        p { color:light-dark(#4b4d6e,#c0c2db); line-height:1.6; margin:1.25rem auto 2rem; max-width:25rem; text-wrap:pretty }
        a { display:inline-flex; align-items:center; gap:14px; padding:14px 22px; background:#5846e3; color:white; font-size:.97rem;
            font-weight:650; border-radius:40px; text-decoration:none; box-shadow:0 6px 21px #5846e328 }
        a:hover { background:#4632d6 }
        a:focus-visible { outline:3px solid light-dark(#5642df,#b4abff); outline-offset:4px }
    </style>
</head>
<body>
    <main>
        <div class="brand"><img alt="" src="/prism.webp" width="49" height="36"> WageWatchers</div>
        @if($code)<span class="code">{{ $code }}</span>@endif
        <h1>{{ $heading[$column] }}</h1>
        <p>{{ $message[$column] }}</p>
        <a id="continue" href="/{{ $locale }}/{{ $path ?? 'explore' }}" data-languages="{{ implode(',', $languages ?? []) }}">
            {{ $cta[$column] }}
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
        </a>
    </main>
</body>
</html>
