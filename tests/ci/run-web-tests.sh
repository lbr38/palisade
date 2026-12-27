#!/bin/bash
#
# Functional tests of palisade-web, run by the CI after the package installation
# rsyslog must be installed before the packages, so that their rsyslog configurations are deployed
#

set -euo pipefail

REPO_DIR="$(cd "$(dirname "$0")/../.." && pwd)"
WWW_DIR="/opt/palisade/www"
DB_FILE="/var/lib/palisade/palisade.db"
USERS_DB="/var/lib/palisade/users.db"
TEST_SOCKET="/run/palisade-test.sock"
TEST_CONF="/etc/rsyslog.d/00-palisade-test.conf"
RSYSLOG_PID_FILE="/run/palisade-test-rsyslogd.pid"
PHP_VERSION="8.5"
NGINX_PID_FILE="/run/nginx.pid"
WEB_URL="http://127.0.0.1:8080"
# New password given to the default account (admin) of the web interface, from the userspace panel
WEB_PASSWORD="palisade-ci-password"
# Session cookie of the web interface, kept between the requests
COOKIE_JAR="$(mktemp)"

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
    rm -f "$TEST_CONF" "$COOKIE_JAR"
}

# Return true if the process of the pid file is running
is_running() {
    [ -f "$1" ] && kill -0 "$(cat "$1")" 2> /dev/null
}

# Send a request to the web interface with the session cookie of the cookie jar, without following the redirections
# Print the HTTP status code on the first line, the Location header on the second line (empty if none), then the response body
# Usage: http_request <GET|POST|AJAX> <url> [key=value]...
# AJAX sends a POST request with the X-Requested-With header, as the web interface does
http_request() {
    python3 - "$COOKIE_JAR" "$@" <<'PYTHON'
import os, sys, urllib.request, urllib.error, urllib.parse, http.cookiejar
jar_file, method, url = sys.argv[1:4]
jar = http.cookiejar.LWPCookieJar(jar_file)
if os.path.getsize(jar_file) > 0:
    jar.load(ignore_discard=True)

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar), NoRedirect)
data = None
headers = {}
if method in ('POST', 'AJAX'):
    data = urllib.parse.urlencode([tuple(arg.split('=', 1)) for arg in sys.argv[4:]]).encode()
if method == 'AJAX':
    headers['X-Requested-With'] = 'XMLHttpRequest'
try:
    response = opener.open(urllib.request.Request(url, data=data, headers=headers), timeout=30)
    code = response.status
except urllib.error.HTTPError as e:
    response = e
    code = e.code
jar.save(ignore_discard=True)
print(code)
print(response.headers.get('Location', ''))
print(response.read().decode('utf-8', 'replace'))
PYTHON
}

# Print the anti-CSRF token of the forms of a page or a panel returned by http_request (the quotes of a panel are escaped, it is encoded in JSON)
get_token() {
    sed -n 's/.*name=\\\?"token\\\?" value=\\\?"\([0-9a-f]*\).*/\1/p' | head -n 1
}

# Log out of the web interface, with the anti-CSRF token of the logout form of the userspace panel
logout() {
    local response token
    response="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=general action=get-panel name=general/userspace)" || fail "unable to query the get-panel action"
    token="$(get_token <<< "$response")"
    [ -n "$token" ] || { echo "$response"; fail "the logout form of the userspace panel has no anti-CSRF token"; }
    response="$(http_request POST "$WEB_URL/logout" "token=$token")" || fail "unable to send the logout form"
    [ "$(sed -n 2p <<< "$response")" == "/login" ] || fail "unable to log out"
}

# Number of test messages stored in the database (the database is opened read-only, so that it is never created by this test)
db_count() {
    python3 - "$DB_FILE" 2> /dev/null <<'PYTHON' || echo 0
import sqlite3, sys
con = sqlite3.connect('file:' + sys.argv[1] + '?mode=ro', uri=True)
print(con.execute("SELECT COUNT(*) FROM nftables_drop WHERE Source_ip LIKE '203.0.113.%' AND Dest_port = '22'").fetchone()[0])
PYTHON
}

