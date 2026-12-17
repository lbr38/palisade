<?php

namespace Controllers\Layout;

use Exception;
use Controllers\Session;
use Controllers\User\Login;

class Layout
{
    public function render(string $tab)
    {
        /**
         *  Pages available without being logged in
         */
        if ($tab == 'login') {
            $this->login();
        }

        if ($tab == 'logout') {
            $this->logout();
        }

        /**
         *  The other pages are only available to a logged in user
         */
        $this->authenticate();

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
     *  Redirect a user that is not logged in to the login page
     */
    private function authenticate(): void
    {
        if (!Session::load()) {
            // Redirect the user to the requested page after the login
            if ($_SERVER['REQUEST_METHOD'] === 'GET' and !empty($_SERVER['REQUEST_URI'])) {
                Login::setOrigin($_SERVER['REQUEST_URI']);
            }

            header('Location: /login');
            exit();
        }
    }

    /**
     *  Render login page and log the user in
     */
    private function login(): void
    {
        // A user already logged in does not need to log in again
        if (Session::load()) {
            header('Location: /');
            exit();
        }

        // Start the session of the visitor: the login form is sent with the anti-CSRF token of the session
        Session::start();
        session_write_close();

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                /**
                 *  Prevents login CSRF: another site can not log the user in with an account chosen by the attacker
                 */
                if (!Session::validToken($_POST['token'] ?? null)) {
                    throw new Exception('The login form has expired, please try again');
                }

                $username = $_POST['username'] ?? '';
                $password = $_POST['password'] ?? '';

                if (!is_string($username) or !is_string($password) or trim($username) === '' or $password === '') {
                    throw new Exception('Please specify a username and a password');
                }

                // Log the user in and redirect it, an exception is thrown if the authentication fails
                (new Login())->login($username, $password);
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }

        include_once(ROOT . '/views/login-layout.html.php');

        exit();
    }

    /**
     *  Logout
     *  Destroy current session and redirect to login page
     */
    private function logout(): void
    {
        Session::start();
        session_write_close();

        /**
         *  Logout is only done from the logout form: POST request with the anti-CSRF token of the session
         *  Prevents another site from logging the user out (e.g. with a link or an image pointing to /logout)
         */
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' or !Session::validToken($_POST['token'] ?? null)) {
            header('Location: /');
            exit();
        }

        Session::destroy();

        // Redirect to login
        header('Location: /login');

        exit();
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
