<?php
// Admin-only history of every change: who, what, when, with before/after. CSV export is itself audited.
$user = require_role('admin');

$f = ['user' => (int) ($_GET['user'] ?? 0), 'entity' => trim($_GET['entity'] ?? ''), 'action' => trim($_GET['action'] ?? ''),
      'from' => trim($_GET['from'] ?? ''), 'to' => trim($_GET['to'] ?? ''), 'id' => (int) ($_GET['id'] ?? 0)];
$where = ['1=1'];
// Confidential items are for their creator and the Superadmin only, so their history is hidden from other admins.
if ($user['role'] !== 'superadmin') { $me = (int) $user['id'];
    $where[] = "NOT (a.entity = 'document' AND a.entity_id IN (SELECT id FROM documents WHERE visibility = 'confidential' AND IFNULL(owner_id, 0) <> $me))";
    $where[] = "NOT (a.entity = 'process' AND a.entity_id IN (SELECT id FROM processes WHERE visibility = 'confidential' AND IFNULL(created_by, 0) <> $me))"; }
$args = [];
if ($f['user']) { $where[] = 'a.user_id = ?'; $args[] = $f['user']; }
if ($f['entity'] !== '') { $where[] = 'a.entity = ?'; $args[] = $f['entity']; }
if ($f['action'] !== '') { $where[] = 'a.action = ?'; $args[] = $f['action']; }
if ($f['id']) { $where[] = 'a.entity_id = ?'; $args[] = $f['id']; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $where[] = 'a.at >= ?'; $args[] = $f['from'] . ' 00:00:00'; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to'])) { $where[] = 'a.at <= ?'; $args[] = $f['to'] . ' 23:59:59'; }
$cond = implode(' AND ', $where);
$from = "FROM audit_log a LEFT JOIN users u ON u.id = a.user_id WHERE $cond";
$cols = 'a.id, a.at, a.action, a.entity, a.entity_id, a.ip, a.before_json, a.after_json, CONCAT(u.first_name, " ", u.last_name) AS who';

// Spreadsheet apps run cells starting with = + - @ as formulas; neutralise them.
function csv_cell($v): string {
    $v = (string) $v;
    return $v !== '' && strpos('=+-@', $v[0]) !== false ? "'" . $v : $v;
}

if (($_GET['export'] ?? '') === 'csv') {
    audit((int) $user['id'], 'export', 'audit_log', null, null, array_filter($f));
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['id', 'when', 'who', 'action', 'entity', 'entity_id', 'ip', 'before', 'after']);
    $st = db()->prepare("SELECT $cols $from ORDER BY a.id DESC LIMIT 50000");
    $st->execute($args);
    while ($r = $st->fetch()) {
        fputcsv($out, array_map('csv_cell', [$r['id'], $r['at'], $r['who'] ?? 'system', $r['action'], $r['entity'], $r['entity_id'], $r['ip'], $r['before_json'], $r['after_json']]));
    }
    exit;
}

$per = 50;
$pageNo = max(1, (int) ($_GET['p'] ?? 1));
$cnt = db()->prepare("SELECT COUNT(*) $from");
$cnt->execute($args);
$total = (int) $cnt->fetchColumn();
$st = db()->prepare("SELECT $cols $from ORDER BY a.id DESC LIMIT $per OFFSET " . ($pageNo - 1) * $per);
$st->execute($args);
$rows = $st->fetchAll();