# Number of indexes of the table of the dropped packets
db_indexes() {
    python3 - "$DB_FILE" 2> /dev/null <<'PYTHON' || echo 0
import sqlite3, sys
con = sqlite3.connect('file:' + sys.argv[1] + '?mode=ro', uri=True)
print(con.execute("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND tbl_name = 'nftables_drop'").fetchone()[0])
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
# Messages in the format logged by nftables, the database script writes them after 5 seconds at most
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

for _ in $(seq 1 20); do
    INDEXES="$(db_indexes)"
    [ "$INDEXES" -eq 5 ] && break
    sleep 0.5
done
[ "$INDEXES" -eq 5 ] || fail "expected 5 indexes in the database, found $INDEXES"
echo "OK: indexes created in the database"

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

echo "Log in to the web interface"
# A visitor that is not logged in is redirected to the login page, its ajax requests are refused
RESPONSE="$(http_request GET "$WEB_URL/")" || fail "unable to query $WEB_URL/"
[ "$(sed -n 1p <<< "$RESPONSE")" == "302" ] && [ "$(sed -n 2p <<< "$RESPONSE")" == "/login" ] || { head -n 20 <<< "$RESPONSE" || true; tail -n 20 /var/log/nginx/palisade-web_error.log || true; fail "a visitor that is not logged in must be redirected to the login page"; }
RESPONSE="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=general action=locate-ips "ips[]=192.168.1.1")" || fail "unable to query the ajax controller"
[ "$(head -n 1 <<< "$RESPONSE")" == "401" ] || { echo "$RESPONSE"; fail "the ajax requests must be refused when not logged in"; }
echo "OK: the pages and the ajax requests require to be logged in"

RESPONSE="$(http_request GET "$WEB_URL/login")" || fail "unable to query $WEB_URL/login"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || fail "expected HTTP 200 from $WEB_URL/login"
TOKEN="$(get_token <<< "$RESPONSE")"
[ -n "$TOKEN" ] || fail "the login form has no anti-CSRF token"
RESPONSE="$(http_request POST "$WEB_URL/login" username=admin password=palisade)" || fail "unable to send the login form"
grep -q 'The login form has expired' <<< "$RESPONSE" || fail "a login form without the anti-CSRF token must be refused"
RESPONSE="$(http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin password=bad-password)" || fail "unable to send the login form"
grep -q 'Invalid login and/or password' <<< "$RESPONSE" || fail "a bad password must be refused"
echo "OK: the login form checks the anti-CSRF token and the password"

# Default account: admin / palisade
RESPONSE="$(http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin password=palisade)" || fail "unable to send the login form"
[ "$(sed -n 1p <<< "$RESPONSE")" == "302" ] && [ "$(sed -n 2p <<< "$RESPONSE")" == "/" ] || { grep -A 2 'login-error' <<< "$RESPONSE" || true; fail "unable to log in with the default account"; }
[ "$(stat -c %a "$USERS_DB")" == "660" ] || fail "$USERS_DB permissions are $(stat -c %a "$USERS_DB"), expected 660"
echo "OK: logged in with the default account (users database permissions: 660)"

echo "Query the web interface"
RESPONSE="$(http_request GET "$WEB_URL/")" || fail "unable to query $WEB_URL/"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || { head -n 20 <<< "$RESPONSE" || true; tail -n 20 /var/log/nginx/palisade-web_error.log || true; fail "expected HTTP 200 from $WEB_URL/"; }
grep -q 'Error while trying to open database' <<< "$RESPONSE" && fail "the web interface cannot open the database"
grep -q '203\.0\.113\.6' <<< "$RESPONSE" || fail "the dropped packets are not displayed by the web interface"
echo "OK: the web interface displays the dropped packets"

RESPONSE="$(http_request GET "$WEB_URL/resources/styles/palisade.css")" || fail "unable to query $WEB_URL/resources/styles/palisade.css"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || fail "expected HTTP 200 from $WEB_URL/resources/styles/palisade.css"
echo "OK: the static files are served"

# The location of the IP addresses is requested by PHP: the IP address is checked before any request to ip-api.com (no network access needed)
grep -qF 'ip-api.com' "$NGINX_VHOST" && fail "the nginx vhost must not use ip-api.com (nginx fails to start if it cannot be resolved)"
RESPONSE="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=general action=locate-ips "ips[]=192.168.1.1" "ips[]=not-an-ip")" || fail "unable to query the locate-ips action"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || { echo "$RESPONSE"; fail "expected HTTP 200 from the locate-ips action"; }
grep -qF '"192.168.1.1":{"status":"fail","message":"Private or reserved IP address"}' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "the locate-ips action must reject private IP addresses"; }
grep -qF '"not-an-ip":{"status":"fail","message":"Invalid IP address"}' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "the locate-ips action must reject invalid IP addresses"; }
echo "OK: the locate-ips action checks the IP addresses"

