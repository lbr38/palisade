#!/bin/bash
#
# Tests of the palisade-web package removal, run by the CI after run-web-tests.sh
#

set -euo pipefail

fail() {
    echo "FAIL: $1" >&2
    exit 1
}

echo "Remove the web interface package"
if [ -f /etc/debian_version ]; then
    apt-get remove -y palisade-web
    FILES="/etc/nginx/sites-enabled/palisade-web.conf /etc/nginx/sites-available/palisade-web.conf /etc/php/8.5/fpm/pool.d/palisade-web.conf"
else
    dnf remove -y palisade-web
    FILES="/etc/nginx/conf.d/palisade-web.conf /etc/nginx/conf.d/palisade-web.conf.disabled /etc/php-fpm.d/palisade-web.conf"
fi

echo "Check the removed files"
for FILE in $FILES /etc/rsyslog.d/10-palisade-web.conf; do
    if [ -e "$FILE" ] || [ -L "$FILE" ]; then
        fail "$FILE has not been removed"
    fi
done
echo "OK: nginx vhost, PHP-FPM pool and rsyslog configuration are removed"

# nginx may have been removed with the package (dnf removes the dependencies which are no longer needed)
if command -v nginx > /dev/null; then
    nginx -t > /dev/null 2>&1 || { nginx -t || true; fail "nginx configuration is invalid after the package removal"; }
    echo "OK: nginx configuration is still valid"
fi

echo
echo "All tests passed"
