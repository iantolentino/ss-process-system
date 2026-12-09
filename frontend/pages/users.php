<?php
require_once __DIR__ . '/../../backend/services/users.php';
$user = require_role('admin');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $editId = ($_POST['id'] ?? '') === '' ? null : (int) $_POST['id'];
        user_save($user, $editId, $_POST);
        flash($editId ? 'User updated.' : 'User created.');
        redirect('users');
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$depts = db()->query('SELECT id, name FROM departments ORDER BY sort')->fetchAll();
$positions = db()->query('SELECT p.id, p.title, p.holder_name, p.department_id FROM positions p JOIN departments d ON d.id = p.department_id ORDER BY d.sort, p.title')->fetchAll();
const PER_PAGE = 9;   // owner, 8 Dec: 9 per page
$q = trim($_GET['q'] ?? '');
$pg = max(1, (int) ($_GET['p'] ?? 1));
$st = db()->prepare('SELECT u.*, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id
                     WHERE (? = \'\' OR u.email LIKE ? OR CONCAT(u.first_name, \' \', u.last_name) LIKE ?)
                     ORDER BY u.active DESC, u.last_name, u.first_name LIMIT ' . (PER_PAGE + 1) . ' OFFSET ' . ($pg - 1) * PER_PAGE);
$st->execute([$q, "%$q%", "%$q%"]);
$users = $st->fetchAll();
$pgMore = count($users) > PER_PAGE;
$users = array_slice($users, 0, PER_PAGE);
$c = db()->prepare("SELECT COUNT(*) FROM users u WHERE (? = '' OR u.email LIKE ? OR CONCAT(u.first_name, ' ', u.last_name) LIKE ?)");
$c->execute([$q, "%$q%", "%$q%"]);
$pgTotal = (int) $c->fetchColumn();
$pgPath = 'users';
$pgParams = array_filter(['q' => $q]);

// Form shows when creating, editing, or after a failed save (keeps what was typed).
$editing = null;
if ($error) $editing = $_POST;
elseif (isset($_GET['edit'])) {
    $e = db()->prepare('SELECT * FROM users WHERE id = ?');
    $e->execute([(int) $_GET['edit']]);
    $editing = $e->fetch() ?: null;
}
$showForm = $editing !== null || isset($_GET['new']);

$title = 'People & roles';
require __DIR__ . '/../components/app_open.php';
?>
<div class="page-head"><div>
  <h1 class="title">People &amp; roles</h1>
</div><div class="actions"><a class="btn inline" href="<?= base_url('users?new=1') ?>">Add a person</a></div></div>
<div class="with-side"><div>

<?php if ($showForm): $e = $editing ?? ['active' => 1, 'role' => 'support']; ?>
<dialog class="sheet sheet-right" id="sheet-person" aria-labelledby="sp-h" data-autoopen data-close-href="<?= base_url('users' . ($pgParams ? '?' . http_build_query($pgParams) : '')) ?>">
<button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button>
<form method="post">
  <h2 id="sp-h"><?= !empty($e['id']) ? 'Edit person' : 'Add a person' ?></h2>
  <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <input type="hidden" name="id" value="<?= h($e['id'] ?? '') ?>">
  <div class="grid2">
    <div class="form-group"><label class="form-label">First name</label><input class="form-input" name="first_name" required value="<?= h($e['first_name'] ?? '') ?>"></div>
    <div class="form-group"><label class="form-label">Middle name</label><input class="form-input" name="middle_name" value="<?= h($e['middle_name'] ?? '') ?>"></div>
    <div class="form-group"><label class="form-label">Last name</label><input class="form-input" name="last_name" required value="<?= h($e['last_name'] ?? '') ?>"></div>
    <div class="form-group"><label class="form-label">Email</label><input class="form-input" type="email" name="email" required value="<?= h($e['email'] ?? '') ?>"></div>
    <div class="form-group"><label class="form-label">What can they do?</label>
      <select class="form-input" name="role"><?php foreach (ROLES as $r): if ($r === 'superadmin' && $user['role'] !== 'superadmin' && ($e['role'] ?? '') !== 'superadmin') continue; ?><option value="<?= h($r) ?>" <?= ($e['role'] ?? '') === $r ? 'selected' : '' ?>><?= h(ROLE_LABELS[$r] ?? $r) ?></option><?php endforeach ?></select></div>
    <div class="form-group"><label class="form-label">Department</label>
      <select class="form-input" name="department_id"><option value="">—</option>
        <?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= ($e['department_id'] ?? '') == $d['id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select></div>
    <div class="form-group"><label class="form-label">Position</label>
      <select class="form-input" name="position_id"><option value="">—</option>
        <?php $dn = array_column($depts, 'name', 'id'); foreach ($positions as $i => $p): if ($i === 0 || $positions[$i - 1]['department_id'] !== $p['department_id']): ?><?= $i ? '</optgroup>' : '' ?><optgroup label="<?= h($dn[$p['department_id']] ?? '') ?>"><?php endif ?><option value="<?= $p['id'] ?>" <?= ($e['position_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= h($p['title']) ?><?= $p['holder_name'] ? ' — ' . h($p['holder_name']) : '' ?></option><?php endforeach; if ($positions): ?></optgroup><?php endif ?></select><p class="help">Optional. Must be in the person's department; used for their checklist.</p></div>
    <?php $self = !empty($e['id']) && (int) $e['id'] === (int) $user['id'];
          $locked = !empty($e['id']) && !$self && in_array($e['role'] ?? '', ['admin', 'superadmin'], true) && $user['role'] !== 'superadmin'; ?>
    <div class="form-group"><label class="form-label"><?= !empty($e['id']) ? 'New password' : 'Starting password' ?></label>
      <?php if ($self): ?><p class="help">Change your own password in <a href="<?= base_url('settings') ?>">Settings</a>.</p>
      <?php elseif ($locked): ?><p class="help">Only the Superadmin can reset another admin's password.</p>
      <?php else: ?><input class="form-input" type="password" name="password" minlength="8" autocomplete="new-password"><p class="help"><?= !empty($e['id']) ? 'Leave blank to keep the current one. They can change it in Settings.' : 'At least 8 characters. They can change it in Settings.' ?></p><?php endif ?></div>
    <div class="form-group"><label class="form-label">Account</label>
      <label><input type="checkbox" name="active" value="1" <?= !empty($e['active']) ? 'checked' : '' ?>> Can sign in</label></div>
  </div>
  <div class="sheet-buttons"><button class="btn ghost inline" type="button" data-close>Cancel</button><button class="btn inline" type="submit">Save</button></div>
</form>
</dialog>
<?php endif ?>

<form class="toolbar" method="get"><input class="form-input" name="q" placeholder="Search by name or email" value="<?= h($q) ?>"><button class="btn inline" type="submit">Search</button></form>
<div class="panel table-wrap tight"><table class="tbl">
  <tr><th>Name</th><th>Can do</th><th>Department</th><th>Last sign-in</th><th>Account</th><th></th></tr>
  <?php foreach ($users as $u): ?>
  <tr>
    <td><span class="person"><?= avatar($u['first_name'] . ' ' . $u['last_name']) ?><span><b><?= h($u['first_name'] . ' ' . $u['last_name']) ?></b><span class="muted"><?= h($u['email']) ?></span></span></span></td><td><?= h(strtok(ROLE_LABELS[$u['role']] ?? $u['role'], ':')) ?></td>
    <td><?= h($u['dept'] ?? '—') ?></td><td class="muted"><?= h($u['last_login_at'] ? date('j M, H:i', strtotime($u['last_login_at'])) : 'never') ?></td>
    <td><span class="badge <?= $u['active'] ? '' : 'off' ?>"><?= $u['active'] ? 'active' : 'turned off' ?></span></td>
    <td><div class="row-actions"><a class="btn ghost inline sm" href="<?= base_url('users?edit=' . $u['id']) ?>">Edit</a></div></td>
  </tr>
  <?php endforeach ?>
</table></div>
<?php require __DIR__ . '/../components/pager.php'; ?>
</div>
<?php
$acc = db()->query("SELECT SUM(active = 1), SUM(active = 0), SUM(active = 1 AND last_login_at >= NOW() - INTERVAL 7 DAY), SUM(active = 1 AND last_login_at IS NULL) FROM users")->fetch(PDO::FETCH_NUM);
$byRole = db()->query("SELECT role, COUNT(*) FROM users WHERE active = 1 GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<aside class="side-panel" aria-label="About accounts">
  <?= glance('Accounts', [['Active', (string) (int) $acc[0]], ['Turned off', (string) (int) $acc[1]], ['Signed in this week', (string) (int) $acc[2]],
      ['Never signed in', (int) $acc[3] ? status_label((int) $acc[3] . ' ' . ((int) $acc[3] === 1 ? 'person' : 'people'), 'warn') : '0']], true) ?>
  <?= glance('People by role', array_map(fn($r) => [$r === 'support' ? 'Staff' : ucfirst($r), (int) ($byRole[$r] ?? 0)], ROLES)) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
