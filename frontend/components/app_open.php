<?php /** @var array $user  @var string $title  @var string $page */
require_once __DIR__ . '/../../backend/services/documents.php';   // DOC_TYPES for the Documents menu
require __DIR__ . '/head.php';
$msg = flash();

// Sidebar: groups of [page, label, icon]. Icons are small line drawings (lucide style) kept inline so there is nothing to download.
$icons = [
    'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
    'book' => '<path d="M4 4h12a4 4 0 0 1 4 4v12H8a4 4 0 0 1-4-4z"/><path d="M8 4v16"/>',
    'check' => '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12l3 3 5-6"/>',
    'flow' => '<rect x="3" y="3" width="7" height="6" rx="1"/><rect x="14" y="15" width="7" height="6" rx="1"/><path d="M6.5 9v3a2 2 0 0 0 2 2H14"/><path d="M10 18h4"/>',
    'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
    'tag' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1"/>',
    'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7"/><path d="M12 17h.01"/>',
    'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
    'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'grid' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
    'upload' => '<path d="M12 16V4M7 9l5-5 5 5"/><path d="M4 16v4h16v-4"/>',
    'download' => '<path d="M12 4v12M7 11l5 5 5-5"/><path d="M4 16v4h16v-4"/>',
    'archive' => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9M10 13h4"/>',
    'print' => '<path d="M7 9V3h10v6"/><rect x="3" y="9" width="18" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
    'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'play' => '<circle cx="12" cy="12" r="9"/><path d="M10 8l6 4-6 4z"/>',
    'repeat' => '<path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12"/><path d="M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/>',
    'layers' => '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
    'shield' => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
    'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
    'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    'restore' => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    'copy' => '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
    'at' => '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/>',
    'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'tagi' => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1"/>',
    'chev' => '<path d="M9 6l6 6-6 6"/>',
];
function icon(string $name): string { global $icons; return '<svg viewBox="0 0 24 24" aria-hidden="true">' . ($icons[$name] ?? '') . '</svg>'; }
// Friendly box for "nothing here", with one thing to do next.
function empty_state(string $text, string $href = '', string $label = ''): string {
    return '<div class="empty">' . icon('list') . '<p>' . h($text) . '</p>' . ($href !== '' ? '<a class="btn ghost inline sm" href="' . h($href) . '">' . h($label) . '</a>' : '') . '</div>';
}
// Initials circle beside a person's name.
function avatar(string $name): string {
    return '<span class="avatar sm" aria-hidden="true">' . h(mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($name)), 0, 2))))) . '</span>';
}
// One colour per part of the site, so people know where they are without reading: used by the menu, the page top bar and cards.
const SECTION_COLOR = ['dashboard' => 'slate', 'handbook' => 'teal', 'onboarding' => 'teal', 'process-library' => 'blue', 'policies' => 'green',
    'overview' => 'violet', 'glossary' => 'amber', 'search' => 'slate', 'help' => 'slate', 'approvals' => 'rose', 'users' => 'rose', 'audit' => 'rose'];
