<?php ob_start(); ?>

<div class="div-generic-blue">
    <h6 class="margin-top-0">PANEL LOADING ERROR</h6>

    <p class="note">An error occurred while trying to load <code><?= htmlspecialchars($panel) ?></code> panel: <?= htmlspecialchars(strtolower($e->getMessage()), ENT_QUOTES, 'UTF-8', false) ?></p>
</div>

<?php
$content = ob_get_clean();
$slidePanelName = $panel;
$slidePanelTitle = 'ERROR';

include(ROOT . '/views/includes/slide-panel.inc.php');
