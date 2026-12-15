<?php
// Add / edit form for one onboarding checklist item, used on the checklist page and on the department page's checklist tab.
// $i = the item being edited (or [] to add). $prefix goes in front of the action name ('' or 'ck_') so each page knows it is a checklist post.
function checklist_item_form(array $positions, array $procs, array $docs, array $i = [], string $prefix = ''): void { ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="<?= $prefix . ($i ? 'edit' : 'add') ?>"><?php if ($i): ?><input type="hidden" name="item_id" value="<?= (int) $i['id'] ?>"><?php endif ?>
    <div class="grid2">
      <div class="form-group"><label class="form-label">What should they do?</label><input class="form-input" name="title" required maxlength="255" placeholder="e.g. Shadow a support call" value="<?= h($i['title'] ?? '') ?>"></div>
      <div class="form-group"><label class="form-label">In which week?</label><input class="form-input" type="number" name="week_no" min="0" max="12" value="<?= (int) ($i['week_no'] ?? 1) ?>"><p class="help">0 = ongoing</p></div>
      <div class="form-group"><label class="form-label">For whom?</label>
        <select class="form-input" name="position_id"><option value="">Everyone in the department</option>
          <?php foreach ($positions as $p): ?><option value="<?= $p['id'] ?>" <?= ($i['position_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= h($p['title']) ?><?= !empty($p['holder_name']) ? ' — ' . h($p['holder_name']) : '' ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Process to read (optional)</label>
        <select class="form-input" name="process_id"><option value="">—</option>
          <?php foreach ($procs as $p): ?><option value="<?= $p['id'] ?>" <?= ($i['process_id'] ?? '') == $p['id'] ? 'selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach ?></select></div>
      <div class="form-group"><label class="form-label">Policy or form to read (optional)</label>
        <select class="form-input" name="document_id"><option value="">—</option>
          <?php foreach ($docs as $d): ?><option value="<?= $d['id'] ?>" <?= ($i['document_id'] ?? '') == $d['id'] ? 'selected' : '' ?>><?= h(ucfirst($d['type']) . ': ' . $d['title']) ?></option><?php endforeach ?></select></div>
    </div>
    <div class="form-group"><label class="form-label">Extra instructions (optional)</label><textarea class="form-input" name="detail" rows="2"><?= h($i['detail'] ?? '') ?></textarea></div>
    <div class="sheet-buttons"><button type="button" class="btn ghost inline" data-close>Cancel</button><button class="btn inline" type="submit"><?= $i ? 'Save changes' : 'Add item' ?></button></div>
  </form>
<?php }
