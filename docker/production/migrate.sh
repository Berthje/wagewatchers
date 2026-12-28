#!/bin/sh
set -eu
php artisan migrate --force --isolated=75 --no-interaction
exec php /opt/ww/grants.php
