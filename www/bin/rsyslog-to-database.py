#!/usr/bin/python3
# coding: utf-8

import os
import queue
import re
import signal
import sqlite3
import sys
import threading
import time
from datetime import datetime, timedelta
from pathlib import Path
import dateutil.parser
import yaml

# Application paths (this script is run directly by rsyslog and cannot import src/constants.py)
APP_DIR = '/opt/palisade'
DATA_DIR = '/var/lib/palisade'
DB_FILE = DATA_DIR + '/palisade.db'
CLEANUP_FILE = DATA_DIR + '/.palisade.db.cleanup'
CONFIG_FILE = APP_DIR + '/config.yml'

#
# Packets are written to the database by batches, to limit the number of disk writes and syncs
# (on a hard drive, they slow down all the other accesses to the disk, including the web interface)
#
BATCH_SIZE = 500 # Maximum number of packets in a batch
BATCH_DELAY = 5 # Maximum time (in seconds) a packet waits for its batch to be full
QUEUE_SIZE = 20000 # Maximum number of packets kept in memory while the database is busy, the next ones are not stored
PURGE_SIZE = 5000 # Maximum number of old packets deleted at once
STOP_DELAY = 2 # Maximum time (in seconds) to wait for the last messages once asked to stop

#
# Indexes of the nftables_drop table
# They contain all the columns needed by the queries of the web interface, otherwise each packet must also be read from the table (one
# random disk access per packet). The index on Source_ip is used to get the last packets of an IP address, sorted by Id
#
INDEXES = {
    'nftables_drop_source_ip_index': 'Source_ip',
    'nftables_drop_ip_port_protocol_index': 'Source_ip, Dest_port, Protocol',
    'nftables_drop_port_protocol_ip_index': 'Dest_port, Protocol, Source_ip',
    'nftables_drop_date_ip_index': 'Date, Source_ip',
    'nftables_drop_date_port_protocol_index': 'Date, Dest_port, Protocol'
}

# Indexes created by the previous versions, unused or replaced by the ones above
OBSOLETE_INDEXES = [
    'nftables_drop_index',
    'nftables_drop_date_index',
    'nftables_drop_dest_port_index',
    'nftables_drop_dest_port_protocol_index',
    'nftables_drop_date_port_index'
]

# SQLite temporary files: rsyslog may only be allowed to write in the database directory (AppArmor)
os.environ.setdefault('SQLITE_TMPDIR', DATA_DIR)

# Packets waiting to be written, None once there is nothing more to read
packets = queue.Queue(maxsize=QUEUE_SIZE)

# Function to parse a single message
def parse_message(message: str):
    date = None
    time = None
    timestamp = None
    interface_inbound = None
    interface_outbound = None
    mac = None
    source_ip = None
    dest_ip = None
    source_port = None
    dest_port = None
    protocol = None

    # Ignore logs with no source port or destination port
    if 'SPT=' not in message or 'DPT=' not in message:
        return None

    #
    # The first field is an RFC3339 timestamp (e.g. 2026-06-22T14:30:45+02:00)
    # which contains both the date and the time
    #
    timestamp = message.split(' ')[0]

    # Get interface inbound
    if re.search(r'IN=([a-zA-Z0-9:]+)', message):
        interface_inbound = re.search(r'IN=([a-zA-Z0-9:]+)', message).group(1)

    # Get interface outbound
    if re.search(r'OUT=([a-zA-Z0-9:]+)', message):
        interface_outbound = re.search(r'OUT=([a-zA-Z0-9:]+)', message).group(1)

    # Get mac address
    if re.search(r'MAC=([a-zA-Z0-9:]+)', message):
        mac = re.search(r'MAC=([a-zA-Z0-9:]+)', message).group(1)

    # Get source IP (matches both IPv4 and IPv6 addresses)
    if re.search(r'SRC=([0-9a-fA-F:.]+)', message):
        source_ip = re.search(r'SRC=([0-9a-fA-F:.]+)', message).group(1)

    # Get destination ip (matches both IPv4 and IPv6 addresses)
    if re.search(r'DST=([0-9a-fA-F:.]+)', message):
        dest_ip = re.search(r'DST=([0-9a-fA-F:.]+)', message).group(1)

    # Get source port
    if re.search(r'SPT=(\d+)', message):
        source_port = re.search(r'SPT=(\d+)', message).group(1)

    # Get destination port
    if re.search(r'DPT=(\d+)', message):
        dest_port = re.search(r'DPT=(\d+)', message).group(1)

    # Get protocol (e.g. TCP, UDP, ICMP, ICMPv6)
    if re.search(r'PROTO=([a-zA-Z0-9]+)', message):
        protocol = re.search(r'PROTO=([a-zA-Z0-9]+)', message).group(1)

    # Convert the RFC3339 timestamp to date (Y-m-d) and time (H:M:S)
    try:
        parsed_timestamp = dateutil.parser.parse(timestamp)
        date = parsed_timestamp.strftime('%Y-%m-%d')
        time = parsed_timestamp.strftime('%H:%M:%S')
    except Exception:
        return None

    # Quit if some values are not set
    if not date or not time or not source_ip or not dest_ip or not source_port or not dest_port:
        return None

    return (date, time, interface_inbound, interface_outbound, mac, source_ip, dest_ip, source_port, dest_port, protocol)

