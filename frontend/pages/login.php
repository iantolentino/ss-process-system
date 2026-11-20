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
<p>Sign in to see processes and policies.</p>
<?php if ($error): ?><div class="alert error"><?= htmlspecialchars($error) ?></div><?php endif ?>
<form method="post" autocomplete="on">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <div class="form-group"><label class="form-label" for="email">Email</label>
    <input class="form-input" id="email" name="email" type="email" required autofocus value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"></div>
  <div class="form-group"><label class="form-label" for="password">Password</label>
    <input class="form-input" id="password" name="password" type="password" required></div>
  <button class="btn" type="submit">Sign in</button>
</form>
<a class="link" href="<?= base_url('forgot') ?>">Forgot password?</a>
<?php if (env('APP_ENV') === 'local'): require ROOT . '/authentication/local_accounts.php'; ?>
<div class="panel" style="margin-top:20px">
  <p class="help" style="margin-top:0"><strong>Local testing only.</strong> Click a role to fill in its account, then press Sign in.
    (Create the accounts once with <code>php database/seed_local_accounts.php</code>.)</p>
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
