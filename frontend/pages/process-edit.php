<?php
require_once __DIR__ . '/../../backend/services/processes.php';
$user = require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : (isset($_POST['id']) && $_POST['id'] !== '' ? (int) $_POST['id'] : null);
$proc = $snap = null;
if ($id) {
    $s = db()->prepare('SELECT p.*, d.name AS dept, d.slug FROM processes p JOIN departments d ON d.id = p.department_id WHERE p.id = ?');
    $s->execute([$id]);
    if (!($proc = $s->fetch()) || !can_see($user, $proc, 'created_by')) { error_page(404, 'Process not found.'); }
    $deptId = (int) $proc['department_id'];
    $v = db()->prepare('SELECT snapshot FROM process_versions WHERE id = ?');
    $v->execute([$proc['current_version_id']]);
    $snap = json_decode($v->fetchColumn(), true);
    $dept = ['id' => $deptId, 'name' => $proc['dept'], 'slug' => $proc['slug']];
} else {
    $s = db()->prepare('SELECT * FROM departments WHERE slug = ?');
    $s->execute([$_GET['dept'] ?? $_POST['dept'] ?? '']);
    if (!($dept = $s->fetch())) { error_page(404, 'Department not found.'); }
    $deptId = (int) $dept['id'];
}
if (!can_edit_process($user, $deptId)) { error_page(403, 'You do not have access to edit this department.'); }

$error = null;
$preview = null;   // steps to draw when "Preview flowchart" was pressed (nothing is saved)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['preview'])) {
    try { $preview = build_snapshot($_POST)['steps']; } catch (UserError $e) { $error = $e->getMessage(); }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = save_process($user, $id, $deptId, $_POST);
        flash(needs_approval($user, $_POST['status'] ?? 'active', $proc['visibility'] ?? ($_POST['visibility'] ?? 'everyone')) ? 'Sent for approval. Staff will see it once it is approved.' : 'Process saved.');
        redirect("process?id=$id");
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}


