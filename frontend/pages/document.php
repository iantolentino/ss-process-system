<?php
require_once __DIR__ . '/../../backend/services/documents.php';
require_once __DIR__ . '/../../backend/services/comments.php';
require_once __DIR__ . '/../../backend/services/processes.php';   // "Used in processes" box
$user = require_login();
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

$s = db()->prepare('SELECT d.*, CONCAT(u.first_name, " ", u.last_name) AS owner FROM documents d LEFT JOIN users u ON u.id = d.owner_id WHERE d.id = ?');
$s->execute([$id]);
$doc = $s->fetch();
$canEdit = $doc && can_manage_doc($user, $doc);
if (!$doc || !can_see($user, $doc, 'owner_id') || ($doc['status'] !== 'active' && !$canEdit)) { error_page(404, 'Document not found.'); }

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    $isComment = in_array($act, ['comment', 'comment_edit', 'comment_remove'], true);
    if (!$canEdit && $act !== 'ack' && !$isComment) { error_page(403, 'You do not have access to this action.'); }
    try {
        if ($isComment) {
            flash(handle_comment_post($user, 'document', $doc, 'owner_id', $canEdit, $act));
            redirect("document?id=$id#comments");
        } elseif ($act === 'ack') {
            acknowledge($user, $id);
            flash('Thank you. Your confirmation is recorded.');
        } elseif ($act === 'version') {
            add_version($user, $id, $_POST, $_FILES['file'] ?? []);
            flash(is_admin($user) ? 'New version uploaded.' : 'Sent to an admin for approval. Staff keep seeing the current version until then.');
        } else {
            update_document($user, $id, $_POST);
            flash('Document updated.');
        }
        redirect("document?id=$id");
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

// Versions that are waiting for approval or were rejected are only shown to editors.
$vs = db()->prepare('SELECT v.*, CONCAT(u.first_name, " ", u.last_name) AS uploader FROM document_versions v JOIN users u ON u.id = v.uploaded_by WHERE document_id = ? AND (? OR v.approval = "approved") ORDER BY v.id DESC');
$vs->execute([$id, (int) $canEdit]);
$versions = $vs->fetchAll();
$next = count($versions) + 1 . '.0';

// Read and confirm: has this person confirmed the version in force, and (for editors) who has not yet.
$askAck = $doc['ack_required'] && $doc['status'] === 'active';
$myAck = $notYet = null;
if ($askAck) {
    $a = db()->prepare('SELECT acked_at FROM acknowledgements WHERE user_id = ? AND version_id = ?');
    $a->execute([$user['id'], $doc['current_version_id']]);
    $myAck = $a->fetchColumn() ?: null;
    if ($canEdit) {
        $a = db()->prepare('SELECT CONCAT(u.first_name, " ", u.last_name) FROM users u LEFT JOIN acknowledgements k ON k.user_id = u.id AND k.version_id = ?
                            WHERE u.active = 1 AND k.user_id IS NULL ORDER BY u.first_name, u.last_name');
        $a->execute([$doc['current_version_id']]);
        $notYet = $a->fetchAll(PDO::FETCH_COLUMN);
        $people = (int) db()->query('SELECT COUNT(*) FROM users WHERE active = 1')->fetchColumn();
    }
}
$owners = is_admin($user) ? db()->query("SELECT id, CONCAT(first_name, ' ', last_name) AS name FROM users WHERE active = 1 AND role IN ('superadmin','admin','manager','officer') ORDER BY first_name, last_name")->fetchAll() : [];

// ?compare=<version id>: that version against the one uploaded just before it.
$cmp = null;
if (isset($_GET['compare'])) {
    foreach ($versions as $k => $v) if ($v['id'] == (int) $_GET['compare'] && isset($versions[$k + 1])) $cmp = ['new' => $v, 'old' => $versions[$k + 1]];
    if ($cmp) {
        $lines = function (array $v) {
            $p = ROOT . '/' . $v['file_path'];
            return in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), ['txt', 'csv'], true) && is_file($p) && filesize($p) < 200000
                ? preg_split('/\R/', rtrim((string) file_get_contents($p))) : null;
        };
        [$o, $n] = [$lines($cmp['old']), $lines($cmp['new'])];
        $cmp['diff'] = $o !== null && $n !== null ? diff_lines($o, $n) : null;
    }
}

