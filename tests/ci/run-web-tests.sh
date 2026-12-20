#!/bin/bash
#
# Functional tests of palisade-web, run by the CI after the package installation
# rsyslog must be installed before the packages, so that their rsyslog configurations are deployed
#

set -euo pipefail

REPO_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
WWW_DIR="/opt/palisade/www"
DB_FILE="/var/lib/palisade/palisade.db"
TEST_SOCKET="/run/palisade-test.sock"
TEST_CONF="/etc/rsyslog.d/00-palisade-test.conf"
RSYSLOG_PID_FILE="/run/palisade-test-rsyslogd.pid"
PHP_VERSION="8.5"
NGINX_PID_FILE="/run/nginx.pid"
WEB_URL="http://127.0.0.1:8080"

# Paths of the PHP-FPM pool and the nginx vhost deployed by the package
if [ -f /etc/debian_version ]; then
    PHP_FPM="php-fpm$PHP_VERSION"
    PHP_POOL="/etc/php/$PHP_VERSION/fpm/pool.d/palisade-web.conf"
    PHP_SOCKET="/run/php/palisade-web-php$PHP_VERSION-fpm.sock"
    PHP_FPM_PID_FILE="/run/php/php$PHP_VERSION-fpm.pid"
    NGINX_VHOST="/etc/nginx/sites-available/palisade-web.conf"
    NGINX_VHOST_LINK="/etc/nginx/sites-enabled/palisade-web.conf"
else
    PHP_FPM="php-fpm"
    PHP_POOL="/etc/php-fpm.d/palisade-web.conf"
    PHP_SOCKET="/run/php-fpm/palisade-web.sock"
    PHP_FPM_PID_FILE="/run/php-fpm/php-fpm.pid"
    NGINX_VHOST="/etc/nginx/conf.d/palisade-web.conf"
    NGINX_VHOST_LINK=""
fi

fail() {
    echo "FAIL: $1" >&2
    exit 1
}

cleanup() {
    if [ -f "$RSYSLOG_PID_FILE" ]; then
        kill "$(cat "$RSYSLOG_PID_FILE")" 2> /dev/null || true
    fi
    if [ -f "$NGINX_PID_FILE" ]; then
        nginx -s quit 2> /dev/null || true
    fi
    if [ -f "$PHP_FPM_PID_FILE" ]; then
        kill "$(cat "$PHP_FPM_PID_FILE")" 2> /dev/null || true
    fi
    rm -f "$TEST_CONF"
}

# Return true if the process of the pid file is running
is_running() {
    [ -f "$1" ] && kill -0 "$(cat "$1")" 2> /dev/null
}

# Print the HTTP status code of the URL on the first line, then the response body
http_get() {
    python3 - "$1" <<'PYTHON'
import sys, urllib.request, urllib.error
try:
    response = urllib.request.urlopen(sys.argv[1], timeout=30)
    code = response.status
except urllib.error.HTTPError as e:
    response = e
    code = e.code
print(code)
print(response.read().decode('utf-8', 'replace'))
PYTHON
}

# Send an ajax request to the web interface (POST with the X-Requested-With header) and print the HTTP code and the body
# Usage: http_post_ajax <url> <key=value>...
http_post_ajax() {
    python3 - "$@" <<'PYTHON'
import sys, urllib.request, urllib.error, urllib.parse
data = urllib.parse.urlencode([arg.split('=', 1) for arg in sys.argv[2:]]).encode()
request = urllib.request.Request(sys.argv[1], data=data, headers={'X-Requested-With': 'XMLHttpRequest'})
try:
    response = urllib.request.urlopen(request, timeout=30)
    code = response.status
except urllib.error.HTTPError as e:
    response = e
    code = e.code
print(code)
print(response.read().decode('utf-8', 'replace'))
PYTHON
}

# Number of test messages stored in the database (the database is opened read-only, so that it is never created by this test)
db_count() {
    python3 - "$DB_FILE" 2> /dev/null <<'PYTHON' || echo 0
import sqlite3, sys
con = sqlite3.connect('file:' + sys.argv[1] + '?mode=ro', uri=True)
print(con.execute("SELECT COUNT(*) FROM nftables_drop WHERE Source_ip LIKE '203.0.113.%' AND Dest_port = '22'").fetchone()[0])
PYTHON
}

