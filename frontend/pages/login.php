<?php
if (current_user()) redirect('dashboard');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = attempt_login($_POST['email'] ?? '', $_POST['password'] ?? '');
    if (!$error) redirect('dashboard');
}

$title = 'Sign in';
require __DIR__ . '/../components/head.php';
require __DIR__ . '/../components/auth_open.php';
?>
<h2>Welcome back</h2>
<p class="auth-sub">Sign in to the Process &amp; Policy Library.</p>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif ?>
<form method="post" autocomplete="on">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <div class="form-group"><label class="form-label" for="email">Email</label>
    <input class="form-input" id="email" name="email" type="email" required autofocus value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"></div>
  <div class="form-group"><div class="label-row"><label class="form-label" for="password">Password</label><a class="link" href="<?= base_url('forgot') ?>">Forgot password?</a></div>
    <div class="pw-wrap"><input class="form-input" id="password" name="password" type="password" required>
      <button class="pw-eye" type="button" data-reveal aria-label="Show password" aria-pressed="false"><svg viewBox="0 0 24 24"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div></div>
  <button class="btn" type="submit">Sign in</button>
</form>
<p class="auth-note">Need an account? Ask an admin.</p>
<?php if (env('APP_ENV') === 'local' && env('QUICK_LOGIN', '1') !== '0'): require ROOT . '/authentication/local_accounts.php'; ?>   <?php /* local only; QUICK_LOGIN=0 hides it for a demo */ ?>
<div class="quick-login">
  <p class="help">Test accounts (this computer only)</p>
  <div style="display:flex;flex-wrap:wrap;gap:8px">
    <?php foreach (LOCAL_ACCOUNTS as $role => $email): ?>
    <button type="button" class="btn ghost inline" data-local="<?= h($email) ?>"><?= h(ucfirst($role)) ?></button>
    <?php endforeach ?>
  </div>
</div>
<script>
document.querySelectorAll('[data-local]').forEach(b => b.addEventListener('click', () => {
  document.getElementById('email').value = b.dataset.local;
  document.getElementById('password').value = <?= json_encode(LOCAL_PASSWORD) ?>;
  document.querySelector('form button[type=submit]').focus();
}));
</script>
<?php endif ?>
<?php
require __DIR__ . '/../components/auth_close.php';
require __DIR__ . '/../components/foot.php';
