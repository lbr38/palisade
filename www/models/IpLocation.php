<?php

namespace Models;

use SQLite3;
use Exception;

/**
 *  Cache of the IP addresses locations, stored in its own database so that the web interface
 *  does not write in the database of the dropped packets (written by rsyslog)
 */
class IpLocation extends Model
{
    public function __construct()
    {
        $this->db = new SQLite3(IP_LOCATION_DB);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(5000);
        $this->db->exec('CREATE TABLE IF NOT EXISTS ip_location (Ip TEXT PRIMARY KEY, Data TEXT NOT NULL, Timestamp INTEGER NOT NULL)');
    }

    /**
     *  Return the cached locations (JSON) of the specified IP addresses, indexed by IP address, if they have been cached after the specified timestamp
     */
    public function get(array $ips, int $minTimestamp) : array
    {
        $data = [];

        if (empty($ips)) {
            return $data;
        }

        try {
            $stmt = $this->db->prepare('SELECT Ip, Data FROM ip_location WHERE Timestamp >= ? AND Ip IN (' . implode(', ', array_fill(0, count($ips), '?')) . ')');
            $stmt->bindValue(1, $minTimestamp, SQLITE3_INTEGER);

            foreach (array_values($ips) as $i => $ip) {
                $stmt->bindValue($i + 2, $ip, SQLITE3_TEXT);
            }

            $result = $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $data[$row['Ip']] = $row['Data'];
        }

        return $data;
    }

    /**
     *  Cache the specified locations (JSON, indexed by IP address) and remove the expired locations
     *  This is done in a single transaction, as each transaction must be synced to the disk
     */
    public function set(array $locations, int $minTimestamp) : void
    {
        try {
            $this->db->exec('BEGIN IMMEDIATE');

            $stmt = $this->db->prepare('INSERT OR REPLACE INTO ip_location (Ip, Data, Timestamp) VALUES (:ip, :data, :timestamp)');

            foreach ($locations as $ip => $data) {
                $stmt->bindValue(':ip', $ip, SQLITE3_TEXT);
                $stmt->bindValue(':data', $data, SQLITE3_TEXT);
                $stmt->bindValue(':timestamp', time(), SQLITE3_INTEGER);
                $stmt->execute();
                $stmt->reset();
            }

            $stmt = $this->db->prepare('DELETE FROM ip_location WHERE Timestamp < :minTimestamp');
            $stmt->bindValue(':minTimestamp', $minTimestamp, SQLITE3_INTEGER);
            $stmt->execute();

            $this->db->exec('COMMIT');
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
}