trap cleanup EXIT

echo "Check the installed files"
[ -f "$WWW_DIR/public/index.php" ] || fail "web interface files are not installed in $WWW_DIR"
[ "$(cat "$WWW_DIR/version")" == "$(cat "$REPO_DIR/www/version")" ] || fail "installed version differs from www/version"
[ -x "$WWW_DIR/bin/rsyslog-to-database.py" ] || fail "rsyslog-to-database.py is not executable"
[ -f /etc/rsyslog.d/10-palisade-web.conf ] || fail "rsyslog configuration of palisade-web is not deployed"
[ -f /etc/rsyslog.d/20-palisade.conf ] || fail "rsyslog configuration of palisade is not deployed"
echo "OK: web interface files and rsyslog configurations are installed"

echo "Check the nginx vhost and the PHP-FPM pool"
PHP_FPM_VERSION="$("$PHP_FPM" -v)" || fail "unable to get the PHP-FPM version"
grep -q "^PHP $PHP_VERSION\." <<< "$PHP_FPM_VERSION" || fail "PHP-FPM version is not $PHP_VERSION: $(head -n 1 <<< "$PHP_FPM_VERSION")"
[ -f "$NGINX_VHOST" ] || fail "nginx vhost is not deployed in $NGINX_VHOST"
if [ -n "$NGINX_VHOST_LINK" ]; then
    [ -L "$NGINX_VHOST_LINK" ] || fail "nginx vhost is not enabled ($NGINX_VHOST_LINK link is missing)"
fi
[ -f "$PHP_POOL" ] || fail "PHP-FPM pool is not deployed in $PHP_POOL"
grep -q '__[A-Z_]*__' "$NGINX_VHOST" "$PHP_POOL" && fail "some values of the nginx vhost or the PHP-FPM pool are not set"
nginx -t > /dev/null 2>&1 || { nginx -t || true; fail "nginx configuration is invalid"; }
"$PHP_FPM" -t > /dev/null 2>&1 || { "$PHP_FPM" -t || true; fail "PHP-FPM configuration is invalid"; }
[ "$(stat -c %a /var/lib/palisade)" == "2775" ] || fail "/var/lib/palisade permissions are $(stat -c %a /var/lib/palisade), expected 2775"
[ "$(stat -c %a "$DB_FILE")" == "664" ] || fail "$DB_FILE permissions are $(stat -c %a "$DB_FILE"), expected 664"
echo "OK: nginx vhost and PHP-FPM pool are deployed (pool group: $(sed -n 's/^group = //p' "$PHP_POOL"))"

echo "Start rsyslog"
# Dedicated input socket for the test messages (the system socket may be disabled, e.g. when the messages are read from journald)
echo "input(type=\"imuxsock\" Socket=\"$TEST_SOCKET\" CreatePath=\"on\")" > "$TEST_CONF"
rsyslogd -N1 > /dev/null 2>&1 || { rsyslogd -N1 || true; fail "rsyslog configuration is invalid"; }
rsyslogd -i "$RSYSLOG_PID_FILE"

for _ in $(seq 1 20); do
    [ -S "$TEST_SOCKET" ] && break
    sleep 0.5
done
[ -S "$TEST_SOCKET" ] || fail "rsyslog did not create $TEST_SOCKET"
echo "OK: rsyslog started (as user $(stat -c %U /proc/"$(cat "$RSYSLOG_PID_FILE")"))"

echo "Log dropped packets through rsyslog"
# Messages in the format logged by nftables, the database script writes them by batches of 5
for i in 1 2 3 4 5; do
    logger -u "$TEST_SOCKET" "[nftables-drop] IPv4 inbound denied: IN=eth0 OUT= MAC=00:11:22:33:44:55:66:77:88:99:aa:bb:08:00 SRC=203.0.113.6$i DST=192.0.2.10 LEN=60 TOS=0x00 PREC=0x00 TTL=64 ID=1 DF PROTO=TCP SPT=4000$i DPT=22 WINDOW=64240 RES=0x00 SYN URGP=0"
