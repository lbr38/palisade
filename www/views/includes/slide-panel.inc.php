<div class="slide-panel-container" slide-panel="<?= htmlspecialchars($slidePanelName) ?>">
    <div class="slide-panel">

        <img src="/assets/icons/close.svg" class="slide-panel-close-btn float-right lowopacity" slide-panel="<?= htmlspecialchars($slidePanelName) ?>" title="Close" />

        <div class="slide-panel-reloadable-div" slide-panel="<?= htmlspecialchars($slidePanelName) ?>">

            <h3><?= $slidePanelTitle ?></h3>

            <?= $content ?>
        </div>
    </div>
</div>
