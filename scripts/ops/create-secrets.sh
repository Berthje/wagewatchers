#!/bin/sh
# Linux operator tool. Generate once, outside the project. Never overwrite an existing set.
set -eu
umask 077
[ "$#" -eq 1 ] && command -v openssl >/dev/null || {
    echo 'Usage: sh scripts/ops/create-secrets.sh /absolute/private/directory (needs openssl)' >&2
    exit 1
}
root="$(CDPATH='' cd -- "$(dirname -- "$0")/../.." && pwd -P)"
case "$1" in /*) ;; *) echo 'Use an absolute path.' >&2; exit 1 ;; esac
directory="$(realpath -m -- "$1")"
case "$directory/" in "$root/"*) echo 'Keep secrets outside the checkout.' >&2; exit 1 ;; esac
mkdir -m 0700 -- "$directory"
for name in app_key ownership_key; do
    key="$(openssl rand -base64 32)"
    printf 'base64:%s\n' "$key" >"$directory/$name"
done
for name in db_admin db_owner db_runtime db_backup sessions_password cache_password; do
    openssl rand -hex 32 >"$directory/$name"
done
printf '[]\n' >"$directory/app_previous_keys"
printf '{}\n' >"$directory/ownership_previous_keys"
printf '{}\n' >"$directory/triage_operators"
# A private 0700 parent protects individual read-only mounts for different non-root UIDs.
chmod 0444 "$directory"/*
echo 'Generated a private secret set. Back up the independent application keys securely.'
