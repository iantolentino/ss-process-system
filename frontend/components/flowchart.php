<?php /** @var array $steps  steps from a process snapshot */
// Swimlane flowchart (the format Sir Bones chose): one lane per "who does it", steps left to right, decisions as diamonds.
// Server-side SVG: no JS, prints. Steps with a "chart part" heading start a new chart. The steps table stays the text version.
// Layout: every step gets its own column, so arrows run in the gaps between columns and lanes and never cross a box.
$steps = array_values($steps);
$n = count($steps);
$sec = []; $cur = '';
foreach ($steps as $i => $s) { $cur = ($s['section'] ?? '') !== '' ? $s['section'] : $cur; $sec[$i] = $cur; }
$isEnd = fn(int $i) => !empty($steps[$i]['end']);
// Where the main ("Yes") path goes: the chosen step, else the next step that is not a stop box. null = nowhere.
$nextOf = function (int $i) use ($steps, $n, $isEnd): ?int {
    if ($isEnd($i)) return null;
    if (!empty($steps[$i]['goto'])) return $steps[$i]['goto'] - 1;
    for ($j = $i + 1; $j < $n; $j++) if (!$isEnd($j)) return $j;
    return null;
};
$wrap = function (string $t, int $w, int $max): array {
    $lines = explode("\n", wordwrap($t, $w, "\n", true));
    if (count($lines) > $max) { $lines = array_slice($lines, 0, $max); $lines[$max - 1] = rtrim(mb_substr($lines[$max - 1], 0, $w - 1)) . '…'; }
    return $lines;
};
if (!defined('SW_HEAD')) {   // this file is included once per process on the handbook page
    define('SW_HEAD', 150); define('SW_COL', 190); define('SW_BOX', 160); define('SW_LANE', 116); define('SW_H', 84); define('SW_GAP', 15);
}
$style = ['' => ['#e8edf3', '#8a99ab'], 'new' => ['#ffe7a3', '#c99a06'], 'highlight' => ['#bfe6df', '#1e8a7a'], 'end' => ['#f6d5d5', '#c0392b']];
$parts = [];
foreach ($steps as $i => $s) $parts[$sec[$i]][] = $i;
?>
<div class="swim-legend" aria-hidden="true">
  <span><i style="background:#ffe7a3;border-color:#c99a06"></i>Updated / new step</span>
  <span><i style="background:#bfe6df;border-color:#1e8a7a"></i>Highlighted role</span>
  <span><i style="background:#e8edf3;border-color:#8a99ab"></i>Existing step</span>
  <span><i style="background:#f6d5d5;border-color:#c0392b"></i>Process stops</span>
</div>
<?php foreach ($parts as $title => $idx):
    $col = array_flip($idx);                       // step index => column
    $lanes = [];
    foreach ($idx as $i) $lanes[$steps[$i]['role'] !== '' ? $steps[$i]['role'] : 'Not assigned'] ??= count($lanes);
    $row = fn(int $i) => $lanes[$steps[$i]['role'] !== '' ? $steps[$i]['role'] : 'Not assigned'];
    $W = SW_HEAD + count($idx) * SW_COL + 10; $H = count($lanes) * SW_LANE;
    $left = fn(int $i) => SW_HEAD + $col[$i] * SW_COL + (SW_COL - SW_BOX) / 2;
    $cy = fn(int $i) => $row($i) * SW_LANE + SW_LANE / 2;
    // Arrow from step $a (leaving right side, or the bottom/top point of a diamond for "No") to the left side of step $b.
    $route = function (int $a, int $b, bool $fromBottom) use ($left, $cy, $row, $col): array {
        $tx = $left($b) - SW_GAP; $ty = $cy($b);
        if ($fromBottom) {
            $down = $row($b) >= $row($a);
            $sx = $left($a) + SW_BOX / 2; $sy = $cy($a) + ($down ? 1 : -1) * SW_H / 2;
            $gy = $row($a) * SW_LANE + ($down ? SW_LANE - 4 : 4);          // run along the edge of the source lane
            return [[$sx, $sy], [$sx, $gy], [$tx, $gy], [$tx, $ty], [$tx + SW_GAP, $ty]];
        }
        $sx = $left($a) + SW_BOX; $sy = $cy($a);
        if ($col[$b] === $col[$a] + 1) return [[$sx, $sy], [$sx + SW_GAP, $sy], [$sx + SW_GAP, $ty], [$tx + SW_GAP, $ty]];
        $gy = $row($b) * SW_LANE + 4;                                       // run along the top edge of the target lane
        return [[$sx, $sy], [$sx + SW_GAP, $sy], [$sx + SW_GAP, $gy], [$tx, $gy], [$tx, $ty], [$tx + SW_GAP, $ty]];
    };
    $edges = []; $notes = [];
    foreach ($idx as $i) {
        $s = $steps[$i]; $to = $nextOf($i);
        $no = $s['decision'] && $s['no_goto'] ? $s['no_goto'] - 1 : null;
        // Like Sir Bones' charts: when "No" leads to the very next box (usually a stop box), it leaves sideways and "Yes" leaves from the point.
        $noSide = $no !== null && isset($col[$no]) && $col[$no] === $col[$i] + 1;
        if ($to !== null) {
            if (isset($col[$to])) $edges[] = [$route($i, $to, $noSide), $s['decision'] ? (($s['yes_label'] ?? '') ?: 'Yes') : '', 'yes'];
            elseif (!empty($s['goto'])) $notes[$i] = 'Then step ' . ($to + 1);
        }
        if ($s['decision']) {
            if ($no !== null && isset($col[$no])) $edges[] = [$route($i, $no, !$noSide), ($s['no_label'] ?? '') ?: 'No', 'no'];
            else $notes[$i] = (($s['no_label'] ?? '') ?: 'No') . ': ' . ($no === null ? 'process ends' : 'step ' . ($no + 1));
        }
    }
    $label = 'Swimlane flowchart' . ($title !== '' ? ': ' . $title : '') . '. ' . count($idx) . ' steps across ' . count($lanes) . ' roles.';
