<?php ob_start(); ?>

<h6>LOGIN</h6>
<input type="text" class="input-large" value="<?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8', false) ?>" readonly />

<h5>CHANGE PASSWORD</h5>

<div>
    <form id="user-change-password" autocomplete="off">
        <h6 class="required">CURRENT PASSWORD</h6>
        <input type="password" class="input-large" name="current-password" autocomplete="current-password" required />

        <h6 class="required">NEW PASSWORD</h6>
        <p class="note">At least 8 characters.</p>
        <input type="password" class="input-large" name="new-password" autocomplete="new-password" minlength="8" maxlength="72" required />

        <h6 class="required">NEW PASSWORD (confirm)</h6>
        <input type="password" class="input-large" name="new-password-confirm" autocomplete="new-password" minlength="8" maxlength="72" required />

        <br><br>
        <button type="submit" class="btn-small-green">Save</button>
    </form>
</div>

<h5>LOGOUT</h5>

<form action="/logout" method="post">
    <input type="hidden" name="token" value="<?= \Controllers\Session::token() ?>" />
    <button type="submit" class="btn-small-red" title="Logout">Logout</button>
</form>

<?php
$content = ob_get_clean();
$slidePanelName = 'general/userspace';
$slidePanelTitle = 'USERSPACE';

include(ROOT . '/views/includes/slide-panel.inc.php');
