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
<div class="with-side"><div>

<ul class="panel set-list">
  <?php if (is_admin($user)): $act = db()->query("SELECT COUNT(*), SUM(at >= CURDATE()), SUM(at >= CURDATE() AND action NOT IN ('login','logout','download','view','export')) FROM audit_log")->fetch(PDO::FETCH_NUM); ?>
  <li id="activity"><span class="set-ico c-rose"><?= icon('clock') ?></span>
    <span class="set-text"><b>Activity log</b><span class="muted">Every sign-in, upload, approval and change, with who and when. Today: <?= (int) $act[1] ?> entries, <?= (int) $act[2] ?> changes.</span></span>
    <a class="btn ghost inline" href="<?= base_url('audit') ?>">Open activity log</a></li>
  <?php endif ?>
  <li id="password"><span class="set-ico c-blue"><?= icon('shield') ?></span>
    <span class="set-text"><b>Password</b><span class="muted">Change the password you sign in with.</span></span>
    <button class="btn ghost inline" type="button" data-open="sheet-password">Change password</button></li>
  <li id="look"><span class="set-ico c-violet"><?= icon('layers') ?></span>
    <span class="set-text"><b>Theme</b><span class="muted">Colours, and light or dark mode. Saved for your account in this browser.</span></span>
    <button class="btn ghost inline" type="button" data-open="sheet-theme">Select theme</button></li>
  <?php if (can_edit_mail($user)): ?>
  <li id="email"><span class="set-ico c-green"><?= icon('at') ?></span>
    <span class="set-text"><b>Email (SMTP)</b><span class="muted">The mailbox the site sends from. Only you see this (SETTINGS_DEV_EMAILS in .env).</span></span>
    <button class="btn ghost inline" type="button" data-open="sheet-email">Set up email</button></li>
  <?php endif ?>
</ul>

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

<dialog class="sheet" id="sheet-theme" aria-labelledby="th-h">
  <button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button>
  <h2 id="th-h">Select theme</h2>
  <p class="help" style="margin:-4px 0 12px">Saved for your account in this browser. Every theme has a light and a dark version.</p>
  <div class="look-choices" role="radiogroup" aria-label="Theme">
    <?php foreach (['default' => ['Default', 'Clean and light, Strata blue', ['#F7F7F5', '#FFFFFF', '#094BC1']],
                    'gold' => ['Navy & gold', 'Navy menu, gold highlights, serif titles', ['#0B1F3A', '#F7F3EC', '#C9A84C']],
                    'forest' => ['Forest', 'The green of the Strata logo', ['#0B3B36', '#F3F7F5', '#7BD3B6']],
                    'wine' => ['Wine', 'Burgundy menu, warm sand highlights', ['#4A1C26', '#FAF6F2', '#E3B58A']],
                    'gray' => ['Gray', 'Calm neutral grays', ['#F3F4F6', '#FAFAFA', '#374151']]] as $k => [$name, $what, $sw]): ?>
    <label class="look-choice"><input type="radio" name="palette" value="<?= $k ?>" data-palette-pick>
      <span class="look-swatch" aria-hidden="true"><?php foreach ($sw as $col): ?><i style="background:<?= $col ?>"></i><?php endforeach ?></span>
      <span><b><?= $name ?></b><span class="muted"><?= $what ?></span></span></label>
    <?php endforeach ?>
  </div>
  <div class="mode-choices" role="radiogroup" aria-label="Light or dark">
    <label class="look-choice"><input type="radio" name="mode" value="light" data-mode-pick><b>Light</b></label>
    <label class="look-choice"><input type="radio" name="mode" value="dark" data-mode-pick><b>Dark</b></label>
  </div>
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

<aside class="side-panel" aria-label="Your account">
  <?= glance('Your account', [['Name', $user['first_name'] . ' ' . $user['last_name']], ['Email', $user['email']], ['Role', $roleWord],
      ['Department', $acct['dept'] ?? 'None'], ['Last sign-in', $acct['last_login_at'] ? date('j M Y, H:i', strtotime($acct['last_login_at'])) : 'Never']]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