?>
<?php if ($title !== ''): ?><h3 class="swim-title"><?= h($title) ?></h3><?php endif ?>
<div class="swim-wrap">
<svg class="swim" width="<?= $W ?>" height="<?= $H ?>" viewBox="0 0 <?= $W ?> <?= $H ?>" role="img" aria-label="<?= h($label) ?>" font-family="system-ui, sans-serif">
  <defs><marker id="sw-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto"><path d="M0,0 L10,5 L0,10 z" fill="#3d4b5c"/></marker></defs>
  <?php foreach ($lanes as $name => $r): $y = $r * SW_LANE; ?>
  <rect x="0" y="<?= $y ?>" width="<?= $W ?>" height="<?= SW_LANE ?>" fill="<?= $r % 2 ? '#f4f6f9' : '#ffffff' ?>" stroke="#d5dbe3"/>
  <rect x="0" y="<?= $y ?>" width="<?= SW_HEAD - 10 ?>" height="<?= SW_LANE ?>" fill="#1f2a44" stroke="#d5dbe3"/>
  <?php $ls = $wrap($name, 18, 3); foreach ($ls as $k => $ln): ?>
  <text x="<?= (SW_HEAD - 10) / 2 ?>" y="<?= $y + SW_LANE / 2 + ($k - (count($ls) - 1) / 2) * 16 + 5 ?>" text-anchor="middle" fill="#fff" font-size="13" font-weight="600"><?= h($ln) ?></text>
  <?php endforeach; endforeach ?>
  <?php foreach ($edges as [$pts, $lab, $kind]): ?>
  <polyline data-branch="<?= $kind ?>" points="<?= implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $pts)) ?>" fill="none" stroke="#3d4b5c" stroke-width="1.5" marker-end="url(#sw-arrow)"/>
  <?php if ($lab !== ''): ?><text x="<?= $pts[0][0] + 4 ?>" y="<?= $pts[1][1] === $pts[0][1] ? $pts[0][1] - 5 : ($pts[1][1] > $pts[0][1] ? $pts[0][1] + 10 : $pts[0][1] - 3) ?>" font-size="11" font-weight="600" fill="#b03a2e"><?= h($lab) ?></text><?php endif ?>
  <?php endforeach ?>
  <?php foreach ($idx as $i): $s = $steps[$i]; [$fill, $line] = $style[!empty($s['end']) ? 'end' : ($s['mark'] ?? '')];
      $x = $left($i); $y = $cy($i); ?>
  <g class="sw-node<?= !empty($s['end']) ? ' sw-end' : '' ?>">
    <title><?= h(($i + 1) . '. ' . $s['title'] . ($s['detail'] !== '' ? ': ' . $s['detail'] : '')) ?></title>
    <?php if ($s['decision']): ?>
    <polygon points="<?= $x ?>,<?= $y ?> <?= $x + SW_BOX / 2 ?>,<?= $y - SW_H / 2 ?> <?= $x + SW_BOX ?>,<?= $y ?> <?= $x + SW_BOX / 2 ?>,<?= $y + SW_H / 2 ?>" fill="<?= $fill ?>" stroke="<?= $line ?>" stroke-width="1.5"/>
    <?php $ls = $wrap(($i + 1) . '. ' . $s['title'], 20, 3); ?>
    <?php else: ?>
    <rect x="<?= $x ?>" y="<?= $y - SW_H / 2 ?>" width="<?= SW_BOX ?>" height="<?= SW_H ?>" rx="6" fill="<?= $fill ?>" stroke="<?= $line ?>" stroke-width="1.5"/>
    <?php $ls = array_merge($wrap(($i + 1) . '. ' . $s['title'], 26, 2), $s['detail'] !== '' ? $wrap($s['detail'], 30, 3) : []); $ls = array_slice($ls, 0, 5); ?>
    <?php endif ?>
    <?php $bold = $s['decision'] ? count($ls) : count($wrap(($i + 1) . '. ' . $s['title'], 26, 2));
      foreach ($ls as $k => $ln): ?>
    <text x="<?= $x + SW_BOX / 2 ?>" y="<?= $y + ($k - (count($ls) - 1) / 2) * 13 + 4 ?>" text-anchor="middle" font-size="<?= $k < $bold ? 11 : 10 ?>" font-weight="<?= $k < $bold ? 600 : 400 ?>" fill="#1f2a30"><?= h($ln) ?></text>
    <?php endforeach ?>
    <?php if (isset($notes[$i])): ?><text x="<?= $x + SW_BOX / 2 ?>" y="<?= $y + SW_H / 2 + 13 ?>" text-anchor="middle" font-size="10" font-style="italic" fill="#b03a2e"><?= h($notes[$i]) ?></text><?php endif ?>
  </g>
  <?php endforeach ?>
</svg>
</div>
<?php endforeach;
