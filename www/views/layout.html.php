<!DOCTYPE html>
<html>
    <?php include_once(ROOT . '/views/includes/head.inc.php'); ?>

    <body>
        <nav class="flex justify-center margin-left-20 margin-top-15">
            <a href="/"><img id="logo" src="/assets/icons/firewall.svg" alt="Palisade Logo"></a>
        </nav>

        <article>
            <?= $content ?>
        </article>

        <?php include_once(ROOT . '/views/includes/footer.inc.php'); ?>
    </body>
</html>