echo "Change the password from the userspace panel"
RESPONSE="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=general action=get-panel name=general/userspace)" || fail "unable to query the get-panel action"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] && grep -q 'user-change-password' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "unable to load the userspace panel"; }
RESPONSE="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=user action=change-password currentPassword=bad-password "newPassword=$WEB_PASSWORD" "newPasswordConfirm=$WEB_PASSWORD")" || fail "unable to query the change-password action"
[ "$(head -n 1 <<< "$RESPONSE")" == "400" ] && grep -q 'Current password is invalid' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "the current password must be checked"; }
RESPONSE="$(http_request AJAX "$WEB_URL/ajax/controller.php" controller=user action=change-password currentPassword=palisade "newPassword=$WEB_PASSWORD" "newPasswordConfirm=$WEB_PASSWORD")" || fail "unable to query the change-password action"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] && grep -q 'New password saved' <<< "$RESPONSE" || { echo "$RESPONSE"; fail "unable to change the password"; }
RESPONSE="$(http_request GET "$WEB_URL/")" || fail "unable to query $WEB_URL/"
[ "$(head -n 1 <<< "$RESPONSE")" == "200" ] || fail "the session must be kept after the password change"
echo "OK: the password has been changed, the session is kept"

echo "Log out of the web interface"
logout
RESPONSE="$(http_request GET "$WEB_URL/")" || fail "unable to query $WEB_URL/"
[ "$(sed -n 2p <<< "$RESPONSE")" == "/login" ] || fail "the session must be destroyed after the logout"
echo "OK: the logout destroys the session"

echo "Log in with the new password"
RESPONSE="$(http_request GET "$WEB_URL/login")" || fail "unable to query $WEB_URL/login"
TOKEN="$(get_token <<< "$RESPONSE")"
RESPONSE="$(http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin password=palisade)" || fail "unable to send the login form"
grep -q 'Invalid login and/or password' <<< "$RESPONSE" || fail "the previous password must be refused"
RESPONSE="$(http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin "password=$WEB_PASSWORD")" || fail "unable to send the login form"
[ "$(sed -n 1p <<< "$RESPONSE")" == "302" ] && [ "$(sed -n 2p <<< "$RESPONSE")" == "/" ] || { grep -A 2 'login-error' <<< "$RESPONSE" || true; fail "unable to log in with the new password"; }
logout
echo "OK: only the new password is accepted"

# Run last: the account is then blocked for this IP address during 15 minutes
echo "Check the brute force protection"
RESPONSE="$(http_request GET "$WEB_URL/login")" || fail "unable to query $WEB_URL/login"
TOKEN="$(get_token <<< "$RESPONSE")"
for i in $(seq 1 10); do
    http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin "password=bad-password-$i" > /dev/null || fail "unable to send the login form"
done
RESPONSE="$(http_request POST "$WEB_URL/login" "token=$TOKEN" username=admin "password=$WEB_PASSWORD")" || fail "unable to send the login form"
grep -q 'Too many failed login attempts' <<< "$RESPONSE" || fail "the login must be refused after 10 failed attempts, even with the right password"
echo "OK: the login is refused after too many failed attempts"

echo
echo "All tests passed"