$tl = db()->prepare('SELECT a.at, a.action, CONCAT(u.first_name, " ", u.last_name) AS who FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
                     WHERE a.entity = "document" AND a.entity_id = ? ORDER BY a.id DESC');
$tl->execute([$id]);
$timeline = $tl->fetchAll();

// Comments (see backend/services/comments.php)
$threads = load_threads($user, 'document', $id, $canEdit);
$mentionable = item_people($doc, 'owner_id');
$itemId = $id;
$commentsOpen = $doc['status'] === 'active';
$depts = db()->query('SELECT id, name FROM departments ORDER BY sort')->fetchAll();
$deptName = array_column($depts, 'name', 'id')[$doc['department_id']] ?? null;
$usedIn = processes_using_document($user, $id);   // processes that link this document (right column)
$title = $doc['title'];
require __DIR__ . '/../components/app_open.php';
?>
<?php // Back to where the person came from: a department's Documents tab (?from=slug), else the list of this type.
$from = null;
if (($_GET['from'] ?? '') !== '') { $f = db()->prepare('SELECT name, slug FROM departments WHERE slug = ?'); $f->execute([$_GET['from']]); $from = $f->fetch() ?: null; } ?>
<?= $from ? back_link('process-library?dept=' . $from['slug'] . '#documents', $from['name']) : back_link('policies?type=' . $doc['type'], DOC_TYPES[$doc['type']]) ?>
<?php
$cur = current(array_filter($versions, fn($v) => $v['id'] == $doc['current_version_id'])) ?: null;
$isPdf = $cur && strtolower(pathinfo($cur['original_name'], PATHINFO_EXTENSION)) === 'pdf';
$docNo = ['policy' => 'POL', 'memo' => 'MEM', 'manual' => 'MAN', 'form' => 'FRM'][$doc['type']] . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);
?>
<?php $mustConfirm = $askAck && !$myAck && !($cur && (int) $cur['uploaded_by'] === (int) $user['id']); ?>
<?php if ($mustConfirm): ?><div class="doc-banner noprint" role="status"><?= icon('clock') ?><span><b>Please read and confirm this document.</b><?= $cur && $cur['changelog'] !== '' ? ' Version ' . h($cur['version_no']) . ': ' . h($cur['changelog']) : '' ?></span><a class="btn inline sm" href="#confirm">Go to confirm</a></div><?php endif ?>
<div class="with-side"><div>
<article class="panel doc-sheet">
<p class="kicker"><?= type_badge($doc['type']) ?></p>
<h1 class="title"><?= h($doc['title']) ?><?= $doc['status'] !== 'active' ? ' <span class="badge off">' . h(STATUS_WORDS[$doc['status']] ?? $doc['status']) . '</span>' : '' ?><?= vis_badge($doc['visibility']) ?></h1>
<?php // Document control strip: the facts people look for first. ?>
<dl class="doc-ctl">
  <div><dt>Document no.</dt><dd><?= $docNo ?></dd></div>
  <div><dt>Version</dt><dd><?= $cur ? h($cur['version_no']) : '—' ?></dd></div>
  <div><dt>Effective</dt><dd><?= $cur ? h(date('j M Y', strtotime($cur['effective_date']))) : '—' ?></dd></div>
  <div><dt>Owner</dt><dd><?= h($doc['owner'] ?? '—') ?></dd></div>
</dl>
<nav class="doc-jump noprint" aria-label="On this page">
  <?php if ($isPdf): ?><a href="#preview">Preview</a><?php endif ?><a href="#versions">Versions (<?= count($versions) ?>)</a><a href="#comments">Comments</a><?php if ($canEdit): ?><a href="#activity">Activity</a><?php endif ?>
