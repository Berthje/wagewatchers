# Entry and compensation packs

Work in each of the [51 supported countries](markets.md) uses a local currency, a default pay period and a set of employer benefits. Belgium and the Netherlands have dedicated budget calculations. Every amount comes from a contributor. The same code handles preview, creation and correction. A preview performs no database query and makes no external request.

`Catalog::options()` supplies the current vocabulary in English, Dutch, French or German. Search aliases help people find a job or city. Submit the selected key, never the translated label. The work country determines the pack independently of the page language.

| Item | Current definition |
|---|---|
| Pack version | `2026_12_28_2` |
| Calculation version | `native_2` |
| Country and currency | Two-letter work country from `MarketPack::countries()`, including `GB` and `XK`, and its configured currency |
| Effective pay month | `YYYY-MM` from January 1900, or January 2026 for [Bulgarian euro amounts](https://www.ecb.europa.eu/euro/changeover/bulgaria/html/index.en.html), through the current month in Brussels |
| Scope | Contributor-reported pay and employer funding. The pack makes no automatic entitlement, tax, employment-classification or legal-minimum decisions. |
| Reference | The comparison conventions and Belgian and Dutch examples below were reviewed on 28 December 2026. |

The early technical date permits historical monthly observations. It carries no claim about the legal rules in force for a past observation. A change to a dated prompt requires fresh source review.

## Manual intake

Send a flat `input` object, with optional nested `benefits` and `additional_degrees`. The ownership endpoints separately handle consent, adult confirmation, warning review, replay protection and authorization. The website chooses provenance. Submitted objects cannot set a source, owner, computed value or revision.

| Fields | Meaning |
|---|---|
| `country`, `track`, `role`, `region`, `effective_month` | Required controlled values. Use `country_only` to omit a more specific location. |
| `experience_years` or `experience` | Whole years from 0 to 110 or a catalogue range. A precise answer also supplies its range. Never approximate an exact year from a range. |
| `age_years` or `age` | Optional whole age in the pay month from 18 to 120, or a range, or `withheld`. Experience cannot exceed known age. |
| `education`, `study`, `additional_degrees` | Primary level, including `withheld`, optional field of study and up to 12 additional objects of `{education, study?}`. A qualification search matches a level and subject on the same qualification. Each package contributes at most once to a group. |
| `province`, `city` | Optional district and town within the chosen location. The [directory](locations.md) provides the matching parents and aliases. |
| `raw_title`, `company_name`, `notes` | Optional private text. Limits are 120, 120 and 1,500 characters. Role `other` requires a private title and can only contribute to broader comparisons until a standard role is selected. Private titles never become public group labels. |
| `seniority`, `sector`, `work_mode`, `company_size` | Optional keys from the matching catalogue dictionaries. |
| `status` | Optional employee status from the selected pack. Belgium distinguishes manual, white-collar, contractual public and statutory public work. The Netherlands includes permanent, temporary, agency, on-call and public work. Both have an other option. |
| `leave_days`, `adv_days` | Optional annual days and separate compensatory days. Up to two decimal places. |
| `commute_km`, `commute_minutes` | Optional one-way distance and whole minutes, separately reported. |
| `benefits`, `package_complete` | Optional employee additions and explicit package confirmation, detailed below. |

Use decimal strings with a dot, no grouping and up to two fractional digits. Money accommodates 12 whole digits. The service accepts exact integer values, rejects floating-point money and normalizes money and decimal quantities to two-place strings. Counts and whole minutes are integers. Send real JSON booleans. Null or empty optional fields are omitted. An explicit zero or false stays visible.

The private title, company name and notes are encrypted in `entry_private_details`. Only controlled dimensions, current derived metrics and known boolean benefit answers enter `metric_facts`. Omitted answers stay outside adoption denominators, including when a package total is confirmed.

### Optional private context

These flat fields appear in the normalized preview, saved input and private history only when supplied. All six are optional. The day counts form a pair. They are independent of `work_mode`.

| Fields | Who can answer | Meaning |
|---|---|---|
| `working_days`, `remote_days` | All tracks | Typical working days per week and how many of those days are remote. Allow fractions up to two places. Working days must be greater than zero and at most seven. Remote days can be zero and must fit within the working days. |
| `work_life` | All tracks | A personal work-life balance rating. Send an integer from 1 to 5 or the corresponding single digit. History returns an integer. |
| `agreement`, `pay_scale` | Employees | Optional agreement and pay scale labels, up to 80 characters per line. Each field accepts one line and is encrypted separately. Avoid names and personal identifiers. |
| `director_gross_month` | Freelance company | Personal gross monthly director remuneration in the local currency. An explicit zero records no remuneration. A blank means unknown. This amount cannot replace an invoice rate or turnover. |

These answers live in a separate `entry_private_context` row for each revision that needs one. A correction replaces the answers with the newly submitted values. Omitting them clears them from the current period. The previous revision follows the ordinary retention period. Erasing the revision removes its context automatically. None of the answers enter metrics, package totals, revenue scenarios, outlier scores, rankings or public comparisons.

## Pay by work arrangement

| Track | Required payment | Optional detail and resulting metrics |
|---|---|---|
| `employee` | `weekly_hours` and `full_time_hours` on the same paid contractual basis, plus gross base or identifiable monthly net salary | `gross` requires `period` of `month`, `year`, `hour`, `four_weeks` or `week`. Outputs are `gross_month`, `gross_year` and `gross_fte_month` when available. Receipt fields provide `net_month` and `net_year`. |
| `freelance_sole_trader` | Provider `rate` and `rate_unit` of `hour` or `day`, or actual annual `turnover` | Exclude VAT, pass-through costs and credit notes. `hours_per_day` enables conversion between `hour_rate` and `day_rate`. `billable_days` enables a private scenario if a day rate is known. Only reported turnover produces `annual_revenue`. Optional `legal_form` comes from `packs[country].legal_forms[track]`. |
| `freelance_company` | Same invoice inputs as sole traders | Separate legal forms and comparison population. Director pay, dividends and internal management transfers cannot substitute for external invoices. |
| `stipend_fellowship` | Monthly `award` and `basis` of `net`, `gross` or `paid` | Only the matching `award_month`, `award_gross_month` or `award_paid_month` is produced. Salaried researchers use employee pay. |
| `regulated_fee` | `rate` excluding VAT and `rate_unit` of `month`, `hour` or `case` | Only the matching `retainer_month`, `fee_hour` or `fee_case` is produced. |
| `student` | Hourly `rate` and `basis` of `gross` or `net` | Only `student_gross_hour` or `student_net_hour` is produced. No annual projection. |

Amounts used for comparisons must be positive. The employee gross field takes ordinary fixed base, excluding supplements and variable pay. An unresolved all-in amount needs a documented split before it can serve as base. An owner who only knows a mixed deposit can still use gross pay.

Annual base uses 12 monthly, 13 four-week or 52 weekly periods. An hourly input uses paid weekly hours × 52 as a continuous-schedule equivalent. The monthly equivalent divides annual base by 12. Full-time-equivalent monthly base uses annual base × full-time weekly norm ÷ contracted weekly hours ÷ 12. The user's net and benefits retain their actual scale. Annual regular net is monthly ordinary net × 12. These are comparison equivalents, distinct from observed calendar-year cash flows. Calculations use exact decimal operations and round half-up at the final cent of each amount.

### Ordinary net receipt

| `net_basis` | Required or allowed data | Treatment |
|---|---|---|
| Omitted | Gross only | No receipt. |
| `salary_only` | `net_amount` for the ordinary month | Use the amount directly. Any old deposit deductions are detached. |
| `deposit` | `net_amount` and three explicit amounts, including zero when absent | Subtract `included_expenses`, `included_mobility` and `included_other` once each. The residual must be positive. |
| `unknown` | Gross required, optional private `net_amount` | Preserve the deposit privately. Omit net comparison metrics. |

Use a complete ordinary month's transfer. Enter the actual cash inside that transfer after deductions. Expenses include any separately identified Dutch expat expense allowance. Other cash includes holiday, bonus or similar irregular payments. Leave separate transfers, leases, cards, voucher face values and unused budgets out of this split.

For a €3,100 deposit including €100 in expenses and €300 in mobility cash, the three entries are `"100.00"`, `"300.00"`, `"0.00"`. Ordinary net is €2,700. A separate car or a later benefits edit never changes this receipt. An unresolved split, reversal or partial advance requires a representative month or the unknown option.

## Benefits and package value

Each selected key in `benefits` takes an object with `present` set to true or false. A negative answer has no other fields. A positive answer may omit cost details. The owner can record coverage even when the value is unknown. Unlisted lines remain unknown for adoption statistics.

For a full annual equivalent, the contributor must confirm `package_complete` as true. This confirms that all incremental extras for the stated package are represented and there are no unlisted extras to add. Base must be known, each applicable priced line must be valued and allocations must reconcile. Both `tc_year` and `tc_without_mobility_year` require the same eligible observations. Incomplete answers retain a private known subtotal and the eligible base or net metrics.

The private `breakdown` lists annual employer-funded `components`, `unpriced` and `excluded` codes. `known_tc_year` is the known subtotal when gross base exists. `gross_cash_year` is the annual gross cash equivalent for a complete package. `revenue_scenario` is a private rate-times-days illustration for an independent worker. Neither a subtotal nor a scenario enters a complete-package or revenue comparison.

### Shared employee fields

| Benefit code | Fields when present | Valuation |
|---|---|---|
| `holiday_pay`, `year_end`, `bonus`, `commission` | `annual_amount` | Incremental gross cash paid for the reference year. Exclude amounts in base, IKB or a substituted award. No assumed extra month or statutory factor. |
| `pension`, `insurance` | `annual_amount` | Actual annual employer contribution or incremental premium. Keep employee deductions and insured face values out. |
| `equity` | `annual_amount`, optional `units` | Incremental value of shares at vesting for the pay year, less any price paid. Exclude cash already counted and later movements. |
| `stock_options` | `annual_amount`, optional `units` | Actual gain on exercise for the pay year. Multiply the positive spread by the exercised count once before entering. |
| `share_purchase` | `annual_amount` | Incremental employer match or discount only. |
| `future_equity` | `grant`, `years` | Outstanding grants and unexercised options provide private context. Neither counts as annual compensation. |
| `company_car` | `monthly_cost`, optional `energy` and `card_scope` | Disclosed monthly employer private-use cost after the worker's contribution, including associated card spending, × 12. Exclude taxable assessments, sticker prices and additional card valuation. |
| `employer_bike` | `annual_amount` | Additional annual employer top-up outside any other budget or cash exchange. |
| `home_office`, `commute`, `expenses` | `monthly_amount` | Reimbursement context only. Excluded from TC and never subtracted automatically from net. |

Count each awarded benefit once. In particular, keep the same employer match, option gain or discount out of other equity and local savings-plan lines. A new combination of share benefits requires the contributor to confirm the package again.

All values use the work currency. Each [country definition](markets.md) can supply additional local cash, employer-funded, mobility and context fields. Label translations and help describe what to exclude from base. Multipliers and eligibility come from typed definitions. A new pay period requires a fresh confirmation of completeness. At a year boundary the form clears the prior year’s one-off payments, budget allocations and stock values on the new period only.

The car and bike count only in the mobility-inclusive scenario. A cash car allowance in the UK or a cash payment for giving up parking in Liechtenstein contributes to annual gross cash. It enters the package once and drops out of the comparison without mobility. Car energy choices are `electric`, `hybrid`, `petrol`, `diesel` and `other`. Card choices are `none`, `domestic`, `benelux` and `europe`. No identifying vehicle information is collected.

### Belgian additions

| Benefit | Fields and rules |
|---|---|
| `meal_vouchers` | Annual whole `count` × `employer_share` per voucher. Alternatively use `face_value` minus `employee_share`. When given, both shares must fit the face value and their sum must match it. Unknown days stay unknown. |
| `eco_vouchers` | `annual_amount` is the actual annual employer-funded award. |
| `mobility_budget` | `annual_budget` is a control total. Specify all three annual dispositions, including explicit zeros. `pillar_1` is car and card cost, `pillar_2` is delivered travel or housing and `pillar_3` is the gross balance assigned to cash. Their sum must equal the control total to enter TC. This line counts only in the mobility-inclusive scenario. |

A positive first pillar already covers the car. A separate company-car answer can still record availability. It has no second value. Conflicting car values or an explicit absence alongside a positive first pillar leave TC unpriced. Only the third pillar of a fully reconciled budget contributes to gross cash. Its value is already in the budget. Net mobility money inside a bank transfer still belongs in the receipt at its actual net amount.

### Dutch additions

| Benefit | Fields and rules |
|---|---|
| `ikb` | Reconcile `annual_budget` against gross `cash`, budget used for `leave`, other delivered benefits `other` valued only here and `unspent`. Give all four annual values, including explicit zeros. Only cash enters gross cash. TC also admits the other delivered benefits. |
| `expat_allowance` | `monthly_amount` is the actual expense allowance. It is excluded from compensation. No percentage is presumed. |

If separate `holiday_pay` or `year_end` is present alongside IKB, confirm `ikb.separate_extras` as true only when those payments fall outside the budget. Until then the additional amounts remain unpriced. For example, an annual €7,920 budget used for €6,920 cash and €1,000 leave adds €6,920 to a €48,000 base, for a €54,920 equivalent.

## Validation, revisions and retention

Validation errors identify the affected field, including nested benefit keys. Structurally valid exceptional amounts can be retained. Warnings use localized entries in `Catalog::options()['warnings']`.

- `check_monthly_pay`, `check_annual_pay`, `check_rate`, `check_hours`, `check_experience`, `net_over_gross` and `check_billable_days` flag possible unit or context mistakes. These prompts are independent of publisher outlier rules.
- `voucher_share` prompts a 2026 Belgian contributor to review an employer share above €8.91. It never caps an award or carries a dated threshold into 2027.
- `budget_split`, `mobility_overlap`, `ikb_overlap` and `incomplete_package` explain unresolved values. Confirmation permits saving but cannot make an unresolved total comparable.

A series contains effective monthly periods. An append must be later than the latest period. A correction requires the observation, series and expected revision. It can move a month only between the adjacent periods. A series lock serializes changes. Typed pay details, receipt lines, definitions, derived values and current analytical facts are committed together. Deferred PostgreSQL checks enforce one pay family, reconciled receipts and contiguous period boundaries. An edit or erasure revokes the active aggregate publication before commit. If revocation fails the entire change rolls back.

History reads the frozen result for each current period, newest first. A correction preserves original submission time and provenance. The hourly pruning command removes superseded payloads 30 days after replacement. Active earlier pay periods remain available. Deleting a period erases every revision of it and reconnects its neighbors. Delete the series to erase the last period and all remaining salary details.

## Maintaining the pack

The original `LaunchPack` and the current `MarketPack` definitions install versioned `pack_versions`, `component_definitions`, `component_fields` and `field_options`. The stored checksum covers the versioned benefit vocabulary. Composite foreign keys bind each answer to the revision's country, pack, track, component, field and type. Each value has one compatible typed column. The sole JSON benefit map in this domain is the derived boolean aggregation projection.

For a change to the vocabulary or valuation, add a new immutable definition version and migration. Resolve the appropriate version for new effective months, keep old definitions available and version changed calculation semantics. Verify every locale, unit, field type, overlap rule, receipt and comparison eligibility with synthetic cases before enabling it.

The entry suites live in `tests/Feature/Entries` and `tests/Unit/Entries`. They use the project’s isolated PostgreSQL test setup. The feature suite refreshes its database. Always target a disposable test database.
