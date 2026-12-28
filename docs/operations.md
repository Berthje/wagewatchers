# Operating the single-host release

The production stack is independent of the development Compose file. Build it from a reviewed checkout using `compose.production.yaml` and `docker/Dockerfile.production`. It contains no production credentials, host code mounts, demo database, old application, or salary fixtures. A single host is still a single point of failure.

For shared ingress, follow the [Traefik overlay](traefik.md). For PostgreSQL base backups and continuous WAL archiving, add the [recovery overlay](recovery.md). Keep the selected overlays in every subsequent deployment. Use the [verification checklist](verification.md) for a release.

## Boundaries

| Service | Responsibility |
| --- | --- |
| `edge` | Caddy owns TCP 80/443 and UDP 443. It provisions HTTPS for the configured hostname and redirects HTTP. Only explicitly copied static files can be served directly. Hashed assets have immutable caching. All dynamic requests go to a fixed PHP front controller. There are no access logs. Request-bearing transport logs and the admin API are disabled. |
| `php` | PHP 8.5 FPM, OPcache, GD, WebP, FreeType, XMLReader, PostgreSQL and locked production dependencies. Caddy is the only FastCGI peer. It removes client forwarding headers and sets the trusted HTTPS flag. Laravel applies the browser policy. The FPM pool has no access log. |
| `ssr` | The Node 24 Inertia renderer only shares a private network with PHP. The same build supplies the browser, PHP and SSR assets. A failed render falls back to the browser bundle after a bounded request. |
| `postgres` | PostgreSQL 18 persists the cluster in the project’s `pg_data` volume at `/var/lib/postgresql`. `ww_owner` owns schema objects. `ww_runtime` has application DML without schema creation, truncation or policy edits. `ww_backup` is read only. The administrator credential stays with PostgreSQL. |
| `sessions` and `cache` | Separate password-protected Redis processes with independent memory limits, no eviction and no disk persistence. Session payloads are encrypted. Losing a session forces recovery. PostgreSQL retains accepted entries, revocations and queue records. |
| `worker` and `scheduler` | One database worker and one UTC scheduler share the PHP image. The queue retries after 120 seconds and worker timeout is 90 seconds. The scheduler prunes hourly, refreshes exchange rates at 17:15 Brussels time on weekdays and publishes on Mondays at 02:15 UTC and at the Wrapped opening. Every five minutes it checks for a revoked release to rebuild with the original cutoff. All jobs use overlap locks. Only the scheduler and Caddy have outbound routes, on separate networks. |
| `migrate`, `backup`, `restore` and `triage` | Short-lived operator jobs. Explicitly target one service. Avoid starting the entire `ops` profile. Only triage receives the operator password hashes. |

Processes run as non-root users. The root filesystems are read-only, capabilities are dropped and privilege escalation is disabled. PHP writes config, route and view caches to container-local tmpfs. Docker also manages Caddy's `tls_data` and `tls_config` volumes. Protect these volumes as private key material. No Docker socket or backend port is exposed. Host root and Docker operators can read mounted secrets, so restrict both.

## Prepare a Linux host

Use a maintained Docker Engine, a current Compose plugin, OpenSSL and GNU core utilities. Run commands from the release checkout under the designated operator account. Provide encrypted host storage and swap, an accurate clock and enough disk for the database, WAL, backup verification and a second isolated restore. Size FPM children from measured peak worker RSS after reserving resources for the OS, PostgreSQL, Redis and Node. The shipped limits are starting values.

Only publish the intended hostname after DNS, firewall and TLS ownership are verified. Restrict administrative access separately. Limit scheduler egress at the host to DNS and the approved ECB HTTPS feed. Network separation alone does not filter destination domains. Keep unauthorised proxies away from FastCGI. The [Traefik overlay](traefik.md) pins a shared TLS terminator to its trusted Docker address.

Create the configuration **once** for a fresh environment. Choose a private directory outside the checkout. The script refuses to overwrite a secret set. It uses a 0700 parent containing individual read-only secret files so that the different container UIDs can read their own mounts. Preserve that parent mode.

