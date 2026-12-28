#!/bin/sh
set -eu
umask 077
password="$(cat /run/secrets/redis_password)"
printf '%s\n' "$password" | grep -Eq '^[0-9a-f]{64}$' || exit 1
if [ "${1:-}" = health ]; then
    REDISCLI_AUTH="$password" redis-cli --no-auth-warning ping | grep -q '^PONG$'
    exit
fi
printf '%s\n' "$WW_REDIS_MEMORY" | grep -Eq '^[0-9]+mb$' || exit 1
cat > /tmp/ww.conf <<EOF
bind 0.0.0.0
protected-mode yes
requirepass $password
save ""
appendonly no
maxmemory $WW_REDIS_MEMORY
maxmemory-policy noeviction
loglevel warning
slowlog-log-slower-than -1
latency-monitor-threshold 0
EOF
unset password
exec redis-server /tmp/ww.conf
