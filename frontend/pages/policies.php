<?php
require_once __DIR__ . '/../../backend/services/documents.php';
$user = require_login();
$canEdit = can_edit_docs($user);
$type = isset(DOC_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : '';   // '' = all types

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) { error_page(403, 'You do not have access to this action.'); }
    try {
        $id = create_document($user, $_POST, $_FILES['file'] ?? []);
        flash(is_admin($user) ? 'Document created.' : 'Sent to an admin for approval. Staff will see it once it is approved.');
        redirect("document?id=$id");
    } catch (UserError $e) {
        $error = $e->getMessage();
        $type = isset(DOC_TYPES[$_POST['type'] ?? '']) ? $_POST['type'] : $type;
    }
}

$q = trim($_GET['q'] ?? '');
$cat = trim($_GET['category'] ?? '');
$deptF = (int) ($_GET['dept'] ?? 0);
[$vis, $visArgs] = doc_visibility_sql($user, isset($_GET['archived']));
$from = "FROM documents d LEFT JOIN document_versions v ON v.id = d.current_version_id LEFT JOIN departments dp ON dp.id = d.department_id WHERE $vis";
$args = $visArgs;
if ($type !== '') { $from .= ' AND d.type = ?'; $args[] = $type; }
// Per tab: how many there are, and how many were published in the last 7 days (so a new memo is not missed).
$tabCount = db()->prepare("SELECT d.type, COUNT(*) AS n, SUM(COALESCE(v.decided_at, v.uploaded_at) > NOW() - INTERVAL 7 DAY AND d.status = 'active') AS fresh
    FROM documents d LEFT JOIN document_versions v ON v.id = d.current_version_id WHERE $vis GROUP BY d.type");
$tabCount->execute($visArgs);
$tabCount = array_column($tabCount->fetchAll(), null, 'type');
if ($q !== '') { $from .= ' AND (d.title LIKE ? OR d.category LIKE ? OR v.content_text LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
if ($cat !== '') { $from .= ' AND d.category = ?'; $args[] = $cat; }
if ($deptF) { $from .= ' AND d.department_id = ?'; $args[] = $deptF; }
// Sortable columns (whitelisted). Dates sort newest first unless asked otherwise.
const SORTS = ['title' => 'd.title', 'type' => 'd.type', 'dept' => 'dp.name', 'effective' => 'v.effective_date', 'updated' => 'updated'];
$sort = isset(SORTS[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'title';
$dir = ($_GET['dir'] ?? (in_array($sort, ['effective', 'updated'], true) ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc';
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($args);
$pgTotal = (int) $cnt->fetchColumn();
const PER_PAGE = 50;
$pg = max(1, (int) ($_GET['p'] ?? 1));
$st = db()->prepare("SELECT d.id, d.type, d.title, d.category, dp.name AS dept, d.status, d.visibility, d.review_due, d.expires_on, d.audience, v.version_no, v.effective_date,
                            COALESCE(v.decided_at, v.uploaded_at) AS updated $from ORDER BY " . SORTS[$sort] . " $dir, d.title LIMIT " . (PER_PAGE + 1) . ' OFFSET ' . ($pg - 1) * PER_PAGE);
$st->execute($args);
$docs = $st->fetchAll();
$pgMore = count($docs) > PER_PAGE;
$docs = array_slice($docs, 0, PER_PAGE);
$pgPath = 'policies';
$filters = array_filter(['type' => $type, 'q' => $q, 'category' => $cat, 'dept' => $deptF ?: '', 'archived' => isset($_GET['archived']) ? 1 : '']);
$pgParams = $filters + array_filter(['sort' => $sort === 'title' ? '' : $sort, 'dir' => $_GET['dir'] ?? '']);
$depts = db()->query('SELECT id, name FROM departments ORDER BY sort')->fetchAll();
$cats = db()->query("SELECT DISTINCT category FROM documents WHERE category <> '' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$title = $type !== '' ? DOC_TYPES[$type] : 'Documents';
// No type and no filter: the types are in the menu; this page only starts a new document.
$landing = $type === '' && $q === '' && !$deptF && $cat === '' && !isset($_GET['archived']);
require __DIR__ . '/../components/app_open.php';
$url = fn(array $over) => base_url('policies' . (($p = http_build_query(array_filter(array_merge($pgParams, $over), fn($v) => $v !== '' && $v !== null))) ? "?$p" : ''));
$allN = array_sum(array_map(fn($c) => (int) $c['n'], $tabCount));
$allNew = array_sum(array_map(fn($c) => (int) $c['fresh'], $tabCount));
// Column header that sorts by $key; a second click reverses the order.
$th = function (string $key, string $label) use ($sort, $dir, $url) {
    $on = $sort === $key; $next = $on ? ($dir === 'asc' ? 'desc' : 'asc') : (in_array($key, ['effective', 'updated'], true) ? 'desc' : 'asc');
    return '<th' . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '><a class="sort" href="' . h($url(['sort' => $key, 'dir' => $next, 'p' => ''])) . '">'
        . h($label) . ($on ? ($dir === 'asc' ? ' ↑' : ' ↓') : '') . '</a></th>';
};
$chip = fn(string $label, string $value, string $key) => '<a class="chip" href="' . h($url([$key => '', 'p' => ''])) . '" aria-label="Remove filter ' . h($label) . '"><span>' . h($label) . ':</span> “' . h($value) . '” ×</a>';
?>
<?php if ($landing): ?>
<section class="landing c-green">
  <div class="landing-card">
    <span class="landing-icon"><?= icon('file') ?></span>
    <h1>Documents</h1>
    <p class="lead">Company policies, memos, manuals and forms. Every older version is kept.</p>
    <div class="type-tiles">
      <?php foreach (DOC_TYPES as $k => $label): $col = ['policy' => 'blue', 'memo' => 'amber', 'manual' => 'violet', 'form' => 'green'][$k]; ?>
      <a class="type-tile c-<?= $col ?>" href="<?= base_url('policies?type=' . $k) ?>"><b><?= (int) ($tabCount[$k]['n'] ?? 0) ?></b><span class="type-badge"><?= h($label) ?></span>
        <?php if (!empty($tabCount[$k]['fresh'])): ?><small class="muted"><?= (int) $tabCount[$k]['fresh'] ?> new this week</small><?php endif ?></a>
      <?php endforeach ?>
    </div>
    <?php if ($canEdit): ?><div class="landing-actions"><button class="btn inline" type="button" data-open="sheet-add"><?= icon('plus') ?>Add document</button></div><?php endif ?>
  </div>
</section>
<?php else: ?>
<div class="page-head"><h1 class="title"><?= h($title) ?></h1>
  <?php if ($canEdit): ?><button class="btn inline" type="button" data-open="sheet-add"><?= icon('plus') ?>Add a document</button><?php endif ?></div>
<div class="with-side"><div>
<form class="toolbar" method="get" data-autosubmit>
  <?php if ($type !== ''): ?><input type="hidden" name="type" value="<?= h($type) ?>"><?php endif ?>
  <?php if ($sort !== 'title'): ?><input type="hidden" name="sort" value="<?= h($sort) ?>"><input type="hidden" name="dir" value="<?= h($dir) ?>"><?php endif ?>
  <input class="form-input" type="search" name="q" placeholder="Search title, category or words in the document" aria-label="Search title, category or words in the document" value="<?= h($q) ?>">
  <select class="form-input" name="dept" aria-label="Department"><option value="">All departments</option>
    <?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= $d['id'] == $deptF ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select>
  <select class="form-input" name="category" aria-label="Category"><option value="">All categories</option>
    <?php foreach ($cats as $c): ?><option <?= $c === $cat ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach ?></select>
  <?php if ($canEdit): ?><label class="muted" style="align-self:center"><input type="checkbox" name="archived" value="1" <?= isset($_GET['archived']) ? 'checked' : '' ?>> show archived</label><?php endif ?>
  <button class="btn inline" type="submit">Search</button>
</form>
<?php if ($filters !== ($type !== '' ? ['type' => $type] : [])): ?>
<div class="chips" aria-label="Active filters">
  <?= $q !== '' ? $chip('Search', $q, 'q') : '' ?><?= $deptF ? $chip('Department', array_column($depts, 'name', 'id')[$deptF] ?? '?', 'dept') : '' ?>
  <?= $cat !== '' ? $chip('Category', $cat, 'category') : '' ?><?= isset($_GET['archived']) ? $chip('Showing', 'archived too', 'archived') : '' ?>
  <a class="linkbtn" href="<?= h(base_url('policies' . ($type !== '' ? '?type=' . $type : ''))) ?>">Clear all</a>
</div>
<?php endif ?>

<?php endif ?>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
<?php if ($canEdit): ?>
<dialog class="sheet" id="sheet-add" aria-labelledby="sa-h" <?= $error || isset($_GET['add']) ? 'data-autoopen' : '' ?>>
  <button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button><h2 id="sa-h">Add a document</h2>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <fieldset class="form-section"><legend>The document</legend>
      <div class="grid2">
        <div class="form-group"><label class="form-label">File</label><input class="form-input" type="file" name="file" required><p class="help"><?= h(implode(', ', DOC_EXT)) ?> · up to 20 MB</p></div>
        <div class="form-group"><label class="form-label">Title</label><input class="form-input" name="title" required value="<?= h($_POST['title'] ?? '') ?>"></div>
        <div class="form-group"><label class="form-label">Type</label>
        <select class="form-input" name="type" required><option value="">Choose a type…</option><?php foreach (DOC_TYPES as $k => $label): ?><option value="<?= $k ?>" <?= $k === $type ? 'selected' : '' ?>><?= h(ucfirst($k)) ?></option><?php endforeach ?></select></div>
        <div class="form-group"><label class="form-label">Starts to apply on</label><input class="form-input" type="date" name="effective_date" required value="<?= h($_POST['effective_date'] ?? date('Y-m-d')) ?>"></div>
      </div>
    </fieldset>
    <fieldset class="form-section"><legend>Where it belongs</legend>
      <div class="grid2">
        <div class="form-group"><label class="form-label">Department</label><select class="form-input" name="department_id"><option value="">Company-wide</option>
        <?php $pick = (int) ($_POST['department_id'] ?? $deptF); foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= $d['id'] == $pick ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select></div>
        <div class="form-group"><label class="form-label">Category</label><input class="form-input" name="category" list="cats" value="<?= h($_POST['category'] ?? '') ?>">
        <datalist id="cats"><?php foreach ($cats as $c): ?><option value="<?= h($c) ?>"><?php endforeach ?></datalist></div>
        <div class="form-group memo-only" hidden><label class="form-label">Memo from</label><input class="form-input" name="memo_from" value="<?= h($_POST['memo_from'] ?? '') ?>"></div>
        <div class="form-group memo-only" hidden><label class="form-label">Memo is for (audience)</label><input class="form-input" name="audience" placeholder="e.g. All staff, Finance team" value="<?= h($_POST['audience'] ?? '') ?>"></div>
        <div class="form-group memo-only" hidden><label class="form-label">Memo expires (optional)</label><input class="form-input" type="date" name="expires_on" value="<?= h($_POST['expires_on'] ?? '') ?>"></div>
      </div>
    </fieldset>
    <details class="step-more" style="margin-bottom:16px"><summary class="muted">More options</summary>
      <div class="grid2" style="margin-top:12px">
        <div class="form-group"><label class="form-label">Check again on</label><input class="form-input" type="date" name="review_due" value="<?= h($_POST['review_due'] ?? '') ?>"></div>
        <div class="form-group"><label class="form-label">SharePoint link</label><input class="form-input" name="sharepoint_url" value="<?= h($_POST['sharepoint_url'] ?? '') ?>"></div>
      </div>
      <div class="form-group"><label class="form-label">Note about this version</label><input class="form-input" name="changelog" value="<?= h($_POST['changelog'] ?? '') ?>" placeholder="Initial version"></div>
      <div class="form-group"><label class="form-label">Who can see it</label><select class="form-input" name="visibility">
        <?php foreach (VISIBILITY as $k => $lab): ?><option value="<?= $k ?>" <?= ($_POST['visibility'] ?? 'everyone') === $k ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label><input type="checkbox" name="ack_required" value="1" <?= !empty($_POST['ack_required']) ? 'checked' : '' ?>> Ask everyone to confirm they have read this document</label></div>
    </details>
    <button class="btn inline" type="submit">Upload document</button>
  </form>
  <script>
    // Memo-only fields show when the type is Memo.
    const sel = document.querySelector('select[name=type]');
    const sync = () => document.querySelectorAll('.memo-only').forEach(el => el.hidden = sel.value !== 'memo');
    sel.addEventListener('change', sync); sync();
  </script>
</dialog>
<?php endif ?>
<?php if (!$landing): ?>
<p class="muted count-line"><?= $pgTotal ? 'Showing ' . (($pg - 1) * PER_PAGE + 1) . '–' . min($pg * PER_PAGE, $pgTotal) . ' of ' . $pgTotal : 'No documents' ?></p>
<div class="panel table-wrap tight"><table class="tbl">
  <tr><?= $th('title', 'Title') ?><?php if ($type === ''): ?><?= $th('type', 'Type') ?><?php endif ?><?= $th('dept', 'Department') ?><th>Version</th><?= $th('effective', 'Effective') ?><?= $th('updated', 'Last updated') ?><th>Review due</th></tr>
  <?php foreach ($docs as $d): $over = $d['review_due'] && $d['review_due'] < date('Y-m-d'); ?>
  <tr>
    <td><a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a><?= vis_badge($d['visibility']) ?>
      <?php if ($d['status'] !== 'active'): ?> <span class="badge off"><?= h(STATUS_WORDS[$d['status']] ?? $d['status']) ?></span><?php endif ?>
      <?php if ($d['expires_on'] && $d['expires_on'] < date('Y-m-d')): ?> <span class="badge warn">expired <?= h($d['expires_on']) ?></span><?php endif ?>
      <?php if ($d['audience']): ?><div class="muted">For: <?= h($d['audience']) ?></div><?php endif ?></td>
    <?php if ($type === ''): ?><td><?= type_badge($d['type']) ?></td><?php endif ?>
    <td><?= h($d['dept'] ?? 'Company-wide') ?></td><td><?= h($d['version_no'] ?? '—') ?></td>
    <td class="num"><?= $d['effective_date'] ? h(date('j M Y', strtotime($d['effective_date']))) : '—' ?></td><td class="num"><?= $d['updated'] ? h(date('j M Y', strtotime($d['updated']))) : '—' ?></td>
    <td><?= $d['review_due'] ? '<span class="badge ' . ($over ? 'warn' : '') . '">' . h($d['review_due']) . '</span>' : '—' ?></td>
  </tr>
  <?php endforeach; if (!$docs): ?><tr><td colspan="7" class="muted">No <?= h(strtolower($type !== '' ? DOC_TYPES[$type] : 'documents')) ?> match<?= $filters !== ($type !== '' ? ['type' => $type] : []) ? ' these filters. Remove a filter above, or search for one shorter word.' : ' yet.' ?></td></tr><?php endif ?>
</table></div>
<?php require __DIR__ . '/../components/pager.php'; ?>
</div>
<?php
// Right column: status and review dates of the documents this person may see.
[$sv, $sa] = doc_visibility_sql($user, true);
$sc = db()->prepare("SELECT d.status, COUNT(*) FROM documents d WHERE $sv GROUP BY d.status");
$sc->execute($sa);
$byStatus = $sc->fetchAll(PDO::FETCH_KEY_PAIR);
$rc = db()->prepare("SELECT SUM(d.review_due < CURDATE()), SUM(d.review_due BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY), SUM(d.review_due IS NULL)
                     FROM documents d WHERE d.status = 'active' AND $sv");
$rc->execute($sa);
[$over, $soon, $noDate] = array_map('intval', $rc->fetch(PDO::FETCH_NUM));
$pc = db()->prepare("SELECT COUNT(*) FROM document_versions v JOIN documents d ON d.id = v.document_id WHERE v.approval = 'pending' AND $sv");
$pc->execute($sa);
$statusRows = [['Published', (int) ($byStatus['active'] ?? 0)]];
if ($canEdit) array_push($statusRows, ['Draft', (int) ($byStatus['draft'] ?? 0)], ['Archived', (int) ($byStatus['archived'] ?? 0)], ['Waiting for approval', (int) $pc->fetchColumn()]);
?>
<aside class="side-panel" aria-label="About these documents">
  <?= glance('Documents by status', $statusRows) ?>
  <?= glance('Review dates', [
      ['Overdue', $over ? status_label("$over document" . ($over === 1 ? '' : 's'), 'bad') : '0'],
      ['Due in the next 30 days', $soon ? status_label("$soon document" . ($soon === 1 ? '' : 's'), 'warn') : '0'],
      ['No review date set', (string) $noDate]], true) ?>
</aside>
</div>
<?php endif ?>
<?php require __DIR__ . '/../components/app_close.php';
