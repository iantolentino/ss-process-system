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
// Published in the last 7 days (new or a new version), only what this person may see. Newest first.
$fresh = $pdo->query("SELECT * FROM (
    SELECT 'document' AS kind, d.id, d.type, d.title, (SELECT COUNT(*) FROM document_versions x WHERE x.document_id = d.id AND x.approval = 'approved') = 1 AS is_new, COALESCE(v.decided_at, v.uploaded_at) AS at
      FROM documents d JOIN document_versions v ON v.id = d.current_version_id
      WHERE d.status = 'active' AND " . secret_sql($user, 'd', 'owner_id') . " AND COALESCE(v.decided_at, v.uploaded_at) > NOW() - INTERVAL 7 DAY
    UNION ALL
    SELECT 'process', p.id, NULL, p.name, (SELECT COUNT(*) FROM process_versions x WHERE x.process_id = p.id AND x.approval = 'approved') = 1, COALESCE(v.decided_at, v.created_at)
      FROM processes p JOIN process_versions v ON v.id = p.current_version_id
      WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . " AND COALESCE(v.decided_at, v.created_at) > NOW() - INTERVAL 7 DAY
  ) x ORDER BY at DESC LIMIT 8")->fetchAll();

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
  <p class="lead" data-animate><span class="badge"><?= h($roleText[0]) ?></span> <?= h($roleText[1]) ?></p>
</div></div>

<?php // One tile per thing that may need this person: [show?, number, words, link, colour, icon].
$tiles = [
    [is_admin($user), (int) ($waitingCount ?? 0), 'to approve', base_url('approvals'), 'rose', 'check'],
    [true, count($toRead), 'to read', '#read', 'blue', 'eye'],
    [(bool) $mentions, count($mentions), 'mentions', '#mentions', 'violet', 'users'],
    [true, count($fresh), 'new this week', '#new', 'green', 'copy'],
    [$isDocEditor, count($due), 'to review', '#review', 'amber', 'clock'],
]; ?>
<div class="stats" data-animate><?php foreach ($tiles as [$show, $n, $words, $href, $col, $ic]): if (!$show) continue; ?>
  <a class="stat c-<?= $col ?><?= $n ? '' : ' zero' ?>" href="<?= h($href) ?>"><span class="stat-ico"><?= icon($ic) ?></span><b><?= $n ?></b><span><?= h($words) ?></span></a><?php endforeach ?>
</div>

<div class="home-grid">
<?php if ($mentions): ?><div class="panel c-blue" id="mentions" data-animate>
  <h2>You were mentioned</h2>
  <ul class="plain" data-results="mentions"><?php foreach ($mentions as $m): ?><li><b><?= h($m['who']) ?></b> mentioned you on <a href="<?= base_url($m['entity'] . '?id=' . $m['entity_id'] . '#comments') ?>"><?= h($m['title']) ?></a> <span class="muted">· <?= h(substr($m['created_at'], 0, 16)) ?></span></li><?php endforeach ?></ul>
</div>
<?php endif ?>
<?php if ($toRead): ?>
<div class="panel" id="read" data-animate>
  <h2>Please read and confirm</h2>
  <p class="help">Open each document, read it, then press “I have read and understood this”.</p>
  <ul class="plain"><?php foreach ($toRead as $d): ?><li><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></li><?php endforeach ?></ul>
</div>
<?php endif ?>

<?php if ($fresh): ?>
<div class="panel" id="new" data-animate>
  <h2>New this week</h2>
  <ul class="plain" data-results="fresh"><?php foreach ($fresh as $n): ?><li><?= $n['kind'] === 'document' ? type_badge($n['type']) : '<span class="badge">Process</span>' ?> <a href="<?= base_url($n['kind'] . '?id=' . $n['id']) ?>"><?= h($n['title']) ?></a> <span class="muted">· <?= $n['is_new'] ? 'new' : 'updated' ?> <?= h(substr($n['at'], 0, 10)) ?></span></li><?php endforeach ?></ul>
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

</div>
<?php if (!$toRead && !$mentions && !$fresh && !($isDocEditor && $due)) echo empty_state('You are all caught up.', base_url('process-library'), 'Browse processes'); ?>

<?php require __DIR__ . '/../components/app_close.php';
