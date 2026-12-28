# PostgreSQL 18 physical recovery

This is an opt-in overlay for [the VPS stack](operations.md). It adds online base backups and continuous, encrypted write-ahead log (WAL) archiving. PostgreSQL records the changes after a base backup in WAL segments. Recovery needs an intact base and a contiguous chain through the requested point. Keep the existing logical backups and independent deletion records as well.

**The primary holds only an age public recipient.** A separate machine holds the identity that can decrypt backups. A named volume on the VPS protects against some database failures. Host loss can still destroy every local copy. Transfer verified encrypted exports off the host and measure the actual age of the last recoverable off-host transaction.

## Enable the primary

Use the same Compose project, external environment file and approved edge overrides as the existing release. Add `-f compose.recovery.yaml` after `-f compose.production.yaml` on **every** invocation that recreates PostgreSQL. Omitting it recreates the service without archiving. Only the PostgreSQL service needs rebuilding for this change. Preserve the existing `pg_data` volume, environment and credentials.

Generate the key pair on the separate recovery machine with `age-keygen -o /private/identity` and obtain the public recipient with `age-keygen -y /private/identity`. Both standard hybrid `age1pq1…` recipients and classic `age1…` recipients are supported. Copy the full single-line public recipient, including its initial characters. Keep the identity, application keys and ownership key history in separate protected custody. Never put the identity in the application configuration, database container, repository or operator arguments.

| External environment setting | Meaning |
| --- | --- |
| `WW_AGE_RECIPIENT` | Required public recipient, also used by the logical backup jobs. |
| `WW_RECOVERY_SET` | Archive generation under the project-local `pg_archives` volume. Defaults to `main`. Choose a new value when rotating the recipient, database cluster or timeline. |
| `WW_RECOVERY_RESERVE_MIB` | Default 2048 MiB. Increase for host size and peak write rate. The lower bound is 64 MiB. |
| `WW_RECOVERY_MAX_BASE_HOURS` | Default 26 hours. Set the alert threshold to fit the operator’s backup interval, up to 720 hours. |

Archive sets and base labels use 1–63 lower-case letters, digits, underscores or hyphens, beginning with a letter or digit. The image pre-creates `/var/lib/ww-recovery` as PostgreSQL UID 70 with mode 0700. Docker initializes a fresh named volume with those permissions. No startup script chowns host directories. An existing set must match the cluster identifier and public recipient fingerprint.

The following Linux example assumes the live project is `ww-live`. Add the approved edge overlay if required. Plan for a PostgreSQL restart when enabling or changing the archive settings. Before the restart, verify a current logical backup, fence writes and drain outstanding work. Keep public writes closed until the recovery checks pass.

```sh
release=/srv/ww-private/release.env
stack() {
    docker compose --env-file "$release" -p ww-live \
        -f compose.production.yaml -f compose.recovery.yaml "$@"
}
stack config --quiet
stack build postgres
stack up -d --wait --wait-timeout 120 --no-build --no-deps postgres
stack exec -T postgres ww-recovery guard
stack exec -T postgres ww-recovery point
```

The first healthy probe per PostgreSQL startup writes a synthetic WAL restore marker and requests a single segment switch. It does not wait for a backup or insert application data. This starts the archive cycle even on a lightly used primary. After a restart use `point` to verify that a named cutoff reached storage. For a brand-new cluster follow the standard role and migration sequence before taking the first base. A healthy PostgreSQL container alone does not establish recoverability.

## Capture and export

Use a fresh label. `base` runs `pg_basebackup` locally over the private Unix socket, requests a fast checkpoint, streams a tar directly through gzip and age, and forces a restore point. It does not stage a plaintext base on the primary. PostgreSQL has data checksums enabled and the backup manifest uses SHA-256. Budget disk and I/O for a checkpoint. Only one base runs per set.

```sh
label="base-$(date -u +%Y%m%d-%H%M%S)"
stack exec -T postgres ww-recovery base "$label"
stack exec -T postgres ww-recovery status
sh scripts/ops/export-recovery.sh ww-live "$release" "$label" "/protected/exports/$label"
```

