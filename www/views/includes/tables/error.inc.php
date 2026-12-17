<div class="reloadable-table" table="<?= htmlspecialchars($table) ?>">
    <h6 class="margin-top-0">TABLE LOADING ERROR</h6>

    <p class="note">An error occurred while trying to load <code><?= htmlspecialchars($table) ?></code> table: <?= htmlspecialchars(strtolower($e->getMessage()), ENT_QUOTES, 'UTF-8', false) ?></p>
</div>
