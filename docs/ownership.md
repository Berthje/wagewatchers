# Private entry and feedback API

Use the same origin and send `Accept: application/json`, `Content-Type: application/json` and an optional `X-Locale`. All paths below start with `/api`. Call `GET /session` or `GET /entries` on opening the form to initialise the session. Use the returned `csrf_token` in `X-CSRF-TOKEN` on writes, or the current URL-decoded `XSRF-TOKEN` cookie in `X-XSRF-TOKEN`. Use the latest token after proof or lock. On 419 fetch `/session` again, then retry with the **same** submission UUID. Keep credentials and results out of URLs, page props, analytics, local storage and history.

## Submission and management

`entry` follows [the private entry contract](contracts.md). All submitted entries include `series_id`, `observation_id`, `revision`, `input`, `metrics`, `warnings` and `access`. The latter contains `mode` (`owner` or `temporary`), `fresh_until`, `expires_at` and `remembered_until`. Dates are ISO 8601 strings or null. The response includes `csrf_token` whenever the session is rotated.

| Method and path | Request body | Result |
|---|---|---|
| GET /session | — | `{csrf_token}` |
| POST /preview | `{input}` | Private preview directly as `{input, metrics, warnings, receipt?}`. Creates no record or consent. |
| POST /entries | `{input, adult:true, consent:true, idempotency_key:UUID, confirmed_warnings:[], website:""}` | 201 `{entry, recovery_key}`. An identical retry returns 200 with `replayed:true`. A replaced, unacknowledged code invalidates the first one. After acknowledgement the retry returns `recovery_key:null`. |
| POST /entries/{series}/ack | `{}` | `{ok:true}` after the user receives the key. |
| GET /entries | — | `{entries, csrf_token}` as a flat array of all current periods on this device. Empty when locked. Group by `series_id`. |
| POST /restore | `{key}` | `{entries}` for the recovered series. Refresh `GET /entries` to include other series. |
| PATCH /entries/{series}/{observation} | `{input, expected_revision:integer, confirmed_warnings:[]}` | `{entry}` with the corrected period. |
| POST /entries/{series}/periods | Same as a new entry | 201 `{entry}` for a new period on this series. Existing key holders can see it. |
| DELETE /entries/{series}/{observation} | `{confirm:true, expected_revision:integer}` | `{ok:true}`. Use whole-series deletion for the final period. |
| DELETE /entries/{series} | `{confirm:true}` | `{ok:true}`. Erases every period and revokes access. |
| POST /entries/{series}/remember | `{confirm:true}` | `{remembered_until}` for this series on this browser. Remembered access resumes on `GET /entries`. |
| POST /entries/{series}/revoke | `{confirm:true}` | `{ok:true}`. Disconnects other sessions, pairings and remembered access to the series. Keeps the recovery key valid. |
| POST /entries/{series}/rotate | `{confirm:true}` | `{recovery_key}`. Disconnects as above and invalidates the old key. |
| POST /lock | `{}` | `{ok:true}`. Forget all access, pairing, draft and remembered credentials on this browser. |
| PUT /draft | `{input}` | `{expires_at}`. Opt-in, encrypted, separate cookie. |
| GET /draft | — | `{input, expires_at}` or both null. |
| DELETE /draft | `{}` | `{ok:true}` |

Only `GET /entries` can include `outside_metrics`, a list of metric IDs on an owner’s current revision that the active rolling release excluded as statistical outliers. Both `tc_year` and `tc_without_mobility_year` appear if either valuation was excluded. The field is absent for unflagged periods, annual-only results, temporary access, previews, recovery responses and withdrawn releases. No reference values, group sizes or scores are returned. Absence does not imply publication. If the release changes during delivery, discard the response and repeat the read after a 409 `refresh`.

Use a new UUID v4 from `crypto.randomUUID()` for each intentional submission. Reuse it after a failed network response. `website` is an optional honeypot outside assistive navigation. Show all returned warning codes before passing them as `confirmed_warnings`. Send actual JSON booleans. A new series or recovery grants five minutes of fresh proof for that series. Require fresh proof to remember, rotate, revoke or delete. A new period requires owner access. A temporary session allows only viewing and correcting the chosen series. Clear client state when locking. Recheck access after restoring a page from history.

The encrypted `ww_submit` cookie is a ten-minute pre-submit session. A UUID alone never retrieves a receipt. A retry must match the cookie and original payload. Before acknowledgement, only the first five minutes allow replacing a lost key. That replacement disconnects the original grant and preserves the initial proof deadline. Acknowledged receipts require the live owner session and never reissue a key. The server keeps the UUID digest for 24 hours to reject late duplicates. Acknowledgement, restoration, rotation and a subsequent edit close the replacement window. After a successful response call `POST /entries/{series}/ack` and avoid further retries. A successful new submission or correction clears the browser's draft.

