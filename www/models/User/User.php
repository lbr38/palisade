<?php

namespace Models\User;

use SQLite3;
use Exception;

/**
 *  Users of the web interface, stored in their own database:
 *  - the web interface does not write in the database of the dropped packets (written by rsyslog)
 *  - it contains the password hashes, it must only be readable by its owner and its group
 */
class User extends \Models\Model
{
    /**
     *  Account created when there is no user (first use of the web interface), its password can be changed from the userspace panel
     */
    public const DEFAULT_USERNAME = 'admin';
    public const DEFAULT_PASSWORD = 'palisade';

    public function __construct()
    {
        /**
         *  Create the database with permissions preventing the other users of the system from reading it
         *  (SQLite gives the same permissions to its journal file)
         */
        if (!file_exists(USERS_DB) and touch(USERS_DB)) {
            chmod(USERS_DB, 0660);
        }

        $this->db = new SQLite3(USERS_DB);
        $this->db->enableExceptions(true);
        $this->db->busyTimeout(5000);

        try {
            $this->db->exec('CREATE TABLE IF NOT EXISTS users (
                Id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                Username VARCHAR(255) NOT NULL UNIQUE,
                Password VARCHAR(255) NOT NULL)');

            // Failed login attempts, counted to refuse the authentication after too many failed attempts (brute force protection)
            $this->db->exec('CREATE TABLE IF NOT EXISTS login_attempts (
                Username VARCHAR(255) NOT NULL,
                Ip VARCHAR(45) NOT NULL,
                Timestamp INTEGER NOT NULL)');

            $this->db->exec('CREATE INDEX IF NOT EXISTS login_attempts_index ON login_attempts (Username, Ip, Timestamp)');

            // Create the default account if there is no user
            if ($this->db->querySingle('SELECT COUNT(*) FROM users') == 0) {
                $stmt = $this->db->prepare('INSERT OR IGNORE INTO users (Username, Password) VALUES (:username, :password)');
                $stmt->bindValue(':username', self::DEFAULT_USERNAME);
                $stmt->bindValue(':password', password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT));
                $stmt->execute();
            }
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     *  Return the user (Id, Username, Password hash) matching the specified username, or an empty array if it does not exist
     */
    public function getByUsername(string $username): array
    {
        try {
            $stmt = $this->db->prepare('SELECT Id, Username, Password FROM users WHERE Username = :username');
            $stmt->bindValue(':username', $username);
            $result = $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        if ($row === false) {
            return [];
        }

        return $row;
    }

    /**
     *  Return the password hash of the specified user, or null if the user does not exist
     */
    public function getPassword(int $id): string|null
    {
        try {
            $stmt = $this->db->prepare('SELECT Password FROM users WHERE Id = :id');
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        if ($row === false) {
            return null;
        }

        return $row['Password'];
    }

    /**
     *  Update the password hash of the specified user
     */
    public function updatePassword(int $id, string $hash): void
    {
        try {
            $stmt = $this->db->prepare('UPDATE users SET Password = :password WHERE Id = :id');
            $stmt->bindValue(':password', $hash);
            $stmt->bindValue(':id', $id, SQLITE3_INTEGER);
            $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     *  Return the number of failed login attempts for the specified username from the specified IP address, since the specified timestamp
     */
    public function countFailedLogins(string $username, string $ip, int $minTimestamp): int
    {
        try {
            $stmt = $this->db->prepare('SELECT COUNT(*) AS Count FROM login_attempts WHERE Username = :username AND Ip = :ip AND Timestamp >= :minTimestamp');
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':minTimestamp', $minTimestamp, SQLITE3_INTEGER);
            $result = $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }

        $row = $result->fetchArray(SQLITE3_ASSOC);

        return (int) ($row['Count'] ?? 0);
    }

    /**
     *  Add a failed login attempt and remove the attempts older than the specified timestamp
     */
    public function addFailedLogin(string $username, string $ip, int $minTimestamp): void
    {
        try {
            $stmt = $this->db->prepare('INSERT INTO login_attempts (Username, Ip, Timestamp) VALUES (:username, :ip, :timestamp)');
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':ip', $ip);
            $stmt->bindValue(':timestamp', time(), SQLITE3_INTEGER);
            $stmt->execute();

            $stmt = $this->db->prepare('DELETE FROM login_attempts WHERE Timestamp < :minTimestamp');
            $stmt->bindValue(':minTimestamp', $minTimestamp, SQLITE3_INTEGER);
            $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     *  Remove the failed login attempts for the specified username from the specified IP address
     */
    public function deleteFailedLogins(string $username, string $ip): void
    {
        try {
            $stmt = $this->db->prepare('DELETE FROM login_attempts WHERE Username = :username AND Ip = :ip');
            $stmt->bindValue(':username', $username);
            $stmt->bindValue(':ip', $ip);
            $stmt->execute();
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }
}
