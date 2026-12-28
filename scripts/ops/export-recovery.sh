#!/bin/sh
# Export an operator-selected physical base and a contiguous, encrypted WAL chain.
set -euC
umask 077
if [ "$#" -lt 4 ] || [ "$#" -gt 5 ]; then
    echo 'Usage: sh scripts/ops/export-recovery.sh project /absolute/release.env label /absolute/new-directory [point]' >&2
    exit 1
fi
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
for path in "$2" "$4"; do
    case "$path" in /*) ;; *) echo 'Use absolute paths.' >&2; exit 1 ;; esac
    case "$(realpath -m -- "$path")/" in "$root/"*) echo 'Keep recovery exports outside the checkout.' >&2; exit 1 ;; esac
done
mkdir -m 0700 -- "$4"
project="$1"
environment="$2"
out="$4"
if [ "$#" -eq 5 ]; then set -- "$3" "$5"; else set -- "$3"; fi
docker compose --env-file "$environment" -p "$project" \
    -f "$root/compose.production.yaml" -f "$root/compose.recovery.yaml" \
    exec -T postgres ww-recovery export "$@" >"$out/recovery.tar.partial"
test -s "$out/recovery.tar.partial"
mv -- "$out/recovery.tar.partial" "$out/recovery.tar"
(cd -- "$out" && sha256sum recovery.tar > SHA256SUMS)
echo 'Encrypted export complete. Authenticate the checksum independently before transfer and recovery.'