</nav>
<?php
// Other properties (Notion-style rows). Status is always in words.
$today = date('Y-m-d');
$props = [['layers', 'Status', status_label(STATUS_WORDS[$doc['status']] ?? $doc['status'], ['active' => 'ok', 'draft' => 'warn'][$doc['status']] ?? '') . ($doc['status'] === 'active' ? ' <span class="muted">current version</span>' : '')]];
$props[] = ['grid', 'Department', h($deptName ?? 'Company-wide')];
$props[] = ['tagi', 'Category', h($doc['category'] ?: 'No category')];
if ($doc['review_due']) $props[] = ['clock', 'Check again by', h(date('j M Y', strtotime($doc['review_due']))) . ($doc['review_due'] < $today ? ' ' . status_label('Overdue', 'bad') : '')];
if ($doc['memo_from']) $props[] = ['user', 'Memo from', h($doc['memo_from'])];
if ($doc['audience']) $props[] = ['users', 'For', h($doc['audience'])];
if ($doc['expires_on']) $props[] = ['clock', 'Expires', h(date('j M Y', strtotime($doc['expires_on']))) . ($doc['expires_on'] < $today ? ' ' . status_label('Expired', 'bad') : '')];
if ($doc['visibility'] !== 'everyone') $props[] = ['eye', 'Who can see it', h(VISIBILITY[$doc['visibility']])];
if ($doc['sharepoint_url']) $props[] = ['copy', 'SharePoint', '<a href="' . h($doc['sharepoint_url']) . '" target="_blank" rel="noopener">Open in SharePoint ↗</a>'];
?>
<dl class="props"><?php foreach ($props as [$ic, $label, $value]): ?><div class="prop"><dt><?= icon($ic) ?><?= h($label) ?></dt><dd><?= $value ?></dd></div><?php endforeach ?></dl>
<?php if ($cur && $cur['approval'] === 'approved' && $cur['changelog'] !== ''): ?>
<details class="doc-changes"><summary>What changed in version <?= h($cur['version_no']) ?></summary><p><?= h($cur['changelog']) ?></p></details>
<?php endif ?>
</article>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
<?php if ($canEdit && $versions && $versions[0]['approval'] === 'rejected'): ?><div class="alert error noprint"><b>Version <?= h($versions[0]['version_no']) ?> was not approved.</b> <?= $versions[0]['decision_note'] !== '' ? 'Reason: ' . h($versions[0]['decision_note']) . '. ' : '' ?><?= $cur && $cur['approval'] === 'approved' ? 'Staff still see version ' . h($cur['version_no']) . '. ' : '' ?>Upload a new version to try again.</div><?php endif ?>
<?php if (array_filter($versions, fn($v) => $v['approval'] === 'pending')): ?><div class="alert ok">A version is waiting for approval<?= $doc['visibility'] === 'everyone' ? ' by an admin' : ' by the Superadmin' ?>. Staff do not see it yet.<?php if (can_approve($user, $doc['visibility'])): ?> <a href="<?= base_url('approvals') ?>">Go to approvals</a><?php endif ?></div><?php endif ?>


<?php if ($isPdf): // Preview loads only when opened, so a page visit is not logged as a "view". ?>
<details class="panel preview noprint" id="preview"><summary><h2>Preview</h2><span class="muted"><?= h($cur['original_name']) ?></span></summary>
  <iframe title="Preview of <?= h($doc['title']) ?>" data-src="<?= base_url('download?v=' . $cur['id'] . '&inline=1') ?>"></iframe>
</details>
<?php endif ?>

