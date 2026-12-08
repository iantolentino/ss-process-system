<?php
require_once __DIR__ . '/../../backend/services/onboarding.php';
require_once __DIR__ . '/../../backend/services/documents.php';   // doc_visibility_sql() for the right column
$user = require_login();

$slug = trim($_GET['dept'] ?? '');
if ($slug === '' && $user['department_id']) {
    $s = db()->prepare('SELECT slug FROM departments WHERE id = ?');
    $s->execute([$user['department_id']]);
    $slug = (string) $s->fetchColumn();
}
if ($slug === '') redirect('process-library');
$s = db()->prepare('SELECT * FROM departments WHERE slug = ?');
$s->execute([$slug]);
if (!($dept = $s->fetch())) { error_page(404, 'Department not found.'); }

$deptId = (int) $dept['id'];
$mine = (int) $user['department_id'] === $deptId;       // checklist is personal: only for your own department
$manage = is_admin($user);   // checklists are kept by an admin (agreed 16 Nov)

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $act = $_POST['action'] ?? '';
        if ($act === 'toggle' && $mine) set_item_done($user, (int) $_POST['item_id'], !empty($_POST['done']));
        elseif ($manage && $act === 'add') { add_item($user, $deptId, $_POST); flash('Checklist item added.'); }
        elseif ($manage && $act === 'delete') { delete_item($user, $deptId, (int) $_POST['item_id']); flash('Checklist item deleted.'); }
        elseif ($manage && $act === 'edit') { update_item($user, $deptId, (int) $_POST['item_id'], $_POST); flash('Checklist item saved.'); }
        else { error_page(403, 'You do not have access to this action.'); }
        redirect('onboarding?dept=' . $slug . ($act === 'toggle' ? '' : '&edit=1#edit'));   // editors stay in the editor and see their change
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$items = $mine ? items_for($user) : [];
$done = count(array_filter($items, fn($i) => $i['done_at']));
$weeks = [];
foreach ($items as $i) $weeks[(int) $i['week_no']][] = $i;

