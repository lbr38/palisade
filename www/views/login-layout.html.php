<!DOCTYPE html>
<html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        <meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=yes">

        <!-- Favicon -->
        <link rel="icon" href="/favicon.ico">

        <!-- CSS -->
        <link rel="stylesheet" type="text/css" href="/resources/styles/reset.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/normalize.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/common.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/components/layout.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/components/input.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/components/button.css?<?= VERSION ?>">
        <link rel="stylesheet" type="text/css" href="/resources/styles/login.css?<?= VERSION ?>">

        <title>Palisade - Login</title>
    </head>

    <body>
        <div id="login-container">
            <div>
                <img id="login-logo" src="/assets/icons/firewall.svg" class="mediumopacity-cst" alt="Palisade logo" />

                <div id="login-form">
                    <form action="/login" method="post" autocomplete="off">
                        <div class="flex flex-direction-column row-gap-5">
                            <input type="hidden" name="token" value="<?= \Controllers\Session::token() ?>" />
                            <input type="text" name="username" placeholder="Username" required autofocus />
                            <input type="password" name="password" placeholder="Password" required />
                            <button class="btn-large-green margin-top-10" type="submit">Login</button>
                        </div>
                    </form>
                </div>

                <div id="login-error">
                    <?php
                    // Display authentication errors if any
                    if (!empty($error)) : ?>
                        <p class="font-size-14"><?= htmlspecialchars($error) ?></p>
                        <?php
                    endif ?>
                </div>
            </div>
        </div>
    </body>
</html>