<?php if ($askAck): ?>
<div class="panel doc-confirm" id="confirm"><div>
  <h2>Read &amp; confirm</h2>
  <?php if ($cur && (int) $cur['uploaded_by'] === (int) $user['id']): ?><p class="muted">You uploaded this version, so you are not asked to confirm it.</p>
  <?php elseif ($myAck): ?><p class="muted">You confirmed on <?= h(date('j M Y, H:i', strtotime($myAck))) ?> that you have read the current version.</p>
  <?php else: ?><p class="muted" style="margin:2px 0 10px">Please read the current version, then confirm. Your confirmation is saved with the date.</p>
  <form method="post" class="ack-form"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="ack">
    <label><input type="checkbox" required> I have read and understood version <?= $cur ? h($cur['version_no']) : '' ?>.</label>
    <button class="btn go inline" type="submit">Confirm I have read it</button></form>
  <?php endif ?>
  <?php if ($notYet !== null): ?>
  <details style="margin-top:12px"><summary><?= $people - count($notYet) ?> of <?= $people ?> people have confirmed the current version</summary>
    <p class="help" style="margin-top:8px"><?= $notYet ? 'Not yet: ' . h(implode(', ', $notYet)) : 'Everyone has confirmed.' ?></p></details>
  <?php endif ?>
</div></div>
<?php endif ?>

<div class="panel" id="versions">
  <h2>Versions</h2>
  <div class="table-wrap"><table class="tbl">
    <tr><th>Version</th><th>Applies from</th><th>Uploaded</th><th>By</th><th>What changed</th><th>File</th></tr>
    <?php foreach ($versions as $v): ?>
    <tr>
      <td><?= h($v['version_no']) ?> <?= $v['approval'] !== 'approved' ? '<span class="badge ' . ($v['approval'] === 'pending' ? 'warn">waiting for approval' : 'off">rejected') . '</span>' : ($v['id'] == $doc['current_version_id'] ? '<span class="badge">current</span>' : '') ?></td>
      <td><?= h(short_date($v['effective_date'])) ?></td><td><?= h(short_date($v['uploaded_at'], true)) ?></td><td><?= h($v['uploader']) ?></td>
      <td><?= h($v['changelog']) ?><?= $v['decision_note'] !== '' ? ' <span class="muted">(' . h($v['decision_note']) . ')</span>' : '' ?><?php if ($v !== end($versions)): ?> · <a href="<?= base_url('document?id=' . $id . '&compare=' . $v['id']) ?>#compare">Compare with previous</a><?php endif ?></td>
      <td><a href="<?= base_url('download?v=' . $v['id']) ?>"><?= h($v['original_name']) ?></a><?php if (strtolower(pathinfo($v['original_name'], PATHINFO_EXTENSION)) === 'pdf'): ?>
        · <a href="<?= base_url('download?v=' . $v['id'] . '&inline=1') ?>" target="_blank" rel="noopener">View</a><?php endif ?></td>
    </tr>
    <?php endforeach ?>
  </table></div>
</div>

<?php if ($cmp): ?>
<div class="panel" id="compare">
  <h2>Version <?= h($cmp['old']['version_no']) ?> → <?= h($cmp['new']['version_no']) ?></h2>
  <p class="muted">Effective <?= h($cmp['old']['effective_date']) ?> → <?= h($cmp['new']['effective_date']) ?> · uploaded by <?= h($cmp['new']['uploader']) ?> on <?= h($cmp['new']['uploaded_at']) ?>
    · size <?= (int) $cmp['old']['size_bytes'] ?> → <?= (int) $cmp['new']['size_bytes'] ?> bytes<br>
    Reason given: <?= h($cmp['new']['changelog']) ?></p>
  <?php if ($cmp['diff'] === null): ?>
    <p class="muted">A line-by-line comparison is only available for .txt and .csv files. Download both versions to compare other file types.</p>
  <?php elseif (!array_filter($cmp['diff'], fn($d) => $d[0] !== '=')): ?>
    <p class="muted">The text of both files is identical.</p>
  <?php else: ?>
    <pre class="diff"><?php foreach ($cmp['diff'] as [$k, $line]): ?><span class="d<?= $k === '=' ? 'eq' : ($k === '+' ? 'add' : 'del') ?>"><?= $k === '=' ? '  ' : $k . ' ' ?><?= h($line) ?></span><?php endforeach ?></pre>
  <?php endif ?>
