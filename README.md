# WageWatchers

[Explore pay](https://wagewatchers.com/en/explore) · [Individual salary posts](https://wagewatchers.com/en/posts) · [Compare privately](https://wagewatchers.com/en/compare) · [Share a package](https://wagewatchers.com/en/share) · [My entries](https://wagewatchers.com/en/manage)

WageWatchers helps people compare pay for similar work in 51 countries across Europe, including the UK. The interface is available in English, Dutch, French and German. Contributions come directly from people filling in the website. You can check your own package before deciding whether to share it. No account is required.

![Prism’s local preview of a Belgian process operator comparison using fictional salaries](docs/prism-preview.png)

*The screenshot uses fictional examples from the isolated local preview. The live site shows only eligible community comparisons.*

## How it works

- **Choose comparable work.** Employees, sole traders, freelancers with a company, fellowship recipients, fee-based professionals and students each have their own units and statistics.
- **Choose a job and location.** Search local names for occupations, regions and towns. Keep a custom title private and select a comparable occupation. Enter exact years of experience or a range. Add an age and multiple qualifications if you wish.
- **Check the numbers.** Enter salary-only net pay or start from a bank deposit. A €3,100 deposit containing €100 of expenses and a €300 mobility payment gives €2,700 net salary. Leave out amounts received separately. Choosing salary-only pay skips that subtraction.
- **Value the package.** Record pay in the currency of the work country. Record vested shares, option gains and employer share-purchase contributions separately. Outstanding grants stay outside the annual total.
- **Explore the list.** Filter and sort groups, open a breakdown and take that group into a private comparison. Controls separate switching the value of a benefit from filtering for people who receive it.
- **See an individual package.** Open individual salary posts beside the salary list. Filter posts by work country, job, sector, experience, hours or reported benefits, then open a card to see one person’s rounded pay and extras. A separate preview and explicit approval are required before publishing your own card.
- **Keep control.** Save the private recovery key or pair another device. Correct a mistake, record a pay change or withdraw a contribution. The optional Markdown export lets you review the text before posting it yourself.
- **Explore a year.** Wrapped appears in the menu from 20 December through 9 January, Brussels time. Each edition compares January through November with the same months a year earlier. Use the globe, search for a place or browse the location table. The two-dimensional version works without WebGL.

### What appears in public

The explorer publishes rounded group statistics and sample ranges for the last 24 pay months. The minimum for a broad median is 10 eligible series. Detailed roles and quartiles require at least 20, and tails and city-level reporting need 50. Additional disclosure checks can withhold larger groups. Some large groups qualify for a protected median range or a broad share for a benefit. Each percentage counts only the people who answered that question. A profile describes a group, and each of its figures may represent different people. New comparisons are scheduled on Mondays. A correction or withdrawal can take affected results offline sooner.

The private review works even when no comparison is available. The [publication rules](docs/publications.md) describe exclusions, the outlier control, release timing and limitations.

## Run locally

Use Node.js 24 or newer, npm and Docker with the Compose plugin and Linux containers. PHP, Composer, PostgreSQL and Redis run inside Docker. Start from a clean checkout with the default ports free.

```sh
npm run local
```

The first run installs locked dependencies, creates private local settings, migrates independent databases, builds the browser and SSR assets and generates the demo. Keep `.env` with its matching Docker volumes. Existing settings and application entries survive a restart.

| Address | Purpose |
| --- | --- |
| [127.0.0.1:8174](http://127.0.0.1:8174/en/explore) | Local app with its own entries. This starts empty. |
| [127.0.0.1:8175](http://127.0.0.1:8175/en/explore#packages) | Read-only fictional comparisons, the salary list and a year-round fictional Wrapped preview in the menu. Private actions open the local app. |
| 127.0.0.1:8176 | Disposable browser-test app started by `npm run local:check`. |

For a local manual release, run `docker compose exec -T php php artisan wagewatchers:publish`. The disclosure rules still apply. The optional ECB display rates can be loaded independently for the preview.

```sh
docker compose --profile preview exec -T demo-php php artisan wagewatchers:rates
```

After changing the frontend, refresh the server renderer with the same build.

```sh
npm run build:ssr
docker compose --profile ssr restart ssr
```

Run `npm run local:check` for a fresh build and the default checks. If Chrome is unavailable, install the Playwright browser with `npx playwright install chromium` after the first local setup. See [verification](docs/verification.md) for all engines, the separate scale benchmark and recovery exercises.

To stop the local stack and keep its volumes, use `docker compose --profile preview --profile ssr --profile e2e --profile workers stop`.

## Architecture

Laravel 13 and Eloquent own validation, typed pay data and publication in PostgreSQL 18. Redis separates sessions from caching in production. Inertia v3 renders Vue 3 and TypeScript pages on the server. Tailwind CSS 4 and unstyled Reka UI controls supply the Prism interface. English, Dutch, French and German work independently of the selected country. Three.js loads on demand for the annual globe.

| Guide | What it covers |
| --- | --- |
| [Interface contracts](docs/contracts.md) | Routes, available choices and request boundaries |
| [Country and work packs](docs/packs.md) | Pay units, benefit valuation, historical versions and adding a country |
| [Country benefits](docs/markets.md) | Work countries, local payslip names and the source register |
| [Location and job search](docs/locations.md) | Reference data, licences, coverage and reproduction |
| [Currency display](docs/currency.md) | Dated ECB rates and rounding |
| [Private access](docs/ownership.md) | Recovery, pairing, consent, deletion, retention and protected feedback |
| [Protected comparisons](docs/publications.md) | Cohorts, percentiles, outlier policy and withdrawals |
| [Wrapped](docs/wrapped.md) | Globe, accessible alternatives, map sources and generation |
| [Historical migration](docs/legacy/README.md) | Frozen source, shadow database, reconciliation, held records and rollback |
| [Production](docs/operations.md) | Docker services, secrets, TLS, backups and cutover |
| [Existing Traefik proxy](docs/traefik.md) | Shared-host routing and write pause |
| [Database recovery](docs/recovery.md) | Encrypted base backups and isolated point-in-time replay |

Use the production Compose files for deployment. Keep keys, operator credentials, private exports and migration reports outside the checkout. The development stack is for loopback use only.

## License and credits

The project uses the [MIT license](LICENSE). See the [map credits](docs/wrapped.md) for Natural Earth, world-atlas and GeoNames and the [font license](resources/brand/OFL.txt) for the bundled typeface. The [brand scripts](scripts/brand) reproduce the Prism artwork. This service uses the ESCO classification of the European Commission. [Reference data credits](docs/locations.md) cover adapted titles and geographic data. Flags are from [flag-icons](resources/flags/LICENSE.txt).
