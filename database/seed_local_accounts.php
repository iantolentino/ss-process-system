<?php
// LOCAL ONLY: php database/seed_local_accounts.php
// Creates (or resets) one account per role from authentication/local_accounts.php, for the quick sign-in buttons on the
// local login page. Managers and officers go in Client Success so they can edit processes. Each change is written to audit_log.
require __DIR__ . '/../backend/bootstrap.php';
require __DIR__ . '/../authentication/local_accounts.php';

if (env('APP_ENV') !== 'local') exit("refusing: APP_ENV is not local\n");
$pdo = db();
$dept = (int) $pdo->query("SELECT id FROM departments WHERE slug = 'client-success'")->fetchColumn() ?: null;
$hash = password_hash(LOCAL_PASSWORD, PASSWORD_DEFAULT);
foreach (LOCAL_ACCOUNTS as $role => $email) {
    $d = in_array($role, ['manager', 'officer'], true) ? $dept : null;
    $s = $pdo->prepare('SELECT id, role, department_id, active FROM users WHERE email = ?');
    $s->execute([$email]);
    $before = $s->fetch() ?: null;
    if ($before) {
        $pdo->prepare('UPDATE users SET role = ?, department_id = ?, active = 1, password_hash = ? WHERE id = ?')->execute([$role, $d, $hash, $before['id']]);
        $id = (int) $before['id'];
    } else {
        $pdo->prepare('INSERT INTO users (first_name, middle_name, last_name, email, role, department_id, position_id, active, password_hash) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute(['Local', '', ucfirst($role), $email, $role, $d, null, 1, $hash]);
        $id = (int) $pdo->lastInsertId();
    }
    audit(null, $before ? 'update' : 'create', 'user', $id, $before, ['email' => $email, 'role' => $role, 'department_id' => $d, 'active' => 1, 'reason' => 'local test account (seed_local_accounts.php)']);
    echo ($before ? 'reset   ' : 'created ') . "$role  $email\n";
}
echo 'Password for all: ' . LOCAL_PASSWORD . "\n";
