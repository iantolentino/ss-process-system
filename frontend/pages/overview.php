<?php
// Company overview for executives: every department's live processes by how often they happen.
require_once __DIR__ . '/../../backend/services/processes.php';
$user = require_login();

$rows = db()->query("SELECT p.cadence, d.id AS did, d.name AS dept, d.slug
    FROM processes p JOIN departments d ON d.id = p.department_id JOIN process_versions v ON v.id = p.current_version_id
    WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . " ORDER BY d.sort, d.name, p.name")->fetchAll();

$depts = [];   // department id => ['name', 'slug', 'n' => [cadence => count]]
foreach ($rows as $r) {
    $depts[$r['did']] ??= ['name' => $r['dept'], 'slug' => $r['slug'], 'n' => []];
    $depts[$r['did']]['n'][$r['cadence']] = ($depts[$r['did']]['n'][$r['cadence']] ?? 0) + 1;
}
$totals = array_fill_keys(array_keys(CADENCE), 0);
foreach ($depts as $d) foreach ($d['n'] as $k => $n) $totals[$k] += $n;

$title = 'All departments';
require __DIR__ . '/../components/app_open.php';
?>
<div class="page-head"><h1 class="title">All departments</h1>
<div class="actions noprint">
  <button class="btn ghost inline" type="button" onclick="print()"><?= icon('print') ?>Print</button>
</div></div>
<div class="with-side"><div>

<div class="panel">
  <h2>Processes per department</h2>
  <div class="table-wrap"><table class="tbl matrix">
    <tr><th>Department</th><?php foreach (CADENCE as $k => $label): ?><th><span class="cad cad-<?= $k ?>"><?= h($label) ?></span></th><?php endforeach ?></tr>
    <?php foreach ($depts as $did => $d): ?>
    <tr><td><a href="<?= base_url('process-library?dept=' . $d['slug']) ?>"><?= h($d['name']) ?></a></td>
      <?php foreach (CADENCE as $k => $label): $n = $d['n'][$k] ?? 0; ?><td><?= $n ? '<span class="count">' . $n . '</span>' : '<span class="muted">·</span>' ?></td><?php endforeach ?></tr>
    <?php endforeach; if (!$depts): ?><tr><td colspan="7" class="muted">No processes have been written down yet.</td></tr><?php endif ?>
    <?php if ($depts): ?><tr class="total"><td>All departments</td><?php foreach ($totals as $n): ?><td><b><?= $n ?></b></td><?php endforeach ?></tr><?php endif ?>
  </table></div>
</div>

</div>
<?php
$withProcs = array_filter($depts, fn($d) => array_sum($d['n']) > 0);
uasort($withProcs, fn($a, $b) => array_sum($b['n']) <=> array_sum($a['n']));
$most = $withProcs ? reset($withProcs) : null; $least = $withProcs ? end($withProcs) : null;
$chk = db()->query("SELECT SUM(p.last_reviewed_at >= NOW() - INTERVAL 6 MONTH), SUM(p.last_reviewed_at < NOW() - INTERVAL 6 MONTH), SUM(p.last_reviewed_at IS NULL)
                    FROM processes p WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by'))->fetch(PDO::FETCH_NUM);
?>
<aside class="side-panel" aria-label="About the departments">
  <?= glance('Departments', [['Departments', (int) db()->query('SELECT COUNT(*) FROM departments')->fetchColumn()], ['With published processes', count($withProcs)],
      ['Most processes', $most ? $most['name'] . ' (' . array_sum($most['n']) . ')' : '—'], ['Fewest processes', $least ? $least['name'] . ' (' . array_sum($least['n']) . ')' : '—']]) ?>
  <?= glance('Process check-ups', [['Checked in the last 6 months', (string) (int) $chk[0]],
      ['Not checked for 6+ months', (int) $chk[1] ? status_label((string) (int) $chk[1], 'warn') : '0'], ['Never checked', (int) $chk[2] ? status_label((string) (int) $chk[2], 'bad') : '0']], true) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
