# WageWatchers Wrapped

## Reading an edition

The public page is `/{locale}/wrapped/{year}`. Only one edition opens, for exactly three weeks in `Europe/Brussels`. It opens at 00:00 on 20 December and closes at 00:00 on 10 January. The edition year stays the same through 9 January. The 2026 window therefore runs from `2026-12-19T23:00:00Z` up to, but excluding, `2027-01-09T23:00:00Z`.

`CurrentEdition` gates the localized page, neutral language redirect and social card before and after rendering. All return 404 outside the window or for any other year. The application marks these responses private and no-store. Card cache lifetime is bounded by the closing time. The only year-round exception is the isolated local `ww_demo` preview, which shows one fictional edition.

The server supplies the current `edition` and `editionEndsAt` in UTC milliseconds on every page, including partial updates. Both values are null off-season. Desktop, mobile and no-script links follow that state. Open tabs retire the link at expiry and check again on focus, visibility changes and history restoration. An expired report gives way to Explore in the same language. Browsers without scripts receive a timed refresh. Previously saved or externally cached material remains outside the application's control.

January through November are the effective pay months. Matched comparisons use the same months one year earlier. Historical editions remain available to the internal publisher. The public report contains just the prior median, sample band and matched benefit rates with their response bands for year-over-year comparisons. See [the publication contract](publications.md) for cutoffs, corrections, suppression and scoring.

Changing the work arrangement, pay measure or country requests a fresh report. The area and scale toggles only change the visualisation. A direct link with additional filters retains the selection and identifies it on the page. The visitor can explicitly clear these filters.

- Submission bands count first contributions. The cross-country figure comes from the independently screened `map_submission_band`. A fallback country figure carries its country code.
- Pay and benefit comparisons use eligible packages. Cities and regions are published aggregate cells. The location list, labels and counts use approved places for which a public centre exists. Country coverage counts countries with released national summaries.
- Volume uses the square root of the released band’s lower bound. Pay uses the published median on a linear scale starting at zero. The height domain stays fixed for a given measure and track while navigating. A missing value does not create a zero-height observation.
- The change in pay compares two rounded medians. Composition may differ across editions. The work panels use the actual individual measures, with sole traders and companies shown independently. Turnover, invoice rates, salaries and awards have separate meanings.
- Benefit percentages exclude unknown responses. Changes in percentage points require the same benefit within the selected country, with approved rates and response bands in both years.
- A gap in a median breaks its line. An unavailable quartile breaks the middle-50% ribbon. The accessible table retains the named bands, published amounts and denominators.
- Remote and on-site comparisons use only independently approved matched `work_pairs`. They hold country, metric, job family, experience and hours band constant. The reader sees a methodology note when no pairs qualify.

Sharing sends the public edition title and a canonical URL via Web Share, or offers a selectable URL and copy action. The link is constructed from the configured public origin, locale and year. It contains no filters, selected place, private URL fragment or individual amount. There is no automatic social posting.

## Rendering

`Globe.vue` owns the controls and accessible list. `lib/wrapped/useGlobe.ts` handles pointer capture, optional touch interaction, keyboard controls, motion preferences, visibility and cleanup. The globe starts still. The visitor can use drag or arrow keys, plus and minus, Home, zoom buttons, location search, and the complete HTML location table. On phones the interaction switch enables touch rotation and pinch. Done and Escape release that mode.

The sphere uses a perspective camera aligned to geographic unit normals. Dots and labels share a projection and a tangent horizon. The underlying shape and colour use CSS. The geographic samples use a single point pass, with a second instanced pass for the luminous stems. Their geographic anchors move with the planet while their lengths stay in screen units. The renderer does no continuous idle drawing.

At continental scale, show at most one real place per country. Prioritise the selected place, followed by featured hubs and then larger public volume bands. Nearby tips lean apart while the bases stay fixed on the map. A stem always refers to a single place. Zooming in relaxes the spacing rule and reveals more places without changing the domain, totals or table. A phone shows at most three marks at continental scale, five at regional scale and eight when fully zoomed. A larger screen has limits of five, eight and twelve. The search and table always cover every released location, including ones hidden by that limit. The current place gets a fixed readout on small screens and a floating card on wider screens.

The first paint uses a generated SVG for the land and an overlay of approved marks. An intersection observer starts the local binary geography request. The Three.js module loads dynamically after a WebGL 2 capability check. Reduced-motion, data-saver and forced-colour settings start in the two-dimensional view. A timeout or context loss returns to the projected canvas and SVG overlay. If geography cannot load, the first frame and location table remain available. No third-party map, geocoding service or GPU telemetry runs in the browser.

