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

## European release checks on 29 December 2026

| Check | Result and scope |
| --- | --- |
| Pest | 558 tests and 13,980 assertions passed. Covers decimal input, country and track isolation, benefits, ownership, access control, migration rehearsal, disclosure and invalidation. |
| Vitest | 86 tests passed across nine suites. |
| Chrome | 80 browser scenarios passed, including consent preview, publication and withdrawal of fictional posts, group profiles and two-touch zoom near Brussels. |
| Firefox and WebKit | 79 passed in each. The two-touch scenario uses the Chromium DevTools protocol and is skipped in these engines. |
| Static and dependency checks | TypeScript, Pint and Composer validation passed. npm and Composer audits reported no advisories at test time. |
| Presentation | The browser suites check representative widths from 320 to 1,440 CSS pixels, keyboard focus, touch, reduced motion, fallback rendering and both color schemes. Axe checks selected states against WCAG A and AA rules through 2.2. |
| Runtime | The live HTTPS check covered nine main routes in all four languages with SSR, canonical URLs, language alternates and matching assets. Individual posts were tested in the isolated local sandbox. A separate HTTPS drill checked the two-browser lifecycle, an unavailable session store and an unavailable renderer. |
| Recovery | The drills covered logical restoration with withdrawal reconciliation, a repeated import with zero new origins, migration rollback, encrypted WAL replay to a named point and a timestamp, and rejection of damaged recovery inputs. |

These results are a dated baseline. Browser engines on a workstation cannot demonstrate physical-device performance. Automated accessibility checks cover only some requirements. Repeat manual checks with a real phone, screen reader, keyboard, 200% zoom and enlarged text when changing a view.

## Performance checks

`scripts/check-assets.mjs` follows static imports in the Vite manifest, counts each file once per page and fails if WebGL enters the initial bundle. The values below are KiB after gzip. They exclude fonts, imagery, HTML and network overhead.

| Route | Initial JavaScript | Initial CSS |
| --- | ---: | ---: |
| Explore | 153.8 | 16.6 |
| Share and compare | 172.0 | 14.5 |
| My entries | 166.3 | 13.8 |
| Public post list | 132.4 | 11.3 |
| Individual post | 105.5 | 10.7 |
| Feedback | 139.5 | 11.1 |
| Method | 109.1 | 9.8 |
| Donate | 98.3 | 10.1 |
| Wrapped | 158.6 | 16.6 |
| Per-route ceiling | 180 | 24 |

The optional WebGL bundle measured 130.6 KiB against 230 KiB. Globe geometry and the SVG fallback together measured 45.4 KiB against 90 KiB.

Run this additional test separately. It requires the local `ww_stats` test database.

```sh
docker compose exec -T -e DB_DATABASE=ww_stats php php -d memory_limit=192M vendor/bin/pest tests/Feature/Publications/ScaleBenchmark.php --compact
```

The local run passed eight assertions. It wrote 3,072 synthetic employee series across two years, eight occupations and two countries. A single publication took 13.76 seconds and 120.85 MiB of additional peak PHP memory. It produced 43,008 internal scores and 451 public pages. The largest stored page measured 917,042 bytes.

A single cold explorer read took 20.37 ms. Across 40 warm calls per operation, service-level p95 was 10.59 ms for exploration, 7.28 ms for browsing and 11.59 ms for Wrapped. These measurements use the in-process array cache. They exclude Redis, TLS, SSR, browser rendering and concurrent users. Measure end-to-end production behavior separately.

## Release smoke test

1. Confirm production serves HTTPS on the selected hostname, canonicalizes the alternate host, and sends private pages with `no-store`. Check a language-neutral route and explicitly localized routes.
2. Check the list, the dropdown with Arrow keys and Escape, a narrow mobile review and the annual report with WebGL unavailable.
3. Review a private example with a €3,100 deposit, €100 expenses, €300 mobility and zero other extras. The receipt must show €2,700. Salary-only entry of €2,700 must produce the same net. Stop before sharing.
4. Confirm the retired feedback listing returns 404. Use isolated staging for create, restore, pairing, correction, erasure, feedback and publication tests.
5. Check migrations, build fingerprints, queue round trip, schedule, failed jobs, archive status and off-host replay. Record only non-sensitive results. Follow the [operating guide](operations.md) for gates and rollback.
