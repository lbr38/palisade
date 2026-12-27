<footer>
    <div class="flex align-item-center flex-wrap column-gap-20 row-gap-10">
        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/github.svg" class="icon-np" />
            <a target="_blank" rel="noopener noreferrer" href="https://github.com/lbr38/palisade">
                <p>GitHub</p>
            </a>
        </div>

        <div class="flex align-item-center column-gap-5 max-width-fit mediumopacity">
            <img src="/assets/icons/file.svg" class="icon-np" />
            <a target="_blank" rel="noopener noreferrer" href="https://www.gnu.org/licenses/gpl-3.0.en.html">
                <p>GPLv3 license</p>
            </a>
        </div>
    </div>

    <div class="flex align-item-center column-gap-20 mediumopacity-cst">
        <p>Palisade <?= CORE_VERSION ?></p>
        <p>Web interface <?= VERSION ?></p>
    </div>
</footer>

<script src="/resources/js/functions.js?<?= VERSION ?>"></script>
<script src="/resources/js/general.js?<?= VERSION ?>"></script>
<script src="/resources/js/events/tooltip.js?<?= VERSION ?>"></script>
<script src="/resources/js/events/user.js?<?= VERSION ?>"></script>

<!-- Import some classes -->
<script src="/resources/js/classes/Layout.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Container.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Table.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Cookie.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/IpLocate.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Alert.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Tooltip.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/DateRangePicker.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/EChart.js?<?= VERSION ?>"></script>
<script src="/resources/js/classes/Panel.js?<?= VERSION ?>"></script>

<script>
    const mylayout = new Layout();
    const mycontainer = new Container();
    const mytable = new Table();
    const mycookie = new Cookie();
    const myiplocate = new IpLocate();
    const myalert = new Alert();
    const mytooltip = new Tooltip();
    const mydaterangepicker = new DateRangePicker();
    const mypanel = new Panel();
</script>

<?php
// Additional JS classes and files to load, depending on the current page
if (__ACTUAL_URI__[1] == '') {
    $jsFiles = [
        'events/home/select'
    ];
}

if (!empty($jsFiles)) {
    foreach ($jsFiles as $jsFile) {
        if (is_file(ROOT . '/public/resources/js/' . $jsFile . '.js')) {
            echo '<script src="/resources/js/' . $jsFile . '.js?' . VERSION . '"></script>';
        }
    }
}
