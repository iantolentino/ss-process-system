<?php
require_once __DIR__ . '/../../backend/services/documents.php';   // can_edit_docs()
$user = require_login();
$pdo = db();

// Active documents overdue or due for review within 30 days.
$due = $pdo->query("SELECT id, type, title, review_due, review_due < CURDATE() AS overdue FROM documents
                    WHERE status = 'active' AND " . secret_sql($user, 'documents', 'owner_id') . " AND review_due IS NOT NULL AND review_due <= CURDATE() + INTERVAL 30 DAY
                    ORDER BY review_due LIMIT 10")->fetchAll();
// Documents this person is asked to read and has not confirmed yet (current version only).
$toRead = $pdo->prepare("SELECT d.id, d.type, d.title FROM documents d LEFT JOIN acknowledgements k ON k.version_id = d.current_version_id AND k.user_id = ?
                         WHERE d.status = 'active' AND " . secret_sql($user, 'd', 'owner_id') . " AND d.ack_required = 1 AND k.user_id IS NULL ORDER BY d.title LIMIT 20");
$toRead->execute([$user['id']]);
$toRead = $toRead->fetchAll();
// Comments that @mention this person, last 14 days (an email for this comes later). Only items they may still see.
$mentions = $pdo->prepare("SELECT c.entity, c.entity_id, c.created_at, CONCAT(u.first_name, ' ', u.last_name) AS who, COALESCE(d.title, p.name) AS title
    FROM comment_mentions m JOIN comments c ON c.id = m.comment_id JOIN users u ON u.id = c.user_id
    LEFT JOIN documents d ON c.entity = 'document' AND d.id = c.entity_id AND " . secret_sql($user, 'd', 'owner_id') . "
    LEFT JOIN processes p ON c.entity = 'process' AND p.id = c.entity_id AND " . secret_sql($user, 'p', 'created_by') . "
    WHERE m.user_id = ? AND c.deleted_at IS NULL AND c.created_at > NOW() - INTERVAL 14 DAY AND COALESCE(d.id, p.id) IS NOT NULL ORDER BY c.id DESC LIMIT 10");
$mentions->execute([$user['id']]);
$mentions = $mentions->fetchAll();
$isDocEditor = can_edit_docs($user);

// One plain sentence per role: what you can do here.
$roleText = [
    'superadmin' => ['Superadmin', 'You can see and do everything, including private and confidential items.'],
    'admin' => ['Admin', 'You approve what managers and officers send, manage people, and can add or change anything.'],
    'manager' => ['Manager', 'You can add and update your own policies and forms, and your department\'s processes. An admin approves them before staff see them.'],
    'officer' => ['Officer', 'You can add and update your own policies and forms, and your department\'s processes. An admin approves them before staff see them.'],
    'executive' => ['Executive', 'You can read every published process, policy and form.'],
    'support' => ['Staff', 'You can read every published process, policy and form, and suggest a change when something is wrong.'],
][$user['role']] ?? [ucfirst($user['role']), ''];

$title = 'Home';
require __DIR__ . '/../components/app_open.php';
?>
<div class="page-head"><div>
  <h1 class="title" data-animate>Welcome, <?= h($user['first_name']) ?></h1>
</div></div>

<div class="panel role-box" data-animate>
  <p><span class="badge"><?= h($roleText[0]) ?></span> <?= h($roleText[1]) ?></p>
</div>

<?php if ($mentions): ?>
<div class="panel c-blue" data-animate>
  <h2>You were mentioned</h2>
  <ul class="plain" data-results="mentions"><?php foreach ($mentions as $m): ?><li><b><?= h($m['who']) ?></b> mentioned you on <a href="<?= base_url($m['entity'] . '?id=' . $m['entity_id'] . '#comments') ?>"><?= h($m['title']) ?></a> <span class="muted">· <?= h(substr($m['created_at'], 0, 16)) ?></span></li><?php endforeach ?></ul>
</div>
<?php endif ?>
<?php if (!$toRead && !$mentions && !($isDocEditor && $due)): ?>
<div class="empty" data-animate>You are all caught up. Use the menu on the left to find a process, policy or form.</div>
<?php endif ?>
<?php if ($toRead): ?>
<div class="panel" id="read" data-animate>
  <h2>Please read and confirm</h2>
  <p class="help">Open each document, read it, then press “I have read and understood this”.</p>
  <ul class="plain"><?php foreach ($toRead as $d): ?><li><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></li><?php endforeach ?></ul>
</div>
<?php endif ?>

<?php if ($isDocEditor && $due): ?>
<div class="panel" id="review" data-animate>
  <h2>Documents to review</h2>
  <p class="help">Open each one, check it is still right, and upload a new version if something changed.</p>
  <div class="table-wrap"><table class="tbl">
    <?php foreach ($due as $d): ?>
    <tr><td><a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></td><td><?= type_badge($d['type']) ?></td>
      <td><span class="badge <?= $d['overdue'] ? 'warn' : 'off' ?>"><?= $d['overdue'] ? 'Overdue since ' : 'Due ' ?><?= h($d['review_due']) ?></span></td></tr>
    <?php endforeach ?>
  </table></div>
</div>
<?php endif ?>

<?php require __DIR__ . '/../components/app_close.php';