`export-recovery.sh` requires an existing protected parent directory. It creates a new 0700 child and produces `recovery.tar` and `SHA256SUMS` with private permissions. An incomplete stream stays marked `.partial`. Reject any failed command. Authenticate the checksum independently, for example by signing it with the operator’s trusted signing key. An attacker with the public recipient can create another encrypted file. The checksum beside a bundle does not prove its origin.

The export contains operational JSON metadata, one encrypted base and encrypted WAL segments through a fresh named restore point. File names, cluster identifier, sizes, LSNs and checksums are visible. Keep even the encrypted bundle private. No row contents, database password or private age identity are placed in that metadata. Keep external key custody and publish no recovery endpoints.

To capture an exact boundary, run `stack exec -T postgres ww-recovery point` while writes are fenced. Record its `name`, `lsn` and `wal` in the protected change record. Pass that name as a fifth argument to the export script. The operator can reproduce that bundle from the same immutable archive objects. Any gap or timeline change aborts export.

An approved workstation can instead stream the export directly over the existing authenticated administrative connection. Run `stack exec -T postgres ww-recovery export LABEL [POINT]` in the release directory, with the same project and overlays. Disable terminal allocation at both ends. Redirect only binary stdout into a new private partial file. Capture stderr separately, require a successful exit, verify integrity, then name and sign the completed bundle. Use a binary-safe client, such as a POSIX shell or PowerShell 7.4+ native redirection. Never pipe this through text processing, command substitution, a terminal transcript or an interactive pseudo-terminal. The export is self-contained and sends the selected base again. No off-host transfer or automation is installed by this overlay.

## Watch the archive and rotate it

- PostgreSQL uses replica WAL, continuous archive mode and a 120-second `archive_timeout`. It archives completed segments asynchronously. On a quiet restart the native timeout check may arrive late. The container probe also requests a switch if it observes the same nonempty segment open for 120 seconds and storage and archiving are healthy. An empty segment stays idle. A forced `point` waits up to 90 seconds for its segment and checks the encrypted object.
- The archive command checks the source name and location, reserves disk space, encrypts under a private staging directory, syncs the files, atomically publishes the completed directory and syncs its parent. A retry accepts the existing object only after both source and encrypted checksums match. A conflicting, incomplete or damaged object fails closed. PostgreSQL retains unacknowledged WAL for retry.
- Alert on nonzero `stack exec -T postgres ww-recovery status`, growing failure count, stalled archiving while writes continue, missing export confirmations, or repeated container health failures. The lightweight `guard` checks archive mode, current failures, an open or pending segment observed for 180 seconds, and less than the reserve plus 64 MiB. Full status additionally checks for a recent completed base, old incomplete objects and excessive WAL span. A database restart can reset statistics. Check the latest successful backup and off-host receipt separately.
- New encryption stops before the archive filesystem reaches its reserve, with additional space for the next chunk. **An archive failure can still fill PostgreSQL’s own disk.** The server must retain unarchived WAL even beyond `max_wal_size`. Fence writes promptly, pause publishers, add storage or move verified retired copies under the retention policy and restore archive service. Never remove `pg_wal`, edit `archive_status`, fake archive success or disable checksums to gain space. Prefer separate capacity limits for archive storage and database storage.
- Use daily or more frequent bases. Full status warns at 7,000 segments since the latest base. Exports are bounded to 8,192 ordinary 16 MiB WAL segments on one timeline. Take a new base before that limit, after a promotion or following a key change. Base creation, export and replay have a 30-minute operation timeout. These limits need review against measured production size. The single-cluster setup assumes no external tablespaces.
- To rotate, fence writes, capture a final point and verify its off-host export. Change `WW_RECOVERY_SET` to a fresh name, change the public recipient if needed, recreate PostgreSQL with the overlay, take a fresh base and test an isolated restore before reopening. Keep prior identities until their retained sets expire. Never splice generations. The operator may retire a complete inactive set only after checking replacement coverage and off-host verification. Do not remove individual objects needed by a retained base. There is no automatic purge. Use a maximum 30-day retention window consistent with the 35-day withdrawal ledger.
- Continuous local WAL archiving does not imply a five-minute off-host recovery point. Monitor transfer lag, validate daily and rehearse a full host-loss restore. Measure against the proposed five-minute data-loss and sixty-minute recovery targets. Keep zero acknowledged write loss as the separate controlled-cutover requirement.

