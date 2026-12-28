# Controlled legacy migration

The command works from a **frozen, read-only PostgreSQL copy** with an explicitly configured, independent shadow target. Only verified manual website submissions can become legacy salary observations. Imported rows retain `source = legacy` and cannot enter website or demo publications. The command creates no public release, owner grant, support contact, email, fetch job or new credential.

The supplied [column inventory](legacy-columns.csv), [enum inventory](legacy-enums.csv) and [field map](legacy-field-map.csv) cover 149 fields in 11 tables, including 77 salary fields and 14 vocabularies. The map records the intended disposition of every declaration. The implemented subset below determines what is safe to load today. Keep the frozen source recoverable until an authorized migration review has resolved every gap. Unresolved data stays there. The application stores an opaque disposition and reason for each parent and child.

## Isolation and configuration

Use an isolated CLI process with the current migrations installed on an empty PostgreSQL 18 shadow. Keep it separate from the web application and all worker traffic. The command never switches the live database, creates a source connection during application boot or discovers credentials automatically.

| Setting | Required value |
|---|---|
| `LEGACY_ENABLED` | Explicitly set true in the migration process. The default is false. |
| `LEGACY_SOURCE_URL` | A PostgreSQL URL supplied by the operator's secret store. The source database name must differ from the target. TLS verification defaults to `verify-full`. Use a reader without write privileges or a row policy that hides records. |
| `LEGACY_SOURCE_SCHEMA` | Dedicated snapshot schema with the declared table names. Defaults to `public`. Unexpected columns and unrelated tables raise drift. |
| `LEGACY_NAMESPACE` | Stable, non-personal source identifier using lower-case letters, digits and underscores. Start with a letter. Keep it across every snapshot of this source. |
| `LEGACY_SHADOW_DATABASE` | Must exactly match the process's configured PostgreSQL database and the connected database. Use `ww_shadow_<name>` for a disposable migration target. `ww_legacy` is the isolated rehearsal database. |
| `LEGACY_ALLOW_SHADOW_WRITES` | Defaults to false. Enable only in a dedicated apply or rollback process after review. |
| `LEGACY_MANIFEST_KEY` | Dedicated high-entropy secret of at least 32 bytes, optionally prefixed with `base64:` for encoded material. Pin it to the namespace and keep a protected backup. It authenticates files, origin keys and business digests. |
| `LEGACY_DIRECTORY` | Protected directory outside the web root, defaulting to `storage/app/private/legacy`. Use an encrypted volume accessible only to the operator. New reports use mode 0600. |
| `LEGACY_POLICY_FILE` | Local JSON filename under that directory. Defaults to `conventions.json`. Keep this private file outside version control. |

Production and preview environments are disabled. The target must have no website or demo records, publication activity, ownership grants, deletion activity or unrelated salary series. The tests use a second connection with its own PostgreSQL temporary schema. This exception is limited to the testing environment.

## Rehearsal and review

All paths below are filenames relative to the protected directory. Omit the cutoff to pin the current UTC second during a dry run. Supply a fixed UTC cutoff to reproduce a plan. The dry run prints the opaque run identifier and aggregate dispositions. Repeating an identical run with the same filename leaves the file unchanged.

```sh
php artisan wagewatchers:migrate-legacy --inventory --manifest=inventory.json
php artisan wagewatchers:migrate-legacy --dry-run --manifest=approved.json --as-of=2026-10-10T12:00:00Z
php artisan wagewatchers:migrate-legacy --apply --manifest=approved.json
php artisan wagewatchers:migrate-legacy --reconcile --run=<reported-run-id>
php artisan wagewatchers:migrate-legacy --apply --manifest=approved.json
php artisan wagewatchers:migrate-legacy --reconcile --run=<reported-run-id>
```

