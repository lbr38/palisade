<?php

namespace Controllers\User;

use Exception;
use Controllers\Session;

class Login extends User
{
    /**
     *  Maximum number of failed authentications for a username from an IP address, during the specified period
     */
    private const MAX_FAILED_LOGINS = 10;
    private const FAILED_LOGINS_PERIOD = 15; // minutes

    /**
     *  Pages to which the user is never redirected after the login
     */
    private const ORIGIN_EXCLUDED = ['/login', '/logout'];

    /**
     *  Log the user in, then redirect it to the page it requested before the login (or to the home page)
     */
    public function login(string $username, string $password): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $minTimestamp = time() - (self::FAILED_LOGINS_PERIOD * 60);

        // The username is stored with the failed attempts: its length is limited
        $username = substr(trim($username), 0, 255);

        try {
            // Refuse the authentication if too many failed attempts have been made recently (prevents brute force)
            if ($this->model->countFailedLogins($username, $ip, $minTimestamp) >= self::MAX_FAILED_LOGINS) {
                $tooManyAttempts = true;
                throw new Exception('Too many failed attempts');
            }

            $user = $this->model->getByUsername($username);

            if (empty($user)) {
                throw new Exception('Unknown login');
            }

            if (!password_verify($password, $user['Password'])) {
                throw new Exception('Bad password');
            }
        } catch (Exception $e) {
            // Refused attempts are also counted as failed attempts
            $this->model->addFailedLogin($username, $ip, $minTimestamp);

            if (isset($tooManyAttempts)) {
                throw new Exception('Too many failed login attempts, please try again in ' . self::FAILED_LOGINS_PERIOD . ' minutes');
            }

            // Generic message, which does not reveal whether the username exists
            throw new Exception('Invalid login and/or password');
        }

        $this->model->deleteFailedLogins($username, $ip);

        // Page requested before the login
        $origin = $_SESSION['origin'] ?? null;

        // Generate a new session Id now that the user is authenticated (prevents session fixation)
        Session::regenerate();

        Session::set([
            'id'                   => $user['Id'],
            'username'             => $user['Username'],
            'password_fingerprint' => $this->fingerprint($user['Password']),
            'start_time'           => time(),
            'origin'               => null,
        ]);

        if (is_string($origin) and self::validOrigin($origin)) {
            header('Location: ' . $origin);
            exit();
        }

        header('Location: /');
        exit();
    }

    /**
     *  Remember the page requested by a user that is not logged in, to redirect it to this page after the login
     */
    public static function setOrigin(string $uri): void
    {
        if (self::validOrigin($uri)) {
            Session::set(['origin' => $uri]);
        }
    }

    /**
     *  Return true if the specified URI is a page of the web interface to which the user can be redirected after the login:
     *  a local path with an optional query string (e.g. /ip?ip=1.2.3.4)
     *  Prevents redirecting the user to another site (e.g. '//evil.com', '/\evil.com')
     */
    private static function validOrigin(string $uri): bool
    {
        if (!preg_match('#^/(?![/\\\\])[a-zA-Z0-9/_.~%-]*(\?[a-zA-Z0-9/_.~%:=&+,-]*)?$#D', $uri)) {
            return false;
        }

        return !in_array(parse_url($uri, PHP_URL_PATH), self::ORIGIN_EXCLUDED);
    }
}
