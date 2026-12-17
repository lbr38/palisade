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
     *  Return the cached location of an IP address (JSON), if it has been cached after the specified timestamp
     */
    public function get(string $ip, int $minTimestamp) : string|null
    {
        try {
            $stmt = $this->db->prepare('SELECT Data FROM ip_location WHERE Ip = :ip AND Timestamp >= :minTimestamp');
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':minTimestamp', $minTimestamp, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        if ($row === false) {
            return null;
        }

        return $row['Data'];
    }

    /**
     *  Cache the location of an IP address (JSON) and remove the expired locations
     */
    public function set(string $ip, string $data, int $minTimestamp) : void
    {
        try {
            $stmt = $this->db->prepare('INSERT OR REPLACE INTO ip_location (Ip, Data, Timestamp) VALUES (:ip, :data, :timestamp)');
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':data', $data);
            $stmt->bindValue(':timestamp', time(), SQLITE3_INTEGER);
            $stmt->execute();

            $stmt = $this->db->prepare('DELETE FROM ip_location WHERE Timestamp < :minTimestamp');
            $stmt->bindValue(':minTimestamp', $minTimestamp, SQLITE3_INTEGER);
            $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
}