1. **Inventory** checks physical columns, types, nullability and declared defaults. It records counts, relevant null patterns, observed vocabularies, versions, unknown values, benefit keys by country and version, and orphan benefit rows. Unreviewed names are represented by opaque keys. Resolve all schema drift before a dry run.
2. **Dry run** uses a repeatable-read, read-only source transaction and the same mapping, validation and decimal calculations as the writer. It compares with any existing generation and reports new, missing, source-changed and mapping-changed parents. Review the protected manifest, proposed dispositions, aggregate money distributions and exceptions. No target tables, sequences or grants change.
3. **Apply** requires an explicit write opt-in and authenticated dry-run file. It checks the source, conventions, code, target identity, pack checksums and business result before writing. A session advisory lock prevents competing imports. Within each 200-parent batch, linked children, issues, salary rows and checkpoint commit together. Orphans use separate batches. A failed batch rolls back in full. An unchanged retry verifies earlier targets and resumes at the first missing checkpoint.
4. **Reconcile** rereads the source and independently reads typed PostgreSQL pay columns, component answers and derived facts. It compares every mapped amount against its source-rounded value in the same country, track, year, basis and unit. Counts, sums, fixed bins, minimum, maximum and five interpolated percentiles must agree. Changed optional answers, missing rows, altered origins and ledger discrepancies fail verification. A separate protected signed report records the result.
5. **Repeat** apply and reconcile against the frozen input. A complete identical apply returns `written_origins = 0` with no target mutations. A new snapshot or mapping requires review and a clean shadow generation. The command never overwrites an existing generation to accommodate a change.

The manifest contains restricted aggregates, including small groups. It may reveal pay information to its authorized reviewer. Keep it off public storage, logs and support tickets. The signature authenticates the reviewed bytes. Organizational approval and operator separation remain external controls.

## Documented conventions

No version number has an implicit meaning. Without an approved version, rows are held. Every convention must be justified by the source owner. The following **synthetic example** illustrates the input grammar only.

```json
{
  "versions": {
    "2": {
      "reviewed_on": "2026-10-01",
      "experience_years": true,
      "month_from_submission": true,
      "gross_period": "month",
      "gross_basis": "fixed",
      "weekly_hours": true,
      "net_basis": "unknown",
      "hourly_wage": true,
      "provider_ex_vat": true,
      "award_basis": "paid",
      "meal_face": true,
      "eco_annual": true,
      "commute_one_way": true
    }
  },
  "rows": {
    "1": {"full_time_hours": "38"},
    "2": {"track": "freelance_company", "legal_form": "bv"},
    "3": {"track": "student", "student_basis": "gross"},
    "4": {"track": "regulated_fee", "fee_unit": "hour", "fee_ex_vat": true},
    "5": {"suppressed": true}
  },
  "benefits": {
    "verifiedMealFace": {
      "versions": ["2"],
      "countries": ["BE"],
      "category": "cash",
      "type": "amount",
      "component": "meal_vouchers",
      "field": "face_value",
      "unit": "eur_per_voucher"
    }
  }
}
```

