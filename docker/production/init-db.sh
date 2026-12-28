#!/bin/sh
set -eu
# First initialization only. Never put passwords in arguments or log role DDL.
case "$POSTGRES_DB" in
    ww_[a-z]*) ;;
    *) echo "Use a dedicated ww_ database" >&2; exit 1 ;;
esac
export WW_OWNER="$(cat /run/secrets/db_owner)"
export WW_RUNTIME="$(cat /run/secrets/db_runtime)"
export WW_BACKUP="$(cat /run/secrets/db_backup)"
for value in "$WW_OWNER" "$WW_RUNTIME" "$WW_BACKUP" "$(cat /run/secrets/db_admin)"; do
    printf '%s\n' "$value" | grep -Eq '^[0-9a-f]{64}$' || { echo "Invalid database credential" >&2; exit 1; }
done
if ! psql -X -q -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<'SQL' >/dev/null 2>&1
\getenv owner WW_OWNER
\getenv runtime WW_RUNTIME
\getenv backup WW_BACKUP
BEGIN;
SET LOCAL log_min_error_statement = panic;
SET LOCAL password_encryption = 'scram-sha-256';
CREATE ROLE ww_owner LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION PASSWORD :'owner';
CREATE ROLE ww_runtime LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION PASSWORD :'runtime';
CREATE ROLE ww_backup LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION PASSWORD :'backup';
ALTER ROLE ww_backup SET default_transaction_read_only = on;
REVOKE ALL ON DATABASE postgres FROM PUBLIC;
REVOKE ALL ON DATABASE template1 FROM PUBLIC;
REVOKE ALL ON DATABASE :"DBNAME" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"DBNAME" TO ww_owner, ww_runtime, ww_backup;
GRANT TEMPORARY ON DATABASE :"DBNAME" TO ww_owner;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
ALTER SCHEMA public OWNER TO ww_owner;
GRANT USAGE ON SCHEMA public TO ww_runtime, ww_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ww_owner IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO ww_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE ww_owner IN SCHEMA public
    GRANT SELECT ON TABLES TO ww_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ww_owner IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO ww_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE ww_owner IN SCHEMA public
    GRANT SELECT ON SEQUENCES TO ww_backup;
COMMIT;
SQL
then
    echo "Database role initialization failed. Discard this new, empty cluster before retrying." >&2
    exit 1
fi
