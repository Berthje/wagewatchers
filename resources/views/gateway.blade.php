@php
    $code = $status ?? null;
    $missing = in_array($code, [404], true);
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
            'We lost track of this page. Luckily, we still know where the salaries are.',
            'Deze pagina zijn we even kwijt. Gelukkig weten we de lonen wel te vinden.',
            'On a perdu la trace de cette page. Heureusement, on sait où trouver les salaires.',
            'Diese Seite ist uns entwischt. Zum Glück wissen wir, wo die Gehälter sind.',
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
        .brand { color:inherit; text-decoration:none; width:fit-content; margin-inline:auto; border-radius:12px }
        .cta { display:inline-flex; align-items:center; gap:14px; padding:14px 22px; background:#5846e3; color:white; font-size:.97rem;
            font-weight:650; border-radius:40px; text-decoration:none; box-shadow:0 6px 21px #5846e328 }
        .cta:hover { background:#4632d6 }
        a:focus-visible { outline:3px solid light-dark(#5642df,#b4abff); outline-offset:4px }
        @if($missing)
        main { padding-block:clamp(28px,6svh,78px); max-width:39rem }
        .brand { margin-bottom:clamp(24px,6.2svh,68px) }
        .lost { position:relative; margin:0 auto clamp(16px,3.8svh,42px); width:min(73vw,27rem) }
        .lost svg { display:block; width:100%; overflow:visible }
        .heart { position:absolute; width:37%; height:auto; top:12.4%; left:31.5%; transform:rotate(-5deg);
            filter:drop-shadow(0 11px 9px #6240ef26) }
        .screen-reader { position:absolute; width:1px; height:1px; overflow:hidden; clip-path:inset(50%); white-space:nowrap }
        p { max-width:24rem; text-wrap:balance; margin-top:1rem }
        @media (prefers-reduced-motion:no-preference) {
            .heart { animation:float 6s ease-in-out infinite }
            .spark { transform-box:fill-box; transform-origin:center; animation:glint 4s ease-in-out infinite alternate }
            .second { animation-delay:-2.2s }
            .cta { transition:transform .2s,box-shadow .2s }
            .cta:hover { transform:translateY(-2px); box-shadow:0 10px 24px #5846e344 }
            .cta svg { transition:transform .2s }
            .cta:hover svg { transform:translateX(3px) }
            @keyframes float { 50% { transform:translateY(-5%) rotate(2deg) } }
            @keyframes glint { 0% { opacity:.64; transform:scale(.8) } 60%,100% { opacity:1; transform:scale(1.05) } }
        }
        @endif
    </style>
</head>
<body>
    <main>
        <a class="brand" href="/{{ $locale }}/explore"><img alt="" src="/prism.webp" width="49" height="36"> WageWatchers</a>
        @if($missing)
            <span class="screen-reader">{{ $code }}</span>
            @include('missing-art')
        @elseif($code)
            <span class="code">{{ $code }}</span>
        @endif
        <h1>{{ $heading[$column] }}</h1>
        <p>{{ $message[$column] }}</p>
        <a class="cta" id="continue" href="/{{ $locale }}/{{ $path ?? 'explore' }}" data-languages="{{ implode(',', $languages ?? []) }}">
            {{ $cta[$column] }}
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-7-7 7 7-7 7"/></svg>
        </a>
    </main>
</body>
</html>
