# Reproducing the release checks

Use a disposable local environment and fictional input. Keep the traffic on loopback. Browser tests check the server’s sandbox marker before creating entries. They use their own PostgreSQL database and visit the separate read-only preview for populated results. Traces, video and automatic screenshots are off to avoid retaining recovery codes.

## Local checks

With Node 24 and Docker Compose available, run `npm run local` once, then `npm run local:check`. The second command reuses the local keys, rebuilds the assets, prepares the three databases, verifies Inertia SSR and runs the standard checks. Use `npm.cmd` and `npx.cmd` in PowerShell if script execution is restricted.

To retest individual parts of a running development stack, use the commands below.

```sh
docker compose exec -T php composer validate --strict
docker compose exec -T php composer audit
docker compose exec -T php vendor/bin/pint --test
docker compose exec -T php vendor/bin/pest --compact
npm audit
npm run typecheck
npm test
npm run build:ssr
npm run check:assets
docker compose --profile ssr restart ssr
npm run test:e2e
```

The preview can use `docker compose --profile preview exec -T demo-php php artisan wagewatchers:rates` to enable the optional currency exercise. This fetches the ECB reference feed. The test skips conversion when the preview has no rates.

Use `npx playwright install chromium firefox webkit` to install the test browsers. On Windows the default Chromium run prefers the installed Chrome, and `CHROME_PATH` can override it. Run the engines in sequence because they share one sandbox.

```powershell
foreach ($engine in 'chromium','firefox','webkit') {
    $env:WW_BROWSER = $engine
    npm.cmd run test:e2e -- --output="test-results/$engine"
    if ($LASTEXITCODE) { throw "Browser check failed in $engine" }
}
Remove-Item Env:WW_BROWSER
```

## Results for the European release

| Check | Result and scope |
| --- | --- |
| Pest | 470 tests and 7,773 assertions passed. Covers decimal input, country and track isolation, benefits, ownership, access control, migration rehearsal, disclosure and invalidation. |
| Vitest | 65 tests passed across seven suites. |
| Chrome | 65 browser scenarios passed, including a two-touch zoom anchored near Brussels. |
| Firefox and WebKit | 64 passed in each. The two-touch scenario uses the Chromium DevTools protocol and is skipped in these engines. A WebKit timeout opening the freelance selector did not recur in seven isolated reruns or the full repeat. |
| Static and dependency checks | TypeScript, Pint and Composer validation passed. npm and Composer audits reported no advisories at test time. |
| Presentation | The browser suites check representative widths from 320 to 1,440 CSS pixels, keyboard focus, touch, reduced motion, fallback rendering and both color schemes. Axe checks selected states against WCAG A and AA rules through 2.2. |
| Runtime | The isolated production build served all eight routes in each of four languages with SSR, canonical URLs, language alternates and matching assets. A separate HTTPS drill checked the two-browser lifecycle, an unavailable session store and an unavailable renderer. |
| Recovery | The drills covered logical restoration with withdrawal reconciliation, a repeated import with zero new origins, migration rollback, encrypted WAL replay to a named point and a timestamp, and rejection of damaged recovery inputs. |

These results are a dated baseline. Browser engines on a workstation cannot demonstrate physical-device performance. Automated accessibility checks cover only some requirements. Repeat manual checks with a real phone, screen reader, keyboard, 200% zoom and enlarged text when changing a view.

## Performance checks

`scripts/check-assets.mjs` follows static imports in the Vite manifest, counts each file once per page and fails if WebGL enters the initial bundle. The values below are KiB after gzip. They exclude fonts, imagery, HTML and network overhead.

| Route | Initial JavaScript | Initial CSS |
| --- | ---: | ---: |
| Explore | 142.3 | 14.9 |
| Share and compare | 177.1 | 15.4 |
| My entries | 159.1 | 13.3 |
| Feedback | 136.4 | 10.9 |
| Method | 106.8 | 9.8 |
| Donate | 97.7 | 10.1 |
| Wrapped | 152.9 | 16.1 |
| Per-route ceiling | 180 | 24 |

The optional WebGL bundle measured 130.6 KiB against 230 KiB. Globe geometry and the SVG fallback together measured 45.4 KiB against 90 KiB.

Run this additional test separately. It requires the local `ww_stats` test database.

```sh
docker compose exec -T -e DB_DATABASE=ww_stats php php -d memory_limit=192M vendor/bin/pest tests/Feature/Publications/ScaleBenchmark.php --compact
```

The local run passed eight assertions. It wrote 3,072 synthetic employee series across two years, eight occupations and two countries. A single publication took 10.36 seconds and 100.85 MiB of additional peak PHP memory. It produced 43,008 internal scores and 339 public pages. The largest stored page measured 620,040 bytes.

A single cold explorer read took 15.22 ms. Across 40 warm calls per operation, service-level p95 was 5.96 ms for exploration, 5.36 ms for browsing and 4.73 ms for Wrapped. These measurements use the in-process array cache. They exclude Redis, TLS, SSR, browser rendering and concurrent users. Measure end-to-end production behavior separately.

## Release smoke test

1. Confirm production serves HTTPS on the selected hostname, canonicalizes the alternate host, and sends private pages with `no-store`. Check a language-neutral route and explicitly localized routes.
2. Check the list, the dropdown with Arrow keys and Escape, a narrow mobile review and the annual report with WebGL unavailable.
3. Review a private example with a €3,100 deposit, €100 expenses, €300 mobility and zero other extras. The receipt must show €2,700. Salary-only entry of €2,700 must produce the same net. Stop before sharing.
4. Confirm the retired feedback listing returns 404. Use isolated staging for create, restore, pairing, correction, erasure, feedback and publication tests.
5. Check migrations, build fingerprints, queue round trip, schedule, failed jobs, archive status and off-host replay. Record only non-sensitive results. Follow the [operating guide](operations.md) for gates and rollback.
