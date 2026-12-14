<?php
$nftablesController = new \Controllers\Nftables\Nftables();
$datasets = [];
$labels = [];
$options = [];

// Prepare chart data
$options['title']['text'] = '';
$options['legend']['display'] = false;

// For each day of the selected period (the period cannot go beyond today, some predefined ranges end at the end of the month)
$dateCounter = date('Y-m-d', $timeStart);
$dateEnd     = date('Y-m-d', min($timeEnd, time()));

// Loop until the last day of the period (included)
while (strtotime($dateCounter) <= strtotime($dateEnd)) {
    // Get drop count for that day and add it to the datasets
    $labels[] = $dateCounter;
    $datasets[0]['data'][] = $nftablesController->countByDate($dateCounter);

    // Move to the next day
    $dateCounter = date('Y-m-d', strtotime($dateCounter . ' +1 day'));
}

unset($nftablesController);