$users = db()->query("SELECT id, CONCAT(first_name, ' ', last_name) AS n FROM users ORDER BY first_name")->fetchAll();
$entities = db()->query('SELECT DISTINCT entity FROM audit_log ORDER BY entity')->fetchAll(PDO::FETCH_COLUMN);
$actions = db()->query('SELECT DISTINCT action FROM audit_log ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

// "Field: old → new" in plain words. Technical keys are hidden; ids become names.
require_once __DIR__ . '/../../backend/services/processes.php';   // CADENCE
const FIELD_WORDS = ['title' => 'Title', 'name' => 'Name', 'type' => 'Type', 'department_id' => 'Department', 'position_id' => 'Position',
    'reports_to_id' => 'Reports to', 'holder_name' => 'Person', 'role' => 'Role', 'email' => 'Email', 'first_name' => 'First name', 'last_name' => 'Last name',
    'middle_name' => 'Middle name', 'active' => 'Can sign in', 'status' => 'Status', 'cadence' => 'How often', 'version_no' => 'Version', 'changelog' => 'Note',
    'approval' => 'Approval', 'effective_date' => 'Starts to apply', 'review_due' => 'Check again on', 'visibility' => 'Who can see it', 'category' => 'Category',
    'purpose' => 'Why it exists', 'owner_position' => 'Owner', 'term' => 'Term', 'definition' => 'Meaning', 'body' => 'Comment', 'week_no' => 'Week',
    'reason' => 'Reason', 'note' => 'Note', 'memo_from' => 'Memo from', 'audience' => 'For', 'expires_on' => 'Expires', 'process_id' => 'Process',
    'ack_required' => 'Must confirm reading', 'sharepoint_url' => 'SharePoint link', 'date' => 'Date', 'removed' => 'Removed', 'reply' => 'Reply'];
const HIDDEN_FIELDS = ['id', 'mock', 'sample', 'demo', 'kind', 'comment_id', 'reply_to', 'mentions', 'version_id', 'password_changed'];
$lookups = ['department_id' => db()->query('SELECT id, name FROM departments')->fetchAll(PDO::FETCH_KEY_PAIR),
            'position_id' => $pos = db()->query('SELECT id, title FROM positions')->fetchAll(PDO::FETCH_KEY_PAIR), 'reports_to_id' => $pos,
            'process_id' => db()->query('SELECT id, name FROM processes')->fetchAll(PDO::FETCH_KEY_PAIR),
            'role' => ['support' => 'Staff'] + array_combine(ROLES, array_map('ucfirst', ROLES)), 'status' => STATUS_WORDS, 'visibility' => VISIBILITY, 'cadence' => CADENCE,
            'type' => ['policy' => 'Policy', 'memo' => 'Memo', 'manual' => 'Manual', 'form' => 'Form', 'process' => 'Process'],
            'approval' => ['approved' => 'Approved', 'pending' => 'Waiting for approval', 'rejected' => 'Rejected']];
function changes(?string $b, ?string $a): array {
    global $lookups;
    $b = json_decode($b ?? 'null', true) ?: [];
    $a = json_decode($a ?? 'null', true) ?: [];
    $out = [];
    $fmt = function (string $k, $v) use ($lookups) {
        if ($v === null || $v === '') return 'empty';
        if (is_bool($v) || ($k === 'active' || $k === 'ack_required')) return $v ? 'yes' : 'no';
        if (isset($lookups[$k]) && is_scalar($v)) return $lookups[$k][$v] ?? (str_ends_with($k, '_id') ? 'removed item' : ucfirst(str_replace('_', ' ', (string) $v)));
        return mb_strimwidth(is_scalar($v) ? (string) $v : implode(', ', array_map(fn($x) => is_scalar($x) ? $x : '…', $v)), 0, 70, '…');
    };
    // Deleted: list what it was. Otherwise only the keys recorded after the change: "old → new" when it had an old value, else just the value.
    foreach ($a ? $a : $b as $k => $y) {
        if (in_array($k, HIDDEN_FIELDS, true) || ($a && array_key_exists($k, $b) && $b[$k] == $y)) continue;
        if (!($a && array_key_exists($k, $b)) && ($y === null || $y === '')) continue;   // a plain value that is empty says nothing
        if ($k === 'snapshot') { $out[] = 'Steps and details updated'; continue; }
        $out[] = (FIELD_WORDS[$k] ?? ucfirst(str_replace('_', ' ', $k))) . ': ' . ($a && array_key_exists($k, $b) ? $fmt($k, $b[$k]) . ' → ' : '') . $fmt($k, $y);
    }
    return $out;
}

// Plain words for item types and actions (the stored values stay as they are).
const ENTITY_WORDS = ['document' => 'Document', 'process' => 'Process', 'user' => 'Person', 'glossary' => 'Glossary term',
    'onboarding_item' => 'Checklist item', 'position' => 'Position', 'change_request' => 'Staff suggestion', 'settings' => 'Settings', 'database' => 'Database', 'department' => 'Department'];
const ACTION_WORDS = ['demo_cleared' => 'cleared the test data', 'create' => 'added', 'update' => 'changed', 'delete' => 'deleted', 'new_version' => 'new version',
    'approved' => 'approved', 'rejected' => 'rejected', 'login' => 'signed in', 'logout' => 'signed out',
    'download' => 'downloaded', 'comment' => 'commented', 'comment_edit' => 'edited a comment', 'comment_remove' => 'removed a comment',
    'request_approved' => 'approved a suggestion', 'request_rejected' => 'rejected a suggestion', 'request_done' => 'finished a suggestion',
    'password_changed' => 'changed their password', 'settings_changed' => 'changed settings', 'test_mail' => 'sent a test email', 'reviewed' => 'confirmed still correct', 'acknowledged' => 'confirmed reading', 'export' => 'exported',
    'password_reset' => 'reset their password', 'reset_requested' => 'asked for a password reset', 'archive' => 'archived', 'restore' => 'restored',
    'status_archived' => 'archived', 'import' => 'imported', 'view' => 'viewed'];
$word = fn(array $m, string $k) => $m[$k] ?? str_replace('_', ' ', $k);

// Current name of each item on this page, one query per type (deleted items keep only their number).
$names = [];
foreach (['document' => 'SELECT id, title FROM documents', 'process' => 'SELECT id, name FROM processes',
          'user' => "SELECT id, CONCAT(first_name, ' ', last_name) FROM users", 'glossary' => 'SELECT id, term FROM glossary',
          'onboarding_item' => 'SELECT id, title FROM onboarding_items', 'position' => 'SELECT id, title FROM positions',
          'change_request' => 'SELECT id, title FROM change_requests', 'department' => 'SELECT id, name FROM departments'] as $e => $sql) {
    $ids = array_values(array_unique(array_map('intval', array_column(array_filter($rows, fn($r) => $r['entity'] === $e && $r['entity_id']), 'entity_id'))));
    if ($ids) $names[$e] = db()->query("$sql WHERE id IN (" . implode(',', $ids) . ")")->fetchAll(PDO::FETCH_KEY_PAIR);
}

// The item's type and name, linked to it where a page exists.
function entity_link(string $e, ?int $id, array $names): string {
    $map = ['document' => 'document?id=', 'process' => 'process?id='];
    $name = $id ? ($names[$e][$id] ?? null) : null;
    $label = '<span class="muted">' . h(ENTITY_WORDS[$e] ?? $e) . '</span> ' . ($name !== null ? h($name) : ($id ? "#$id" : ''));
    return isset($map[$e]) && $id ? '<a href="' . h(base_url($map[$e] . $id)) . '">' . $label . '</a>' : $label;
}

$qs = fn(array $over = []) => http_build_query(array_filter(array_merge($_GET, $over), fn($v) => $v !== '' && $v !== 0 && $v !== null));
$title = 'Activity log';
require __DIR__ . '/../components/app_open.php';
?>
<?= back_link('settings#activity', 'Settings') ?>
<div class="page-head"><div>
  <h1 class="title">Activity log</h1>
</div></div>
<div class="with-side"><div>

<form class="toolbar" method="get">
  <select class="form-input" name="user" aria-label="Person"><option value="">Anyone</option>
    <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $f['user'] == $u['id'] ? 'selected' : '' ?>><?= h($u['n']) ?></option><?php endforeach ?></select>
  <select class="form-input" name="entity" aria-label="Type of item"><option value="">Any type of item</option>
    <?php foreach ($entities as $e): ?><option value="<?= h($e) ?>" <?= $f['entity'] === $e ? 'selected' : '' ?>><?= h($word(ENTITY_WORDS, $e)) ?></option><?php endforeach ?></select>
  <select class="form-input" name="action" aria-label="What they did"><option value="">Any action</option>
    <?php foreach ($actions as $a): ?><option value="<?= h($a) ?>" <?= $f['action'] === $a ? 'selected' : '' ?>><?= h($word(ACTION_WORDS, $a)) ?></option><?php endforeach ?></select>
  <input class="form-input" type="number" name="id" min="1" placeholder="Item number" aria-label="Item number" style="max-width:110px" value="<?= $f['id'] ?: '' ?>">
  <input class="form-input" type="date" name="from" value="<?= h($f['from']) ?>" title="From" aria-label="From date">
  <input class="form-input" type="date" name="to" value="<?= h($f['to']) ?>" title="To" aria-label="To date">
  <button class="btn inline" type="submit">Filter</button>
  <a class="btn ghost inline" href="<?= base_url('audit?' . $qs(['export' => 'csv', 'p' => ''])) ?>" title="Download these entries as a spreadsheet">Export CSV</a>
</form>

<div class="panel table-wrap tight"><table class="tbl">
  <tr><th>When</th><th>Who</th><th>Did what</th><th>Item</th><th>What changed</th></tr>
  <?php foreach ($rows as $r): $ch = changes($r['before_json'], $r['after_json']); ?>
  <tr>
    <td class="when" style="white-space:nowrap"><b><?= h(date('j M Y', strtotime($r['at']))) ?></b><span class="muted"><?= h(date('H:i', strtotime($r['at']))) ?></span></td><td><span class="person" title="From <?= h($r['ip']) ?>"><?= avatar($r['who'] ?? 'System') ?><?= h($r['who'] ?? 'System') ?></span></td>
    <td><span class="badge off"><?= h($word(ACTION_WORDS, $r['action'])) ?></span></td>
    <td><?= entity_link($r['entity'], $r['entity_id'] ? (int) $r['entity_id'] : null, $names) ?></td>
    <td><?php foreach (array_slice($ch, 0, 4) as $c): ?><div><?= h($c) ?></div><?php endforeach ?>
      <?php if (count($ch) > 4): ?><details><summary class="muted">Show <?= count($ch) - 4 ?> more</summary><?php foreach (array_slice($ch, 4) as $c): ?><div><?= h($c) ?></div><?php endforeach ?></details><?php endif ?>
      <?php if (!$ch): ?><span class="muted">—</span><?php endif ?></td>
  </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="muted">No entries match these filters.</td></tr><?php endif ?>
</table></div>

<?php $pages = (int) ceil($total / $per); if ($pages > 1): ?>
<p class="muted" style="margin-top:1rem">Page <?= $pageNo ?> of <?= $pages ?>
  <?php if ($pageNo > 1): ?> · <a href="<?= base_url('audit?' . $qs(['p' => $pageNo - 1])) ?>">← Newer</a><?php endif ?>
  <?php if ($pageNo < $pages): ?> · <a href="<?= base_url('audit?' . $qs(['p' => $pageNo + 1])) ?>">Older →</a><?php endif ?></p>
<?php endif ?>
</div>
<?php
// Right column: what happened today and this month (all activity; confidential items are counted, never named).
$kinds = "SUM(action = 'login'), SUM(action IN ('download','view')), SUM(action NOT IN ('login','logout','download','view','export')), SUM(action = 'approved')";
$today = db()->query("SELECT $kinds FROM audit_log WHERE at >= CURDATE()")->fetch(PDO::FETCH_NUM);
$mon = db()->query("SELECT SUM(entity = 'document' AND action NOT IN ('download','view')), SUM(entity = 'process'), SUM(entity = 'user' AND action = 'create'), SUM(action = 'export')
                    FROM audit_log WHERE at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetch(PDO::FETCH_NUM);
?>
<aside class="side-panel" aria-label="Activity summary">
  <?= glance('Today', [['Sign-ins', (int) $today[0]], ['Downloads and views', (int) $today[1]], ['Changes', (int) $today[2]], ['Approvals', (int) $today[3]]]) ?>
  <?= glance('This month', [['Documents changed', (int) $mon[0]], ['Processes changed', (int) $mon[1]], ['People added', (int) $mon[2]], ['Exports', (int) $mon[3]]]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
