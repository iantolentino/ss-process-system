<?php
// Admin only: everything a manager or officer sent that staff cannot see until it is approved.
// Private and confidential items are listed for the Superadmin only, who approves them.
require_once __DIR__ . '/../../backend/services/documents.php';
require_once __DIR__ . '/../../backend/services/processes.php';
$user = require_role('admin');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $approve = ($_POST['decision'] ?? '') === 'approve';
        $decide = ($_POST['kind'] ?? '') === 'process' ? 'decide_process_version' : 'decide_document_version';
        $vid = (int) ($_POST['vid'] ?? 0);
        $vis = db()->prepare($decide === 'decide_process_version'
            ? 'SELECT p.visibility FROM process_versions v JOIN processes p ON p.id = v.process_id WHERE v.id = ?'
            : 'SELECT d.visibility FROM document_versions v JOIN documents d ON d.id = v.document_id WHERE v.id = ?');
        $vis->execute([$vid]);
        $decide($user, $vid, $approve, (string) ($_POST['note'] ?? ''));
        $who = ['private' => 'Its department, the admins and you can see it now.', 'confidential' => 'Only the creator and you can see it.'][$vis->fetchColumn()] ?? 'Staff can see it now.';
        flash($approve ? "Approved. $who" : 'Rejected. The person was told why.');
        redirect(($_POST['back'] ?? '') === 'dashboard' ? 'dashboard' : 'approvals');   // Approve from Home goes back to Home
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$docs = db()->query("SELECT v.id, v.version_no, v.changelog, v.uploaded_at AS at, v.effective_date, v.original_name, d.id AS doc_id, d.type, d.title, d.visibility, CONCAT(u.first_name, ' ', u.last_name) AS who,
                            cur.version_no AS cur_no, cur.effective_date AS cur_from
                     FROM document_versions v JOIN documents d ON d.id = v.document_id JOIN users u ON u.id = v.uploaded_by
                     LEFT JOIN document_versions cur ON cur.id = d.current_version_id AND cur.id <> v.id WHERE v.approval = 'pending' AND " . ($user['role'] === 'superadmin' ? '1=1' : "d.visibility = 'everyone'") . " ORDER BY v.id")->fetchAll();
$procs = db()->query("SELECT v.id, v.version_no, v.changelog, v.created_at AS at, v.snapshot, cur.snapshot AS cur_snap, p.id AS proc_id, p.name, p.visibility, dp.name AS dept, CONCAT(u.first_name, ' ', u.last_name) AS who
                      FROM process_versions v JOIN processes p ON p.id = v.process_id JOIN departments dp ON dp.id = p.department_id JOIN users u ON u.id = v.created_by
                      LEFT JOIN process_versions cur ON cur.id = p.current_version_id AND cur.id <> v.id
                      WHERE v.approval = 'pending' AND " . ($user['role'] === 'superadmin' ? '1=1' : "p.visibility = 'everyone'") . " ORDER BY v.id")->fetchAll();

$title = 'Approvals';
require __DIR__ . '/../components/app_open.php';

// One list of everything waiting, oldest first: [kind, version id, row].
$items = array_merge(array_map(fn($d) => ['document', $d], $docs), array_map(fn($p) => ['process', $p], $procs));
usort($items, fn($x, $y) => strcmp($x[1]['at'], $y[1]['at']));
?>
<div class="page-head"><div>
  <h1 class="title">Approvals</h1>
</div></div>
<div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>

<p class="muted count-line"><?= count($items) ? count($items) . ' waiting · oldest first · nothing is published until it is approved' : '' ?></p>
<?php if (!$items): ?><?= empty_state('Nothing is waiting. New uploads and process changes from managers and officers show up here.') ?><?php else: ?>
<div class="appr-cards">
  <?php foreach ($items as [$kind, $r]): $isDoc = $kind === 'document';
    $href = $isDoc ? 'document?id=' . $r['doc_id'] : 'process?id=' . $r['proc_id'] . '&v=' . $r['version_no'] . '&changes=1'; ?>
  <article class="panel appr-card">
    <header>
      <?= $isDoc ? type_badge($r['type']) : '<span class="type-badge c-slate">Process</span>' ?>
      <div class="appr-title"><a href="<?= base_url($href) ?>"><?= h($isDoc ? $r['title'] : $r['name']) ?></a><?= vis_badge($r['visibility']) ?>
        <span class="muted">Version <?= h($r['version_no']) ?><?= $isDoc ? '' : ' · ' . h($r['dept']) ?> · <?= ($isDoc ? $r['cur_no'] : $r['cur_snap']) === null ? 'first version' : 'update' ?></span></div>
      <span class="person"><?= avatar($r['who']) ?><span><?= h($r['who']) ?><span class="muted"><?= h(date('j M Y, H:i', strtotime($r['at']))) ?></span></span></span>
    </header>
    <div class="appr-what"><span class="muted">What changed · </span><?= h($r['changelog']) ?>
      <?php if ($isDoc): ?>
        <div class="muted">Applies from <?= h(date('j M Y', strtotime($r['effective_date']))) ?> · <a target="_blank" rel="noopener" href="<?= base_url('download?v=' . $r['id'] . (strtolower(pathinfo($r['original_name'], PATHINFO_EXTENSION)) === 'pdf' ? '&inline=1' : '')) ?>">Open the file</a></div>
      <?php elseif ($r['cur_snap'] !== null): $diff = diff_snapshots(json_decode($r['cur_snap'], true) ?: ['steps' => []], json_decode($r['snapshot'], true) ?: ['steps' => []]); ?>
        <details><summary class="muted">See changes (<?= count($diff) ?>)</summary><ul class="plain diff-list"><?php foreach ($diff as $c): ?><li><?= h($c) ?></li><?php endforeach; if (!$diff): ?><li class="muted">No change to the steps or details.</li><?php endif ?></ul></details>
      <?php endif ?></div>
    <footer class="appr-act">
      <a class="linkbtn" href="<?= base_url($href) ?>">Open it</a>
      <button class="btn ghost inline sm danger" type="button" data-open="rej-<?= $kind . (int) $r['id'] ?>">Reject…</button>
      <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="kind" value="<?= $kind ?>"><input type="hidden" name="vid" value="<?= (int) $r['id'] ?>">
        <button class="btn go inline sm" name="decision" value="approve">Approve</button></form>
      <dialog class="sheet sheet-md" id="rej-<?= $kind . (int) $r['id'] ?>" aria-label="Reject">
        <h2>Reject this version?</h2>
        <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="kind" value="<?= $kind ?>"><input type="hidden" name="vid" value="<?= (int) $r['id'] ?>">
          <div class="form-group"><label class="form-label">Reason (the sender gets it by email)</label><textarea class="form-input" name="note" maxlength="500" rows="6" required placeholder="Say what needs to change, so they can fix it and send it again."></textarea><p class="help">Up to 500 characters.</p></div>
          <div class="sheet-buttons"><button type="button" class="btn ghost inline" data-close>Cancel</button><button class="btn inline stop" name="decision" value="reject">Reject</button></div>
        </form>
      </dialog>
    </footer>
  </article>
  <?php endforeach ?>
</div>
<?php endif ?>
</div>
<?php require __DIR__ . '/../components/app_close.php';
