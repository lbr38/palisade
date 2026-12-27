<?php

namespace Controllers;

use Controllers\User\User;

class Session
{
    /**
     *  Name of the session cookie
     *  The cookies do not depend on the port: a dedicated name prevents a conflict with the session of another web application
     *  of the same server (e.g. another PHP application using the default 'PHPSESSID' name)
     */
    private const NAME = 'palisade';

    /**
     *  Start the session (if not already active) with secure options
     */
    public static function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start([
                'name'            => self::NAME,
                'cookie_secure'   => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on'),
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
                // Reject uninitialized session Ids (prevents session fixation with an Id chosen by an attacker)
                'use_strict_mode' => true,
            ]);
        }

        /**
         *  Anti-CSRF token of the session, generated once: it is sent with the login and logout forms
         *  (the other requests, including the password change, are sent in ajax, with a header that another site can not add)
         */
        if (empty($_SESSION['token'])) {
            $_SESSION['token'] = bin2hex(random_bytes(32));
        }
    }

    /**
     *  Start and check the actual session, return true if the user is logged in
     *  The session of a visitor that is not logged in is kept: it contains the token of the login form
     *  An expired session, or the session of a user that no longer exists or whose password has changed, is destroyed
     */
    public static function load(): bool
    {
        self::start();

        if (empty($_SESSION['id']) or empty($_SESSION['username'])) {
            session_write_close();
            return false;
        }

        /**
         *  The session has reached its timeout
         */
        if (isset($_SESSION['start_time']) and (time() - $_SESSION['start_time'] > SESSION_TIMEOUT)) {
            self::destroy();
            return false;
        }

        /**
         *  The user has been deleted, or its password has been changed (e.g. from another session) since the login
         */
        if (!self::userValid()) {
            self::destroy();
            return false;
        }

        /**
         *  Define the new session start time (renew the current session)
         */
        $_SESSION['start_time'] = time();

        /**
         *  Release the session file lock immediately
         *  Otherwise PHP keeps an exclusive lock on the session file for the whole request duration, which serializes all the concurrent
         *  requests of the same user (e.g. the charts loaded in ajax)
         *  Any code that needs to persist new session variables must use Session::set()
         */
        session_write_close();

        return true;
    }

    /**
     *  Update session variables (a null value removes the variable)
     *  The session is closed right after being loaded, so it must be reopened to persist any change
     */
    public static function set(array $variables): void
    {
        self::start();

        foreach ($variables as $name => $value) {
            if ($value === null) {
                unset($_SESSION[$name]);
                continue;
            }

            $_SESSION[$name] = $value;
        }

        session_write_close();
    }

    /**
     *  Generate a new session Id and delete the old session, to be called when the user logs in or changes its password
     *  Prevents session fixation: an Id known before authentication can not be used once the user is authenticated
     *  The anti-CSRF token is renewed at login, it is kept when the password is changed from a page whose forms use it
     */
    public static function regenerate(bool $newToken = true): void
    {
        self::start();

        session_regenerate_id(true);

        if ($newToken) {
            $_SESSION['token'] = bin2hex(random_bytes(32));
        }

        session_write_close();
    }

    /**
     *  Return true if the user of the session still exists in database, with the password it had when it logged in
     *  Changing the password logs out the other sessions of the user
     */
    private static function userValid(): bool
    {
        if (!is_string($_SESSION['password_fingerprint'] ?? null)) {
            return false;
        }

        $fingerprint = (new User())->getPasswordFingerprint((int) $_SESSION['id']);

        return ($fingerprint !== null and hash_equals($fingerprint, $_SESSION['password_fingerprint']));
    }

    /**
     *  Return the anti-CSRF token of the session
     */
    public static function token(): string
    {
        return $_SESSION['token'] ?? '';
    }

    /**
     *  Return true if the specified value is the anti-CSRF token of the session
     */
    public static function validToken(mixed $token): bool
    {
        return (is_string($token) and !empty($_SESSION['token']) and hash_equals($_SESSION['token'], $token));
    }

    /**
     *  Destroy the session (logout)
     */
    public static function destroy(): void
    {
        self::start();

        // Empty the session array
        $_SESSION = [];

        // Delete the session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }

        // Destroy the session
        session_destroy();
    }
}