if ($manage) {
    $all = db()->prepare('SELECT i.*, po.title AS position FROM onboarding_items i LEFT JOIN positions po ON po.id = i.position_id
                          WHERE i.department_id = ? ORDER BY (i.week_no = 0), i.week_no, i.id');
    $all->execute([$deptId]);
    $allItems = $all->fetchAll();
    $team = team_progress($deptId);
    $pos = db()->prepare('SELECT id, title FROM positions WHERE department_id = ? ORDER BY title');
    $pos->execute([$deptId]);
    $positions = $pos->fetchAll();
    $procs = db()->query("SELECT id, name FROM processes WHERE status = 'active' AND kind = 'process' AND department_id = $deptId AND " . secret_sql($user, 'processes', 'created_by') . " ORDER BY name")->fetchAll();
    $docs = db()->query("SELECT id, type, title FROM documents WHERE status = 'active' AND " . secret_sql($user, 'documents', 'owner_id') . " ORDER BY type, title")->fetchAll();
}

$title = 'My checklist';
require __DIR__ . '/../components/app_open.php';
$weekLabel = fn($w) => $w === 0 ? 'Ongoing' : "Week $w";
?>
<div class="page-head"><div>
  <h1 class="title">Onboarding checklist</h1>
</div></div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>

<div class="with-side"><div>
<div class="callout blue noprint"><?= icon('help') ?><div>
  <b>How this checklist works</b>
  <?php if ($manage): ?>You set the steps a new person in <?= h($dept['name']) ?> should do, week by week (open “Edit the checklist” below). An item can be for one position only, and can point to a process or document to read. Everyone in the department sees the list and ticks items off; “Team progress” shows how far each person is.
  <?php else: ?>These are the steps your department wants a new person to do, week by week. Tick each one when it is done: it is saved at once, and your manager can see your progress. The list is set by an admin; to add or change an item, ask an admin.<?php endif ?>
</div></div>
<?php if ($mine): ?>
  <?php if ($items): $pct = (int) round($done / count($items) * 100); ?>
  <div class="panel">
    <div class="ck-progress"><b><?= $done ?> of <?= count($items) ?> done</b><span class="muted"><?= $pct ?>%</span></div>
    <div class="bar" role="progressbar" aria-label="Checklist progress" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><span style="width:<?= $pct ?>%"></span></div>
    <?php foreach ($weeks as $w => $list): $wDone = count(array_filter($list, fn($i) => $i['done_at'])); ?>
    <section class="ck-group">
      <div class="ck-head"><h2><?= $weekLabel($w) ?></h2><span class="muted"><?= $wDone ?> of <?= count($list) ?> done</span></div>
      <?php foreach ($list as $i): ?>
      <form method="post" class="check">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="item_id" value="<?= $i['id'] ?>">
        <label><input type="checkbox" name="done" value="1" <?= $i['done_at'] ? 'checked' : '' ?> onchange="this.form.submit()">
          <span class="<?= $i['done_at'] ? 'done' : '' ?>"><?= h($i['title']) ?></span></label>
        <?php if ($i['position'] || $i['detail'] || $i['process_name'] || $i['doc_title']): ?>
        <div class="ck-meta">
          <?php if ($i['position']): ?><span class="badge off">For: <?= h($i['position']) ?></span><?php endif ?>
          <?php if ($i['detail']): ?><span><?= nl2br(h($i['detail'])) ?></span><?php endif ?>
          <?php if ($i['process_name']): ?><span>Process: <a href="<?= base_url('process?id=' . $i['process_id']) ?>"><?= h($i['process_name']) ?></a></span><?php endif ?>
          <?php if ($i['doc_title']): ?><span>Read: <a href="<?= base_url('document?id=' . $i['document_id']) ?>"><?= h($i['doc_title']) ?></a></span><?php endif ?>
        </div><?php endif ?>
        <noscript><button class="btn ghost inline sm" type="submit">Save</button></noscript>
      </form>
      <?php endforeach ?>
    </section>
    <?php endforeach ?>
  </div>
  <?php else: ?><?= empty_state('No checklist has been set up for your department yet. Ask your manager, or read the department handbook to see how the team works.', base_url('handbook?dept=' . $slug), 'Open the handbook') ?><?php endif ?>
<?php endif ?>

<?php if ($manage): ?>
<div class="panel">
  <h2>Team progress</h2>
  <table class="tbl"><tr><th>Person</th><th>Position</th><th>Progress</th><th>Done</th></tr>
    <?php foreach ($team as $m): ?><tr><td><?= h($m['name']) ?></td><td><?= h($m['position'] ?? '—') ?></td><td><span class="mini-bar"><span style="width:<?= $m['total'] ? (int) round($m['done'] / $m['total'] * 100) : 0 ?>%"></span></span></td><td><?= (int) $m['done'] ?> / <?= (int) $m['total'] ?></td></tr>
    <?php endforeach; if (!$team): ?><tr><td colspan="4" class="muted">No one is assigned to this department yet (set their department under People &amp; roles).</td></tr><?php endif ?>
  </table>
</div>

<details class="panel" id="edit" <?= $error || isset($_GET['edit']) ? 'open' : '' ?>><summary>Edit the checklist for <?= h($dept['name']) ?></summary>
  <?php // One form for adding and editing an item ($i = the item being edited, or none).
  $itemForm = function (array $i = []) use ($positions, $procs, $docs) { ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="<?= $i ? 'edit' : 'add' ?>"><?php if ($i): ?><input type="hidden" name="item_id" value="<?= (int) $i['id'] ?>"><?php endif ?>
    <div class="grid2">
      <div class="form-group"><label class="form-label">What should they do?</label><input class="form-input" name="title" required maxlength="255" placeholder="e.g. Shadow a support call" value="<?= h($i['title'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">In which week?</label><input class="form-input" type="number" name="week_no" min="0" max="12" value="<?= (int) ($i['week_no'] ?? 1) ?>"><p class="help">0 = ongoing</p></div>
      <div class="form-group"><label class="form-label">For whom?</label>
        <select class="form-input" name="position_id"><option value="">Everyone in the department</option>
          <?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>" <?= ($i['position_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= h($p['title']) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Process to read (optional)</label>
        <select class="form-input" name="process_id"><option value="">—</option>
          <?php foreach ($procs as $p): ?><option value="<?= $p['id'] ?>" <?= ($i['process_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Policy or form to read (optional)</label>
        <select class="form-input" name="document_id"><option value="">—</option>
          <?php foreach ($docs as $d): ?><option value="<?= $d['id'] ?>" <?= ($i['document_id'] ?? '') == $d['id'] ? 'selected' : '' ?>><?= h(ucfirst($d['type']) . ': ' . $d['title']) ?></option><?php endforeach ?></select></div>
    </div>
    <div class="form-group"><label class="form-label">Extra instructions (optional)</label><textarea class="form-input" name="detail" rows="2"><?= h($i['detail'] ?? '') ?></textarea></div>
    <div class="sheet-buttons"><?php if ($i): ?><button type="button" class="btn ghost inline" data-close>Cancel</button><?php endif ?><button class="btn inline" type="submit"><?= $i ? 'Save changes' : 'Add item' ?></button></div>
  </form>
  <?php }; ?>
  <table class="tbl" style="margin:1rem 0">
    <tr><th>When</th><th>What</th><th>For</th><th></th></tr>
    <?php foreach ($allItems as $i): ?>
    <tr><td><?= $weekLabel((int) $i['week_no']) ?></td><td><?= h($i['title']) ?></td><td><?= h($i['position'] ?? 'Everyone') ?></td>
      <td><div class="row-actions">
        <button class="btn ghost inline sm" type="button" data-open="item-<?= $i['id'] ?>">Edit</button>
        <form method="post" onsubmit="return confirm('Delete this item for everyone?')"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="delete"><input type="hidden" name="item_id" value="<?= $i['id'] ?>"><button class="btn ghost inline sm danger" type="submit">Delete</button></form>
      </div>
      <dialog class="sheet" id="item-<?= $i['id'] ?>" aria-labelledby="ih-<?= $i['id'] ?>"<?= $error && ($_POST['action'] ?? '') === 'edit' && (int) ($_POST['item_id'] ?? 0) === (int) $i['id'] ? ' data-autoopen' : '' ?>>
        <h2 id="ih-<?= $i['id'] ?>">Edit checklist item</h2>
        <?php $itemForm($i) ?>
      </dialog></td></tr>
    <?php endforeach; if (!$allItems): ?><tr><td colspan="4" class="muted">No items yet.</td></tr><?php endif ?>
  </table>
  <h3 class="form-section-title">Add an item</h3>
  <?php $itemForm() ?>
</details>
<?php endif ?>
<?php if (!$mine && !$manage): ?><p class="muted">This checklist belongs to another department.</p><?php endif ?>
</div>
<?php
$deptProcs = (int) db()->query("SELECT COUNT(*) FROM processes p WHERE p.department_id = $deptId AND p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by'))->fetchColumn();
[$ov, $oa] = doc_visibility_sql($user);
$dd = db()->prepare("SELECT COUNT(*) FROM documents d WHERE d.department_id = ? AND d.status = 'active' AND $ov");
$dd->execute([$deptId, ...$oa]);
$deptPos = (int) db()->query("SELECT COUNT(*) FROM positions WHERE department_id = $deptId")->fetchColumn();
$progRows = [];
if ($mine && $items) $progRows[] = ['Your progress', "$done of " . count($items) . " done ($pct%)"];
$progRows[] = ['Items in this checklist', $manage ? count($allItems) : count($items)];
if ($manage) { $progRows[] = ['Team members', count($team)]; $progRows[] = ['Team members finished', count(array_filter($team, fn($m) => $m['total'] && $m['done'] >= $m['total']))]; }
?>
<aside class="side-panel" aria-label="About this checklist">
  <?= glance('Checklist progress', $progRows) ?>
  <?= glance('Your department', [['Department', $dept['name']], ['Published processes', $deptProcs], ['Documents', (int) $dd->fetchColumn()], ['Positions', $deptPos]]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
