@php
    $locale = app()->getLocale();
    $column = ['en' => 0, 'nl' => 1, 'fr' => 2, 'de' => 3][$locale] ?? 0;
    $private = in_array($component, ['Feedback', 'Manage', 'Share'], true);
    $headline = ['WageWatchers · Read only', 'WageWatchers · Alleen lezen', 'WageWatchers · Lecture seule', 'WageWatchers · Leseansicht'];
    $note = $private ? [
        'Enable JavaScript to use this private page. Keep your recovery link to yourself.',
        'Schakel JavaScript in voor deze privépagina. Houd je herstellink voor jezelf.',
        'Activez JavaScript pour accéder à cette page privée. Gardez votre lien de récupération secret.',
        'Aktiviere JavaScript für diese private Seite. Bewahre deinen Wiederherstellungslink sicher auf.',
    ] : [
        'You can read public figures and tables. Enable JavaScript for filters and private actions.',
        'Je kunt de cijfers en tabellen lezen. Schakel JavaScript in voor filters en privéacties.',
        'Les chiffres et tableaux restent accessibles. Activez JavaScript pour les filtres et les actions privées.',
        'Zahlen und Tabellen sind lesbar. Aktiviere JavaScript für Filter und private Aktionen.',
    ];
    $explore = ['Explore pay', 'Bekijk lonen', 'Explorer les salaires', 'Gehälter ansehen'];
    $method = ['How it works', 'Zo werkt het', 'Méthode', 'So funktioniert es'];
@endphp
<noscript>
    <style>
        .static-note { color:var(--ink,#282649); background:var(--wash,#f7f8fe); line-height:1.55; padding:16px 5%; font:15px/1.6 system-ui,sans-serif }
        .static-note a { color:var(--violet,#5642df); text-decoration:underline; display:inline-block; padding:7px 16px 5px 0 }
        #app .topbar, #app .skip, #app .nav-actions, #app .footer, #app .open-filter, #app .control-line,
        #app .compare-button, #app .list-title button, #app .list-tools, #app .list-wrap .check,
        #app .edition .share, #app .edition .switches, #app .hud, #app .edition .join,
        #app .text-action:is(button), #app .measure-label svg, #app .chip-line .select-chevron, #app .hero-heading button svg,
        #app .unpublished a.btn, #app .unpublished button { display:none !important }
        #app button, #app .dist-plot { pointer-events:none; cursor:default }
        @if($private) #app { display:none !important } @endif
    </style>
    <section class="static-note" aria-label="WageWatchers">
        <strong>{{ $headline[$column] }}</strong>
        <div>{{ $note[$column] }}</div>
        <a href="/{{ $locale }}/explore">{{ $explore[$column] }}</a>
        @if (isset($page['props']['edition']))
            <a href="/{{ $locale }}/wrapped/{{ $page['props']['edition'] }}">Wrapped</a>
        @endif
        <a href="/{{ $locale }}/method">{{ $method[$column] }}</a>
        <a href="/{{ $locale }}/donate">♥ WageWatchers</a>
    </section>
</noscript>