</div>
<?php endif ?>

<?php require __DIR__ . '/../components/comments.php'; ?>

<?php if ($canEdit): ?>
</div>
<aside class="side-panel noprint" aria-label="Actions">
  <div class="panel panel-actions" role="region" aria-label="Actions"><h2>Actions</h2><div class="side-actions">
<?php if ($isPdf): ?>
    <a class="btn inline" href="<?= base_url('download?v=' . $cur['id'] . '&inline=1') ?>" target="_blank" rel="noopener"><?= icon('eye') ?>Open PDF</a>
    <a class="btn ghost inline" href="<?= base_url('download?v=' . $doc['current_version_id']) ?>"><?= icon('download') ?>Download</a>
    <?php else: ?>
    <a class="btn inline" href="<?= base_url('download?v=' . $doc['current_version_id']) ?>"><?= icon('file') ?>Download current</a>
    <?php endif ?>
    <button class="btn ghost inline" type="button" data-open="sheet-version"><?= icon('upload') ?>Upload a new version</button>
    <button class="btn ghost inline" type="button" data-open="sheet-edit"><?= icon('edit') ?>Edit details or archive</button>
    <button class="btn ghost inline" type="button" onclick="print()"><?= icon('print') ?>Print</button>
  </div></div>
  <?= glance('Used in processes', $usedIn
      ? array_map(fn($p) => [h($p['dept']), '<a href="' . h(base_url('process?id=' . $p['id'])) . '">' . h($p['name']) . '</a>'], $usedIn)
      : [['Processes', 'Not linked to any process yet']], true) ?>
  <div class="panel" id="activity"><h2>Activity</h2><ul class="mini-log">
    <?php foreach ($timeline as $t): ?><li><?= h(ucfirst(str_replace('_', ' ', $t['action']))) ?><small><?= h($t['who'] ?? 'system') ?> · <?= h(short_date($t['at'], true)) ?></small></li><?php endforeach ?>
  </ul></div>
</aside>
</div>

<dialog class="sheet" id="sheet-version" aria-labelledby="sv-h" <?= $error && ($_POST['action'] ?? '') === 'version' ? 'data-autoopen' : '' ?>>
  <button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button><h2 id="sv-h">Upload a new version</h2>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="version">
    <div class="grid2">
      <div class="form-group"><label class="form-label">Version</label><input class="form-input" name="version_no" required value="<?= h($_POST['version_no'] ?? $next) ?>"></div>
      <div class="form-group"><label class="form-label">Starts to apply on</label><input class="form-input" type="date" name="effective_date" required value="<?= h($_POST['effective_date'] ?? date('Y-m-d')) ?>"></div>
      <div class="form-group"><label class="form-label">Check again on</label><input class="form-input" type="date" name="review_due" value="<?= h($_POST['review_due'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">File</label><input class="form-input" type="file" name="file" required></div>
    </div>
    <div class="form-group"><label class="form-label">What changed? (required)</label><input class="form-input" name="changelog" required value="<?= h($_POST['changelog'] ?? '') ?>"></div>
    <button class="btn inline" type="submit">Upload version</button>
  </form>
</dialog>

