<?php
// Settings for the signed-in person: their account, their own password, the look of the site.
// The developer (SETTINGS_DEV_EMAILS in .env) also sets up email (SMTP) here and sends a test email.
require_once __DIR__ . '/../../backend/services/users.php';
require_once __DIR__ . '/../../backend/services/settings.php';
$user = require_login();

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'password') {
            change_own_password($user, (string) ($_POST['current'] ?? ''), (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
            flash('Your password is changed. Use the new one next time you sign in.');
        } elseif ($act === 'mail' && can_edit_mail($user)) {
            save_mail_settings($user, $_POST);
            flash('Email settings saved. Send a test email to check them.');
        } elseif ($act === 'test_mail' && can_edit_mail($user)) {
            notify($user['email'], 'Test email from PPS', "This is a test email from the Process & Policy System.\nIf you can read this, email is set up.\n\n" . app_url('settings'));
            flash(env('APP_ENV') === 'local' ? 'This computer does not send email: the test message was written to the app log instead.' : 'Test email sent to ' . $user['email'] . '. If it does not arrive in a few minutes, check spam, then the error log.');
        } else {
            error_page(403, 'You do not have access to this action.');
        }
        redirect('settings');
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$acct = db()->prepare('SELECT u.last_login_at, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?');
$acct->execute([$user['id']]);
$acct = $acct->fetch();

$title = 'Settings';
require __DIR__ . '/../components/app_open.php';
$roleWord = $user['role'] === 'support' ? 'Staff' : ucfirst($user['role']);
?>
<?php $errOn = fn(string $a) => $error && ($_POST['action'] ?? '') === $a;   // which pop-up a failed save reopens ?>
<div class="page-head"><h1 class="title">Settings</h1></div>
<div class="settings">

<section class="set-me" aria-label="Your account">
  <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($user['first_name'], 0, 1) . mb_substr($user['last_name'], 0, 1))) ?></span>
  <span class="who"><b><?= h($user['first_name'] . ' ' . $user['last_name']) ?></b><span><?= h($user['email']) ?> · <?= h($roleWord) ?></span></span>
  <small>Last sign-in <?= $acct['last_login_at'] ? date('j M Y, H:i', strtotime($acct['last_login_at'])) : 'never' ?></small>
</section>

<section class="set-group" id="look" aria-labelledby="g-look">
  <h2 id="g-look">Appearance</h2>
  <div class="set-box">
    <div class="set-row wrap"><span class="grow">Mode</span>
      <span class="mode-seg" role="radiogroup" aria-label="Light, dark or automatic">
        <?php foreach (['light' => 'Light', 'dark' => 'Dark', 'auto' => 'Auto'] as $k => $lab): ?>
        <label><input type="radio" name="mode" value="<?= $k ?>" data-mode-pick><span><?= $lab ?></span></label>
        <?php endforeach ?></span></div>
    <div class="set-row wrap"><span class="grow">Theme</span>
      <span class="swatches" role="radiogroup" aria-label="Theme">
        <?php foreach (['default' => ['Default', 'Clean and light, Strata blue', '#094BC1', '#F7F7F5'],
                        'gold' => ['Navy & gold', 'Navy menu, gold highlights, serif titles', '#0B1F3A', '#C9A84C'],
                        'forest' => ['Forest', 'The green of the Strata logo', '#0B3B36', '#7BD3B6'],
                        'wine' => ['Wine', 'Burgundy menu, warm sand highlights', '#4A1C26', '#E3B58A'],
                        'gray' => ['Gray', 'Calm neutral grays', '#374151', '#F3F4F6']] as $k => [$name, $what, $c1, $c2]): ?>
        <label title="<?= $what ?>"><input type="radio" name="palette" value="<?= $k ?>" data-palette-pick aria-label="<?= $name ?>: <?= $what ?>"><i style="--a:<?= $c1 ?>;--b:<?= $c2 ?>"></i><span aria-hidden="true"><?= $name ?></span></label>
        <?php endforeach ?></span></div>
  </div>
  <p class="set-note">Saved for your account in this browser. Auto follows your device's light or dark setting.</p>
</section>

<section class="set-group" aria-labelledby="g-acc">
  <h2 id="g-acc">Account and security</h2>
  <div class="set-box">
    <button class="set-row" id="password" type="button" data-open="sheet-password"><span class="set-ico c-blue"><?= icon('shield') ?></span><span class="grow">Change password</span><span class="chev" aria-hidden="true"></span></button>
    <div class="set-row"><span class="set-ico c-green"><?= icon('users') ?></span><span class="grow">Department</span><span class="val"><?= h($acct['dept'] ?? 'None') ?></span></div>
  </div>
</section>

