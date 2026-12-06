<?php
require_once __DIR__ . '/../../backend/services/documents.php';   // can_edit_docs()
$user = require_login();
$pdo = db();

// Active documents overdue or due for review within 30 days, that this person can update
// (same rule as can_manage_doc(): admins every document, managers and officers their own).
$ownOnly = is_admin($user) ? '' : ' AND owner_id = ' . (int) $user['id'];
$due = $pdo->query("SELECT id, type, title, review_due, review_due < CURDATE() AS overdue FROM documents
                    WHERE status = 'active' AND " . secret_sql($user, 'documents', 'owner_id') . "$ownOnly AND review_due IS NOT NULL AND review_due <= CURDATE() + INTERVAL 30 DAY
                    ORDER BY review_due LIMIT 10")->fetchAll();
// Documents this person is asked to read and has not confirmed yet (current version only).
// The person who uploaded the version in force is not asked to confirm it.
$toRead = $pdo->prepare("SELECT d.id, d.type, d.title FROM documents d JOIN document_versions cv ON cv.id = d.current_version_id
                         LEFT JOIN acknowledgements k ON k.version_id = d.current_version_id AND k.user_id = ?
                         WHERE d.status = 'active' AND " . secret_sql($user, 'd', 'owner_id') . " AND d.ack_required = 1 AND k.user_id IS NULL AND cv.uploaded_by <> ? ORDER BY d.title LIMIT 20");
$toRead->execute([$user['id'], $user['id']]);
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

// Every department with its number of live processes this person may see.
$depts = $pdo->query("SELECT d.id, d.name, d.slug, (SELECT COUNT(*) FROM processes p WHERE p.department_id = d.id AND p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . ") AS n FROM departments d ORDER BY d.sort")->fetchAll();

$title = 'Home';
require __DIR__ . '/../components/app_open.php';
?>
<div class="page-head"><div>
  <h1 class="title" data-animate>Welcome, <?= h($user['first_name']) ?></h1>
</div></div>

<div class="with-side"><div>
<?php // One tile per thing that may need this person: [show?, number, words, link, colour, icon].
$tiles = [
    [is_admin($user), (int) ($waitingCount ?? 0), 'to approve', base_url('approvals'), 'rose', 'check'],
    [true, count($toRead), 'to read', '#read', 'blue', 'eye'],
    [(bool) $mentions, count($mentions), 'mentions', '#mentions', 'violet', 'users'],
    [true, count($fresh), 'new this week', '#new', 'green', 'copy'],
    [$isDocEditor, count($due), 'to review', '#review', 'amber', 'clock'],
]; ?>
<div class="stats" data-animate><?php foreach ($tiles as [$show, $n, $words, $href, $col, $ic]): if (!$show) continue; ?>
  <a class="stat c-<?= $col ?><?= $n ? '' : ' zero' ?>" href="<?= h($href) ?>"><span class="stat-ico"><?= icon($ic) ?></span><span class="stat-text"><b><?= $n ?></b><span><?= h($words) ?></span></span></a><?php endforeach ?>
</div>

<div class="home-grid">
<?php if ($mentions): ?><div class="panel" id="mentions" data-animate>
  <h2>You were mentioned</h2>
  <ul class="plain" data-results="mentions"><?php foreach ($mentions as $m): ?><li><b><?= h($m['who']) ?></b> mentioned you on <a href="<?= base_url($m['entity'] . '?id=' . $m['entity_id'] . '#comments') ?>"><?= h($m['title']) ?></a> <span class="muted">· <?= h(date('j M, H:i', strtotime($m['created_at']))) ?></span></li><?php endforeach ?></ul>
</div>
<?php endif ?>
<?php if ($toRead): ?>
<div class="panel" id="read" data-animate>
  <h2>Please read and confirm</h2>
  <ul class="plain rows"><?php foreach ($toRead as $d): ?><li><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></li><?php endforeach ?></ul>
</div>
<?php endif ?>

<?php if ($fresh): ?>
<div class="panel" id="new" data-animate>
  <h2>New this week</h2>
  <ul class="plain rows" data-results="fresh"><?php foreach ($fresh as $n): ?><li><?= $n['kind'] === 'document' ? type_badge($n['type']) : '<span class="badge">Process</span>' ?> <a href="<?= base_url($n['kind'] . '?id=' . $n['id']) ?>"><?= h($n['title']) ?></a> <span class="muted meta"><?= $n['is_new'] ? 'new' : 'updated' ?> <?= h(date('j M', strtotime($n['at']))) ?></span></li><?php endforeach ?></ul>
</div>
<?php endif ?>

<?php if ($isDocEditor && $due): ?>
<div class="panel" id="review" data-animate>
  <h2>Documents to review</h2>
  <ul class="plain rows"><?php foreach ($due as $d): ?><li><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a> <span class="badge meta <?= $d['overdue'] ? 'warn' : 'off' ?>"><?= $d['overdue'] ? 'Overdue ' : 'Due ' ?><?= h(date('j M', strtotime($d['review_due']))) ?></span></li><?php endforeach ?></ul>
</div>
<?php endif ?>

</div>
<?php if (!$toRead && !$mentions && !$fresh && !($isDocEditor && $due)) echo empty_state('You are all caught up.'); ?>

<div class="panel" data-animate>
  <h2>Departments</h2>
  <div class="dept-links"><?php foreach ($depts as $d): ?>
    <a href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><span><?= h($d['name']) ?></span><b title="Processes"><?= (int) $d['n'] ?></b></a><?php endforeach ?>
  </div>
</div>
</div>
<?php
// Library at a glance: published items this person may see (same visibility rules as the lists).
[$lv, $la] = doc_visibility_sql($user);
$lc = $pdo->prepare("SELECT COUNT(*) FROM documents d WHERE d.status = 'active' AND $lv");
$lc->execute($la);
$libDocs = (int) $lc->fetchColumn();
$libProcs = (int) $pdo->query("SELECT COUNT(*) FROM processes p WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by'))->fetchColumn();
$libTerms = (int) $pdo->query('SELECT COUNT(*) FROM glossary')->fetchColumn();
if (!is_admin($user) && is_creator($user)) {   // managers and officers: their own changes still waiting
    $w = $pdo->prepare("SELECT (SELECT COUNT(*) FROM document_versions WHERE approval = 'pending' AND uploaded_by = ?) + (SELECT COUNT(*) FROM process_versions WHERE approval = 'pending' AND created_by = ?)");
    $w->execute([$user['id'], $user['id']]);
    $myWaiting = (int) $w->fetchColumn();
}
?>
<aside class="side-panel" aria-label="Library at a glance">
  <div class="panel"><h2>Library at a glance</h2><ul class="about">
    <li><small>Published documents</small><?= $libDocs ?></li>
    <li><small>Published processes</small><?= $libProcs ?></li>
    <?php if (is_admin($user)): ?><li><small>Waiting for approval</small><?= (int) $waitingCount ?></li>
    <?php elseif (isset($myWaiting)): ?><li><small>Your changes waiting for approval</small><?= $myWaiting ?></li><?php endif ?>
    <li><small>Glossary terms</small><?= $libTerms ?></li>
  </ul></div>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
