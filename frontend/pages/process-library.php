<?php
require_once __DIR__ . '/../../backend/services/processes.php';
require_once __DIR__ . '/../../backend/services/documents.php';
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
if ($dept && $_SERVER['REQUEST_METHOD'] === 'POST') {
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
    $color = dept_color((int) $dept['id']);
    $words = array_values(array_filter(preg_split('/[^\p{L}]+/u', $dept['name']), fn($w) => $w !== '' && !in_array(mb_strtolower($w), ['and', 'of'], true)));
    $initials = implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2)));
  ?>
  <div class="c-<?= $color ?>">
  <?= back_link('process-library', 'All departments') ?>
  <div class="dept-head"><span class="swatch" aria-hidden="true"><?= h($initials) ?></span><h1 class="title" data-animate><?= h($dept['name']) ?></h1></div>
  <?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
  <div class="with-side"><div>
  <div class="dept-nav noprint" data-tabs hidden role="tablist" aria-label="<?= h($dept['name']) ?>">
    <button type="button" role="tab" data-tab="processes"><?= icon('flow') ?>Processes <span class="n"><?= count($rows) ?></span></button>
    <button type="button" role="tab" data-tab="documents"><?= icon('file') ?>Policies &amp; forms <span class="n"><?= count($deptDocs) ?></span></button>
    <button type="button" role="tab" data-tab="people"><?= icon('users') ?>People <span class="n"><?= count($positions) ?></span></button>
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
        <td><?= h($r['owner_position'] ?: '—') ?></td><td><?= (int) $r['steps'] ?></td><td><?= $r['last_reviewed_at'] ? h(substr($r['last_reviewed_at'], 0, 10)) : '<span class="muted">not yet</span>' ?></td>
      </tr>
      <?php endforeach ?>
    </table></div>
  <?php }; ?>

  <section data-tabpanel="processes">
  <?php if ($rows): ?>
  <div class="panel tight" data-animate><?php $procTable($rows, true) ?></div>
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
  <div class="panel tight" data-animate><table class="tbl">
    <?php foreach ($deptDocs as $d): ?><tr><td style="width:90px"><?= type_badge($d['type']) ?></td><td><a href="<?= base_url('document?id=' . $d['id']) ?>"><?= h($d['title']) ?></a><?= $d['status'] !== 'active' ? ' <span class="badge off">' . h($d['status']) . '</span>' : '' ?></td></tr><?php endforeach ?>
  </table></div>
  <?php else: ?><?= empty_state('No policies or forms for this department yet.', base_url('policies'), 'All policies & forms') ?><?php endif ?>
  </section>

  <section data-tabpanel="people">
  <div class="panel" data-animate>
    <h2>Who reports to whom</h2>
    <?php if ($positions) require __DIR__ . '/../components/orgchart.php'; ?>
    <div class="table-wrap"><table class="tbl">
      <tr><th>Position</th><th>Held by</th><th>Reports to</th><th></th></tr>
      <?php foreach ($positions as $p): ?>
      <tr><td><?= h($p['title']) ?></td><td><?= h($p['holder_name'] ?: '—') ?></td><td><?= h($p['reports_to'] ?? '—') ?></td>
        <td><?php if ($canEdit): ?><form method="post" onsubmit="return confirm('Remove this position?')">
          <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="remove_position"><input type="hidden" name="id" value="<?= $p['id'] ?>">
          <button class="link linkbtn" type="submit">Remove</button></form><?php endif ?></td></tr>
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
  </div>

  <aside class="side-panel noprint" aria-label="Actions">
    <div class="panel"><h2>Actions</h2><div class="side-actions">
      <?php if ($canEdit): ?><a class="btn inline" href="<?= base_url('process-edit?dept=' . $dept['slug']) ?>"><?= icon('plus') ?>New process</a><?php endif ?>
      <?php if (can_edit_docs($user)): ?><a class="btn ghost inline" href="<?= base_url('policies?add=1&dept=' . $dept['id']) ?>"><?= icon('upload') ?>Add a policy or form</a><?php endif ?>
      <a class="btn ghost inline" href="<?= base_url('handbook?dept=' . $dept['slug']) ?>"><?= icon('print') ?>Print handbook</a>
    </div></div>
    <?php $lastUpd = db()->prepare("SELECT MAX(v.created_at) FROM processes p JOIN process_versions v ON v.id = p.current_version_id WHERE p.department_id = ? AND p.status = 'active'");
          $lastUpd->execute([$dept['id']]); $lastUpd = $lastUpd->fetchColumn(); ?>
    <?= glance('Department at a glance', 'grid', 'green', [['Published processes', count(array_filter($rows, fn($r) => $r['status'] === 'active'))],
        ['Policies & forms', count($deptDocs)], ['Positions', count($positions)], ['Last process update', $lastUpd ? date('j M Y', strtotime($lastUpd)) : 'None yet']]) ?>
  </aside>
  </div></div>

<?php else: ?>
  <?php
    $depts = db()->query("SELECT d.*, (SELECT COUNT(*) FROM processes p WHERE p.department_id = d.id AND p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . ") AS n FROM departments d ORDER BY d.sort")->fetchAll();
  ?>
  <div class="page-head"><h1 class="title" data-animate>Processes</h1></div>
  <div class="with-side"><div>
  <div class="cards">
    <?php foreach ($depts as $d): ?>
    <a class="card c-<?= dept_color((int) $d['id']) ?>" data-animate href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><h2><?= h($d['name']) ?></h2><div class="big"><?= (int) $d['n'] ?></div><p>process<?= $d['n'] == 1 ? '' : 'es' ?></p></a>
    <?php endforeach ?>
  </div>
  </div>
  <?php
    $sv = secret_sql($user, 'p', 'created_by');
    $byCad = db()->query("SELECT p.cadence, COUNT(*) FROM processes p WHERE p.status = 'active' AND p.kind = 'process' AND $sv GROUP BY p.cadence")->fetchAll(PDO::FETCH_KEY_PAIR);
    $chk = db()->query("SELECT SUM(p.last_reviewed_at >= NOW() - INTERVAL 6 MONTH), SUM(p.last_reviewed_at < NOW() - INTERVAL 6 MONTH), SUM(p.last_reviewed_at IS NULL)
                        FROM processes p WHERE p.status = 'active' AND p.kind = 'process' AND $sv")->fetch(PDO::FETCH_NUM);
    $drafts = is_admin($user) ? (int) db()->query("SELECT COUNT(*) FROM processes p WHERE p.status = 'draft' AND p.kind = 'process' AND $sv")->fetchColumn() : null;
  ?>
  <aside class="side-panel" aria-label="About the processes">
    <?= glance('Processes by how often', 'flow', 'pink', array_map(fn($k) => ['<span class="cad cad-' . $k . '">' . h(CADENCE[$k]) . '</span>', (int) ($byCad[$k] ?? 0)], array_keys(CADENCE)), true) ?>
    <?= glance('Process check-ups', 'check', 'amber', array_merge([['Checked in the last 6 months', (string) (int) $chk[0]],
        ['Not checked for 6+ months', (int) $chk[1] ? status_label((string) (int) $chk[1], 'warn') : '0'], ['Never checked', (int) $chk[2] ? status_label((string) (int) $chk[2], 'bad') : '0']],
        $drafts === null ? [] : [['Drafts', (string) $drafts]]), true) ?>
  </aside>
  </div>
<?php endif ?>
<?php require __DIR__ . '/../components/app_close.php';