<dialog class="sheet" id="sheet-edit" aria-labelledby="se-h" <?= $error && !in_array($_POST['action'] ?? '', ['version', 'ack'], true) ? 'data-autoopen' : '' ?>>
  <button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button><h2 id="se-h">Edit details or archive</h2>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= $id ?>">
    <div class="grid2">
      <div class="form-group"><label class="form-label">Title</label><input class="form-input" name="title" required value="<?= h($doc['title']) ?>"></div>
      <div class="form-group"><label class="form-label">Category</label><input class="form-input" name="category" value="<?= h($doc['category']) ?>"></div>
      <div class="form-group"><label class="form-label">Department</label><select class="form-input" name="department_id"><option value="">Company-wide</option>
        <?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= $d['id'] == $doc['department_id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Who can see it</label>
        <?php if ($user['role'] === 'superadmin'): ?><select class="form-input" name="visibility"><?php foreach (VISIBILITY as $k => $lab): ?><option value="<?= $k ?>" <?= $doc['visibility'] === $k ? 'selected' : '' ?>><?= h($lab) ?></option><?php endforeach ?></select>
        <?php else: ?><p><b><?= h(VISIBILITY[$doc['visibility']]) ?></b></p><?php endif ?></div>
      <div class="form-group"><label class="form-label">Check again on</label><input class="form-input" type="date" name="review_due" value="<?= h($doc['review_due']) ?>"></div>
      <div class="form-group"><label class="form-label">SharePoint link</label><input class="form-input" name="sharepoint_url" value="<?= h($doc['sharepoint_url']) ?>"></div>
      <?php if ($doc['type'] === 'memo'): ?>
      <div class="form-group"><label class="form-label">Memo from</label><input class="form-input" name="memo_from" value="<?= h($doc['memo_from']) ?>"></div>
      <div class="form-group"><label class="form-label">Audience</label><input class="form-input" name="audience" value="<?= h($doc['audience']) ?>"></div>
      <div class="form-group"><label class="form-label">Expires</label><input class="form-input" type="date" name="expires_on" value="<?= h($doc['expires_on']) ?>"></div>
      <?php endif ?>
      <div class="form-group"><label class="form-label">Status</label>
        <select class="form-input" name="status"><?php foreach (DOC_STATUS as $st): ?><option value="<?= $st ?>" <?= $doc['status'] === $st ? 'selected' : '' ?>><?= h(['draft' => 'Draft: only editors', 'active' => 'Published', 'archived' => 'Archived: hidden'][$st] ?? $st) ?></option><?php endforeach ?></select></div>
      <?php if ($owners): ?>
      <div class="form-group"><label class="form-label">Owner</label>
        <select class="form-input" name="owner_id"><?php foreach ($owners as $o): ?><option value="<?= $o['id'] ?>" <?= $o['id'] == $doc['owner_id'] ? 'selected' : '' ?>><?= h($o['name']) ?></option><?php endforeach ?>
          <?php if (!in_array($doc['owner_id'], array_column($owners, 'id'))): ?><option value="" selected><?= h($doc['owner'] ?? 'No owner') ?> (no longer an editor)</option><?php endif ?></select>
</div>
      <?php endif ?>
    </div>
    <div class="form-group"><label><input type="checkbox" name="ack_required" value="1" <?= $doc['ack_required'] ? 'checked' : '' ?>> Ask everyone to confirm they have read this document</label>
</div>
    <button class="btn inline" type="submit">Save</button>
  </form>
</dialog>
<?php else: ?>
</div>
<aside class="side-panel noprint" aria-label="Actions">
  <div class="panel panel-actions" role="region" aria-label="Actions"><h2>Actions</h2><div class="side-actions">
<?php if ($isPdf): ?>
    <a class="btn inline" href="<?= base_url('download?v=' . $cur['id'] . '&inline=1') ?>" target="_blank" rel="noopener"><?= icon('eye') ?>Open PDF</a>
    <a class="btn ghost inline" href="<?= base_url('download?v=' . $doc['current_version_id']) ?>"><?= icon('download') ?>Download</a>
    <?php else: ?>
    <a class="btn inline" href="<?= base_url('download?v=' . $doc['current_version_id']) ?>"><?= icon('file') ?>Download</a>
    <?php endif ?>
  </div></div>
  <?= glance('Used in processes', $usedIn
      ? array_map(fn($p) => [h($p['dept']), '<a href="' . h(base_url('process?id=' . $p['id'])) . '">' . h($p['name']) . '</a>'], $usedIn)
      : [['Processes', 'Not linked to any process yet']], true) ?>
</aside>
</div>
<?php endif ?>
<?php require __DIR__ . '/../components/app_close.php';
