#!/bin/sh
set -eu
umask 077
[ "$#" -eq 3 ] || {
    echo 'Usage: sh scripts/ops/backup.sh project /absolute/release.env /absolute/new-backup-directory' >&2
    exit 1
}
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
for path in "$2" "$3"; do
    case "$path" in /*) ;; *) echo 'Use absolute paths.' >&2; exit 1 ;; esac
    case "$(realpath -m -- "$path")/" in "$root/"*) echo 'Keep operational files outside the checkout.' >&2; exit 1 ;; esac
done
mkdir -m 0700 -- "$3"
for part in dump fences; do
    docker compose --env-file "$2" -p "$1" -f "$root/compose.production.yaml" \
        run --no-deps -T --rm backup "$part" >"$3/$part.age.partial"
    test -s "$3/$part.age.partial"
    mv -- "$3/$part.age.partial" "$3/$part.age"
done
(cd -- "$3" && sha256sum dump.age fences.age > SHA256SUMS)
echo 'Encrypted backup complete. Verify and sign the checksum manifest separately.'
