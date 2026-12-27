<?php

namespace Controllers;

use Exception;

class Autoloader
{
    public function __construct()
    {
        if (!defined('APP_DIR')) {
            define('APP_DIR', '/opt/palisade');
        }

        if (!defined('ROOT')) {
            define('ROOT', APP_DIR . '/www');
        }

        if (!defined('DATA_DIR')) {
            define('DATA_DIR', '/var/lib/palisade');
        }

        if (!defined('CONFIG')) {
            define('CONFIG', APP_DIR . '/config.yml');
        }

        if (!defined('DB')) {
            define('DB', DATA_DIR . '/palisade.db');
        }

        /**
         *  Cache of the IP addresses locations retrieved from ip-api.com
         */
        if (!defined('IP_LOCATION_DB')) {
            define('IP_LOCATION_DB', DATA_DIR . '/ip-location.db');
        }

        /**
         *  Users of the web interface (password hashes and failed login attempts)
         */
        if (!defined('USERS_DB')) {
            define('USERS_DB', DATA_DIR . '/users.db');
        }

        /**
         *  Duration of inactivity (in seconds) after which the user is logged out
         */
        if (!defined('SESSION_TIMEOUT')) {
            define('SESSION_TIMEOUT', 3600);
        }

        /**
         *  Version of the web interface (palisade-web package), also used to refresh the browser cache of the CSS/JS files
         */
        if (!defined('VERSION')) {
            define('VERSION', $this->readVersion(ROOT . '/version'));
        }

        /**
         *  Version of palisade (palisade package)
         */
        if (!defined('CORE_VERSION')) {
            define('CORE_VERSION', $this->readVersion(APP_DIR . '/version'));
        }

        /**
         *  Use the timezone of the system, as the dates of the dropped packets are stored in the local time of the system
         *  (PHP uses UTC by default, or the date.timezone of php.ini, so dates could be shifted)
         */
        $timezone = $this->getSystemTimezone();

        if (!empty($timezone)) {
            date_default_timezone_set($timezone);
        }

        /**
         *  URI
         */
        if (!defined('__ACTUAL_URI__')) {
            /**
             *  If sourceUri is set (POST request from ajax) then we use it
             */
            if (!empty($_POST['sourceUri'])) {
                define('__ACTUAL_URI__', explode('/', $_POST['sourceUri']));
            } else {
                if (!empty($_SERVER["REQUEST_URI"])) {
                    define('__ACTUAL_URI__', explode('/', parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH)));
                } else {
                    define('__ACTUAL_URI__', '');
                }
            }
        }

        /**
         *  If HTTP_X_REQUESTED_WITH is set to 'xmlhttprequest' we can assume that the request is an AJAX request
         */
        if (!defined('AJAX')) {
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) and strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                define('AJAX', true);
            } else {
                define('AJAX', false);
            }
        }

        /**
         *  Clear cookies starting with 'tables/' or 'temp/' when the page has been reloaded by the user (not AJAX)
         */
        if (AJAX === false) {
            foreach ($_COOKIE as $key => $value) {
                if (strpos($key, 'tables/') === 0 or strpos($key, 'temp/') === 0) {
                    setcookie($key, '', time() - 3600, '/');
                    unset($_COOKIE[$key]);
                }
            }
        }

        if (!empty($_POST['sourceGetParameters']) and is_array($_POST['sourceGetParameters'])) {
            // Merge source GET parameters into the current GET parameters
            $_GET = array_merge($_GET, $_POST['sourceGetParameters']);
        }

        $this->register();
    }

    /**
     *  Return the content of a version file, or 'Unknown' if it cannot be read
     */
    private function readVersion(string $file) : string
    {
        if (!is_readable($file)) {
            return 'Unknown';
        }

        return trim(file_get_contents($file));
    }

    /**
     *  Return the timezone of the system (e.g. 'Europe/Paris'), or null if it cannot be determined
     */
    private function getSystemTimezone() : ?string
    {
        $timezone = null;

        /**
         *  /etc/localtime is a symlink to the timezone file (e.g. /usr/share/zoneinfo/Europe/Paris)
         */
        if (is_link('/etc/localtime')) {
            $target = readlink('/etc/localtime');

            if ($target !== false and ($pos = strpos($target, 'zoneinfo/')) !== false) {
                $timezone = substr($target, $pos + strlen('zoneinfo/'));
            }
        }

        /**
         *  Debian based systems also store the timezone name in /etc/timezone
         */
        if (empty($timezone) and is_readable('/etc/timezone')) {
            $timezone = trim(file_get_contents('/etc/timezone'));
        }

        /**
         *  Check that the timezone is known by PHP (including backward compatible names, e.g. 'US/Eastern')
         */
        if (empty($timezone) or !in_array($timezone, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC))) {
            return null;
        }

        return $timezone;
    }

    /**
     *  Class autoload
     */
    private function register()
    {
        spl_autoload_register(function ($className) {
            $className = str_replace('\\', '/', $className);
            $className = str_replace('Models', 'models', $className);
            $className = str_replace('Controllers', 'controllers', $className);

            if (file_exists(ROOT . '/' . $className . '.php')) {
                require_once(ROOT . '/' . $className . '.php');
            }
        });
    }
}
