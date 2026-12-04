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
        redirect('approvals');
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

// Approve button, and a reject button that needs a reason.
$buttons = function (string $kind, int $vid) { ?>
  <form method="post" class="toolbar" style="margin:8px 0 0">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="kind" value="<?= $kind ?>"><input type="hidden" name="vid" value="<?= $vid ?>">
    <button class="btn inline sm" name="decision" value="approve">Approve</button>
    <input class="form-input" name="note" maxlength="500" placeholder="Reason (needed to reject)" aria-label="Reason">
    <button class="btn ghost inline sm" name="decision" value="reject">Reject</button>
  </form>
<?php };
?>
<div class="page-head"><div>
  <h1 class="title" data-animate>Approvals</h1>
</div></div>
<div class="with-side"><div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>

<div class="home-grid">
<div class="panel" data-animate>
  <h2>Policies, memos, manuals and forms <span class="muted">· <?= count($docs) ?></span></h2>
  <?php foreach ($docs as $d): ?>
  <div class="req">
    <strong><a href="<?= base_url('document?id=' . $d['doc_id']) ?>"><?= h($d['title']) ?></a></strong> <span class="badge off"><?= h($d['type']) ?></span><?= vis_badge($d['visibility']) ?> <span class="badge warn">version <?= h($d['version_no']) ?></span>
    <div class="muted"><?= h($d['who']) ?> · <?= h($d['at']) ?></div>
    <p class="change"><b>What changed:</b> <?= h($d['changelog']) ?></p>
    <p class="muted"><?= $d['cur_no'] !== null ? 'Replaces version ' . h($d['cur_no']) . ' (applies from ' . h($d['cur_from']) . ')' : 'First version: nothing is published yet' ?> · new one applies from <?= h($d['effective_date']) ?></p>
    <p><a class="btn ghost inline sm" target="_blank" rel="noopener" href="<?= base_url('download?v=' . $d['id'] . (strtolower(pathinfo($d['original_name'], PATHINFO_EXTENSION)) === 'pdf' ? '&inline=1' : '')) ?>">Open the file: <?= h($d['original_name']) ?></a></p>
    <?php $buttons('document', (int) $d['id']) ?>
  </div>
  <?php endforeach; if (!$docs): ?><?= empty_state('Nothing is waiting.') ?><?php endif ?>
</div>

<div class="panel" data-animate>
  <h2>Processes <span class="muted">· <?= count($procs) ?></span></h2>
  <?php foreach ($procs as $p): ?>
  <div class="req">
    <strong><a href="<?= base_url('process?id=' . $p['proc_id'] . '&v=' . $p['version_no'] . '&changes=1') ?>"><?= h($p['name']) ?></a></strong> <span class="badge off"><?= h($p['dept']) ?></span><?= vis_badge($p['visibility']) ?> <span class="badge warn">version <?= (int) $p['version_no'] ?></span>
    <div class="muted"><?= h($p['who']) ?> · <?= h($p['at']) ?></div>
    <p class="change"><b>What changed:</b> <?= h($p['changelog']) ?></p>
    <?php if ($p['cur_snap'] === null): ?><p class="muted">First version: nothing is published yet.</p>
    <?php else: $diff = diff_snapshots(json_decode($p['cur_snap'], true) ?: ['steps' => []], json_decode($p['snapshot'], true) ?: ['steps' => []]); ?>
    <ul class="plain diff-list"><?php foreach (array_slice($diff, 0, 8) as $c): ?><li><?= h($c) ?></li><?php endforeach ?><?php if (count($diff) > 8): ?><li class="muted">and <?= count($diff) - 8 ?> more</li><?php endif ?><?php if (!$diff): ?><li class="muted">No change to the steps or details.</li><?php endif ?></ul>
    <?php endif ?>
    <p><a class="btn ghost inline sm" href="<?= base_url('process?id=' . $p['proc_id'] . '&v=' . $p['version_no'] . '&changes=1') ?>">See the whole process</a></p>
    <?php $buttons('process', (int) $p['id']) ?>
  </div>
  <?php endforeach; if (!$procs): ?><?= empty_state('Nothing is waiting.') ?><?php endif ?>
</div>
</div>
</div>
<?php
// Right column: decisions this month and staff suggestions (the admin sees everything they may approve).
$scope = $user['role'] === 'superadmin' ? '1=1' : "x.visibility = 'everyone'";
$month = "DATE_FORMAT(CURDATE(), '%Y-%m-01')";
$dec = db()->query("SELECT SUM(a = 'approved'), SUM(a = 'rejected') FROM (
    SELECT v.approval a FROM document_versions v JOIN documents x ON x.id = v.document_id WHERE v.decided_at >= $month AND $scope
    UNION ALL SELECT v.approval FROM process_versions v JOIN processes x ON x.id = v.process_id WHERE v.decided_at >= $month AND $scope) t")->fetch(PDO::FETCH_NUM);
$oldest = db()->query("SELECT MIN(t) FROM (SELECT MIN(v.uploaded_at) t FROM document_versions v JOIN documents x ON x.id = v.document_id WHERE v.approval = 'pending' AND $scope
    UNION ALL SELECT MIN(v.created_at) FROM process_versions v JOIN processes x ON x.id = v.process_id WHERE v.approval = 'pending' AND $scope) m")->fetchColumn();
$waitDays = $oldest ? max(0, (int) floor((time() - strtotime($oldest)) / 86400)) : null;
$sug = db()->query("SELECT status, COUNT(*) FROM change_requests GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<aside class="side-panel" aria-label="About approvals">
  <?= glance('Approvals', 'check', 'rose', [
      ['Waiting', (count($docs) + count($procs)) ? status_label((string) (count($docs) + count($procs)), 'warn') : '0'],
      ['Approved this month', (string) (int) $dec[0]], ['Rejected this month', (string) (int) $dec[1]],
      ['Oldest waiting', $waitDays === null ? 'Nothing waiting' : ($waitDays === 0 ? 'Today' : "$waitDays day" . ($waitDays === 1 ? '' : 's'))]], true) ?>
  <?= glance('Staff suggestions', 'help', 'violet', [['Open', (int) ($sug['open'] ?? 0)], ['Approved, to be updated', (int) ($sug['approved'] ?? 0)], ['Done', (int) ($sug['done'] ?? 0)], ['Not taken', (int) ($sug['rejected'] ?? 0)]]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
