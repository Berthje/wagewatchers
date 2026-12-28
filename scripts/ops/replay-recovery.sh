#!/bin/sh
# Run only on an isolated recovery host, after verifying the origin of SHA256SUMS.
set -eu
umask 077
if [ "$#" -lt 4 ]; then
    echo 'Usage: sh scripts/ops/replay-recovery.sh project-restore /absolute/restore.env /absolute/export-dir /absolute/identity [--time UTC] [--inspect seconds]' >&2
    exit 1
fi
case "$1" in *-restore) ;; *) echo 'A separate project ending in -restore is required.' >&2; exit 1 ;; esac
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
for path in "$2" "$3" "$4"; do
    case "$path" in /*) ;; *) echo 'Use absolute paths.' >&2; exit 1 ;; esac
    case "$(realpath -- "$path")/" in "$root/"*) echo 'Keep recovery inputs outside the checkout.' >&2; exit 1 ;; esac
done
project="$1"
environment="$2"
bundle="$3/recovery.tar"
identity="$4"
shift 4
[ -s "$identity" ] && [ -f "$bundle" ] && [ ! -L "$bundle" ] || {
    echo 'Missing identity or non-regular recovery bundle.' >&2
    exit 1
}
(cd -- "$(dirname -- "$bundle")" && sha256sum recovery.tar | cmp -s - SHA256SUMS) || {
    echo 'Recovery bundle checksum mismatch.' >&2
    exit 1
}
if command -v cygpath >/dev/null; then bundle="$(cygpath -m "$bundle")"; fi
exec docker compose --env-file "$environment" -p "$project" \
    -f "$root/compose.production.yaml" -f "$root/compose.recovery.yaml" \
    run --no-deps -T --rm --name "$project-paused" \
    -v "$bundle:/input/recovery.tar:ro" pitr restore "$@" <"$identity"
