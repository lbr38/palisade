<?php

namespace Controllers;

use Exception;

class IpLocation
{
    /**
     *  Free batch endpoint of ip-api.com (only available over HTTP), limited to 15 requests per minute
     *  It is requested by PHP rather than by a nginx reverse proxy: nginx resolves the host names of its configuration
     *  when it starts and fails to start if they cannot be resolved (e.g. when the network is not ready at boot)
     */
    private const API_URL = 'http://ip-api.com/batch';

    /**
     *  Maximum number of IP addresses per request, limited by ip-api.com
     */
    private const MAX_IPS = 100;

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
     *  Return the locations of the specified IP addresses, indexed by IP address, as returned by ip-api.com
     *  If an IP address cannot be located, its 'status' is 'fail' and its 'message' contains the error
     */
    public function locate(array $ips) : array
    {
        $locations = [];
        $ipsToLocate = [];

        if (count($ips) > self::MAX_IPS) {
            throw new Exception('Too many IP addresses (maximum ' . self::MAX_IPS . ')');
        }

        foreach ($ips as $ip) {
            if (!is_string($ip)) {
                throw new Exception('Invalid IP address');
            }

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                $locations[$ip] = $this->failure('Invalid IP address');
            } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                $locations[$ip] = $this->failure('Private or reserved IP address');
            } else {
                $ipsToLocate[$ip] = $ip;
            }
        }

        $minTimestamp = time() - self::CACHE_DURATION;

        /**
         *  The cache is optional: if its database cannot be opened or written, the locations are requested without it
         */
        try {
            $cache = new \Models\IpLocation();

            foreach ($cache->get($ipsToLocate, $minTimestamp) as $ip => $data) {
                $location = json_decode($data, true);

                if (is_array($location)) {
                    $locations[$ip] = $location;
                    unset($ipsToLocate[$ip]);
                }
            }
        } catch (Exception $e) {
            $cache = null;
        }

        if (empty($ipsToLocate)) {
            return $locations;
        }

        try {
            $newLocations = $this->request(array_values($ipsToLocate));
        } catch (Exception $e) {
            // Still return the locations found in the cache
            return $locations + array_fill_keys($ipsToLocate, $this->failure($e->getMessage()));
        }

        // Only cache the IP addresses that have been located
        $locationsToCache = array_filter($newLocations, fn($location) => $location['status'] === 'success');

        if ($cache !== null and !empty($locationsToCache)) {
            try {
                $cache->set(array_map('json_encode', $locationsToCache), $minTimestamp);
            } catch (Exception $e) {
                // Ignore cache errors
            }
        }

        return $locations + $newLocations;
    }

    /**
     *  Return the location of an IP address that cannot be located, in the same format as ip-api.com
     */
    private function failure(string $message) : array
    {
        return ['status' => 'fail', 'message' => $message];
    }

    /**
     *  Request the locations of the IP addresses to ip-api.com, indexed by IP address
     */
    private function request(array $ips) : array
    {
        $locations = [];

        if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new Exception('ip-api.com cannot be reached: allow_url_fopen is disabled in the PHP configuration');
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json',
                'content' => json_encode($ips),
                'timeout' => self::API_TIMEOUT,
                'user_agent' => 'palisade-web'
            ]
        ]);

        error_clear_last();

        $content = @file_get_contents(self::API_URL, false, $context);

        if ($content === false) {
            $error = error_get_last();
            throw new Exception('ip-api.com cannot be reached' . (!empty($error['message']) ? ': ' . $error['message'] : ''));
        }

        $results = json_decode($content, true);

        if (!is_array($results)) {
            throw new Exception('Invalid response from ip-api.com');
        }

        /**
         *  The locations are returned in the same order as the IP addresses of the request
         *  (the 'query' field cannot be used to match them, as ip-api.com may write an IPv6 address differently)
         */
        foreach ($ips as $i => $ip) {
            $location = $results[$i] ?? null;

            if (!is_array($location) or !isset($location['status'])) {
                $locations[$ip] = $this->failure('Invalid response from ip-api.com');
            } elseif ($location['status'] !== 'success') {
                $locations[$ip] = $this->failure('ip-api.com error: ' . ($location['message'] ?? 'unknown error'));
            } else {
                $locations[$ip] = $location;
            }
        }

        return $locations;
    }
}
