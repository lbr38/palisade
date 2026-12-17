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

fail() {
    echo "FAIL: $1" >&2
    exit 1
}

cleanup() {
    if [ -f "$RSYSLOG_PID_FILE" ]; then
        kill "$(cat "$RSYSLOG_PID_FILE")" 2> /dev/null || true
    fi
    rm -f "$TEST_CONF"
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

echo
echo "All tests passed"