```sh
umask 077
install -d -m 0700 /srv/ww-private
sh scripts/ops/create-secrets.sh /srv/ww-private/keys
install -m 0600 .env.production.example /srv/ww-private/release.env
```

Edit the external file. Use a unique `WW_RELEASE` tag, the bare public DNS name in `WW_HOST`, `WW_DATABASE=ww_live`, a stable environment-specific `WW_CACHE_NAMESPACE` and `WW_SECRETS_DIR=/srv/ww-private/keys`. Set `WW_AGE_RECIPIENT` to the public age recipient generated on a separate trusted machine. Keep the identity offline. Do not copy the development environment. Never print the secret files, cached configuration, session headers, operator codes or private API bodies to logs.

Keep separate protected backups of `app_key`, `ownership_key`, their previous key files and the ownership version. Losing these can make private data or recovery codes unusable. For planned key rotation, `app_previous_keys` is a JSON array, `ownership_previous_keys` is an object keyed by old numeric version and `triage_operators` uses the format in [the ownership guide](ownership.md). Increment the ownership version with the new independent key. Coordinate every worker and app process. Recreate affected containers after changing mounted files. Database passwords are installed once at cluster initialization. Rotate role passwords inside PostgreSQL and their matching files together in a protected maintenance window.

## Build and start

These shell functions keep every command scoped to the production file and an explicit project. The project name determines the volumes. Keep it stable across ordinary releases. Never apply `down -v` to a retained environment.

```sh
release=/srv/ww-private/release.env
stack() { docker compose --env-file "$release" -p ww-live -f compose.production.yaml "$@"; }

stack --profile ops config --quiet
stack --profile ops build
stack up -d --no-build --wait --wait-timeout 120 postgres sessions cache ssr
stack run --rm -T --no-deps migrate
stack run --rm -T --no-deps migrate php artisan migrate:status
```

Build before the cutover. The image stages use pinned base digests, Composer's locked production packages and `npm ci`. Record the resulting image IDs and retain the prior artifacts. OS packages are resolved at build time. Refresh base digests and audit dependencies deliberately. The default-deny `.dockerignore` must be updated for newly required asset types. All PHP variants use one image, both Redis instances use one image, and the archive jobs share one image.

Migrate once under the schema owner. Stop on any nonzero result. If first initialization fails, inspect the new cluster before retrying. Changing secrets or initialization scripts does not reinitialize an existing volume. Any approved historical import belongs in a separate, restricted shadow environment. This runtime does not include import credentials, inventory files or source mounts.

**Opening the following services enables public traffic and scheduled work.** For a dark deployment first use the loopback override below or an approved maintenance route. Keep writes and scheduling confined to one active release.

```sh
stack up -d --no-build --wait --wait-timeout 120
stack ps
sh scripts/ops/verify.sh ww-live "$release"
```

The verifier compares the build fingerprint across PHP, worker, scheduler, Caddy and Node. It checks PHP readiness, Inertia and the schedule, then submits a harmless signed queue closure and waits for its short-lived cache response. Check an actual HTTPS request too. Verify a translated `/en/explore` HTML body with a rendered heading, a bundle from the same host, security headers and a private `no-store` response. Verify `/.env`, `/storage/logs/laravel.log` and `/index.php` return 404. Use synthetic entries only on isolated staging to check two independent sessions, recovery, CSRF, withdrawal and the next release.

Only the scheduler has access to the currency feed. An authorised initial backfill can use `stack exec -T scheduler php artisan wagewatchers:rates --history`. Verify its latest date before enabling FX displays. For protected operator work use `stack run --rm triage php artisan wagewatchers:triage OPERATOR inbox` in an authenticated, unrecorded terminal. Keep the interactive password prompt.

## Loopback rehearsal

