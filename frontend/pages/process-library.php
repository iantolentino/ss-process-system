<?php
require_once __DIR__ . '/../../backend/services/processes.php';
require_once __DIR__ . '/../../backend/services/documents.php';
require_once __DIR__ . '/../../backend/services/onboarding.php';   // checklist tab: add / edit / delete / tick in place
$user = require_login();

$slug = trim($_GET['dept'] ?? '');
$dept = null;
if ($slug !== '') {
    $s = db()->prepare('SELECT * FROM departments WHERE slug = ?');
    $s->execute([$slug]);
    if (!($dept = $s->fetch())) { error_page(404, 'Department not found.'); }
}
$canEdit = $dept ? can_edit_process($user, (int) $dept['id']) : false;

$error = null;
// Start page "Add new process": an existing department, or (admins) a new one; then on to the process editor.
if (!$dept && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['which'] ?? '') === 'new') { $go = add_department($user, (string) ($_POST['new_name'] ?? '')); flash('Department added.'); }
        else {
            $s = db()->prepare('SELECT id, slug FROM departments WHERE slug = ?');
            $s->execute([$_POST['dept'] ?? '']);
            $d = $s->fetch();
            if (!$d || !can_edit_process($user, (int) $d['id'])) throw new UserError('Choose a department.');
            $go = $d['slug'];
        }
        redirect('process-edit?dept=' . $go);
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}
// Onboarding checklist tab: actions start with "ck_" and come back to the tab.
if ($dept && $_SERVER['REQUEST_METHOD'] === 'POST' && str_starts_with($_POST['action'] ?? '', 'ck_')) {
    try {
        $ckAct = substr($_POST['action'], 3);
        if ($ckAct === 'toggle' && (int) $user['department_id'] === (int) $dept['id']) set_item_done($user, (int) $_POST['item_id'], !empty($_POST['done']));
        elseif (is_admin($user) && $ckAct === 'add') { add_item($user, (int) $dept['id'], $_POST); flash('Checklist item added.'); }
        elseif (is_admin($user) && $ckAct === 'edit') { update_item($user, (int) $dept['id'], (int) $_POST['item_id'], $_POST); flash('Checklist item saved.'); }
        elseif (is_admin($user) && $ckAct === 'delete') { delete_item($user, (int) $dept['id'], (int) $_POST['item_id']); flash('Checklist item deleted.'); }
        else error_page(403, 'You do not have access to this action.');
        redirect('process-library?dept=' . $dept['slug'] . '#checklist');
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
} else if ($dept && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'rename_department') {
    try {
        $go = rename_department($user, (int) $dept['id'], (string) ($_POST['name'] ?? ''));   // admins only (checked inside)
        flash('Department renamed.');
        redirect('process-library?dept=' . $go);
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
} else if ($dept && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_department') {
    try {
        delete_department($user, (int) $dept['id']);   // admins only, and only when empty (checked inside)
        flash('Department "' . $dept['name'] . '" deleted.');
        redirect('process-library');
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
} elseif ($dept && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) { error_page(403, 'You do not have access to this action.'); }
    try {
        if (($_POST['action'] ?? '') === 'remove_position') remove_position($user, (int) $dept['id'], (int) $_POST['id']);
        else add_position($user, (int) $dept['id'], $_POST);
        flash('Positions updated.');
        redirect('process-library?dept=' . $dept['slug']);
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$vis = is_admin($user) ? "'active','draft'" : "'active'";   // drafts are for editors; keep simple: admin sees drafts everywhere
$title = $dept ? $dept['name'] : 'Processes';
require __DIR__ . '/../components/app_open.php';

$cols = 'p.id, p.name, p.visibility, p.purpose, p.owner_position, p.status, p.last_reviewed_at, p.cadence, p.kind, v.version_no, JSON_LENGTH(v.snapshot, "$.steps") AS steps, JSON_UNQUOTE(JSON_EXTRACT(v.snapshot, "$.duration")) AS duration, d.name AS dept, d.slug';
$from = 'FROM processes p JOIN departments d ON d.id = p.department_id LEFT JOIN process_versions v ON v.id = p.current_version_id';
?>
<?php if ($dept): ?>
  <?php
    $st = db()->prepare("SELECT $cols $from WHERE p.department_id = ? AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . " AND (p.status IN ($vis) OR (? AND p.status <> 'archived')) ORDER BY FIELD(p.cadence, 'daily','weekly','monthly','quarterly','yearly','as_needed'), p.name");
    $st->execute([$dept['id'], (int) $canEdit]);
    $rows = $st->fetchAll();
    // Editors also see this department's templates and the removed (archived) items so they can be restored.
    $tpl = $arch = [];
    if ($canEdit) {
        $x = db()->prepare("SELECT $cols $from WHERE p.department_id = ? AND p.kind = 'template' AND p.status <> 'archived' AND " . secret_sql($user, 'p', 'created_by') . " ORDER BY p.name");
        $x->execute([$dept['id']]);
        $tpl = $x->fetchAll();
        $x = db()->prepare("SELECT $cols $from WHERE p.department_id = ? AND p.status = 'archived' AND " . secret_sql($user, 'p', 'created_by') . " ORDER BY p.name");
        $x->execute([$dept['id']]);
        $arch = $x->fetchAll();
    }
    $pos = db()->prepare('SELECT p.*, r.title AS reports_to FROM positions p LEFT JOIN positions r ON r.id = p.reports_to_id WHERE p.department_id = ? ORDER BY p.title');
    $pos->execute([$dept['id']]);
    $positions = $pos->fetchAll();
  ?>
  <?php
    [$vis2, $visArgs] = doc_visibility_sql($user);
    $ds = db()->prepare("SELECT d.id, d.type, d.title, d.status, d.visibility FROM documents d WHERE d.department_id = ? AND $vis2 ORDER BY FIELD(d.type, 'policy','manual','form','memo'), d.title");
    $ds->execute([$dept['id'], ...$visArgs]);
    $deptDocs = $ds->fetchAll();
    // Onboarding checklist tab: this department's items, week by week (ticking and editing stay on the checklist page).
    $ck = db()->prepare("SELECT i.*, po.title AS position, pr.id AS process_id, pr.name AS process_name, d.id AS document_id, d.title AS doc_title
        FROM onboarding_items i LEFT JOIN positions po ON po.id = i.position_id
        LEFT JOIN processes pr ON pr.id = i.process_id AND pr.status = 'active' LEFT JOIN documents d ON d.id = i.document_id AND d.status = 'active'
        WHERE i.department_id = ? ORDER BY (i.week_no = 0), i.week_no, i.id");
    $ck->execute([$dept['id']]);
    $ckItems = $ck->fetchAll();
    $mineDept = (int) $user['department_id'] === (int) $dept['id'];
    $ckDone = $mineDept ? array_column(items_for($user), 'done_at', 'id') : [];   // this person's ticks (their position's items only)
    if (is_admin($user)) {   // lists for the add / edit form, and how far the team is
        $ckProcs = db()->query("SELECT id, name FROM processes WHERE status = 'active' AND kind = 'process' AND department_id = " . (int) $dept['id'] . " AND " . secret_sql($user, 'processes', 'created_by') . " ORDER BY name")->fetchAll();
        $ckDocs = db()->query("SELECT id, type, title FROM documents WHERE status = 'active' AND " . secret_sql($user, 'documents', 'owner_id') . " ORDER BY type, title")->fetchAll();
        $ckTeam = team_progress((int) $dept['id']);
    }
    $color = dept_color((int) $dept['id']);
    $initials = dept_initials($dept['name']);
  ?>
  <div class="c-<?= $color ?>">
  <?= back_link('process-library', 'Processes') ?>
  <?php // Actions beside the title (owner, 15 Dec); Rename opens a sheet. ?>
  <div class="dept-head"><span class="swatch" aria-hidden="true"><?= h($initials) ?></span><h1 class="title"><?= h($dept['name']) ?></h1>
    <div class="dept-actions noprint">
      <?php if (is_admin($user)): ?><button class="btn ghost inline sm" type="button" data-open="sheet-rename">Rename</button>
      <form method="post" onsubmit="return confirm('Delete the department <?= h(addslashes($dept['name'])) ?>? This works only when it is empty.')">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="delete_department">
        <button class="btn ghost inline sm danger" type="submit">Delete</button></form><?php endif ?>
      <a class="btn ghost inline sm" href="<?= base_url('handbook?dept=' . $dept['slug']) ?>"><?= icon('print') ?>Print handbook</a>
      <?php if (can_edit_docs($user)): ?><a class="btn ghost inline sm" href="<?= base_url('policies?add=1&dept=' . $dept['id']) ?>"><?= icon('upload') ?>Add a document</a><?php endif ?>
      <?php if ($canEdit): ?><a class="btn inline sm" href="<?= base_url('process-edit?dept=' . $dept['slug']) ?>"><?= icon('plus') ?>New process</a><?php endif ?>
    </div></div>
  <?php if (is_admin($user)): ?>
  <dialog class="sheet sheet-sm" id="sheet-rename" aria-labelledby="rn-h"<?= ($_POST['action'] ?? '') === 'rename_department' ? ' data-autoopen' : '' ?>>
    <h2 id="rn-h">Rename department</h2>
    <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="rename_department">
      <div class="form-group"><label class="form-label" for="dept-name">Department name</label><input class="form-input" id="dept-name" name="name" required minlength="2" maxlength="120" value="<?= h($_POST['name'] ?? $dept['name']) ?>">
        <p class="help">Links to this department update by themselves. The change is written to the activity log.</p></div>
      <div class="sheet-buttons"><button type="button" class="btn ghost inline" data-close>Cancel</button><button class="btn inline" type="submit">Save name</button></div></form>
  </dialog>
  <?php endif ?>
  <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
  <div class="with-side"><div>
  <div class="dept-nav noprint" data-tabs hidden role="tablist" aria-label="<?= h($dept['name']) ?>">
    <button type="button" role="tab" data-tab="processes"><?= icon('flow') ?>Processes <span class="n"><?= count($rows) ?></span></button>
    <button type="button" role="tab" data-tab="documents"><?= icon('file') ?>Documents <span class="n"><?= count($deptDocs) ?></span></button>
    <button type="button" role="tab" data-tab="people"><?= icon('users') ?>People <span class="n"><?= count($positions) ?></span></button>
    <button type="button" role="tab" data-tab="checklist"><?= icon('check') ?>Onboarding checklist <span class="n"><?= count($ckItems) ?></span></button>
  </div>
  <?php
    // One table of processes: name + purpose, owner, how long, steps, last checked. $showCadence adds the cadence badge (used for editor lists).
    $procTable = function (array $list, bool $showCadence = false) { ?>
    <div class="table-wrap"><table class="tbl">
      <tr><th>Process</th><th>Owner</th><th>Steps</th><th>Last checked</th></tr>
      <?php foreach ($list as $r): ?>
      <tr>
        <td><a href="<?= base_url('process?id=' . $r['id']) ?>"><?= h($r['name']) ?></a><?= vis_badge($r['visibility']) ?>
          <?php if ($r['status'] !== 'active'): ?><span class="badge off"><?= h(STATUS_WORDS[$r['status']] ?? $r['status']) ?></span><?php endif ?>
          <?php if ($showCadence): ?> <span class="cad cad-<?= h($r['cadence']) ?>"><?= h(CADENCE[$r['cadence']]) ?></span><?php endif ?>
          <div class="muted"><?= h(mb_strimwidth($r['purpose'], 0, 90, '…')) ?></div></td>
        <td><?= h($r['owner_position'] ?: '—') ?></td><td><?= (int) $r['steps'] ?></td><td><?= $r['last_reviewed_at'] ? h(short_date($r['last_reviewed_at'])) : '<span class="muted">not yet</span>' ?></td>
      </tr>
      <?php endforeach ?>
    </table></div>
  <?php }; ?>

  <section data-tabpanel="processes">
  <?php if ($rows): ?>
  <div class="panel tight"><?php $procTable($rows, true) ?></div>
  <?php else: ?>
  <div class="empty">No processes yet.<?= $canEdit ? ' Press “New process” to add the first one.' : '' ?></div>
  <?php endif ?>
  <?php if ($canEdit && $tpl): ?>
  <div class="panel noprint"><h2>Templates of this department <span class="muted">· <?= count($tpl) ?></span></h2>
<?php $procTable($tpl, true) ?></div>
  <?php endif ?>
  <?php if ($canEdit && $arch): ?>
  <details class="panel noprint"><summary>Removed (<?= count($arch) ?>)</summary><?php $procTable($arch, true) ?></details>
  <?php endif ?>

  </section>

  <section data-tabpanel="documents">
  <?php if ($deptDocs): ?>
  <div class="panel tight"><table class="tbl">
    <?php foreach ($deptDocs as $d): ?><tr><td style="width:90px"><?= type_badge($d['type']) ?></td><td><a href="<?= base_url('document?id=' . $d['id'] . '&from=' . $dept['slug']) ?>"><?= h($d['title']) ?></a><?= $d['status'] !== 'active' ? ' <span class="badge off">' . h($d['status']) . '</span>' : '' ?></td></tr><?php endforeach ?>
  </table></div>
  <?php else: ?><?= empty_state('No documents for this department yet.') ?><?php endif ?>
  </section>

  <section data-tabpanel="people">
  <div class="panel">
    <h2>Who reports to whom</h2>
    <?php if ($positions) require __DIR__ . '/../components/orgchart.php'; ?>
    <div class="table-wrap"><table class="tbl">
      <tr><th>Position</th><th>Held by</th><th>Reports to</th><th></th></tr>
      <?php foreach ($positions as $p): ?>
      <tr><td><?= h($p['title']) ?></td><td><?= h($p['holder_name'] ?: '—') ?></td><td><?= h($p['reports_to'] ?? '—') ?></td>
        <td><?php if ($canEdit): ?><form class="row-actions" method="post" onsubmit="return confirm('Remove this position?')">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="remove_position"><input type="hidden" name="id" value="<?= $p['id'] ?>">
          <button class="btn ghost inline sm danger" type="submit">Remove</button></form><?php endif ?></td></tr>
      <?php endforeach; if (!$positions): ?><tr><td colspan="4" class="muted">No positions listed yet.</td></tr><?php endif ?>
    </table></div>
    <?php if ($canEdit): ?>
    <form method="post" class="toolbar" style="margin:1rem 0 0">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input class="form-input" name="title" placeholder="Position, e.g. Team Lead" aria-label="Position title" required>
      <input class="form-input" name="holder_name" placeholder="Person in that position" aria-label="Person's name">
      <select class="form-input" name="reports_to_id" aria-label="Reports to"><option value="">Reports to…</option>
        <?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>"><?= h($p['title']) ?></option><?php endforeach ?></select>
      <button class="btn inline" type="submit">Add position</button>
    </form>
    <?php endif ?>
  </div>
  </section>

  <section data-tabpanel="checklist">
  <div class="panel">
    <h2>What a new person in <?= h($dept['name']) ?> does, week by week</h2>
    <?php if ($mineDept): ?><p class="muted">Tick each item when it is done. It is saved at once and your manager sees your progress.</p><?php endif ?>
    <?php $lastWeek = null; $ckAdmin = is_admin($user); if ($ckAdmin) require_once __DIR__ . '/../components/checklist_form.php';
      $ckFailed = $error && str_starts_with($_POST['action'] ?? '', 'ck_'); ?>
    <?php if ($ckItems): ?><ul class="plain rows">
    <?php foreach ($ckItems as $i): $w = (int) $i['week_no']; if ($w !== $lastWeek): $lastWeek = $w; ?></ul><h3 class="form-section-title"><?= $w === 0 ? 'Ongoing' : "Week $w" ?></h3><ul class="plain rows"><?php endif ?>
      <li>
        <?php if (array_key_exists($i['id'], $ckDone)): // one of this person's items: tick it right here ?>
        <form method="post" class="ck-tick"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="ck_toggle"><input type="hidden" name="item_id" value="<?= (int) $i['id'] ?>">
          <input type="checkbox" name="done" value="1" aria-label="Done: <?= h($i['title']) ?>" <?= $ckDone[$i['id']] ? 'checked' : '' ?> onchange="this.form.submit()"></form>
        <?php endif ?>
        <span class="todo-what"><span class="<?= !empty($ckDone[$i['id']]) ? 'done' : '' ?>"><?= h($i['title']) ?></span>
        <?php if ($i['position']): ?> <span class="badge off">For: <?= h($i['position']) ?></span><?php endif ?>
        <?php if ($i['process_name']): ?><span class="muted"> · Process: <a href="<?= base_url('process?id=' . $i['process_id']) ?>"><?= h($i['process_name']) ?></a></span><?php endif ?>
        <?php if ($i['doc_title']): ?><span class="muted"> · Read: <a href="<?= base_url('document?id=' . $i['document_id']) ?>"><?= h($i['doc_title']) ?></a></span><?php endif ?>
        <?php if ($i['detail']): ?><div class="muted"><?= nl2br(h($i['detail'])) ?></div><?php endif ?></span>
        <?php if ($ckAdmin): ?>
        <div class="row-actions">
          <button class="btn ghost inline" type="button" data-open="ck-<?= (int) $i['id'] ?>">Edit</button>
          <form method="post" onsubmit="return confirm('Delete this item for everyone?')"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="ck_delete"><input type="hidden" name="item_id" value="<?= (int) $i['id'] ?>"><button class="btn ghost inline danger" type="submit">Delete</button></form>
        </div>
        <dialog class="sheet" id="ck-<?= (int) $i['id'] ?>" aria-labelledby="ckh-<?= (int) $i['id'] ?>"<?= $ckFailed && ($_POST['action'] ?? '') === 'ck_edit' && (int) ($_POST['item_id'] ?? 0) === (int) $i['id'] ? ' data-autoopen' : '' ?>>
          <h2 id="ckh-<?= (int) $i['id'] ?>">Edit checklist item</h2><?php checklist_item_form($positions, $ckProcs, $ckDocs, $i, 'ck_') ?></dialog>
        <?php endif ?>
      </li>
    <?php endforeach ?>
    </ul>
    <?php else: ?><p class="muted">No checklist yet for this department.</p><?php endif ?>
    <?php if ($ckAdmin): ?>
    <div class="toolbar" style="margin:14px 0 0"><button class="btn inline" type="button" data-open="ck-new"><?= icon('plus') ?>Add an item</button></div>
    <dialog class="sheet" id="ck-new" aria-labelledby="ckh-new"<?= $ckFailed && ($_POST['action'] ?? '') === 'ck_add' ? ' data-autoopen' : '' ?>>
      <h2 id="ckh-new">Add a checklist item</h2><?php checklist_item_form($positions, $ckProcs, $ckDocs, [], 'ck_') ?></dialog>
    <?php endif ?>
  </div>
  <?php if ($ckAdmin): ?>
  <div class="panel">
    <h2>Team progress</h2>
    <div class="table-wrap"><table class="tbl"><tr><th>Person</th><th>Position</th><th>Progress</th><th>Done</th></tr>
      <?php foreach ($ckTeam as $m): ?><tr><td><?= h($m['name']) ?></td><td><?= h($m['position'] ?? '—') ?></td><td><span class="mini-bar"><span style="width:<?= $m['total'] ? (int) round($m['done'] / $m['total'] * 100) : 0 ?>%"></span></span></td><td><?= (int) $m['done'] ?> / <?= (int) $m['total'] ?></td></tr>
      <?php endforeach; if (!$ckTeam): ?><tr><td colspan="4" class="muted">No one is in this department yet (People &amp; roles).</td></tr><?php endif ?>
    </table></div>
  </div>
  <?php endif ?>
  </section>
  </div>

  <aside class="side-panel noprint" aria-label="Actions">
    <?php $lastUpd = db()->prepare("SELECT MAX(v.created_at) FROM processes p JOIN process_versions v ON v.id = p.current_version_id WHERE p.department_id = ? AND p.status = 'active'");
          $lastUpd->execute([$dept['id']]); $lastUpd = $lastUpd->fetchColumn(); ?>
    <?= glance('Department at a glance', [['Published processes', count(array_filter($rows, fn($r) => $r['status'] === 'active'))],
        ['Documents', count($deptDocs)], ['Positions', count($positions)], ['Last process update', $lastUpd ? date('j M Y', strtotime($lastUpd)) : 'None yet']]) ?>
  </aside>
  </div></div>

<?php else: ?>
  <?php // No department picked: the Processes overview below.
    $allDepts = db()->query('SELECT id, name, slug FROM departments ORDER BY sort')->fetchAll();
    $mine = array_filter($allDepts, fn($d) => can_edit_process($user, (int) $d['id']));
    $sv = secret_sql($user, 'p', 'created_by');
    // Kept simple (owner, 15 Dec): one search box and the department tiles; results show only after a search.
    $dStats = array_column(db()->query("SELECT p.department_id AS id, COUNT(*) AS n, MAX(v.created_at) AS upd FROM processes p LEFT JOIN process_versions v ON v.id = p.current_version_id
        WHERE p.status = 'active' AND p.kind = 'process' AND $sv GROUP BY p.department_id")->fetchAll(), null, 'id');
    $q = trim($_GET['q'] ?? ''); $fd = trim($_GET['d'] ?? '');
    $w = "p.kind = 'process' AND p.status = 'active' AND $sv"; $args = [];
    if ($q !== '') { $w .= ' AND (p.name LIKE ? OR p.purpose LIKE ? OR CONVERT(v.snapshot USING utf8mb4) LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
    if ($fd !== '') { $w .= ' AND d.slug = ?'; $args[] = $fd; }
    $cnt = db()->prepare("SELECT COUNT(*) $from WHERE $w"); $cnt->execute($args); $total = (int) $cnt->fetchColumn();
    $pg = max(1, (int) ($_GET['p'] ?? 1)); $per = 10;   // ponytail: plain LIMIT paging, fine for hundreds of processes
    $lst = db()->prepare("SELECT $cols $from WHERE $w ORDER BY p.name LIMIT $per OFFSET " . (($pg - 1) * $per)); $lst->execute($args); $list = $lst->fetchAll();
    $link = fn(array $o) => base_url('process-library?' . http_build_query(array_filter(array_merge(['q' => $q, 'd' => $fd], $o), fn($v) => $v !== '' && $v !== null))); ?>
  <div class="page-head"><div><h1 class="title">Processes</h1><p class="muted">How each department's work is done, step by step.</p></div>
    <?php if ($mine): ?><button class="btn inline" type="button" data-open="sheet-newproc"><?= icon('plus') ?>New process</button><?php endif ?></div>
    <form class="toolbar" method="get" data-autosubmit style="margin-bottom:24px">
      <input class="form-input" type="search" name="q" value="<?= h($q) ?>" placeholder="Search processes and steps" aria-label="Search processes and steps">
      <select class="form-input" name="d" aria-label="Department"><option value="">All departments</option><?php foreach ($allDepts as $d): ?><option value="<?= h($d['slug']) ?>"<?= $fd === $d['slug'] ? ' selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select>
      <button class="btn inline" type="submit">Search</button>
    </form>
  <?php if ($q === '' && $fd === ''): ?>
  <h2 class="home-sub">Departments</h2>
  <div class="dept-tiles">
    <?php foreach ($allDepts as $d): $ds = $dStats[$d['id']] ?? null; ?>
    <a class="dept-tile c-<?= dept_color((int) $d['id']) ?>" href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><span class="swatch" aria-hidden="true"><?= h(dept_initials($d['name'])) ?></span>
      <span><?= h($d['name']) ?><small class="muted"><?= (int) ($ds['n'] ?? 0) ?> process<?= ($ds['n'] ?? 0) == 1 ? '' : 'es' ?><?= !empty($ds['upd']) ? ' · updated ' . date('j M', strtotime($ds['upd'])) : '' ?></small></span></a>
    <?php endforeach ?>
  </div>
  <?php else: ?>
  <div>
    <h2 class="home-sub" style="margin-top:0">Results · <a href="<?= base_url('process-library') ?>" style="font-size:var(--t-sm);font-weight:500">Clear search</a></h2>
    <div class="panel table-wrap tight"><table class="tbl">
      <tr><th>Process</th><th>Department</th><th>Steps</th><th>How often</th></tr>
      <?php foreach ($list as $r): ?>
      <tr><td><a href="<?= base_url('process?id=' . $r['id']) ?>"><?= h($r['name']) ?></a><?php if ($r['purpose']): ?><div class="muted"><?= h(mb_strimwidth($r['purpose'], 0, 110, '…')) ?></div><?php endif ?></td>
        <td><?= h($r['dept']) ?></td><td><?= (int) $r['steps'] ?></td><td><span class="badge"><?= h(CADENCE[$r['cadence']] ?? '') ?></span></td></tr>
      <?php endforeach; if (!$list): ?><tr><td colspan="4" class="muted">No processes match. Try one shorter word, or clear the filters.</td></tr><?php endif ?>
    </table>
    <p class="muted pager-line">Showing <?= $total ? (($pg - 1) * $per + 1) . '–' . min($total, $pg * $per) : 0 ?> of <?= $total ?>
      <?php if ($pg > 1): ?> · <a href="<?= h($link(['p' => $pg - 1])) ?>">‹ Previous</a><?php endif ?><?php if ($pg * $per < $total): ?> · <a href="<?= h($link(['p' => $pg + 1])) ?>">Next ›</a><?php endif ?></p></div>
  </div>
  <?php endif ?>
    <?php if ($mine): $newDept = is_admin($user); $pickNew = ($_POST['which'] ?? '') === 'new'; ?>
    <dialog class="sheet sheet-sm" id="sheet-newproc" aria-labelledby="np-h"<?= $error ? ' data-autoopen' : '' ?>>
      <h2 id="np-h">Add new process</h2>
      <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
      <form method="post" class="np-form">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <?php if ($newDept): ?>
        <div class="seg" role="radiogroup" aria-label="Department">
          <label><input type="radio" name="which" value="existing" <?= $pickNew ? '' : 'checked' ?>> Existing department</label>
          <label><input type="radio" name="which" value="new" <?= $pickNew ? 'checked' : '' ?>> New department</label>
        </div>
        <?php endif ?>
        <div class="form-group" data-which="existing"><label class="form-label">Department</label>
          <select class="form-input" name="dept" required><option value="">Choose a department…</option>
            <?php foreach ($mine as $d): ?><option value="<?= h($d['slug']) ?>" <?= ($_POST['dept'] ?? '') === $d['slug'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select></div>
        <?php if ($newDept): ?>
        <div class="form-group" data-which="new"><label class="form-label">New department name</label>
          <input class="form-input" name="new_name" maxlength="120" placeholder="e.g. Quality Assurance" value="<?= h($_POST['new_name'] ?? '') ?>">
          <p class="help">It is added to the menu and to All departments.</p></div>
        <?php endif ?>
        <div class="sheet-buttons"><button type="button" class="btn ghost inline" data-close>Cancel</button><button class="btn inline" type="submit">Continue</button></div>
      </form>
      <script>
        // Show the field for the chosen option; only that one is required.
        (f => { const sync = () => { const w = f.querySelector('[name=which]:checked')?.value || 'existing';
            f.querySelectorAll('[data-which]').forEach(g => { const on = g.dataset.which === w; g.hidden = !on; g.querySelector('select,input').required = on; }); };
          f.addEventListener('change', sync); sync(); })(document.querySelector('.np-form'));
      </script>
    </dialog>
    <?php endif ?>
<?php endif ?>
<?php require __DIR__ . '/../components/app_close.php';
