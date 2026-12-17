<!DOCTYPE html>
<html>
    <?php include_once(ROOT . '/views/includes/head.inc.php'); ?>

    <body>
        <nav id="main-nav">
            <div></div>

            <a href="/"><img id="logo" src="/assets/icons/firewall.svg" alt="Palisade Logo"></a>

            <div id="userspace">
                <button type="button" class="get-panel-btn" panel="general/userspace" data-tooltip="Userspace" data-tooltip-position="bottom">
                    <img src="/assets/icons/user.svg" class="icon-lowopacity" alt="Userspace" />
                </button>
            </div>
        </nav>

        <article>
            <?= $content ?>
        </article>

        <?php include_once(ROOT . '/views/includes/footer.inc.php'); ?>
    </body>
</html>