The engineering targets are 180 KiB compressed initial JavaScript, 230 KiB additional compressed WebGL code, 90 KiB compressed geography and 35 KiB of initial approved locations. Count static dependencies once across the app entry and Wrapped route, then measure the runtime import separately. Frame rates depend on the device. Recheck actual production output after changing shared dependencies.

## Share cards

The 1,200 × 630 PNG at `/{locale}/wrapped/{year}/card.png` contains only the brand, a caption, the edition year and a geography layer generated from public coastlines. Sharing platforms can retain a cached image long after someone withdraws a submission. This is why the card contains no salary, selected location or counter. After changing geography, regenerate the card background with `node scripts/brand/cover.mjs` using Playwright Chromium or `CHROME_PATH`, then change the cache version in `EditionCardController`. Generated assets are committed. Serving a card requires the PHP GD extension and the bundled fonts.

## Regenerating geography

The coastline derives from [Natural Earth public-domain land](https://www.naturalearthdata.com/about/terms-of-use/) at 1:50 million via [world-atlas](https://github.com/topojson/world-atlas). The offline generator resolves the antimeridian and samples parallels at intervals adjusted by latitude. A bit represents land or sea at each point. The browser reconstructs normals using the same sample order. Regenerate the SVG and binary together after changing the grid, camera projection or Europe preset.

The city and region centres derive from [GeoNames country extracts](https://www.geonames.org/export/) under [Creative Commons Attribution 4.0](https://creativecommons.org/licenses/by/4.0/). The generator selects a reviewed set of public populated place and administrative area identifiers, verifies country and feature class, and rounds WGS84 latitude and longitude to two decimal places. The [GeoNames format reference](https://download.geonames.org/export/dump/readme.txt) describes the source fields. Place labels come from the local catalogue. No personal coordinates or full source dumps belong in the repository.

Run from the repository root with Node.js supporting native TypeScript stripping. The following PowerShell commands keep build-only packages and public source extracts outside the application. GeoNames maintains rolling exports, so review the coordinate diff when refreshing.

```powershell
$geo = Join-Path ([System.IO.Path]::GetTempPath()) ('ww-globe-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $geo | Out-Null
npm.cmd install --prefix $geo --ignore-scripts --no-audit --no-fund world-atlas@2.0.2 topojson-client@3.1.0 d3-geo@3.1.2
node.exe scripts/globe/build.mjs $geo

foreach ($code in 'BE', 'NL') {
    $archive = Join-Path $geo "$code.zip"
    Invoke-WebRequest -Uri "https://download.geonames.org/export/dump/$code.zip" -OutFile $archive
    Expand-Archive -LiteralPath $archive -DestinationPath $geo -Force
}
node.exe scripts/globe/centres.mjs $geo
```

The generated files are `public/wrapped/land-v1.bin`, `public/wrapped/europe-v1.svg` and `resources/js/lib/wrapped/centres.ts`. Keep the two map assets on the same origin. Enable HTTP compression for the SVG and the binary land mask.

## Checks

```powershell
npm.cmd run typecheck
node_modules\.bin\vitest.cmd run tests/client/wrapped.test.ts tests/client/wrapped-season.test.ts
docker compose exec -T -e DB_DATABASE=ww_stats php vendor/bin/pest tests/Feature/WrappedSeasonTest.php tests/Feature/EditionCardTest.php tests/Feature/Publications/ScheduleTest.php tests/Feature/Publications/WrappedTest.php
```

The tests use synthetic summaries and public geographic data. They cover both Brussels boundaries, scheduled retries, stale links, pages restored from history, projection, clipping, masks, compressed geometry, band scales, hit testing, label bounds, multilingual copy, gaps in the curve and query-free sharing. Browser checks should include desktop and phone layouts, the empty edition, a rejected prior-year link, a narrow filtered group, interrupted WebGL startup, keyboard-only navigation, reduced motion and context loss. Confirm that each location’s name, basis, sample and median agree with its table row.

## world-atlas licence

```text
Copyright 2013-2019 Michael Bostock

Permission to use, copy, modify, and/or distribute this software for any purpose
with or without fee is hereby granted, provided that the above copyright notice
and this permission notice appear in all copies.

THE SOFTWARE IS PROVIDED "AS IS" AND THE AUTHOR DISCLAIMS ALL WARRANTIES WITH
REGARD TO THIS SOFTWARE INCLUDING ALL IMPLIED WARRANTIES OF MERCHANTABILITY AND
FITNESS. IN NO EVENT SHALL THE AUTHOR BE LIABLE FOR ANY SPECIAL, DIRECT,
INDIRECT, OR CONSEQUENTIAL DAMAGES OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS
OF USE, DATA OR PROFITS, WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER
TORTIOUS ACTION, ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF
THIS SOFTWARE.
```