// New process "from template": prefill from a template or another process (any department). People are cleared; roles/steps stay.
$template = null;
$copyId = (int) ($_GET['copy'] ?? 0);
if (!$proc && $copyId) {
    $c = db()->prepare("SELECT p.name, p.purpose, p.owner_position, p.cadence, p.kind, v.snapshot FROM processes p JOIN process_versions v ON v.id = p.current_version_id WHERE p.id = ? AND (p.status = 'active' OR p.kind = 'template') AND " . secret_sql($user, 'p', 'created_by') . "");
    $c->execute([$copyId]);
    if ($src = $c->fetch()) {
        $ts = json_decode($src['snapshot'], true);
        $ts['steps'] = array_map(fn($s) => ['person' => ''] + $s, $ts['steps']);
        $template = ['name' => $src['kind'] === 'template' ? '' : 'Copy of ' . $src['name'], 'purpose' => $src['purpose'], 'owner_position' => $src['owner_position'],
                     'cadence' => $src['cadence'], 'kind' => 'process', 'status' => 'draft'] + $ts;
        $template['source'] = $src['name'];
    }
}
// Gallery of reusable templates (all departments), and every live process to copy from.
$tplRows = $proc ? [] : db()->query("SELECT p.id, p.name, p.purpose, p.cadence, d.name AS dept, JSON_LENGTH(v.snapshot, '$.steps') AS steps FROM processes p JOIN departments d ON d.id = p.department_id
    JOIN process_versions v ON v.id = p.current_version_id WHERE p.kind = 'template' AND p.status = 'active' AND " . secret_sql($user, 'p', 'created_by') . " ORDER BY FIELD(p.cadence, 'daily','weekly','monthly','quarterly','yearly','as_needed'), p.name")->fetchAll();
$templates = $proc ? [] : db()->query("SELECT p.id, p.name, d.name AS dept FROM processes p JOIN departments d ON d.id = p.department_id WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . " ORDER BY d.sort, p.name")->fetchAll();

// What the form shows: what was just posted (after an error), else the saved process, else a template/blank one.
$f = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : ($proc ? $proc + $snap : ($template ?? ['status' => 'draft', 'cadence' => 'as_needed']));
$steps = $_SERVER['REQUEST_METHOD'] === 'POST' ? array_values($_POST['steps'] ?? []) : ($snap['steps'] ?? $template['steps'] ?? []);
if (!$steps) $steps = [[]];
$allDocs = db()->query("SELECT id, type, title FROM documents WHERE status = 'active' AND " . secret_sql($user, 'documents', 'owner_id') . " ORDER BY type, title")->fetchAll();
$picked = array_map('intval', (array) ($f['docs'] ?? []));
$pos = db()->prepare('SELECT title, holder_name FROM positions WHERE department_id = ? ORDER BY title');
$pos->execute([$deptId]);
$positions = $pos->fetchAll();

// One step in the editor. Shown: what happens, who, details, yes/no question. The rest sits under "More options".
// "Go to" targets are picked by step name; the form still posts the step number (frontend/js/process-edit.js keeps the lists current).
function step_target(string $i, string $field, $value, string $blank, array $titles): void { ?>
  <select class="form-input" name="steps[<?= $i ?>][<?= $field ?>]" data-target data-blank="<?= h($blank) ?>"><option value=""><?= h($blank) ?></option>
    <?php foreach ($titles as $k => $t): if ((string) $k === $i) continue; ?><option value="<?= $k + 1 ?>" <?= (int) $value === $k + 1 ? 'selected' : '' ?>><?= $k + 1 ?>. <?= h($t !== '' ? $t : '(step without a name)') ?></option><?php endforeach ?></select>
<?php }

function step_row(string $i, array $s, array $titles = []): void { ?>
  <div class="step" data-step>
    <div class="step-head"><span class="flow-num" data-num></span>
      <input class="form-input" name="steps[<?= $i ?>][title]" placeholder="What happens, e.g. Review resume" aria-label="What happens" value="<?= h($s['title'] ?? '') ?>" data-title>
      <button type="button" class="btn ghost inline" data-act="up" title="Move up" aria-label="Move step up">↑</button>
      <button type="button" class="btn ghost inline" data-act="down" title="Move down" aria-label="Move step down">↓</button>
      <button type="button" class="btn ghost inline" data-act="del" title="Remove" aria-label="Remove step">✕</button></div>
    <div class="grid2">
      <div class="form-group"><label class="form-label">Who does it</label>
        <input class="form-input" name="steps[<?= $i ?>][role]" list="positions" placeholder="Position or team" value="<?= h($s['role'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Details (optional)</label>
        <textarea class="form-input" rows="1" name="steps[<?= $i ?>][detail]"><?= h($s['detail'] ?? '') ?></textarea></div>
    </div>
    <label class="opt"><input type="checkbox" data-decision name="steps[<?= $i ?>][decision]" value="1" <?= !empty($s['decision']) ? 'checked' : '' ?>> ◆ This step is a yes/no question</label>
    <div class="decision-box" data-nogoto <?= empty($s['decision']) ? 'hidden' : '' ?>>
      <div class="grid2">
        <div class="form-group" data-yes-slot><label class="form-label">If “Yes”, go to</label><?php if (!empty($s['decision'])) step_target($i, 'goto', $s['goto'] ?? 0, 'the next step', $titles); ?></div>
        <div class="form-group"><label class="form-label">If “No”, go to</label><?php step_target($i, 'no_goto', $s['no_goto'] ?? 0, 'the process ends', $titles) ?></div>
      </div>
      <p class="help">Answer words on the arrows (optional):
        <input class="form-input inline-input" name="steps[<?= $i ?>][yes_label]" placeholder="Yes" aria-label="Word for Yes" value="<?= h($s['yes_label'] ?? '') ?>">
        <input class="form-input inline-input" name="steps[<?= $i ?>][no_label]" placeholder="No" aria-label="Word for No" value="<?= h($s['no_label'] ?? '') ?>"></p>
    </div>
    <?php $more = !empty($s['person']) || !empty($s['tools']) || !empty($s['output']) || !empty($s['time']) || !empty($s['section']) || !empty($s['mark']) || !empty($s['end']) || (empty($s['decision']) && !empty($s['goto'])); ?>
    <details class="step-more" <?= $more ? 'open' : '' ?>><summary class="muted">More options: person, tools, time, colour, chart parts</summary>
    <div class="grid2" style="margin-top:12px">
      <div class="form-group"><label class="form-label">Person (optional)</label><input class="form-input" name="steps[<?= $i ?>][person]" value="<?= h($s['person'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Tools / systems</label><input class="form-input" name="steps[<?= $i ?>][tools]" placeholder="e.g. Excel, SAP" value="<?= h($s['tools'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">What comes out of this step</label><input class="form-input" name="steps[<?= $i ?>][output]" placeholder="e.g. Signed form" value="<?= h($s['output'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">How long it takes</label><input class="form-input" name="steps[<?= $i ?>][time]" placeholder="e.g. 15 minutes" value="<?= h($s['time'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Start a new chart part here</label><input class="form-input" name="steps[<?= $i ?>][section]" placeholder="e.g. 1.1 Enrollment" value="<?= h($s['section'] ?? '') ?>">
        <p class="help">Long processes read better split into parts, one chart each.</p></div>
      <div class="form-group"><label class="form-label">Colour</label><select class="form-input" name="steps[<?= $i ?>][mark]">
        <?php foreach (['' => 'Existing step (grey)', 'new' => 'Updated or new step (yellow)', 'highlight' => 'Highlighted role (green)'] as $k => $lab): ?><option value="<?= $k ?>" <?= ($s['mark'] ?? '') === $k ? 'selected' : '' ?>><?= $lab ?></option><?php endforeach ?></select></div>
      <div class="form-group" data-plain-goto <?= !empty($s['decision']) ? 'hidden' : '' ?>><label class="form-label">After this step, go to</label><?php if (empty($s['decision'])) step_target($i, 'goto', $s['goto'] ?? 0, 'the next step', $titles); ?>
        <p class="help">Only needed to jump somewhere other than the next step.</p></div>
      <div class="form-group"><label><input type="checkbox" name="steps[<?= $i ?>][end]" value="1" <?= !empty($s['end']) ? 'checked' : '' ?>> The process stops here (red box)</label>
        <p class="help">e.g. “Not approved”. Usually reached from a “No” answer.</p></div>
    </div></details>
  </div>
<?php }

$isTpl = ($f['kind'] ?? 'process') === 'template';
$title = $proc ? 'Edit ' . $proc['name'] : 'New process';
require __DIR__ . '/../components/app_open.php';
?>
<div class="c-<?= dept_color($deptId) ?>">
<?= $proc ? back_link('process?id=' . $id, $proc['name']) : back_link('process-library?dept=' . $dept['slug'], $dept['name']) ?>
<div class="page-head"><h1 class="title" data-animate><?= $proc ? ($isTpl ? 'Edit template' : 'Edit process') : 'New process' ?></h1></div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>

<?php if (!$proc): ?>
<details class="panel noprint" <?= $template ? '' : '' ?>>
  <summary><?= icon('copy') ?> <?= $template ? 'Pick a different starting point' : 'Start from a template (optional)' ?></summary>
  <?php if (!$template): ?>
  <div class="cards" style="margin:12px 0 0">
    <?php foreach ($tplRows as $t): ?>
    <a class="card" href="<?= base_url('process-edit?dept=' . $dept['slug'] . '&copy=' . $t['id']) ?>"><span class="cad cad-<?= h($t['cadence']) ?>"><?= h(CADENCE[$t['cadence']]) ?></span>
      <h2><?= h($t['name']) ?></h2><p><?= h(mb_strimwidth($t['purpose'], 0, 110, '…')) ?></p></a>
    <?php endforeach; if (!$tplRows): ?><p class="muted">No templates yet. An admin can create them (choose “Reusable template” when saving a process).</p><?php endif ?>
  </div>
  <?php endif ?>
  <div style="margin-top:16px"><p class="form-label">Or copy an existing process</p>
    <form method="get" class="toolbar" style="margin-top:12px">
      <input type="hidden" name="dept" value="<?= h($dept['slug']) ?>">
      <select class="form-input" name="copy" aria-label="Process to copy"><option value="">Choose…</option>
        <?php foreach ($templates as $t): ?><option value="<?= $t['id'] ?>" <?= $copyId == $t['id'] ? 'selected' : '' ?>><?= h($t['dept'] . ' — ' . $t['name']) ?></option><?php endforeach ?></select>
      <button class="btn ghost inline" type="submit">Use as template</button>
    </form>
  </div>
</details>
<?php endif ?>
<?php if ($template): ?><div class="alert ok">Copied from “<?= h($template['source']) ?>”. Names of people were cleared.</div><?php endif ?>
<?php if ($preview): ?>
<div class="panel" id="preview">
  <h2>Preview: not saved yet</h2>
  <p class="help">This is how the flowchart will look. Change the steps below and preview again, or save when it looks right.</p>
  <?php (function (array $steps) { require __DIR__ . '/../components/flowchart.php'; })($preview); ?>
</div>
<?php endif ?>
<form method="post" id="process-form">
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= h($id) ?>"><input type="hidden" name="dept" value="<?= h($dept['slug']) ?>">
  <div class="with-side"><div>
  <div class="panel">
    <h2><span class="flow-num">1</span> What is it?</h2>
    <div class="form-group"><label class="form-label">Name</label><input class="form-input" name="name" required placeholder="e.g. Month-end close" value="<?= h($f['name'] ?? '') ?>"></div>
    <div class="form-group"><label class="form-label">Why it exists</label><textarea class="form-input" name="purpose" rows="2" required placeholder="One sentence"><?= h($f['purpose'] ?? '') ?></textarea></div>
    <div class="grid2">
      <div class="form-group"><label class="form-label">How often</label>
        <select class="form-input" name="cadence"><?php foreach (CADENCE as $k => $label): ?><option value="<?= $k ?>" <?= ($f['cadence'] ?? 'as_needed') === $k ? 'selected' : '' ?>><?= h($label) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Owner</label><input class="form-input" name="owner_position" list="positions" placeholder="Position" value="<?= h($f['owner_position'] ?? '') ?>"></div>
    </div>
  </div>

  <div class="panel">
    <h2><span class="flow-num">2</span> Steps <span class="muted" style="font-weight:400">· the flowchart is drawn from these</span></h2>
    <p class="help">One row per step, in order. Each different “Who” becomes a lane in the flowchart. Moving or removing a step keeps the “go to step #” numbers right.</p>
    <div class="shape-key" aria-hidden="true"><span><i class="sk-box"></i>Step</span><span><i class="sk-dia"></i>Yes/no question</span><span><i class="sk-end"></i>Stops here</span></div>
    <datalist id="positions"><?php foreach ($positions as $p): ?><option value="<?= h($p['title']) ?>"><?= h($p['holder_name']) ?></option><?php endforeach ?></datalist>
    <?php $titles = array_map(fn($s) => trim((string) ($s['title'] ?? '')), $steps); ?>
    <div id="steps"><?php foreach ($steps as $i => $s) step_row((string) $i, $s, $titles); ?></div>
    <button type="button" class="btn ghost inline" id="add-step"><?= icon('plus') ?>Add step</button>
    <template id="step-template"><?php step_row('__i__', []); ?></template>
  </div>

  <details class="panel">
    <summary><span class="flow-num">3</span> More details (optional)</summary>
    <div class="grid2">
      <div class="form-group"><label class="form-label">Starts when…</label><input class="form-input" name="trigger" placeholder="e.g. The first working day of the month" value="<?= h($f['trigger'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Exact schedule</label><input class="form-input" name="frequency" placeholder="e.g. Every Monday 9:00" value="<?= h($f['frequency'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">How long it takes</label><input class="form-input" name="duration" placeholder="e.g. 2 hours" value="<?= h($f['duration'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Who to ask when stuck</label><input class="form-input" name="escalation" placeholder="e.g. Team Lead" value="<?= h($f['escalation'] ?? '') ?>"></div>
    </div>
    <div class="form-group"><label class="form-label">Needed before starting</label><textarea class="form-input" name="inputs" rows="2" placeholder="Reports, access, files…"><?= h($f['inputs'] ?? '') ?></textarea></div>
    <div class="form-group"><label class="form-label">How we know it went well</label><textarea class="form-input" name="kpi" rows="2" placeholder="e.g. Done by 10:00, no errors"><?= h($f['kpi'] ?? '') ?></textarea></div>
    <div class="form-group"><label class="form-label">What can go wrong</label><textarea class="form-input" name="exceptions" rows="2"><?= h($f['exceptions'] ?? '') ?></textarea></div>
    <div class="form-group"><label class="form-label">Tips for new hires</label><textarea class="form-input" name="notes" rows="2"><?= h($f['notes'] ?? '') ?></textarea></div>
    <div class="form-group"><label class="form-label">Related policies and forms</label>
      <input class="form-input" type="search" placeholder="Filter the list" aria-label="Filter policies and forms" data-filter-list="doc-picks" style="margin-bottom:6px">
      <div class="pick-list" id="doc-picks"><?php foreach ($allDocs as $d): ?><label><input type="checkbox" name="docs[]" value="<?= $d['id'] ?>" <?= in_array((int) $d['id'], $picked, true) ? 'checked' : '' ?>> <?= type_badge($d['type']) ?> <?= h($d['title']) ?></label><?php endforeach ?></div>
      <p class="help">Tick every policy or form a person needs for this process.</p></div>
  </details>
  </div>

  <aside class="side-panel">
    <div class="panel"><h2>Save</h2>
      <div class="form-group"><label class="form-label">Status</label>
        <select class="form-input" name="status"><?php foreach (['draft' => 'Draft: only editors', 'active' => is_admin($user) ? 'Published: everyone' : 'Published: everyone, after approval', 'archived' => 'Archived: hidden'] as $st => $lab): ?><option value="<?= $st ?>" <?= ($f['status'] ?? '') === $st ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Who can see it</label>
        <?php $curVis = $f['visibility'] ?? ($proc['visibility'] ?? 'everyone'); if ($proc && $user['role'] !== 'superadmin'): ?>
          <p><b><?= h(VISIBILITY[$curVis]) ?></b></p><p class="help">To change this, ask the Superadmin.</p>
        <?php else: ?>
          <select class="form-input" name="visibility"><?php foreach (VISIBILITY as $k => $lab): ?><option value="<?= $k ?>" <?= $curVis === $k ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach ?></select>
          <p class="help">Private and confidential are approved by the Superadmin.</p>
        <?php endif ?></div>
      <div class="form-group"><label class="form-label">Save as</label>
        <select class="form-input" name="kind"><option value="process" <?= !$isTpl ? 'selected' : '' ?>>Process</option><option value="template" <?= $isTpl ? 'selected' : '' ?>>Template (starting point)</option></select></div>
      <div class="form-group"><label class="form-label"><?= $proc ? 'What changed?' : 'Note (optional)' ?></label>
        <input class="form-input" name="changelog" <?= $proc ? 'required' : '' ?> placeholder="<?= $proc ? 'e.g. Added an approval step' : 'e.g. First version' ?>" value="<?= h($_POST['changelog'] ?? '') ?>"></div>
      <button class="btn ghost" type="submit" name="preview" value="1" formaction="#preview" formnovalidate><?= icon('eye') ?>Preview flowchart</button>
      <button class="btn" type="submit"><?= icon('check') ?>Save <?= $proc ? 'new version' : 'process' ?></button>
      <p class="help">Old versions are always kept.</p>
    </div>
  </aside>
  </div>
</form>
</div>
<script src="<?= base_url('frontend/js/process-edit.js') ?>"></script>
<?php require __DIR__ . '/../components/app_close.php';