done

COUNT=0
for _ in $(seq 1 30); do
    COUNT="$(db_count)"
    [ "$COUNT" -ge 5 ] && break
    sleep 0.5
done
[ "$COUNT" -eq 5 ] || { ls -la /var/lib/palisade 2>&1 || true; fail "expected 5 dropped packets in the database, found $COUNT"; }
echo "OK: dropped packets stored in the database (owned by $(stat -c %U "$DB_FILE"))"

LOG_COUNT="$(grep -c 'SRC=203\.0\.113\.' /var/log/nftables.log || true)"
[ "$LOG_COUNT" -eq 5 ] || fail "expected 5 dropped packets in /var/log/nftables.log, found $LOG_COUNT"
echo "OK: dropped packets logged in /var/log/nftables.log"

# The messages must not be logged a second time by the default rules of the distribution
for FILE in /var/log/syslog /var/log/messages; do
    if [ -f "$FILE" ] && grep -q 'SRC=203\.0\.113\.' "$FILE"; then
        fail "dropped packets are also logged in $FILE"
    fi
done
echo "OK: dropped packets are not logged in the default log files"

echo "Start PHP-FPM and nginx"
# The services are not started by the packages installation in a container, reload them if they are running anyway
mkdir -p "$(dirname "$PHP_SOCKET")"
if is_running "$PHP_FPM_PID_FILE"; then
    kill -USR2 "$(cat "$PHP_FPM_PID_FILE")"
else
    "$PHP_FPM" --daemonize
fi
if is_running "$NGINX_PID_FILE"; then
    nginx -s reload
else
    nginx
fi

for _ in $(seq 1 20); do
    [ -S "$PHP_SOCKET" ] && break
    sleep 0.5
done
[ -S "$PHP_SOCKET" ] || fail "PHP-FPM did not create $PHP_SOCKET"
echo "OK: PHP-FPM and nginx started"

echo "Query the web interface"
RESPONSE="$(http_get "$WEB_URL/")" || fail "unable to query $WEB_URL/"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || { head -n 20 <<< "$RESPONSE" || true; tail -n 20 /var/log/nginx/palisade-web_error.log || true; fail "expected HTTP 200 from $WEB_URL/"; }
grep -q 'Error while trying to open database' <<< "$RESPONSE" && fail "the web interface cannot open the database"
grep -q '203\.0\.113\.6' <<< "$RESPONSE" || fail "the dropped packets are not displayed by the web interface"
echo "OK: the web interface displays the dropped packets"

RESPONSE="$(http_get "$WEB_URL/resources/styles/palisade.css")" || fail "unable to query $WEB_URL/resources/styles/palisade.css"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || fail "expected HTTP 200 from $WEB_URL/resources/styles/palisade.css"
echo "OK: the static files are served"

# The location of the IP addresses is requested by PHP: the IP address is checked before any request to ip-api.com (no network access needed)
grep -qF 'ip-api.com' "$NGINX_VHOST" && fail "the nginx vhost must not use ip-api.com (nginx fails to start if it cannot be resolved)"
RESPONSE="$(http_post_ajax "$WEB_URL/ajax/controller.php" controller=general action=locate-ip ip=192.168.1.1)" || fail "unable to query the locate-ip action"
[ "$(head -n 1 <<< "$RESPONSE")" == "400" ] && grep -q 'Private or reserved IP address' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "the locate-ip action must reject private IP addresses"; }
RESPONSE="$(http_post_ajax "$WEB_URL/ajax/controller.php" controller=general action=locate-ip ip=not-an-ip)" || fail "unable to query the locate-ip action"
[ "$(head -n 1 <<< "$RESPONSE")" == "400" ] && grep -q 'Invalid IP address' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "the locate-ip action must reject invalid IP addresses"; }
echo "OK: the locate-ip action checks the IP addresses"

echo
echo "All tests passed"