# Return the number of days to keep the logs, from the configuration file (default to 30 days if it is not available or reading fails)
def get_retention_days():
    try:
        with open(CONFIG_FILE, 'r') as f:
            return int(yaml.safe_load(f)['log_retention_days'])
    except Exception:
        return 30

#
# Write the packets to the database, in its own thread: rsyslog messages are still read while the database is busy (slow disk, indexes
# creation, purge...), otherwise rsyslog would have to wait and could discard messages
#
class DatabaseWriter(threading.Thread):
    def __init__(self):
        super().__init__()
        self.con = None
        self.inode = None
        self.batch = []
        self.stopping = False
        self.indexes_checked = False
        self.last_purge = None

    def run(self):
        while not self.stopping:
            self.collect()

            try:
                self.connect()
                self.write()
                self.update_indexes()
                self.purge()
            except Exception as e:
                # The batch is kept (unless it has been written), it is written again with the next one
                print('Error: ' + str(e))
                self.close()

                if not self.stopping:
                    time.sleep(1)

        self.close()

    # Fill the batch with the waiting packets, until it is full or its first packet has waited long enough
    # With wait=False, only take the packets already waiting
    def collect(self, wait: bool = True):
        deadline = time.monotonic() + BATCH_DELAY if self.batch else None

        while len(self.batch) < BATCH_SIZE and not self.stopping:
            try:
                if not wait:
                    packet = packets.get_nowait()
                elif deadline is None:
                    packet = packets.get()
                else:
                    packet = packets.get(timeout=max(0, deadline - time.monotonic()))
            except queue.Empty:
                return

            if packet is None:
                self.stopping = True
                return

            self.batch.append(packet)

            if deadline is None:
                deadline = time.monotonic() + BATCH_DELAY

    # Open the database, it is kept open between the batches
    def connect(self):
        # Open it again if its file has been deleted or replaced
        if self.con is not None:
            if Path(DB_FILE).exists() and Path(DB_FILE).stat().st_ino == self.inode:
                return
            self.close()

        #
        # Create database directory if it does not exist
        #
        Path(DATA_DIR).mkdir(parents=True, exist_ok=True, mode=0o755)

        #
        # Create database file if it does not exist, writable by the group of DATA_DIR which is shared with the web interface
        # (SQLite creates it with 0644 permissions, and gives the database permissions to the -wal and -shm files, which the web interface must write)
        #
        if not Path(DB_FILE).exists():
            Path(DB_FILE).touch()
            Path(DB_FILE).chmod(0o664)

        # Check the indexes again only if this is another file, not when opening the same database again after an error
        if Path(DB_FILE).stat().st_ino != self.inode:
            self.inode = Path(DB_FILE).stat().st_ino
            self.indexes_checked = False

        self.con = sqlite3.connect(DB_FILE, timeout=30)

        #
        # Set journal mode to WAL
        # This is needed to avoid database locked errors
        #
        self.con.execute("PRAGMA journal_mode=WAL")

        #
        # In WAL mode, the disk is then only synced by the checkpoints and not by each transaction: the database cannot be corrupted by a
        # power loss, only the last packets could be lost (they are also logged in /var/log/nftables.log)
        #
        self.con.execute("PRAGMA synchronous=NORMAL")

        # Large enough (8 MB) to contain the index pages modified by a batch, otherwise some of them are written several times
        self.con.execute("PRAGMA cache_size=-8000")

        # Do not keep a large -wal file on the disk (e.g. after a VACUUM), as it is not deleted while the database is open
        self.con.execute("PRAGMA journal_size_limit=16777216")

        # Only read a sample of the indexes on ANALYZE
        self.con.execute("PRAGMA analysis_limit=1000")

        #
        # Create nftables_drop table if it does not exist
        #
        self.con.execute("CREATE TABLE IF NOT EXISTS nftables_drop ( \
            Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, \
            Date DATE NOT NULL, \
            Time TIME NOT NULL, \
            Interface_inbound VARCHAR(255), \
            Interface_outbound VARCHAR(255), \
            Mac VARCHAR(255), \
            Source_ip VARCHAR(45), \
            Dest_ip VARCHAR(45), \
            Source_port CHAR(5), \
            Dest_port CHAR(5), \
            Protocol VARCHAR(10))")

    def close(self):
        if self.con is not None:
            self.con.close()
            self.con = None

    # Write the batch to the database
    def write(self):
        if not self.batch:
            return

        with self.con:
            self.con.executemany("INSERT INTO nftables_drop (Date, Time, Interface_inbound, Interface_outbound, Mac, Source_ip, Dest_ip, Source_port, Dest_port, Protocol) \
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", self.batch)

        self.batch.clear()

    # Write the packets received during a long operation
    def write_waiting(self):
        self.collect(wait=False)
        self.write()

    # Create the missing indexes and drop the obsolete ones. This can take several minutes on a large database, after an upgrade
    # It is only tried once: in case of error (e.g. disk full), the packets are still written and it is tried again when rsyslog restarts
    def update_indexes(self):
        if self.indexes_checked:
            return

        self.indexes_checked = True

        existing = [row[0] for row in self.con.execute("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'nftables_drop'")]
        missing = [name for name in INDEXES if name not in existing]
        obsolete = [name for name in OBSOLETE_INDEXES if name in existing]
        queries = ['CREATE INDEX ' + name + ' ON nftables_drop (' + INDEXES[name] + ')' for name in missing]
        queries += ['DROP INDEX ' + name for name in obsolete]

        if missing or obsolete:
            queries.append('ANALYZE')

        # Free the space used by the obsolete indexes
        if obsolete:
            queries += ['VACUUM', 'PRAGMA wal_checkpoint(TRUNCATE)']

        for query in queries:
            if self.stopping:
                return

            self.con.execute(query).fetchall()
            self.write_waiting()

    # Delete the logs older than the retention, once a day
    # The database is not vacuumed: the space of the deleted packets is reused by the next ones
    def purge(self):
        today = datetime.now().strftime('%Y-%m-%d')

        if self.stopping or self.last_purge == today:
            return

        self.last_purge = today

        # The purge may have been done before a restart of rsyslog
        if Path(CLEANUP_FILE).exists() and Path(CLEANUP_FILE).read_text().strip() == today:
            return

        date = (datetime.now() - timedelta(days=get_retention_days())).strftime('%Y-%m-%d')
        deleted = PURGE_SIZE

        while deleted == PURGE_SIZE:
            if self.stopping:
                return

            with self.con:
                deleted = self.con.execute("DELETE FROM nftables_drop WHERE Id IN (SELECT Id FROM nftables_drop WHERE Date < ? LIMIT ?)", (date, PURGE_SIZE)).rowcount

            self.write_waiting()

        # Analyze database to optimize query performance
        self.con.execute("ANALYZE")

        Path(CLEANUP_FILE).write_text(today)

