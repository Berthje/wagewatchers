#!/bin/sh
set -eu
[ "$#" -eq 5 ] || {
    echo 'Usage: sh scripts/ops/restore.sh project-restore /absolute/restore.env /path/dump.age /path/fences.age /path/identity' >&2
    exit 1
}
case "$1" in *-restore) ;; *) echo 'Use a separate project ending in -restore.' >&2; exit 1 ;; esac
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
for path in "$2" "$3" "$4" "$5"; do
    case "$path" in /*) ;; *) echo 'Use absolute paths.' >&2; exit 1 ;; esac
    case "$(realpath -- "$path")/" in "$root/"*) echo 'Keep recovery inputs outside the checkout.' >&2; exit 1 ;; esac
    [ -s "$path" ] && [ -f "$path" ] || { echo 'Missing recovery input.' >&2; exit 1; }
done
# A native Windows Docker client needs a drive path here. Otherwise Git Bash
# converts the container destination as though it were a second host path.
host_path() {
    if command -v cygpath >/dev/null; then cygpath -m "$1"; else printf '%s' "$1"; fi
}
# Individual read-only files, with the permissions of the recovery operator.
exec docker compose --env-file "$2" -p "$1" -f "$root/compose.production.yaml" \
    run --no-deps -T --rm --user "$(id -u):$(id -g)" \
    -v "$(host_path "$3"):/input/dump.age:ro" -v "$(host_path "$4"):/input/fences.age:ro" \
    -v "$(host_path "$5"):/input/identity:ro" restore