Use fresh credentials, a unique project, `WW_HOST=localhost`, `WW_ORIGIN_PORT=:8198`, `WW_DATABASE=ww_drill` and an independent namespace in an external rehearsal environment file. Set a throwaway age recipient. Place the following override outside the checkout. With Compose's `!override` support it **replaces** the production port list. The rehearsal disables scheduler egress.

```yaml
services:
  edge:
    ports: !override
      - "127.0.0.1:8198:443"
networks:
  rates: {internal: true}
```

```sh
drill() {
    docker compose --env-file /srv/ww-private/drill.env -p ww-stack-rehearsal \
        -f compose.production.yaml -f /srv/ww-private/loopback.yaml "$@"
}
drill --profile ops config --quiet
drill --profile ops build
drill up -d --no-build --wait postgres sessions cache ssr
drill run --rm -T --no-deps migrate
drill up -d --no-build --wait
drill ps
drill cp edge:/data/caddy/pki/authorities/local/root.crt /srv/ww-private/drill-ca.pem
curl --cacert /srv/ww-private/drill-ca.pem --resolve localhost:8198:127.0.0.1 \
    -fsS https://localhost:8198/en/explore -o /dev/null
sh scripts/ops/verify.sh ww-stack-rehearsal /srv/ww-private/drill.env
```

Trust the temporary CA only for the test client. Confirm only loopback 8198 is published. Stop SSR briefly and check that HTML still contains the client bundle. Restart SSR. Stop the session store and verify private reads fail closed. Restart it and repeat the health checks. Remove only the confirmed disposable project and its temporary secrets after the restore exercise.

The [Wrapped window](wrapped.md) runs from 20 December at 00:00 until 10 January at 00:00 in `Europe/Brussels`. Laravel checks at local midnight each day of the window and runs `wagewatchers:publish` if the latest completed website batch predates opening. A missed opening therefore has a daily retry through 9 January. The Monday job skips a second build if the same Brussels day already has a batch during the window. All publication jobs share an overlap lock. Check `publication_state.last_id` and the matching `publication_batches.as_of` to verify a run, including when every group was withheld. Verify that app and scheduler clocks agree. The web gate closes independently of job execution. Leave the annual cutoffs and disclosure ledger intact.

A non-null `publication_state.refresh_cutoff` means a previously active generation needs a rebuild. A scheduler check runs every five minutes. If two checks have passed without clearing the flag, inspect the scheduler's health, logs and memory usage. Once the fault is fixed, `stack exec -T scheduler php artisan wagewatchers:publish --if-revoked` retries without moving the publication cutoff forward. An unavailable group after a successful rebuild can be normal when a change leaves too small a safe group. Recovery explicitly clears the pending flag and active release. Keep all workers and the scheduler stopped while a restored cluster awaits review.

## Encrypted backups and isolated recovery

On an offline trusted machine, provision an age identity with `age-keygen -o /protected/identity` and extract its public recipient with `age-keygen -y /protected/identity`. Give the backup host only that recipient. Require protected, separately authenticated provenance before restoring any archive. Anyone with the public recipient can create a new encrypted file. A checksum stored beside it alone cannot establish provenance.

The included job streams a consistent custom-format logical dump straight into age. A second encrypted export captures the deletion ledger and current period, key, publication and ticket markers without pay amounts, plaintext credentials or ticket bodies. For a controlled copy, fence writes and publishers and drain jobs first. Always use a new directory.

```sh
sh scripts/ops/backup.sh ww-live /srv/ww-private/release.env /backups/ww/approved-window
(cd /backups/ww/approved-window && sha256sum -c SHA256SUMS)
```

Reject partial output. Sign or independently authenticate the checksum manifest and transfer encrypted copies to the approved, operator-controlled off-host destination. Keep the freshest deletion markers independently. While the source remains available, after fencing writes and before recovery, export a fresh `fences.age` with `stack run --rm -T --no-deps backup fences > /protected/new-fences.age`. Check the command succeeded and authenticate this file separately. Retain logical backups for at most 30 days, within the 35-day deletion ledger. Restrict and expire all copies, including those held for tests.

