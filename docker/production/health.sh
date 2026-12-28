#!/bin/sh
set -eu
if [ "$1" = php ]; then
    SCRIPT_FILENAME=/var/www/html/public/index.php REQUEST_METHOD=GET REQUEST_URI=/up \
        SCRIPT_NAME=/index.php SERVER_NAME=localhost SERVER_PORT=443 HTTPS=on \
        cgi-fcgi -bind -connect 127.0.0.1:9000 | awk '
            /^Status:/ && $2 != "200" { bad=1 }
            tolower($0) ~ /^content-type: text\/html/ { html=1 }
            END { exit (!html || bad) }'
else
    grep -aq "$1" /proc/1/cmdline
fi
exec php /opt/ww/ready.php