## Rehearse on a separate machine

Use the approved PostgreSQL 18 image and compatible host architecture. Prepare a **new** project ending in `-restore` and an empty disposable `pg_replay` volume on encrypted storage. The replay service has no network, application, source volume or primary credentials. Its private key arrives on standard input and is held in tmpfs only. The restored cluster contains sensitive private data in clear form on the isolated recovery volume. Restrict its lifetime and access accordingly.

Provide a separate environment file with the same release tag and public age recipient, `WW_HOST=localhost`, `WW_DATABASE=ww_restore`, a separate cache namespace and an external `WW_SECRETS_DIR` path for Compose interpolation. No live database secret files are needed by the replay service. Build only the database image on that machine. Never issue an unqualified `up` in this project.

```sh
cold=/srv/ww-private/restore.env
project=ww-window-restore
docker compose --env-file "$cold" -p "$project" \
    -f compose.production.yaml -f compose.recovery.yaml build postgres

# Verify the independently authenticated checksum manifest before proceeding.
sh scripts/ops/replay-recovery.sh "$project" "$cold" \
    /protected/exports/verified-window /private/identity --inspect 300
```

The helper verifies the expected checksum, mounts only the selected bundle read-only and refuses to reuse a nonempty replay volume. It rejects unexpected members, gaps, changed encrypted files, a mismatched cluster and unauthenticated decryption. It validates the base with `pg_verifybackup --no-parse-wal`, then PostgreSQL itself reads and replays WAL. The default target is the named point in the export. For a known incident time, add an argument such as `--time 2026-12-28T11:03:00Z`. It must fall after the base becomes consistent and have a later transaction in the included WAL so PostgreSQL can stop at the boundary. An unreachable target is a failed recovery.

A passing run reports `base_verified` and `replay_paused` true, `promoted` false and the recovery LSN. A named restore must match the saved point LSN exactly. With `--inspect`, the standby stays paused for up to 1,800 seconds. Without it, verification shuts the standby down immediately. In a second protected terminal during inspection, use the actual source database name for aggregate checks. The physical restore preserves that name.

```sh
docker exec ww-window-restore-paused psql -X -U postgres -d ww_live \
    -c "SELECT pg_is_in_recovery(), current_setting('transaction_read_only'), pg_last_wal_replay_lsn()"
```

Compare counts and the last confirmed transaction with independently recorded evidence. Validate the retention and withdrawal boundary before any new release. **Never promote the rehearsal or point the app at this volume.** Physical replay can reproduce old device grants, queues, drafts and private records. To prepare an approved dark target, take an encrypted logical dump from the paused standby via the private socket. Apply the latest independently preserved deletion and revocation markers through the [isolated logical restore procedure](operations.md#encrypted-backups-and-isolated-recovery). Hold private access and publication until reconciliation, key validation, pruning and projection rebuilding are complete. A stale base or unresolved withdrawal requires a newer recovery point and incident review.

After inspection confirm the disposable project name and the exact recovery volume separately. Remove only that disposable recovery volume under the operator's retention policy. Never use a volume-removing shutdown against the live project. Use another fresh project for a subsequent drill.

## Local verification

The synthetic Docker rehearsal used PostgreSQL 18.7 and age 1.4 with both classic and hybrid recipients. It checked startup on a new UID 70 volume, a named boundary, an explicit UTC cutoff and recovery in a different project with networking disabled. Each paused standby included the committed row after its base and excluded the row after the target. An attempted write failed in read-only mode.

The exercise also rejected a reused base label, a changed recipient in the same set, a corrupt archive object, a damaged export, an incorrect identity and a populated replay target. Raising the configured reserve above available space left the affected segment pending. Restoring headroom let PostgreSQL archive it successfully, with zero pending segments and the intervening test transaction intact. This tested local software behaviour only. Production transfer lag, host failure and restore times need separate measurement.
