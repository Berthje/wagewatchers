#!/bin/sh
set -eu -o pipefail
umask 077
export PGCONNECT_TIMEOUT=8

fail() { echo "$1" >&2; exit 1; }

case "${1:-}" in
    dump|fences)
        [ "$PGUSER" = ww_backup ] && [ -n "${WW_AGE_RECIPIENT:-}" ] && [ ! -t 1 ] \
            || fail "An age recipient, backup role and redirected output are required."
        export PGPASSWORD="$(cat /run/secrets/db_backup)"
        if [ "$1" = dump ]; then
            # Keep durable jobs. Session proofs, drafts and caches have no recovery value.
            pg_dump --format=custom --no-owner --no-privileges --no-comments \
                --exclude-table-data=public.entry_grants \
                --exclude-table-data=public.remembered_devices \
                --exclude-table-data=public.device_pairings \
                --exclude-table-data=public.private_drafts \
                --exclude-table-data=public.cache \
                --exclude-table-data=public.cache_locks \
                | age -r "$WW_AGE_RECIPIENT"
        else
            psql -X -q -v ON_ERROR_STOP=1 -f /opt/ww/fences.sql | age -r "$WW_AGE_RECIPIENT"
        fi
        ;;
    restore)
        [ "$PGUSER" = ww_owner ] && [ "$PGDATABASE" = ww_restore ] \
            || fail "Restore requires ww_owner in a separate ww_restore cluster."
        export PGPASSWORD="$(cat /run/secrets/db_owner)"
        empty="$(psql -X -qAt -v ON_ERROR_STOP=1 -c \
            "SELECT count(*) FROM pg_catalog.pg_class WHERE relnamespace = 'public'::regnamespace")"
        [ "$empty" = 0 ] || fail "The recovery schema must be empty."
        for file in /input/dump.age /input/fences.age; do
            [ -s "$file" ] && age -d -i /input/identity "$file" >/dev/null \
                || fail "Cannot authenticate every backup input."
        done
        # A nonzero producer exit closes the pipe before COMMIT. Never stage unencrypted files.
        {
            printf '%s\n' 'BEGIN;'
            age -d -i /input/identity /input/dump.age \
                | pg_restore --exit-on-error --no-owner --no-privileges --no-comments -f - || exit 1
            printf '%s\n' 'SET search_path TO pg_catalog, public;' \
                'CREATE TEMP TABLE fences (kind text, entity uuid, item uuid, marker text, instant timestamptz) ON COMMIT DROP;' \
                'COPY fences FROM STDIN WITH (FORMAT CSV);'
            age -d -i /input/identity /input/fences.age || exit 1
            printf '%s\n' '\.'
            cat /opt/ww/reconcile.sql /opt/ww/privileges.sql || exit 1
            printf '%s\n' 'COMMIT;'
        } | psql -X -q -v ON_ERROR_STOP=1 >/dev/null 2>/tmp/restore-errors \
            || fail "Restore rolled back. Verify the archive, latest fences, schema version and pending jobs."
        echo "Reconciled the isolated database. Publication remains disabled."
        ;;
    *) fail "Use dump, fences or restore." ;;
esac
