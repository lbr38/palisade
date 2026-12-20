<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <!-- To tell mobile browsers to adjust the width of the window to the width of the device's screen, and set the document scale to 100% of its intended size -->
    <meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=yes">

    <!-- Favicon -->
    <link rel="icon" href="/favicon.ico">

    <!-- CSS for all pages -->
    <link rel="stylesheet" type="text/css" href="/resources/styles/reset.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/normalize.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/common.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/layout.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/card.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/alert.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/icon.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/input.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/button.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/label.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/tooltip.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/scrollbar.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/echart.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/daterangepicker.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/components/hide.css?<?= VERSION ?>">
    <link rel="stylesheet" type="text/css" href="/resources/styles/palisade.css?<?= VERSION ?>">

    <!-- Load pre JS -->
    <script src="/resources/js/pre/functions/global.js?<?= VERSION ?>"></script>
    <script src="/resources/js/pre/pre.js?<?= VERSION ?>"></script>
    <!-- jQuery -->
    <script src="/resources/js/libs/jquery-3.7.1.min.js?<?= VERSION ?>"></script>
    <!-- Date range picker -->
    <script src="/resources/js/libs/moment.min.js?<?= VERSION ?>"></script>
    <script src="/resources/js/libs/daterangepicker.min.js?<?= VERSION ?>"></script>
    <!-- ECharts -->
    <script src="/resources/js/libs/echarts.min.js?<?= VERSION ?>"></script>

    <?php
    $title = 'Palisade';

    if (__ACTUAL_URI__[1] == 'ip') {
        $title .= ' - IP';
    } elseif (__ACTUAL_URI__[1] == 'port') {
        $title .= ' - Port';
    } ?>

    <title><?= $title ?></title>
</head>
