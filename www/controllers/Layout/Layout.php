<?php

namespace Controllers\Layout;

class Layout
{
    public function render(string $tab)
    {
        $class = '\Controllers\Layout\Tab' . '\\' . ucfirst($tab);

        /**
         *  Check that the tab exists before loading its class
         *  Unknown tabs must display the 404 page
         */
        $tabExists = (preg_match('/^[a-z0-9-]+$/', $tab) and file_exists(ROOT . '/controllers/Layout/Tab/' . ucfirst($tab) . '.php'));

        if ($tabExists and class_exists($class)) {
            ob_start();

            $class::render();

            $content = ob_get_clean();

            include_once(ROOT . '/views/layout.html.php');
        } else {
            $this->notFound();
        }
    }

    /**
     *  Render Not found page
     */
    private function notFound()
    {
        http_response_code(404);

        include_once(ROOT . '/public/custom_errors/custom_404.html');
    }
}
