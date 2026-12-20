<?php

namespace Controllers;

require_once('Autoloader.php');

use Exception;
use Error;

class Controller
{
    public static function render()
    {
        try {
            new Autoloader();

            /**
             *  Getting target URI
             */
            $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
            $uri = explode('/', $uri);
            $targetUri = $uri[1];

            /**
             *  If target URI is 'index.php' then redirect to /
             */
            if ($targetUri == 'index.php') {
                header('Location: /');
            }

            if ($targetUri == '') {
                $targetUri = 'home';
            }

            /**
             *  Rendering
             */
            $mylayout = new Layout\Layout();

            /**
             *  Render page
             */
            $mylayout->render($targetUri);

        // Catch unexpected exceptions and errors
        } catch (Exception | Error $e) {
            $errorMessage = $e->getMessage() . PHP_EOL;

            if (!empty($e->getTraceAsString())) {
                $errorMessage .= $e->getTraceAsString();
            }

            // Discard the partially rendered page, if any
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            http_response_code(500);

            include_once(dirname(__DIR__) . '/public/custom_errors/custom_50x.php');
        }
    }
}