// Each department keeps the same colour everywhere (cards, page header).
function dept_color(int $id): string { return ['blue', 'green', 'violet', 'amber', 'teal', 'rose', 'sky', 'orange'][$id % 8]; }
// Two letters for a department's coloured square, skipping "and" / "of" (Client Success -> CS).
function dept_initials(string $name): string {
    $words = array_values(array_filter(preg_split('/[^\p{L}]+/u', $name), fn($w) => $w !== '' && !in_array(mb_strtolower($w), ['and', 'of'], true)));
    return mb_strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($words, 0, 2))));
}
// Document types keep one colour each (badges, tabs).
function type_badge(string $type): string {
    return '<span class="type-badge c-' . (['policy' => 'blue', 'memo' => 'amber', 'manual' => 'violet', 'form' => 'green'][$type] ?? 'slate') . '">' . h(ucfirst($type)) . '</span>';
}
// Small lock badge for private and confidential items; nothing for everyone.
function vis_badge(?string $v): string {
    return $v === 'private' || $v === 'confidential' ? ' <span class="badge vis-' . $v . '" title="' . h(VISIBILITY[$v]) . '">' . ($v === 'private' ? 'Private' : 'Confidential') . '</span>' : '';
}
// Right-column box in the "Library at a glance" style: [label, value] rows. Labels and values are plain text unless $html is true.
function glance(string $title, array $rows, bool $html = false): string {
    $out = '<div class="panel"><h2>' . h($title) . '</h2><ul class="about">';
    foreach ($rows as [$label, $value]) $out .= '<li><small>' . ($html ? $label : h($label)) . '</small>' . ($html ? $value : h($value)) . '</li>';
    return $out . '</ul></div>';
}
// Small coloured status label; the words always say what the colour means.
function status_label(string $words, string $kind = ''): string { return '<span class="status ' . h($kind) . '">' . h($words) . '</span>'; }
// $history: go back to the page the person came from (app.js), $href only when there is none.
// One date style everywhere: "21 Nov 2026" (with ", 14:05" when $time). Empty dates show $none.
function short_date(?string $d, bool $time = false, string $none = '—'): string {
    return $d ? date($time ? 'j M Y, H:i' : 'j M Y', strtotime($d)) : $none;
}
// Every back link reads "Back" and returns to the page the person came from on this site (app.js);
// $href is used when there is none (opened from a bookmark or email). $label says where that is, as a tooltip.
function back_link(string $href, string $label): string {
    return '<a class="back noprint" data-history href="' . h(base_url($href)) . '" title="' . h('Back (or to ' . $label . ')') . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>Back</a>';
}

$here = ['process' => 'process-library', 'process-edit' => 'process-library', 'document' => 'policies', 'audit' => 'settings'][$page ?? ''] ?? ($page ?? '');
$nav = [['Start', array_filter([
        ['dashboard', 'Home', 'home'],
        $user['department_id'] ? ['handbook', 'My department', 'book'] : null,
        $user['department_id'] ? ['onboarding', 'My checklist', 'check'] : null])],
    ['Find', [['process-library', 'Processes', 'flow'], ['policies', 'Documents', 'file'], ['overview', 'All departments', 'grid'], ['glossary', 'Glossary', 'tag']]]];
// Processes and Documents open a drop-down: departments, and the four document types.
$sub = ['process-library' => array_map(fn($d) => ['process-library?dept=' . $d['slug'], $d['name'], $here === 'process-library' && ($_GET['dept'] ?? '') === $d['slug']],
            db()->query('SELECT name, slug FROM departments ORDER BY sort')->fetchAll()),
        'policies' => array_map(fn($k) => ['policies?type=' . $k, DOC_TYPES[$k], $here === 'policies' && ($_GET['type'] ?? '') === $k], array_keys(DOC_TYPES))];
