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
// The person who uploaded the version in force is not asked to confirm it. Newest first, so a new one is never cut off by the limit.
$toRead = $pdo->prepare("SELECT d.id, d.type, d.title FROM documents d JOIN document_versions cv ON cv.id = d.current_version_id
                         LEFT JOIN acknowledgements k ON k.version_id = d.current_version_id AND k.user_id = ?
                         WHERE d.status = 'active' AND " . secret_sql($user, 'd', 'owner_id') . " AND d.ack_required = 1 AND k.user_id IS NULL AND cv.uploaded_by <> ? ORDER BY cv.id DESC LIMIT 20");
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

// Admins: the oldest changes waiting for approval (the Superadmin also approves private and confidential items).
$waiting = [];
if (is_admin($user)) {
    $sc = $user['role'] === 'superadmin' ? '1=1' : "x.visibility = 'everyone'";
    $waiting = $pdo->query("SELECT * FROM (
        SELECT 'document' AS kind, v.id AS vid, x.type, x.title, v.version_no, v.uploaded_at AS at, CONCAT(u.first_name, ' ', u.last_name) AS who FROM document_versions v JOIN documents x ON x.id = v.document_id JOIN users u ON u.id = v.uploaded_by WHERE v.approval = 'pending' AND $sc
        UNION ALL
        SELECT 'process', v.id, 'process', x.name, v.version_no, v.created_at, CONCAT(u.first_name, ' ', u.last_name) FROM process_versions v JOIN processes x ON x.id = v.process_id JOIN users u ON u.id = v.created_by WHERE v.approval = 'pending' AND $sc
    ) w ORDER BY at LIMIT 5")->fetchAll();
}

$title = 'Home';
require __DIR__ . '/../components/app_open.php';
?>
<?php
$hour = (int) date('G');
$todo = count($waiting) + count($toRead) + count($mentions) + ($isDocEditor ? count($due) : 0);
// The to-do list shows 5 rows; the rest fold away behind "Show all" (still in the page).
$rowN = 0;
$more = function () use (&$rowN) { return ++$rowN > 5 ? ' hidden data-more' : ''; };
$btn = fn(string $href, string $label, bool $main = false) => '<a class="btn ' . ($main ? '' : 'ghost ') . 'inline sm" href="' . h(base_url($href)) . '">' . h($label) . '</a>';
?>
<div class="page-head home-head"><div>
  <p class="muted"><?= h(date('l, j F')) ?></p>
  <h1 class="title"><?= $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening') ?>, <?= h($user['first_name']) ?></h1>
</div><?php if ($isDocEditor): ?><div class="actions"><a class="btn inline" href="<?= base_url('policies?add=1') ?>"><?= icon('plus') ?>Add document</a></div><?php endif ?></div>

<div class="with-side"><div>
<div class="panel todo" id="todo">
  <h2>Pending to Review <?= $todo ? status_label((string) $todo) : '' ?></h2>
  <?php if ($todo): ?>
  <ul class="plain rows">
  <?php foreach ($waiting as $w): ?>
    <li data-todo="approve"<?= $more() ?>><span class="todo-kind"><?= status_label('Approve', 'warn') ?></span><span class="todo-what"><b><?= h($w['title']) ?></b> <span class="muted">· <?= h($w['type']) ?> v<?= h($w['version_no']) ?> from <?= h($w['who']) ?></span></span><span class="todo-btns"><?= $btn('approvals', 'Review') ?><form method="post" action="<?= base_url('approvals') ?>"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="kind" value="<?= h($w['kind']) ?>"><input type="hidden" name="vid" value="<?= (int) $w['vid'] ?>"><input type="hidden" name="back" value="dashboard"><button class="btn go inline sm" name="decision" value="approve">Approve</button></form></span></li>
  <?php endforeach ?>
  <?php foreach ($toRead as $d): ?>
    <li data-todo="read"<?= $more() ?>><span class="todo-kind"><?= status_label('Read & confirm') ?></span><span class="todo-what"><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></span><a class="btn go inline sm" href="<?= h(base_url('document?id=' . $d['id'] . '#confirm')) ?>">Read &amp; confirm</a></li>
  <?php endforeach ?>
  <?php foreach ($mentions as $m): ?>
    <li data-todo="mention" data-results="mentions"<?= $more() ?>><span class="todo-kind"><?= status_label('Mention', 'ok') ?></span><span class="todo-what"><b><?= h($m['who']) ?></b> mentioned you on <a href="<?= base_url($m['entity'] . '?id=' . $m['entity_id'] . '#comments') ?>"><?= h($m['title']) ?></a> <span class="muted">· <?= h(date('j M, H:i', strtotime($m['created_at']))) ?></span></span><?= $btn($m['entity'] . '?id=' . $m['entity_id'] . '#comments', 'Open') ?></li>
  <?php endforeach ?>
  <?php if ($isDocEditor) foreach ($due as $d): ?>
    <li data-todo="review"<?= $more() ?>><span class="todo-kind"><?= status_label(($d['overdue'] ? 'Overdue ' : 'Check by ') . date('j M', strtotime($d['review_due'])), $d['overdue'] ? 'bad' : 'warn') ?></span><span class="todo-what"><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a></span><?= $btn('document?id=' . $d['id'], 'Open') ?></li>
  <?php endforeach ?>
  </ul>
  <div class="todo-foot">
    <?php if ($todo > 5): ?><button class="btn ghost inline sm" type="button" data-todo-more>Show all <?= $todo ?></button><?php endif ?>
    <?php if ((int) ($waitingCount ?? 0)): ?><a class="btn inline sm" href="<?= base_url('approvals') ?>">See all <?= (int) $waitingCount ?> waiting for approval</a><?php endif ?>
  </div>
  <?php else: ?><?= empty_state('You are all caught up. Nothing needs you today.') ?><?php endif ?>
</div>

<h2 class="home-sub">Departments</h2>
<div class="dept-tiles">
  <?php foreach ($depts as $d): ?>
  <a class="dept-tile c-<?= dept_color((int) $d['id']) ?>" href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><span class="swatch" aria-hidden="true"><?= h(dept_initials($d['name'])) ?></span>
    <span><?= h($d['name']) ?><small class="muted"><?= (int) $d['n'] ?> process<?= $d['n'] == 1 ? '' : 'es' ?></small></span></a>
  <?php endforeach ?>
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
  <?php // At a glance as stat tiles (owner, 15 Dec). ?>
  <?php $stats = array_merge([['Documents', $libDocs, 'policies'], ['Processes', $libProcs, 'process-library']],
      is_admin($user) ? [['Waiting for approval', (int) $waitingCount, 'approvals']] : (isset($myWaiting) ? [['Your changes waiting', $myWaiting, '']] : []),
      [['Glossary terms', $libTerms, 'glossary']]); ?>
  <section aria-labelledby="h-glance"><h2 id="h-glance" class="home-sub">At a glance</h2>
    <div class="stat-grid"><?php foreach ($stats as [$k, $n, $href]): ?>
      <<?= $href ? 'a href="' . h(base_url($href)) . '"' : 'div' ?> class="panel stat<?= $k === 'Waiting for approval' && $n ? ' warn' : '' ?>"><span><?= h($k) ?></span><b><?= (int) $n ?></b></<?= $href ? 'a' : 'div' ?>>
    <?php endforeach ?></div></section>
  <?= glance('New this week', $fresh
      ? array_map(fn($n) => [h(($n['kind'] === 'document' ? ucfirst($n['type']) : 'Process') . ' · ' . date('j M', strtotime($n['at']))), '<a href="' . h(base_url($n['kind'] . '?id=' . $n['id'])) . '">' . h($n['title']) . '</a>'], $fresh)
      : [['Last 7 days', 'Nothing new']], true) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
