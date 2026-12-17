<section class="main-container">
    <div class="div-generic-blue">
        <h6 class="margin-top-0">CONTAINER LOADING ERROR</h6>

        <p class="note">An error occurred while trying to load <code><?= htmlspecialchars($container) ?></code> container: <?= htmlspecialchars(strtolower($e->getMessage()), ENT_QUOTES, 'UTF-8', false) ?></p>
    </div>
</section>