if (is_admin($user)) {
    $onlyMine = $user['role'] === 'superadmin' ? '' : " AND x.visibility = 'everyone'";   // admins approve 'everyone' items; the Superadmin approves the rest
    $waitingCount = (int) db()->query("SELECT (SELECT COUNT(*) FROM document_versions v JOIN documents x ON x.id = v.document_id WHERE v.approval = 'pending'$onlyMine) + (SELECT COUNT(*) FROM process_versions v JOIN processes x ON x.id = v.process_id WHERE v.approval = 'pending'$onlyMine)")->fetchColumn();
    $nav[] = ['Admin', [['approvals', 'Approvals', 'check'], ['users', 'People & roles', 'users']]];
}
?>
<a class="skip" href="#main">Skip to content</a>
<div class="shell">
<aside class="sidebar" id="sidebar" aria-label="Main">
  <div class="side-head">
  <button class="icon-btn side-close" type="button" id="navclose" aria-label="Close the menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
  <a class="side-brand" href="<?= base_url('dashboard') ?>"><img class="logo-light" src="<?= base_url('frontend/assets/logo.png') ?>" alt="Strata Staff" width="963" height="221"><img class="logo-dark" src="<?= base_url('frontend/assets/logo-dark.png') ?>" alt="Strata Staff" width="963" height="221"><small>Process &amp; Policy Library System</small></a>
  <form class="side-search" role="search" method="get" action="<?= base_url('search') ?>">
    <input class="form-input" type="search" name="q" placeholder="Search" aria-label="Search policies, processes and glossary" value="<?= ($page ?? '') === 'search' ? h($_GET['q'] ?? '') : '' ?>">
  </form>
  </div>
  <nav>
  <?php foreach ($nav as [$group, $links]): ?>
    <div class="side-group"><div class="side-label"><?= h($group) ?></div>
    <?php foreach ($links as [$p, $label, $ico]): if (isset($sub[$p])): ?>
      <div class="side-drop"><a class="side-link c-<?= SECTION_COLOR[$p] ?? 'slate' ?>" href="<?= base_url($p) ?>"<?= $here === $p ? ' aria-current="page"' : '' ?>><?= icon($ico) ?><?= h($label) ?></a>
        <button type="button" class="side-more" aria-expanded="<?= $here === $p ? 'true' : 'false' ?>" aria-controls="sub-<?= $p ?>" aria-label="Show the <?= h(strtolower($label)) ?> list" title="Show the list"><?= icon('chev') ?></button>
        <div class="side-sub" id="sub-<?= $p ?>"<?= $here === $p ? '' : ' hidden' ?>><?php foreach ($sub[$p] as [$href, $sl, $on]): ?><a class="side-link" href="<?= base_url($href) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= h($sl) ?></a><?php endforeach ?></div></div>
    <?php continue; endif ?>
      <a class="side-link c-<?= SECTION_COLOR[$p] ?? 'slate' ?>" href="<?= base_url($p) ?>"<?= $here === $p ? ' aria-current="page"' : '' ?>><?= icon($ico) ?><?= h($label) ?><?php if ($p === 'approvals' && $waitingCount): ?><span class="n" aria-label="<?= $waitingCount ?> waiting"><?= $waitingCount ?></span><?php endif ?></a>
    <?php endforeach ?></div>
  <?php endforeach ?>
    <div class="side-group side-help"><a class="side-link" href="<?= base_url('settings') ?>"<?= $here === 'settings' ? ' aria-current="page"' : '' ?>><?= icon('user') ?>Settings</a>
      <a class="side-link" href="<?= base_url('help') ?>"<?= $here === 'help' ? ' aria-current="page"' : '' ?>><?= icon('help') ?>Help</a></div>
  </nav>
  <div class="side-foot">
    <div class="me">
      <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($user['first_name'], 0, 1) . mb_substr($user['last_name'], 0, 1))) ?></span>
      <span class="me-text"><span class="who"><?= h($user['first_name'] . ' ' . $user['last_name']) ?></span>
        <span class="role"><?= h($user['role'] === 'support' ? 'Staff' : ucfirst($user['role'])) ?></span></span>
    </div>
    <div class="foot-actions">
      <button type="button" class="btn ghost sm inline" data-open="sheet-signout">Sign out</button>
      <button type="button" class="btn ghost sm inline theme-toggle" data-theme-toggle aria-label="Switch dark or light mode" title="Dark / light mode">
        <svg class="i-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10z"/></svg>
        <svg class="i-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
      </button>
    </div>
  </div>
  <dialog class="sheet sheet-sm" id="sheet-signout" aria-labelledby="so-h">
    <h2 id="so-h">Sign out?</h2>
    <p class="muted">Are you sure you want to sign out?</p>
    <form method="post" action="<?= base_url('logout') ?>" class="sheet-buttons">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <button type="button" class="btn ghost inline" data-close>Cancel</button>
      <button type="submit" class="btn inline">Yes, sign out</button>
    </form>
  </dialog>
</aside>
<div class="content">
<div class="mobilebar"><button class="icon-btn" type="button" id="navbtn" aria-controls="sidebar" aria-expanded="false" aria-label="Open the menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg></button><strong><?= h($title) ?></strong></div>
<main class="page sec-<?= SECTION_COLOR[$here] ?? 'slate' ?>" id="main" tabindex="-1">
<?php if ($msg): ?><div class="alert ok"><?= h($msg) ?></div><?php endif ?>