<?php if (is_admin($user) || can_edit_mail($user)): ?>
<section class="set-group" aria-labelledby="g-admin">
  <h2 id="g-admin">Admin</h2>
  <div class="set-box">
    <?php if (is_admin($user)): $act = db()->query("SELECT COUNT(*), SUM(at >= CURDATE()), SUM(at >= CURDATE() AND action NOT IN ('login','logout','download','view','export')) FROM audit_log")->fetch(PDO::FETCH_NUM); ?>
    <a class="set-row" id="activity" href="<?= base_url('audit') ?>"><span class="set-ico c-rose"><?= icon('clock') ?></span><span class="grow">Activity log</span><span class="val"><?= (int) $act[1] ?> today, <?= (int) $act[2] ?> changes</span><span class="chev" aria-hidden="true"></span></a>
    <?php endif ?>
    <?php if (can_edit_mail($user)): ?>
    <button class="set-row" id="email" type="button" data-open="sheet-email"><span class="set-ico c-amber"><?= icon('at') ?></span><span class="grow">Email (SMTP)</span><span class="val"><?= mail_setting('SMTP_HOST') !== '' ? 'Set up' : 'Not set up' ?></span><span class="chev" aria-hidden="true"></span></button>
    <?php endif ?>
  </div>
  <?php if (can_edit_mail($user)): ?><p class="set-note">Email (SMTP) is shown to the developer only (SETTINGS_DEV_EMAILS in .env).</p><?php endif ?>
</section>
<?php endif ?>

<button class="set-out" type="button" data-open="sheet-signout">Sign out</button>
<dialog class="sheet sheet-sm" id="sheet-signout" aria-labelledby="so-h">
  <h2 id="so-h">Sign out?</h2>
  <p class="muted">Are you sure you want to sign out?</p>
  <form method="post" action="<?= base_url('logout') ?>" class="sheet-buttons">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <button type="button" class="btn ghost inline" data-close>Cancel</button>
    <button type="submit" class="btn inline">Yes, sign out</button>
  </form>
</dialog>

<dialog class="sheet sheet-sm" id="sheet-password" aria-labelledby="pw-h"<?= $errOn('password') ? ' data-autoopen' : '' ?>>
  <h2 id="pw-h">Change your password</h2>
  <?php if ($errOn('password')): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="password">
    <div class="form-group"><label class="form-label">Current password</label><input class="form-input" type="password" name="current" required autocomplete="current-password"></div>
    <div class="form-group"><label class="form-label">New password</label><input class="form-input" type="password" name="new" required minlength="8" autocomplete="new-password"><p class="help">At least 8 characters.</p></div>
    <div class="form-group"><label class="form-label">New password again</label><input class="form-input" type="password" name="confirm" required minlength="8" autocomplete="new-password"></div>
    <div class="sheet-buttons"><button type="button" class="btn ghost inline" data-close>Cancel</button><button class="btn inline" type="submit">Change password</button></div>
  </form>
</dialog>

<?php if (can_edit_mail($user)): ?>
<dialog class="sheet" id="sheet-email" aria-labelledby="em-h"<?= $errOn('mail') ? ' data-autoopen' : '' ?>>
  <button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button>
  <h2 id="em-h">Email (SMTP)</h2>
  <?php if ($errOn('mail')): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
  <p class="help" style="margin:-4px 0 12px">Saved values win over .env; leave a field empty to use .env. The password is stored encrypted and never shown. Every change is in the activity log.</p>
  <?php $err = $error && ($_POST['action'] ?? '') === 'mail'; $v = fn(string $k) => h($err ? ($_POST[$k] ?? '') : mail_setting($k)); ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="mail">
    <div class="grid2">
      <div class="form-group"><label class="form-label">Server</label><input class="form-input" name="SMTP_HOST" placeholder="mail.stratastaff.com" value="<?= $v('SMTP_HOST') ?>"></div>
      <div class="form-group"><label class="form-label">Port</label><input class="form-input" name="SMTP_PORT" inputmode="numeric" placeholder="587" value="<?= $v('SMTP_PORT') ?>"></div>
      <div class="form-group"><label class="form-label">Security</label><select class="form-input" name="SMTP_SECURE">
        <?php $sec = $err ? ($_POST['SMTP_SECURE'] ?? 'tls') : mail_setting('SMTP_SECURE', 'tls'); foreach (['tls' => 'TLS (port 587)', 'ssl' => 'SSL (port 465)', 'none' => 'None'] as $k => $lab): ?><option value="<?= $k ?>" <?= $sec === $k ? 'selected' : '' ?>><?= $lab ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Username (the mailbox)</label><input class="form-input" name="SMTP_USER" placeholder="no-reply@stratastaff.com" autocomplete="off" value="<?= $v('SMTP_USER') ?>"></div>
      <div class="form-group"><label class="form-label">Password</label><input class="form-input" type="password" name="SMTP_PASS" autocomplete="new-password" placeholder="<?= mail_setting('SMTP_PASS') !== '' ? 'Saved: leave empty to keep' : 'Not set' ?>">
        <label class="help"><input type="checkbox" name="clear_pass" value="1"> Remove the saved password</label></div>
      <div class="form-group"><label class="form-label">From</label><input class="form-input" name="MAIL_FROM" placeholder="PPS &lt;no-reply@stratastaff.com&gt;" value="<?= $v('MAIL_FROM') ?>"></div>
    </div>
    <p class="help" style="margin:0 0 12px">Links in emails start with: <b><?= h(env('APP_URL') ?: 'APP_URL not set in .env (needed)') ?></b></p>
    <button class="btn inline" type="submit">Save email settings</button>
  </form>
  <form method="post" style="margin-top:12px"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="test_mail">
    <button class="btn ghost inline" type="submit">Send a test email to me</button></form>
</dialog>
<?php endif ?>
</div>
<?php require __DIR__ . '/../components/app_close.php';