The private key is a bearer credential. A printout should contain only the official origin and code. Use a URL fragment only on a neutral client-side landing page that clears it immediately and waits for explicit user action. A conventional same-origin form may also POST `key` and Laravel's `_token` to `/api/restore`. Success redirects to `/manage` without any sensitive parameters. The API rejects URL query arguments.

## Voluntary salary posts

The regular salary list and its profiles are aggregate comparisons. A new initial website submission after the feature launches can also enrol its current history for a separate, revocable public post. The trigger starts with an empty eligibility table. Imported observations, demos and existing histories never acquire a post through an edit. Submission consent by itself never publishes a card.

| Owner route under `/api/entries/{series}` | Requirement and result |
| --- | --- |
| `GET /post` | Owner access returns eligibility, current observation and revision, and the active public link if any. |
| `POST /post/preview` | A fresh grant, `observation_id` and `expected_revision` return the rounded card and a single-use preview token valid for five minutes. |
| `POST /post` | Supply the same identifiers, `preview_token`, and strict booleans `confirm`, `adult` and `consent`. The proof binds the grant, history generation, revision, notice and exact card. |
| `POST /post/withdraw` | Send `confirm` and the current `slug` with fresh owner access. This deletes the public link and invalidates pending previews while keeping the salary history. |

A correction, append, date change, period removal, history deletion or withdrawal of the underlying consent removes the public post. Reposting requires a fresh review and generates a new random link. A restored database clears posts and advances pending consent generations before serving traffic. Update the notice and retire affected consents before changing the semantics of the public projection.

`GET /api/posts` serves pages of up to 20 currently approved cards in random slug order. The cursor is the final visible slug if another eligible card exists. Filters use country, work track, broad family, curated title, sector, experience bracket, hours band and a named public benefit in a selected country. `GET /api/posts/{slug}` reads a single card. HTML and JSON use private no-store headers and request no indexing. The browser refreshes returned history pages. The server verifies the public projection and its index against the review and rechecks the contributing links after rendering.

Only the previewed rounded pay, selected categories, public benefit labels and coarse annual value bands are eligible. Employer, exact title, private text, location below country, age, exact experience, education, dates and ownership material stay out. Total package requires at least two positively priced components. A link can still be copied or recognised by someone familiar with the contributor. Withdrawal cannot recall external copies.

## Connect another browser

Use a two-minute invitation. The QR, if used, contains only the invitation code. Both browsers must compare the displayed phrase and approve. A fresh owner can authorise an ordinary session, an owner outside the proof window can grant 15 minutes of temporary access. Neither transfer gives fresh proof or reveals the recovery key.

| Browser | Method and path | Request body | Result |
|---|---|---|---|
| New | POST /pairings | `{}` | 201 `{code, phrase, status:"waiting", expires_at}` |
| Connected | POST /pairings/match | `{code, series_id}` | `{phrase, mode, expires_at}` |
| Connected | POST /pairings/approve | `{code, series_id, phrase, confirm:true}` | `{status:"approved", mode}` |
| New | POST /pairings/status | `{}`, poll every three seconds | `{status:"waiting"}` or `{status:"approved", mode}` |
| New | POST /pairings/redeem | `{phrase, confirm:true}` | `{entries}` for the selected series. Single use. |
| New | DELETE /pairings | `{}` | `{ok:true}` |

## Feedback and lost access

| Method and path | Request body | Result |
|---|---|---|
| POST /feedback | `{category, message, website:""}`, optionally `contact` (email) with `contact_consent:true` | 201 `{status_key, status:"received"}`. Save this separate status code. |
| POST /feedback/status | `{key}` | `{status, reply}` for one ticket. Status is `received`, `reviewing`, `resolved` or `closed`. Reply is public-safe text or null. |

Use `bug`, `idea`, `spam`, `abuse`, `privacy` or `calculation` as category. Messages accept 5–2,000 characters. Use `privacy` for a lost-key deletion request. Do not send salary data, proof keys or ID documents. There is no recovery by personal detail, no automatic deletion based on a report and no public feedback list. An operator must verify a privacy request proportionately before arranging any erasure. Optional email may be used only for follow-up on that ticket. The application sends no automatic email.

## Failures

