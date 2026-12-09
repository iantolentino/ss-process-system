<?php
require_once __DIR__ . '/../../backend/services/onboarding.php';
$user = require_login();
$canEdit = can_edit_glossary($user);

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) { error_page(403, 'You do not have access to this action.'); }
    try {
        if (($_POST['action'] ?? '') === 'delete') { delete_term($user, (int) $_POST['id']); flash('Term deleted.'); }
        else { save_term($user, ($_POST['id'] ?? '') === '' ? null : (int) $_POST['id'], $_POST); flash('Glossary saved.'); }
        redirect('glossary');
    } catch (UserError $e) {
        $error = $e->getMessage();
    }
}

$q = trim($_GET['q'] ?? '');
const PER_PAGE = 10;
$pg = max(1, (int) ($_GET['p'] ?? 1));
$st = db()->prepare('SELECT g.*, d.name AS dept FROM glossary g LEFT JOIN departments d ON d.id = g.department_id
                     WHERE (? = \'\' OR g.term LIKE ? OR g.definition LIKE ?) ORDER BY g.term LIMIT ' . (PER_PAGE + 1) . ' OFFSET ' . ($pg - 1) * PER_PAGE);
$st->execute([$q, "%$q%", "%$q%"]);
$terms = $st->fetchAll();
$pgMore = count($terms) > PER_PAGE;   // pager.php: fetch one extra row to know if there is a next page
$terms = array_slice($terms, 0, PER_PAGE);
$c = db()->prepare("SELECT COUNT(*) FROM glossary g WHERE (? = '' OR g.term LIKE ? OR g.definition LIKE ?)");
$c->execute([$q, "%$q%", "%$q%"]);
$pgTotal = (int) $c->fetchColumn();
$pgPath = 'glossary';
$pgParams = array_filter(['q' => $q]);
$depts = db()->query('SELECT id, name FROM departments ORDER BY sort')->fetchAll();

$title = 'Glossary';
require __DIR__ . '/../components/app_open.php';

function term_form(array $depts, array $t = []): void { ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="id" value="<?= h($t['id'] ?? '') ?>">
    <div class="grid2">
      <div class="form-group"><label class="form-label">Term</label><input class="form-input" name="term" required value="<?= h($t['term'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">Who is it for?</label>
        <select class="form-input" name="department_id"><option value="">Everyone (company-wide)</option>
          <?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= ($t['department_id'] ?? '') == $d['id'] ? 'selected' : '' ?>><?= h($d['name']) ?></option><?php endforeach ?></select></div>
    </div>
    <div class="form-group"><label class="form-label">What it means</label><textarea class="form-input" name="definition" rows="2" required><?= h($t['definition'] ?? '') ?></textarea></div>
    <button class="btn inline" type="submit">Save</button>
  </form>
<?php } ?>
<div class="page-head"><h1 class="title">Glossary</h1></div>
<div class="with-side"><div>
<div class="toolbar">
  <form class="toolbar" method="get" style="flex:1;margin:0">
    <input class="form-input" name="q" placeholder="Search for a word or acronym" aria-label="Search the glossary" value="<?= h($q) ?>"><button class="btn ghost inline" type="submit">Search</button>
  </form>
  <?php if ($canEdit): ?><button class="btn inline sm" type="button" data-open="sheet-term"><?= icon('plus') ?>Add a term</button><?php endif ?>
</div>
<?php if ($error): ?><div class="alert error"><?= h($error) ?></div><?php endif ?>
<?php if ($canEdit): ?><dialog class="sheet" id="sheet-term" aria-labelledby="st-h" <?= $error ? 'data-autoopen' : '' ?>><button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button><h2 id="st-h">Add a term</h2><?php term_form($depts, $error ? $_POST : []) ?></dialog><?php endif ?>

<div class="panel table-wrap tight"><table class="tbl">
  <tr><th>Term</th><th>Meaning</th><th>For</th><?php if ($canEdit): ?><th></th><?php endif ?></tr>
  <?php foreach ($terms as $t): ?>
  <tr>
    <td><strong><?= h($t['term']) ?></strong></td><td><?= nl2br(h($t['definition'])) ?></td><td><?= h($t['dept'] ?? 'Company-wide') ?></td>
    <?php if ($canEdit): ?><td>
      <div class="row-actions">
        <button class="btn ghost inline sm" type="button" data-open="term-<?= $t['id'] ?>">Edit</button>
        <form method="post" onsubmit="return confirm('Delete this term?')"><input type="hidden" name="csrf" value="<?= csrf_token() ?>">
          <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn ghost inline sm danger" type="submit">Delete</button></form>
      </div>
      <dialog class="sheet" id="term-<?= $t['id'] ?>" aria-labelledby="th-<?= $t['id'] ?>"><button class="btn ghost sm inline sheet-close" type="button" data-close>Close</button><h2 id="th-<?= $t['id'] ?>">Edit term</h2><?php term_form($depts, $t) ?></dialog></td><?php endif ?>
  </tr>
  <?php endforeach; if (!$terms): ?><tr><td colspan="4" class="muted">No terms found.</td></tr><?php endif ?>
</table></div>
<?php require __DIR__ . '/../components/pager.php'; ?>
</div>
<?php
$gs = db()->query("SELECT COUNT(*), SUM(department_id IS NULL), SUM(department_id IS NOT NULL), SUM(updated_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')) FROM glossary")->fetch(PDO::FETCH_NUM);
?>
<aside class="side-panel" aria-label="About the glossary">
  <?= glance('Glossary', [['Terms', (int) $gs[0]], ['Company-wide', (int) $gs[1]], ['Department terms', (int) $gs[2]], ['Added or changed this month', (int) $gs[3]]]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