- **Version evidence** uses a positive numeric version key or `unversioned` for null versions. `reviewed_on` cannot be later than the cutoff. Optional declarations are `default_currency` of EUR, `separate_leave_days` and `untyped_employee`. The latter requires a verified historical wage contract and marks the classification as inferred. The experience field needs explicit years semantics.
- **Row evidence** keys are original source IDs in the protected conventions file. A verified `effective_month` takes precedence over a documented submission-month proxy. The original UTC submission instant is retained. The `adult` flag can attest adulthood for a missing age. It cannot override an explicit minor age. `manual_verified` can corroborate an otherwise blank source marker with explicit manual status. It cannot override a source URL or external activity. `suppressed` creates a durable exclusion.
- **Employees** need documented paid weekly hours and a separately verified `full_time_hours` for that individual. There is no national default. `gross_period` accepts month, year, four_weeks or week. `gross_basis` distinguishes fixed from fixed_plus_variable. A €4,000 total split into €3,500 fixed and €500 variable yields €3,500 base only. The variable period is recorded as excluded from this calculation. A contradictory split is held. An hourly wage requires separate confirmation of its unit. `net_basis` permits unknown or salary_only. A separate allowance alone establishes no bank-transfer inclusion. Unclear net never enters ordinary-net metrics.
- **Independent work** requires a verified individual or company track, an actual provider rate excluding VAT and a known hourly or daily unit. An agency budget alone is insufficient. Grant and payroll evidence together are held. Awards need an explicit monthly basis of net, gross or paid. A virtual gross amount cannot become salary. Students require verified hourly wages and gross or net basis. Professional fees require an explicit ex-VAT agreement and documented hourly rate or monthly retainer field. The pinned source has no dedicated per-case column.
- **Benefits** require an exact reviewed key, compatible declaration, category, version, country, worker scope, payment field and unit. Known unit keys are `presence`, `option`, `eur_incremental_year`, `eur_per_voucher`, `eur_employer_private_month` and `eur_reimbursed_month`. No free-text amounts or percentage-only prices are activated. Confirmed duplicate disclosures create one economic line and separate origin records. Conflicts preserve a known presence only when it is consistent. Missing units and unknown definitions go to the child issue ledger. The importer never asserts a complete package.

## Retention and protected scope

Each salary and benefit has an opaque, namespace-bound key derived from its table and original ID. The protected issue ledger records the applicable field, reason, severity, version and disposition. Analysts can resolve an opaque key only by re-evaluating the known source ID with the operator-held key. Original labels, precise ages, sensitive notes and unrelated personal context are never copied into this ledger.

- **Manual provenance** requires an affirmative flag and a recognized website marker or documented evidence for a blank marker. Explicit non-manual entries are excluded. Ambiguous source signals and historically withheld records are held. A community label alone has no influence. No URLs are followed.
- **Ownership** records only missing, expired, unknown-expiry, unverified or excluded status. The query returns a presence boolean for an old token. It never retrieves the token itself. No exchange is enabled without an approved verifier and founder-controlled test record. Exchangeable count remains zero.
- **Other tables** retain aggregate accounting only for discussions, administrators, feedback, abuse reports, newsletters, historical rates and place reference data. No personal contacts, passwords, IP addresses, message bodies, URLs or location coordinates are imported. Degree and benefit crosswalks use only the permitted dimensions. Legacy city names map through reviewed country and region aliases. Unresolved locations are coarsened.
- **Money** remains EUR. PostgreSQL real values are read as round-trip numeric text. The report records rounding frequency and maximum absolute adjustment. An unverified currency, period or pay relationship blocks the affected comparison. Unresolved optional items can be reported separately while an identifiable base remains usable.

## Undo and cutover limits

```sh
php artisan wagewatchers:migrate-legacy --rollback --run=<reported-run-id>
```

Rollback can operate without a reachable source. It requires the original signed file and matching isolated target. It refuses target changes, extra entries, changed grants, missing salary rows and altered amounts or optional fields. It erases only linked shadow series, child links and row issues. Run identifiers, batch evidence and withdrawal suppressions survive. An erased imported observation creates an opaque suppression so the frozen source cannot bring it back. A rolled-back run ID cannot be replayed. Generate a new plan with a new approved cutoff.

The synthetic PostgreSQL rehearsal tests 2,052 generated source rows. It imports 2,040 across six tracks, holds six, quarantines two and excludes four. It merges 340 duplicate benefit disclosures, compares 30 independently computed ordered-set percentiles, verifies a zero-write retry and rolls the shadow back. A separate fault test forces a failure between the last salary and its child, then resumes from the previous completed batch.

This rehearsal establishes code behavior only. No production source, real credentials or historical ownership bridge have been tested. Source conventions, permissions, restoration, deployment write fencing, review of all exceptions and publication approval remain prerequisites to a real cutover. No automatic release or live rollback is included. Once real writes exist, preserve the change journal and deletion ledger, stop writes and use a tested backup-and-replay procedure.
