<?php
// One search box for everything a person may read: documents, processes and glossary terms.
// shortcut: matches titles, categories and process text (steps included); it does not look inside uploaded files.
require_once __DIR__ . '/../../backend/services/documents.php';
require_once __DIR__ . '/../../backend/services/processes.php';
$user = require_login();

$q = mb_substr(trim($_GET['q'] ?? ''), 0, 100);
$docs = $procs = $terms = $depts = [];
if (mb_strlen($q) >= 2) {
    $like = "%$q%";
    // Departments first: typing "IT" should offer the IT department before every document that mentions it.
    // Matches the initials ("IT", "HR") or the start of a word; only when none do, matches inside a word ("ance" -> Finance).
    $all = db()->query("SELECT d.id, d.name, d.slug, (SELECT COUNT(*) FROM processes p WHERE p.department_id = d.id AND " . secret_sql($user, 'p', 'created_by') . " AND p.status = 'active' AND p.kind = 'process') AS n FROM departments d ORDER BY d.sort")->fetchAll();
    $inside = [];
    foreach ($all as $d) {
        $words = array_filter(preg_split('/[^\p{L}]+/u', $d['name'], -1, PREG_SPLIT_NO_EMPTY), fn($w) => !in_array(mb_strtolower($w), ['and', 'of'], true));
        $initials = implode('', array_map(fn($w) => mb_substr($w, 0, 1), $words));
        if (mb_stripos($initials, $q) === 0 || preg_match('/(^|[^\p{L}])' . preg_quote($q, '/') . '/iu', $d['name'])) $depts[] = $d;
        elseif (mb_stripos($d['name'], $q) !== false) $inside[] = $d;
    }
    $depts = $depts ?: $inside;
    [$vis, $visArgs] = doc_visibility_sql($user);
    // Title and category, and the words inside the current file (document_versions.content_text, migration 012). Title matches first.
    $st = db()->prepare("SELECT d.id, d.type, d.title, d.category, d.status, (d.title LIKE ? OR d.category LIKE ?) AS in_title, v.content_text
                         FROM documents d LEFT JOIN document_versions v ON v.id = d.current_version_id WHERE $vis
                         AND (d.title LIKE ? OR d.category LIKE ? OR v.content_text LIKE ?) ORDER BY in_title DESC, d.title LIMIT 30");
    $st->execute([$like, $like, ...$visArgs, $like, $like, $like]);
    $docs = $st->fetchAll();
    // Same rule as the Processes page: drafts are shown to admins only, templates are never search results.
    $st = db()->prepare("SELECT p.id, p.name, p.purpose, p.status, d.name AS dept FROM processes p JOIN departments d ON d.id = p.department_id
                         LEFT JOIN process_versions v ON v.id = p.current_version_id
                         WHERE p.status IN (" . (is_admin($user) ? "'active','draft'" : "'active'") . ") AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . "
                         AND (p.name LIKE ? OR p.purpose LIKE ? OR CONVERT(v.snapshot USING utf8mb4) LIKE ?) ORDER BY p.name LIMIT 30");
    // JSON columns compare byte for byte (case-sensitive); CONVERT gives the normal case-insensitive text match.
    $st->execute([$like, $like, $like]);
    $procs = $st->fetchAll();
    $st = db()->prepare('SELECT term, definition FROM glossary WHERE term LIKE ? OR definition LIKE ? ORDER BY term LIMIT 30');
    $st->execute([$like, $like]);
    $terms = $st->fetchAll();
}

$title = 'Search';
require __DIR__ . '/../components/app_open.php';
$draft = fn(array $r) => $r['status'] === 'active' ? '' : ' <span class="badge off">' . h(STATUS_WORDS[$r['status']] ?? $r['status']) . '</span>';
?>
<div class="page-head"><div>
  <h1 class="title">Search</h1>
</div></div>
<div class="with-side"><div>
<form class="toolbar" method="get" role="search">
  <input class="form-input" type="search" name="q" placeholder="e.g. leave, invoice, onboarding" aria-label="Search" value="<?= h($q) ?>" autofocus>
  <button class="btn inline" type="submit">Search</button>
</form>

<?php if (mb_strlen($q) < 2): ?>
  <?= empty_state('Type at least two letters to search.') ?>
<?php elseif (!$depts && !$docs && !$procs && !$terms): ?>
  <?= empty_state("Nothing matched “{$q}”. Try a shorter or different word.", base_url('overview'), 'All departments') ?>
<?php else: ?>
  <?php if ($depts): ?><p class="section-title">Departments</p><div class="cards" data-results="departments">
    <?php foreach ($depts as $d): ?><a class="card" href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><h2><?= h($d['name']) ?></h2>
      <p><?= (int) $d['n'] ?> process<?= $d['n'] == 1 ? '' : 'es' ?></p></a><?php endforeach ?></div><?php endif ?>
  <?php if ($docs): ?><div class="panel"><h2>Policies and forms <span class="muted">· <?= count($docs) ?></span></h2>
    <ul class="plain" data-results="documents"><?php foreach ($docs as $d): ?><li><?= type_badge($d['type']) ?> <a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a>
      <?= $d['category'] !== '' ? '<span class="muted">' . h($d['category']) . '</span>' : '' ?><?= $draft($d) ?>
      <?php if (!$d['in_title'] && ($at = mb_stripos((string) $d['content_text'], $q)) !== false): $from = max(0, $at - 70); ?>
      <div class="snippet">…<?= h(mb_substr($d['content_text'], $from, $at - $from)) ?><mark><?= h(mb_substr($d['content_text'], $at, mb_strlen($q))) ?></mark><?= h(mb_substr($d['content_text'], $at + mb_strlen($q), 110)) ?>…</div><?php endif ?></li><?php endforeach ?></ul></div><?php endif ?>
  <?php if ($procs): ?><div class="panel"><h2>Processes <span class="muted">· <?= count($procs) ?></span></h2>
    <ul class="plain" data-results="processes"><?php foreach ($procs as $p): ?><li><a href="<?= base_url('process?id=' . $p['id']) ?>"><?= h($p['name']) ?></a>
      <span class="muted">(<?= h($p['dept']) ?>)</span><?= $draft($p) ?><div class="muted"><?= h(mb_strimwidth($p['purpose'], 0, 140, '…')) ?></div></li><?php endforeach ?></ul></div><?php endif ?>
  <?php if ($terms): ?><div class="panel"><h2>Glossary <span class="muted">· <?= count($terms) ?></span></h2>
    <ul class="plain" data-results="glossary"><?php foreach ($terms as $t): ?><li><strong><?= h($t['term']) ?></strong>: <?= h(mb_strimwidth($t['definition'], 0, 200, '…')) ?></li><?php endforeach ?></ul></div><?php endif ?>
<?php endif ?>
</div>
<?php
[$tv, $ta] = doc_visibility_sql($user);
$tc = db()->prepare("SELECT d.type, COUNT(*) FROM documents d WHERE d.status = 'active' AND $tv GROUP BY d.type");
$tc->execute($ta);
$byType = $tc->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<aside class="side-panel" aria-label="About this search">
  <?php if (mb_strlen($q) >= 2 && ($depts || $docs || $procs || $terms)): ?><?= glance('Results for “' . $q . '”', [['Documents', count($docs)], ['Processes', count($procs)], ['Glossary terms', count($terms)], ['Departments', count($depts)]]) ?><?php endif ?>
  <?= glance('Documents by type', array_map(fn($k) => [type_badge($k), (int) ($byType[$k] ?? 0)], array_keys(DOC_TYPES)), true) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
