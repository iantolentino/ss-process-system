<?php
// Page links under a list that fetches PER_PAGE+1 rows. Needs $pgPath, $pgParams (current filters), $pg (page number), $pgMore (bool).
// With $pgTotal (all matching rows) it also shows "Showing 11-20 of 47" and numbered pages.
$pgPages = isset($pgTotal) ? max(1, (int) ceil($pgTotal / PER_PAGE)) : null;
$pgUrl = fn(int $n) => base_url($pgPath . '?' . http_build_query($pgParams + ['p' => $n]));
if ($pg > 1 || $pgMore || $pgPages !== null): ?>
<nav class="pager noprint" aria-label="Pages">
  <?php if ($pgPages !== null): ?><span class="muted"><?= $pgTotal ? 'Showing ' . (($pg - 1) * PER_PAGE + 1) . '–' . min($pg * PER_PAGE, $pgTotal) . ' of ' . $pgTotal : 'Nothing to show' ?></span><?php endif ?>
  <span class="pager-links">
    <?php if ($pg > 1): ?><a class="btn ghost inline sm" href="<?= $pgUrl($pg - 1) ?>">← Previous</a><?php endif ?>
    <?php if ($pgPages === 1): /* one page: the count is enough */ elseif ($pgPages !== null): for ($n = 1; $n <= $pgPages; $n++):
        if ($pgPages > 7 && $n !== 1 && $n !== $pgPages && abs($n - $pg) > 1) { if (abs($n - $pg) === 2) echo '<span class="muted">…</span>'; continue; }   // 1 … 4 5 6 … 12 ?>
      <a class="btn <?= $n === $pg ? '' : 'ghost ' ?>inline sm" href="<?= $pgUrl($n) ?>"<?= $n === $pg ? ' aria-current="page"' : '' ?>><?= $n ?></a>
    <?php endfor; else: ?><span class="muted">Page <?= $pg ?></span><?php endif ?>
    <?php if ($pgMore): ?><a class="btn ghost inline sm" href="<?= $pgUrl($pg + 1) ?>">Next →</a><?php endif ?>
  </span>
</nav>
<?php endif ?>