Validation returns 422 `{message, errors}` with arrays keyed by field. Missing confirmations also return `warnings` and an error on `confirmed_warnings`. A missing grant, wrong key, cross-series request or invalid pairing returns 404. Insufficient permission returns 403 with `code:"fresh_proof_required"` or `code:"temporary_access"`. Conflicting idempotency use or a stale revision returns 409. Expired CSRF returns 419. A throttled request returns 429 with `Retry-After` in seconds. All private responses must be treated as sensitive, including errors.

## Deployment and retention

- Use HTTPS, a fixed trusted host, host-only Secure HttpOnly session cookies, SameSite Lax or stricter, encrypted server sessions and a shared cache that supports blocking locks. The three private cookies are restricted to `/api`, encrypted, HttpOnly and SameSite Strict. Exclude bodies, query strings, cookies, credentials, full IPs and identifying request paths from application and reverse-proxy logs. Keep debugging off. Configure trusted proxies only for your deployment.
- Generate independent random 32-byte secrets for `APP_KEY` and `OWNERSHIP_KEY`. Prefix base64-encoded values with `base64:`. Keep them in a secret store and back them up separately from application data. The local and test fallback to `APP_KEY` is disabled in deployment. Recovery and feedback keys use different purposes, random 96-bit locators, 256-bit secrets, transcription checks and keyed HMAC-SHA-256 digests. Only the locator and digest are stored alongside lifecycle metadata.
- For planned rotation, preserve the old secret in the JSON map `OWNERSHIP_PREVIOUS_KEYS` under its old numeric version. Deploy a new secret and increment `OWNERSHIP_KEY_VERSION` consistently across workers. Keep previous versions available until outstanding recovery keys and ticket codes are replaced or retired. Rotation ends ephemeral grants, remembered access and draft lookup. Inform contributors beforehand and test backups offline. A compromised key requires a separate incident response.
- Ordinary grants expire after 30 minutes idle or eight hours from issuance. Remembering a series explicitly allows a rotating credential for 90 days from enrolment. A resumed session has no fresh proof. A browser can remember up to ten series within the cookie size budget. Pairing invitations expire in two minutes, after five failed confirmations, or on first redemption. The waiting browser's independent polling secret stays in its encrypted session.
- The baseline permits five submissions in ten minutes per ephemeral session and a wider network budget. The network signal uses a daily keyed digest of coarse IPv4 or IPv6 prefixes. A burst of more than twelve identical normalised submissions from one prefix in two minutes gets a temporary retry response. A pay amount alone is never a duplicate test. Rate buckets expire within ten minutes. Tune shared-network limits and review false positives before launch. Apply complementary request-size and rate limits at the proxy.
- Keep the scheduler running for hourly `php artisan wagewatchers:prune`. Access checks enforce expiration without waiting for cleanup. Drafts expire 24 hours from first save. Their random data keys live only in the encrypted draft cookies. Superseded correction payloads expire 30 days after replacement. Operator audit entries last 30 days. Optional encrypted email expires after 90 days from consent. Closed or resolved tickets expire 90 days after closure.
- Deletion removes the selected source data, derived facts and access as applicable inside the same transaction that invalidates releases. The minimal deletion ledger holds series and optional period UUIDs for 35 days. Ensure encrypted backup retention fits this window. Before restoring a backup, preserve the current ledger separately, replay any subsequent deletions against the isolated restore, discard old sessions, credentials for erased records, drafts and pending proofs, then rebuild safe releases. Keep the restored database offline until those checks pass. The command does not operate a backup service or erase third-party copies.

## Local feedback triage

There is no staff HTTP endpoint. Use an MFA-protected, access-controlled administrative shell and supply the operator's separate passphrase at the hidden prompt. Infrastructure provides shell authentication and MFA. Do not record terminal output containing messages or contact information. The command denies access by default, checks the requested permission and writes an audit event without message text, email or credentials.

Provision `WW_TRIAGE_OPERATORS` through the secret store as a JSON object mapping unique operator names to `hash` and `permissions`. Generate the hash offline with PHP `password_hash`. Give only required permissions. This illustrative configuration contains a deliberately unusable placeholder.

```json
{"reviewer":{"hash":"<password hash>","permissions":["inbox","show","reply"]}}
```

```sh
php artisan wagewatchers:triage reviewer inbox
php artisan wagewatchers:triage reviewer show <ticket-uuid>
php artisan wagewatchers:triage reviewer reply <ticket-uuid>
```

The inbox shows only open ticket metadata. The separate `contact` action requires the explicit `contact` permission. A reply is visible to anyone holding that ticket's status key. Never include personal details, internal notes, links or credentials. Shell operators responsible for enforcing retention and backup restoration need separate operational authorisation.
