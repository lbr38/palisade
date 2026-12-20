<?php

namespace Controllers;

use Exception;

class IpLocation
{
    /**
     *  Free endpoint of ip-api.com (only available over HTTP)
     *  It is requested by PHP rather than by a nginx reverse proxy: nginx resolves the host names of its configuration
     *  when it starts and fails to start if they cannot be resolved (e.g. when the network is not ready at boot)
     */
    private const API_URL = 'http://ip-api.com/json/';

    /**
     *  Timeout of the request to ip-api.com, in seconds
     */
    private const API_TIMEOUT = 5;

    /**
     *  Duration of the cache of the locations, in seconds (7 days)
     *  Limits the number of requests to ip-api.com, which limits the number of requests per minute of its free endpoint
     */
    private const CACHE_DURATION = 604800;

    /**
     *  Return the location of an IP address, as returned by ip-api.com
     */
    public function locate(string $ip) : array
    {
        $ip = trim($ip);

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new Exception('Invalid IP address');
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            throw new Exception('Private or reserved IP address');
        }

        $minTimestamp = time() - self::CACHE_DURATION;

        /**
         *  The cache is optional: if its database cannot be opened or written, the location is requested without it
         */
        try {
            $cache = new \Models\IpLocation();
            $data = $cache->get($ip, $minTimestamp);

            if ($data !== null) {
                $location = json_decode($data, true);

                if (is_array($location)) {
                    return $location;
                }
            }
        } catch (Exception $e) {
            $cache = null;
        }

        $location = $this->request($ip);

        if ($cache !== null) {
            try {
                $cache->set($ip, json_encode($location), $minTimestamp);
            } catch (Exception $e) {
                // Ignore cache errors
            }
        }

        return $location;
    }

    /**
     *  Request the location of an IP address to ip-api.com
     */
    private function request(string $ip) : array
    {
        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new Exception('ip-api.com cannot be reached: allow_url_fopen is disabled in the PHP configuration');
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => self::API_TIMEOUT,
                'user_agent' => 'palisade-web'
            ]
        ]);

        error_clear_last();

        $content = @file_get_contents(self::API_URL . rawurlencode($ip), false, $context);

        if ($content === false) {
            $error = error_get_last();
            throw new Exception('ip-api.com cannot be reached' . (!empty($error['message']) ? ': ' . $error['message'] : ''));
        }

        $location = json_decode($content, true);

        if (!is_array($location) or !isset($location['status'])) {
            throw new Exception('Invalid response from ip-api.com');
        }

        if ($location['status'] !== 'success') {
            throw new Exception('ip-api.com error: ' . ($location['message'] ?? 'unknown error'));
        }

        return $location;
    }
}
