# Protected comparisons and annual editions

## Public access

The [Wrapped page](wrapped.md) opens for one edition from 20 December at 00:00 through 9 January inclusive in `Europe/Brussels`. Every other edition returns 404. `ReleasePolicy::publicEdition()` returns the visible year or null. `ReleasePolicy::latestEdition()` keeps identifying the most recent eligible January–November distribution all year for internal calculations. The public HTTP filters reject `year`. `Comparison::publicReport()` removes `years` and `options.year` from responses and restricts previous-year detail to the values used in matched comparisons. Prior-year track rows carry only the median and its sample band. The selected prior summary also supplies benefit rates and response bands present in both years.

The [individual post list](ownership.md#voluntary-salary-posts) has a separate consent and read path. Its cards never supply values or filter options to the comparison publisher.

## Internal read contract

Call `app(App\Domain\Publications\ReleaseService::class)->explore($filters)` or `->wrapped($year, $filters)`. Both return PHP arrays. Pass only comparison filters, excluding UI parameters such as locale, search text, sort and zoom. Reads use immutable published data. A preview, submitted amount or identity has no place in a public query.

The default filters are `country=BE`, `track=employee`, `metric=gross_month` and `include_outliers=false`. Pass `metric=gross_year` for the annual gross story and `day_rate` for a freelancer day rate. Always select the precise track and unit. `explore` uses the last 24 effective pay months unless `year` selects a published January–November edition. `wrapped` fixes the year to its first argument. No request broadens to a different cohort.

| Key | Value |
|---|---|
| `country`, `track`, `metric` | One code from the entries contract. Use a compatible metric when changing track. |
| `include_outliers` | Boolean, or URL value `1`, `0`, `true`, `false`. |
| `year` | Optional four-digit edition year. Omit for trailing 24 months. |
| `family`, `role`, `experience`, `hours_band`, `region`, `age`, `education`, `seniority`, `sector`, `status`, `work_mode`, `company_size` | Optional single catalogue codes. A role implies its family. Omit unselected dimensions. Only approved combinations return data. |
| `experience_years`, `age_years` | Exact values such as `y25` and `y47`. A filter matches only an explicit numeric answer. Range-only answers remain valid for broader comparisons. |
| `weekly_hours` | Employee contractual hours per week. Bands have boundaries at 30, 35, 38 and 40. An hours band based on full-time status is a separate choice. |
| `telework_days` | Optional reported days at home per week including fractional intervals. Separate from the work arrangement. |
| `study`, `education` | A level and subject must match the same qualification. Repeated matches in a package count once. |
| `province`, `city` | District or town within its parent region. Contradictions are invalid. |
| `benefit` | Optional single pack code, meaning confirmed present. This filters membership. Select `tc_year` or `tc_without_mobility_year` to change the valuation on a common sample. |

Use the following TypeScript shapes for the JSON projection. Empty PHP maps may serialise as `[]`. Treat them as empty dictionaries or iterate with `Object.entries`. All amounts use the work country’s currency and the selected metric’s pay period. Each optional pay percentile is either a number or null. Sample bands use an en dash.

```ts
type Sample = '50+' | '10–19' | '20–49' | '50–99' | '100–249' | '250–499' | '500–999' | '1,000–2,499' | '2,500–4,999' | '5,000+'
type Filters = {
  country: string, track: string, metric: string, include_outliers: boolean,
  year?: number, family?: string, role?: string, experience?: string, hours_band?: string,
  region?: string, province?: string, city?: string, age?: string, education?: string, study?: string,
  age_years?: string, experience_years?: string, seniority?: string, sector?: string,
  status?: string, work_mode?: string, company_size?: string, benefit?: string,
  telework_days?: string, weekly_hours?: string
}
type Summary = {
  sample: Sample | null, p10: number | null, p25: number | null, p50: number | null,
  p75: number | null, p90: number | null,
  benefits: Record<string, number>, benefit_samples: Record<string, Sample>,
  median_band?: [number, number],
  benefit_ranges?: Record<string, [number, number]>,
  typical?: Partial<Record<'experience' | 'weekly_hours' | 'age' | 'telework_days', string>>
}
type Exploration = Summary & {
  available: boolean, filters: Filters, release: string | null,
  period: { from: string, to: string } | null,
  by_experience: Record<string, Summary>,
  options: Partial<Record<keyof Filters, (string | number | boolean)[]>>,
  alternatives: Filters[], track_metrics: Partial<Record<string,string>>
}
type Wrapped = Exploration & {
  year: number, years: number[], previous: Summary | null, change_percent: number | null,
  by_age: Record<string, Summary>, by_education: Record<string, Summary>,
  by_work_mode: Record<string, Summary>,
  work_pairs: { family: string, experience: string, hours_band: string, onsite: Summary, remote: Summary }[],
  tracks: Record<string, Summary & { metric: string, previous: Summary | null, change_percent: number | null }>,
  submission_band: Sample | null, map_submission_band: Sample | null, countries: Record<string, Summary>,
  locations: { country: string, kind: 'region' | 'city', code: string, sample: Sample, p50: number }[]
}
type Browse = Record<string, Summary & { filters: Filters, release: string }>
```

- `period.from` and `period.to` are inclusive `YYYY-MM` strings. `release` is an opaque identifier for consistent rendering and cache invalidation. Do not retain responses in a browser or CDN cache.
- `options` lists approved one-key changes to this exact selection. Empty or absent lists carry no count information. `alternatives` holds up to three complete, approved, wider filter sets. Describe the change explicitly and let the visitor opt in.
- `by_experience` gives approved experience cuts under these choices. Hide a redundant single row when the selected filter already specifies experience.
- `listing()` chooses groupings with at least one approved child offering a middle range or a protected median interval. `browse()` accepts unused categorical filters other than `benefit`. A selection without children still opens its own group profile. Preserve a requested unavailable grouping until the visitor chooses to return to the available groups.
- `GET /api/explore/options` supplies the current public menu and `track_metrics`. A work track may have results only for an hourly rate. The website selects a supported unit and shows it explicitly. A country remains selectable even before its first publication. A wider job-family suggestion requires a matching title and a separate action. No typed query is transmitted.
- Weekly hours, employment status, days at home and work mode use distinct fields. Size `501_plus` covers the reported 501–1,000 interval and both 501–999 and 1,000+ responses. It overlaps `1000_plus`. Do not sum group sizes.
- `benefits` gives adoption in percentage points from 0 to 100. `benefit_samples` describes the known yes/no denominator for each published rate. Missing codes mean unavailable. Never coerce these to zero.
- For Wrapped, `countries` and `locations` cover approved countries for the same edition, track, metric, outlier choice and otherwise unfiltered scope. The headline, breakdowns, `previous` and `submission_band` are for the selected country. `submission_band` counts first manual contributions in that period for the country and track, independent of pay eligibility. `sample` counts eligible series for this pay measure. City and regional rows must never be added together. Use the catalogue for translated labels. `change_percent` is an approximate percentage from comparable, rounded published medians. `years` lists approved editions for these exact choices.
- `map_submission_band` is independently approved from the union of first contributors across countries with published national values for this edition, measure, track and outlier policy. It is never reconstructed from bands. If unavailable, `submission_band` must be labelled with its specific country. For first contributions, `observations.is_initial` preserves the distinction between an original entry and a later update even if the original observation is removed.
- Wrapped `tracks` shows separately approved measures for the chosen country, year and outlier policy. Always display each item's own `metric` and unit. Its `previous` and `change_percent` use the same basis as that item. Employee annual gross, a contractor day rate and a student's hourly pay cannot be combined.
- `by_work_mode` describes the selected cross-section. Only `work_pairs` supports a side-by-side remote and on-site comparison. Both rows must independently publish quartiles for the same country, employee measure, job family, experience and hours band. An empty set carries no evidence of a pay difference. No causal effect is estimated.
- When `available` is false, pay fields and sample are null. No size, rejection reason or unapproved cell list is returned. Display the selection unchanged and offer only explicit approved alternatives. An empty deployment contains no earnings.

## What goes into a release

Run `php artisan wagewatchers:publish` to build an explicit batch. The scheduler calls this command at the annual opening and on Mondays at 02:15 UTC. [Operations](operations.md) describes the missed-opening check. `ReleaseService::publish()` returns the new private batch UUID even when the data support no public cells. Public readers have no route to fetch a batch by UUID. The only public generation is the current approved one.

The standard builder reads `publication_inputs`. This view accepts current manual website observations and current revisions from completed, reconciled, explicitly admitted manual migrations. Provenance stays internal. Unreviewed material, suppressed rows and demo data stay outside. Only a separate owner role can admit a reviewed run. Aggregate queries share one pipeline and expose no individual entries. A separate local preview may use `php artisan wagewatchers:publish --demo` only with `app.preview` enabled, a local or testing environment, database `ww_demo` and no observations from any other source. Its readers accept demo generations only.

The builder establishes a read-only PostgreSQL snapshot for the input stage and uses the primary connection. All calculations run against those fixed inputs. For each country, track, metric and window, it selects the latest eligible observation per series before applying profile filters. This keeps a raise from appearing alongside an earlier salary or being counted once in each of two experience groups. A series measures one continuing submission history. It cannot prove a person's identity. These are voluntary community submissions.

Rolling comparisons cover the current Brussels pay month and the preceding 23 months. The annual edition becomes eligible on 20 December at 00:00 Brussels time. Its pay distribution covers effective months January through November. A contribution counter uses the original manual submission date in the same interval, even if a submission has no eligible amount. The first successful public edition for each country and track freezes its submission cutoff, preventing later backfills from rewriting a published year. Closing the public window leaves the cutoffs, disclosure history and internal annual comparisons intact. A correction still revokes the active generation. A fresh batch applies corrected inputs and all disclosure checks again. The reported change is `100 × (rounded current P50 / rounded prior P50 − 1)`, rounded to one decimal. It requires two approved matched windows and a positive prior median.

### Scoring

Private scores use positive amounts in the same country, track, measure and window. Each score excludes the subject's entire series from the last accepted reference. The first reference for a basis uses the frozen input batch. Current facts from that reference include statistical extremes. Superseded or erased facts disappear. Employee gross base uses its FTE monthly equivalent when known. Ordinary net stays on the reported hours band.

The first usable reference with at least 30 other series wins. Search role and experience, family and experience, family and the same plus immediately adjacent experience bands, then family. Keep the hours band throughout. Only the FTE base may repeat that sequence with the hours constraint removed.

For `y = ln(amount)`, compute `m = median(y)` and `MAD = median(abs(y − m))`. The modified score is `0.67448975 × (y − m) / MAD`. An absolute score above 3.5 means “Outside the usual range for these peers”. When MAD is no larger than `log1p(0.01 / exp(m))`, try the outer fences `Q1 − 3 × IQR` and `Q3 + 3 × IQR` in log space. If IQR also fails that resolution check, continue through the hierarchy. With no usable reference, abstain. A prompt confirmation never changes this score.

Each measure has its own private score. Both annual package valuations require complete inputs on the same observation. The builder scores them separately, then excludes the union of their flags from both default distributions. This keeps the common sample stable when switching mobility valuation. Both inclusive views use the same complete, pre-exclusion sample, subject to independent disclosure screening.

### Disclosure and arithmetic

| Eligible series | Public output if every other check passes |
|---|---|
| Below 10 | No pay, sample, row, badge or precise deficit |
| 10–19 | Rounded median and band for country, track, broad family, hours band and experience combinations |
| 20–49 | Add P25 and P75. Named role groups, region, further attributes and benefit rates become eligible. |
| 50 or more | Add P10 and P90. City labels become eligible in the list and annual edition. |

Use the same sorted amount vector for all percentiles. The position is `(n − 1) × p` on zero-based indices, linearly interpolated in decimal arithmetic. Round half up once to 50 monthly, 500 annually, 10 per day or case, and 0.50 hourly, multiplied by the work currency’s denomination step from `MarketPack::scale()`. Require three occupied pay bins, each five display increments wide, with no bin containing more than 80% of the series. A region and a city are separate recomputations. The map uses the eligible cities in a region or one broader regional value when no city qualifies.

For point estimates, benefit adoption is confirmed yes divided by confirmed yes plus confirmed no. Require 20 known answers and at least ten on each side, then round to five percentage points. Check skipped answers as a separate residual. No missing answer counts as no.

The builder first tries ordinary headlines, then optional outlier views, rolling role groups and the annual map. Rolling experience ranges and exact years follow, then sector, region, family, hours, age, qualifications and province. Combined filters have lower priority. Every point estimate shares a running partition of series by membership in all accepted cells, including prior releases. A new cut must leave every nonempty intersection and residual with at least ten members. The builder checks changed revision subsets, outlier differences, unknown benefits and unpriced packages in this same partition. A large cohort can therefore be unavailable. One new, corrected or deleted contribution can hold back a previously available cell until a safe batch exists. Unsupported intersections remain absent.

For an ordinary employee gross monthly or yearly result, the builder tries the complete group first. If admitting that group would expose a small difference, it can retain whole safe intersections, without selecting by pay amount. A headline needs at least 100 series and 95% coverage after that step. A breakdown needs at least 20 and 60% coverage. Single attributes may qualify for this step, including weekly hours, days at home, company size, seniority, employment status and work mode. The full list is in `ReleaseCompiler`. Age and experience can be exact or a range. The restricted set must pass disclosure, diversity and detail thresholds again. The builder recomputes its own quantiles and sample band. A narrower breakdown respects exclusions from its parent values. For example, an exact age respects the corresponding range. A person omitted from one degree group can still contribute to another degree they hold. Totals can therefore differ from sums across groups. Inclusive, net, FTE, total package and other work tracks never use this fallback.

The ledger retains class sizes and links current series to their class and one-way revision identifiers. It contains no pay or profile values. Deleting a series cascades away its link. An old class size still protects the residual after erasure, then disappears when its last live member is gone. Keep this ledger and the current private score table restricted to the publisher. Treat thresholds as conservative release rules. They provide no guarantee against outside knowledge or coordinated false submissions.

### Protected intervals and group profiles

The following checks run after the point-estimate partition. They use employee gross salary in its native currency, monthly or annual, in the ordinary rolling view. They never unlock a second attribute, an outlier view, an annual story or an exact rate. The publication omits unsupported properties.

- A comparison for a single attribute may receive `median_band` when the regular point result is unavailable. The screened cohort needs at least 59 members, no residual of one through nine people at the country or checked immediate parent, and pay diversity even after nine substitutions. The two middle order statistics, extended nine places to either side, must fit a rounded interval with width at most half the median. An approved interval has a `50+` label and null percentiles. Conversion rounds its two ends outwards. Never use the midpoint, calculate a rank, invent a distribution, or compute an exact difference against it.
- A private table records the most recently accepted bounds and 64 revision bucket totals per selection. Retain the band while it remains valid. Otherwise suppress it until the changes in those totals establish at least ten additions or at least ten losses since the last accepted snapshot. Bucket collisions can delay a replacement. Preserve this history on upgrades.
- `benefit_ranges` covers confirmed yes divided by all known boolean answers for that benefit. For each missing rate require at least 59 answers, including at least 19 yes and 19 no. The fractions for nine fewer and nine more yes answers must both fit the same fixed quarter of the scale. The displayed intervals have inclusive lower bounds and an exclusive upper boundary, except at 100%. A protected rate has no exact published denominator. A blank is excluded. Countries and single-attribute groups qualify, including groups with a protected pay interval.
- `typical` contains separate median brackets for complete attributes of the admitted point-estimate group. At least 29 members must remain before the nine-change test. Allow a bracket only when both median positions remain inside it after moving nine ranks either way. One missing answer omits that field. Different brackets can describe different people.
- These tests apply to the already admitted and screened series. A future release can change membership, scores or availability. They do not imply differential privacy, protection from all outside knowledge, or that the published bounds will never change.

## Atomicity, caching and delivery

The entry writer calls `ReleaseService::invalidate($firstSubmitted)` in the same transaction as a correction or deletion. Pass the earliest submission date affected by the operation, including every period for an entire history, or null when it is unknown. Every call advances the epoch so a concurrent build fails. A change that only affects submissions after the active cutoff leaves the published snapshot available. Both fact and counter queries already exclude those dates. An ordinary addition waits for a new batch.

For an earlier or uncertain date, the writer clears the active pointer, deletes the SQL snapshot and pages and stores the original cutoff. Every five minutes the scheduler calls `wagewatchers:publish --if-revoked`. It reads the pending cutoff and input rows together. It rebuilds from current approved inputs using that original date, including all outlier scoring, release history and small-cell protection. Affected groups can remain unavailable. New contributions still wait for the weekly release. With no pending cutoff the command exits after reading one state row. It does not create another batch. Database recovery clears the pending flag.

The publisher checks the captured epoch before staging and again at the final pointer update. A concurrent correction or withdrawal rolls back the proposed batch. SQL constraints tie scores to live facts. A committed build clears the pending cutoff even when every group is withheld. A failed rebuild leaves it in place for the next check. The previous generation is inaccessible after the swap.

Public reads use the approved manifest, one compatible pay page and an optional index for the requested filter names. Filtered annual comparisons can also read a matching prior-year page. Redis caches compressed approved pages under policy, generation and page ID for 15 minutes. A short lock admits one cache writer per missing page. BE and NL gross monthly defaults are warmed on publication. On cache failure, readers use the approved SQL copy. They check the primary PostgreSQL barrier before and after every response, even on warm hits. A missing barrier fails closed.

After SSR or other rendering, call `app(ReleaseService::class)->isCurrent($id)` on a non-null report release immediately before sending. If it returns false, discard the response and retry from a new read. Keep public responses private and `no-store`. The browser middleware performs this final check for reports marked with the `ww_release` request attribute.

## Verification

The quick suite exercises the private entry writer, release builder, concurrent invalidation, cache failure, annual cutoffs, cross-release suppression, unit separation and exact ordered-set calculations against PostgreSQL. The optional benchmark builds two entirely synthetic editions through the entry service. It rolls back the test data and requires the isolated `ww_stats` database.

```sh
docker compose exec -T -e DB_DATABASE=ww_stats php vendor/bin/pest tests/Feature/Publications tests/Unit/Publications
docker compose exec -T -e DB_DATABASE=ww_stats php vendor/bin/pest tests/Feature/Publications/ScaleBenchmark.php
```

In one local run, 1,536 current and 1,536 prior synthetic employee series supplied seven measures each in rolling and annual windows. All eight test roles and eight test locations produced approved results. The 43,008 private scores yielded 339 approved pages. The largest page was 620,040 bytes out of 18,635,339 total bytes. Publishing took 10.4 seconds with about 101 MiB of additional peak PHP memory. With Laravel’s array cache, warm p95 reads across 40 requests per method took 4–6 ms with up to 2.4 MiB of additional memory. These development results exclude Redis network latency, delivery and server-side rendering. They describe the synthetic fixture only.
