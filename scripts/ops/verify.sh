#!/bin/sh
set -eu
[ "$#" -eq 2 ] || { echo 'Usage: sh scripts/ops/verify.sh project /absolute/release.env' >&2; exit 1; }
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
project="$1"
release="$2"
stack() { docker compose --env-file "$release" -p "$project" -f "$root/compose.production.yaml" "$@"; }

expected="$(stack exec -T php cat /opt/ww/build-id)"
for service in edge ssr worker scheduler; do
    [ "$(stack exec -T "$service" cat /opt/ww/build-id)" = "$expected" ] || {
        echo 'Release assets differ between services.' >&2
        exit 1
    }
done
stack exec -T php /usr/local/bin/health.sh php
stack exec -T php php artisan inertia:check-ssr
stack exec -T php php artisan schedule:list --no-ansi
stack exec -T php php /opt/ww/probe.php
echo 'Application, release IDs, SSR and queue checks passed.'
