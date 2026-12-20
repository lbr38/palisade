<?php
$nftablesController = new \Controllers\Nftables\Nftables();
$nftablesIpController = new \Controllers\Nftables\Ip();
$nftablesPortController = new \Controllers\Nftables\Port();
$date = date('Y-m-d');

/**
 *  Selected day (Y-m-d), today by default or if the specified date is invalid
 */
if (!empty($_GET['date']) and is_string($_GET['date'])) {
    try {
        \Controllers\Utils\Validate::date($_GET['date']);
        $date = $_GET['date'];
    } catch (Exception $e) {
        // Invalid date, keep today's date
    }
}

/**
 * Get the first date of the logs in the database
 */
$firstDate = $nftablesController->getFirstDate();

/**
 * Get the most blocked IP since first date
 */
$mostBlockedIP = $nftablesIpController->getMostBlockedIP();

/**
 * Get the most blocked port since first date
 */
$mostBlockedPort = $nftablesPortController->getMostBlockedPort();

unset($nftablesController, $nftablesIpController, $nftablesPortController);
