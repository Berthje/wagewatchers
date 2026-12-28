#!/bin/sh
set -eu
umask 077
if [ "$DB_DATABASE" = ww_restore ]; then
    case "$*" in
        php-fpm*|*queue:work*|*schedule:work*)
            echo 'The restore database must stay isolated.' >&2
            exit 1 ;;
    esac
fi
mkdir -p storage/app/private storage/logs storage/framework/cache/data \
    storage/framework/views storage/framework/sessions

# Export only for the cache build in this process. No secret is baked into a layer.
export APP_KEY="$(cat /run/secrets/app_key)"
export OWNERSHIP_KEY="$(cat /run/secrets/ownership_key)"
export OWNERSHIP_PREVIOUS_KEYS="$(cat /run/secrets/ownership_previous_keys)"
export APP_PREVIOUS_KEYS="$(php -r 'echo implode(",", json_decode(file_get_contents("/run/secrets/app_previous_keys"), true, flags: JSON_THROW_ON_ERROR));')"
if [ -f /run/secrets/triage_operators ]; then
    export WW_TRIAGE_OPERATORS="$(cat /run/secrets/triage_operators)"
fi
case "$DB_USERNAME" in
    ww_owner) DB_PASSWORD="$(cat /run/secrets/db_owner)" ;;
    ww_runtime) DB_PASSWORD="$(cat /run/secrets/db_runtime)" ;;
    *) exit 1 ;;
esac
export DB_PASSWORD
export REDIS_PASSWORD="$(cat /run/secrets/sessions_password)"
export REDIS_CACHE_PASSWORD="$(cat /run/secrets/cache_password)"
php /opt/ww/validate.php
php artisan package:discover --quiet
php artisan config:cache --quiet
php artisan route:cache --quiet
php artisan view:cache --quiet
unset APP_KEY APP_PREVIOUS_KEYS OWNERSHIP_KEY OWNERSHIP_PREVIOUS_KEYS WW_TRIAGE_OPERATORS \
    DB_PASSWORD REDIS_PASSWORD REDIS_CACHE_PASSWORD

exec "$@"