Use a separate protected recovery host or project with fresh database secrets, a new empty volume and `WW_DATABASE=ww_restore`. Build from the same reviewed release. Start only PostgreSQL. Keep its credentials, input files and age identity outside the checkout. The recovery operator needs read access to the three individual input files. On the recovery host, verify their signatures and checksums before decrypting.

```sh
recovery=/srv/ww-private/restore.env
cold() { docker compose --env-file "$recovery" -p ww-cold-restore -f compose.production.yaml "$@"; }
cold build postgres backup
cold up -d --no-build --wait postgres
sh scripts/ops/restore.sh ww-cold-restore "$recovery" \
    /protected/dump.age /protected/new-fences.age /protected/identity
cold exec -T postgres psql -U postgres -d ww_restore -X -c \
    'SELECT active_id IS NULL AS withheld FROM publication_state WHERE id = 1'
```

The restore rejects a different database name, a populated schema, unauthenticated input, missing or stale markers over 24 hours old, a changed publication or migration, and undrained jobs. In one transaction it replays whole-series and period withdrawals, repairs period boundaries, clears old proofs, sessions, remembered devices and drafts, and removes active projections. Differences in the surviving period revisions, active keys or ticket replies abort recovery. Use a newer recovery point if this happens. Never relax the checks to open a stale copy.

Keep this cluster offline. Inspect aggregate counts, key versions, withdrawal coverage, expired contacts and retention rules. Verify the last acknowledged transaction, recovery with a retained synthetic key, disclosure history and queue state. Apply the retention sweep and rebuild safe projections on a separately approved dark target using the same application keys. The restore job does not promote a database. Do not route traffic to a drill. If the latest deletions or changes cannot be proven, hold publication and private access.

**Verify disaster recovery before launch.** Logical snapshots do not provide continuous point-in-time recovery. Before accepting production writes, provision and test encrypted PostgreSQL 18 base backups and continuous WAL archiving to an approved independent destination. Check archive age, storage and daily integrity, then rehearse complete isolation, replay and recovery regularly. Measure the proposed five-minute host-loss recovery point and sixty-minute recovery time with representative data. A local synthetic restore does not establish either target.

## Cutover and rollback

1. Confirm the authenticated backup, restoration, deletion coverage, rollback images, migration reconciliation, consent, accessibility and performance gates. Record schema version, image IDs, private key versions and the last confirmed write without recording credentials or pay data.
2. Build the new stack dark. Preserve the previous asset set for open sessions. During the agreed window, fence writes at the approved proxy or maintenance route, drain active transactions and jobs, stop the old scheduler, and reconcile every acknowledged change including deletions. The controlled cutover permits zero lost acknowledged writes.
3. Switch the existing proxy with writes still closed. Verify both private denials and successful synthetic requests. Start one worker set and one scheduler. Only reopen writes after sign-off. Before the first new write, route back to the old compatible release if any gate fails.
4. After new writes, fence writes again and preserve both sides. Prefer a forward fix. A rollback requires compatible schema and verified replay of every accepted edit, deletion and revocation. Never replace a live database with an earlier snapshot to undo a code release.
5. Check immediately, after 15 and 60 minutes and after 24 hours. Stop publication on any data exposure, mismatch, missing acknowledgement or resurrected record. Investigate sustained unexpected 5xx above 1% for five minutes or p95 twice the tested baseline. Keep the retired release read-only, encrypted and restricted until the authorised fallback period closes.

Monitor aggregate response codes and latency, disk and WAL age, memory, failed jobs, oldest pending work, schedule freshness, currency age, release size and withdrawal delay. Docker health checks indicate readiness or process availability. They do not prove that timed jobs completed or restart an unhealthy process by themselves. Alert and investigate before recreating affected services. Avoid request logging, full URLs, session identifiers, private payloads, exception arguments and feedback content. An upstream host, firewall, monitoring agent or proxy needs the same review.