# Stop reading if rsyslog does not close stdin shortly after a SIGTERM (when the service is stopped, both receive it and rsyslog may still have messages to send)
def on_sigterm(signum, frame):
    signal.alarm(STOP_DELAY)

#
# Process rsyslog messages from stdin
#
def main():
    writer = DatabaseWriter()
    writer.start()

    # default_int_handler raises KeyboardInterrupt
    signal.signal(signal.SIGALRM, signal.default_int_handler)
    signal.signal(signal.SIGTERM, on_sigterm)

    try:
        for line in sys.stdin:
            # If rsyslog sends 'EOF' message, quit
            if 'EOF' == line.rstrip():
                break

            try:
                packet = parse_message(line.rstrip())

                if packet is not None:
                    packets.put_nowait(packet)

                #
                # If line has been processed without error, acquit rsyslog message by writing 'OK' to stdout
                #
                print('OK')

            except queue.Full:
                print('Error: too many packets waiting to be written to the database')
            except Exception as e:
                print('Error: ' + str(e))

    except KeyboardInterrupt:
        pass

    # Write the last packets before exit
    finally:
        signal.signal(signal.SIGTERM, signal.SIG_IGN)
        signal.alarm(0)
        packets.put(None)
        writer.join()

if __name__ == '__main__':
    main()
