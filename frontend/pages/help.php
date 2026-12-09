<?php
// Help as short "How do I...?" answers. Each answer is a few numbered steps with a button to the right page.
// Answers the person's role cannot use are not shown.
$user = require_login();
$title = 'Help';
require __DIR__ . '/../components/app_open.php';
$r = $user['role'];
$editor = in_array($r, ['superadmin', 'admin', 'manager', 'officer'], true);
$admin = is_admin($user);
$go = fn(string $href, string $label) => '<a class="btn sm inline" href="' . h(base_url($href)) . '">' . h($label) . '</a>';

$hasDept = (bool) $user['department_id'];
// 1. Start here: the first things to do, for this person's role. [title, text, href, button]
$start = [['Check Home', 'Open <strong>Home</strong>. "Needs you today" lists what you must read and confirm' . ($admin ? ', approve' : '') . ($editor ? ' or review' : '') . '.', 'dashboard', 'Go to Home'],
    ['Find a document', 'Press the arrow ▸ beside <strong>Documents</strong> in the menu and pick Policies, Memos, Manuals or Forms. Or type a word in <strong>Search</strong>: it also finds words inside the files.', 'policies?type=policy', 'Open Policies'],
    $hasDept ? ['Learn your department', 'Open <strong>My department</strong> to see who is who and how each job is done, then tick off <strong>My checklist</strong>.', 'handbook', 'Open My department']
             : ['See how a job is done', 'Press the arrow ▸ beside <strong>Processes</strong> and pick a department. Each process has a flowchart of who does what.', 'process-library', 'Open Processes']];
if ($admin) $start[] = ['Keep things moving', 'Open <strong>Approvals</strong> to approve or reject changes from managers and officers. People and the activity log are under <strong>People &amp; roles</strong> and <strong>Settings</strong>.', 'approvals', 'Open Approvals'];
elseif ($editor) $start[] = ['Add or update', 'Press <strong>Documents</strong> or <strong>Processes</strong> in the menu, then <strong>Add document</strong> or <strong>Add new process</strong>. An admin approves before staff see it.', 'policies', 'Add a document'];

// 2. Where things are: the menu, one line each. [icon, name, what it is for, href, show?]
$map = [['home', 'Home', 'What needs you today, departments, and what is new', 'dashboard', true],
    ['book', 'My department', 'Your team, who is who, and every process, ready to print', 'handbook', $hasDept],
    ['check', 'My checklist', 'Your new-employee steps, week by week', 'onboarding', $hasDept],
    ['flow', 'Processes', 'Click: add a process. Arrow ▸: pick a department', 'process-library', true],
    ['file', 'Documents', 'Click: add a document. Arrow ▸: Policies, Memos, Manuals, Forms', 'policies', true],
    ['grid', 'All departments', 'Processes per department and which need a check-up', 'overview', true],
    ['tag', 'Glossary', 'Words and acronyms used at Strata', 'glossary', true],
    ['check', 'Approvals', 'Changes waiting for an admin', 'approvals', $admin],
    ['users', 'People & roles', 'Add people, change roles, turn accounts off', 'users', $admin],
    ['user', 'Settings', 'Password, theme' . ($admin ? ', activity log' : ''), 'settings', true]];

// 3. Questions, grouped. [question, steps, button href, button label, who sees it]
$groups = [
  'Finding things' => [
    ['Find a policy, memo, manual or form', ['Type a word in <strong>Search</strong> (top of the menu), e.g. "leave" or "overtime". It also searches the words inside the files.', 'Or press the arrow ▸ beside <strong>Documents</strong> and pick a type. Each list shows 10 at a time; use the page numbers at the bottom.', 'Open the document: <strong>Open PDF</strong> shows it in your browser, <strong>Download</strong> saves it.'], 'policies?type=policy', 'Open Policies', true],
    ['See how a job is done', ['Press the arrow ▸ beside <strong>Processes</strong> and pick a department.', 'Open a process. The <strong>Flowchart</strong> shows who does each step: each row is a team, read left to right.', '<strong>Back</strong> at the top returns you to the page you came from.'], 'process-library', 'Open Processes', true],
    ['Compare departments', ['Open <strong>All departments</strong>: how many processes each department has, by how often they happen.', 'On the right: which processes were not checked for 6 months or more.'], 'overview', 'Open All departments', true],
    ['Look up a word or acronym', ['Open <strong>Glossary</strong>, or type the word in Search.', 'Terms show 10 at a time; use the page numbers at the bottom.'], 'glossary', 'Open Glossary', true],
  ],
  'Your work' => [
    ['Read and confirm a document', ['On <strong>Home</strong>, find "Read &amp; confirm" in "Needs you today".', 'Press <strong>Read</strong>, read the document, then press <strong>I have read and understood this</strong>.'], 'dashboard', 'Go to Home', true],
    ['Find the onboarding checklist', ['Your own: <strong>My checklist</strong> in the menu (shown when your account has a department).', 'Any department: open the department under <strong>Processes</strong>, then the <strong>Onboarding checklist</strong> tab.', $admin ? 'Admins add, edit and delete items there under <strong>Edit the checklist</strong>.' : 'Tick each item when it is done; an admin sets the list.'], $hasDept ? 'onboarding' : 'process-library', $hasDept ? 'Open My checklist' : 'Open Processes', true],
    ['Report something wrong or out of date', ['Open the process.', 'Go to the <strong>Requests</strong> tab and press <strong>Suggest a change</strong>.', 'The owner gets an email, and you get the answer by email.'], 'process-library', 'Open Processes', true],
    ['Change your password or the theme', ['Open <strong>Settings</strong> (bottom of the menu).', 'Press <strong>Change password</strong> or <strong>Select theme</strong>; each opens a small window.'], 'settings', 'Open Settings', true],
  ],
  'Adding and changing' => [
    ['Add a new document', ['Click <strong>Documents</strong> in the menu and press <strong>Add document</strong>.', 'Choose the type first (policy, memo, manual or form), then the title, the date it starts to apply, and the file (PDF, Word or Excel).', $admin ? 'It is published at once.' : 'An admin approves it before staff can see it. You get an email with the answer.'], 'policies?add=1', 'Add a document', $editor],
    ['Update a document (new version)', ['Open the document and press <strong>Upload a new version</strong>.', 'Say what changed. The old version is kept; nothing is overwritten.', $admin ? 'The new version is published at once.' : 'Staff keep seeing the current version until an admin approves the new one.'], 'policies?type=policy', 'Open Policies', $editor],
    ['Write down a new process', ['Click <strong>Processes</strong> in the menu and press <strong>Add new process</strong>.', 'Pick the department' . ($admin ? ' (or add a new one)' : '') . ', then add each step: what happens and who does it.', 'Press <strong>Preview flowchart</strong> to check the chart.', $admin ? 'Saving publishes it.' : 'An admin approves it before staff see it. Drafts need no approval.'], 'process-library', 'Add new process', $editor],
    ['Update a process', ['Open the process and press <strong>Edit</strong>.', 'Say what changed. Every older version is kept and you can compare them.'], 'process-library', 'Open Processes', $editor],
  ],
  'Admin' => [
    ['Approve or reject a change', ['Open <strong>Approvals</strong>: one list, oldest first.', 'Press <strong>Approve</strong>, or <strong>Reject</strong> and write the reason. The sender gets it by email.'], 'approvals', 'Open Approvals', $admin],
    ['Add a person or change a role', ['Open <strong>People &amp; roles</strong> and press <strong>Add a person</strong>, or <strong>Edit</strong> beside someone. The form opens on the right.', 'To remove someone, untick <strong>Can sign in</strong>. Their name stays in the history.'], 'users', 'Open People & roles', $admin],
    ['See who changed what', ['Open <strong>Settings</strong> and press <strong>Open activity log</strong>.', 'Every sign-in, upload, approval and change is listed with its date and what changed, in plain words. Filter it, or <strong>Export CSV</strong>.'], 'audit', 'Open activity log', $admin],
    ['Edit the glossary or a checklist', ['Glossary: <strong>Add a term</strong>, or <strong>Edit</strong> / <strong>Delete</strong> on a row.', 'Checklist: open the department, the <strong>Onboarding checklist</strong> tab, then <strong>Edit the checklist</strong>.', 'Every change is in the activity log.'], 'glossary', 'Open Glossary', $admin],
  ],
];
// What each role can do, in a few words.
$roles = [
    ['superadmin', 'Superadmin', 'Everything, including private and confidential items'],
    ['admin', 'Admin', 'Approves changes, manages people, can add or change anything'],
    ['manager', 'Manager', 'Adds and updates own documents and the department\'s processes (an admin approves)'],
    ['officer', 'Officer', 'Same as a manager'],
    ['executive', 'Executive', 'Reads everything that is published'],
    ['support', 'Staff', 'Reads everything that is published, suggests changes'],
];
?>
<?php
$acct = db()->prepare('SELECT u.last_login_at, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?');
$acct->execute([$user['id']]);
$acct = $acct->fetch();
$helpers = db()->query("SELECT first_name, last_name, email FROM users WHERE active = 1 AND role IN ('admin', 'superadmin') ORDER BY role DESC, first_name LIMIT 5")->fetchAll();
$words = [['Process', 'How a job is done, step by step, and who does each step.'], ['Document', 'A policy, memo, manual or form. Every older version is kept.'],
    ['Version', 'Each update is saved as a new version with a date; you can always see older ones.'],
    ['Private', 'Only its department, the admins and the Superadmin can see it. The Superadmin approves it.'],
    ['Confidential', 'Only the person who made it and the Superadmin. The Superadmin approves it.'],
    ['Comments', 'At the bottom of a document, or the Comments tab of a process. Seen by the people in the conversation, the owner, the admins and anyone you @mention.'],
    ['Waiting for approval', 'A change from a manager or officer that an admin has not approved yet. Staff do not see it until then.'],
    ['Read and confirm', 'A document everyone must read; it asks you to press a button when done.'], ['Archived', 'Hidden from staff but never deleted.']];
// One row of a help list: bold title, a line under it, and an optional button on the right.
$row = fn(string $title, string $text, string $right = '') => '<li><span class="help-text"><b>' . $title . '</b><small class="muted">' . $text . '</small></span>' . $right . '</li>';
?>
<div class="help-page">
<div class="page-head"><h1 class="title">Help</h1></div>

<input class="form-input help-filter" type="search" placeholder="Search the help: e.g. password, upload, approve, checklist" aria-label="Search the help" data-help-filter>

<section data-help-hide>
<h2 class="home-sub">Start here</h2>
<ol class="help-start">
  <?php foreach ($start as $i => [$t, $text, $href, $btn]): ?>
  <li><span class="help-num"><?= $i + 1 ?></span><div class="help-text"><b><?= h($t) ?></b><p><?= $text ?></p></div><?= $go($href, $btn) ?></li>
  <?php endforeach ?>
</ol>

<h2 class="home-sub">Where things are</h2>
<div class="help-map">
  <?php foreach ($map as [$ico, $name, $what, $href, $show]): if (!$show) continue; ?>
  <a href="<?= base_url($href) ?>"><span class="set-ico c-<?= SECTION_COLOR[$href] ?? 'slate' ?>"><?= icon($ico) ?></span><span><b><?= h($name) ?></b><small class="muted"><?= h($what) ?></small></span></a>
  <?php endforeach ?>
</div>
</section>

<h2 class="home-sub">Questions</h2>
<?php foreach ($groups as $g => $faq): $faq = array_filter($faq, fn($x) => $x[4]); if (!$faq) continue; ?>
<div class="panel" data-help-group>
  <h2><?= h($g) ?></h2>
  <div class="faq">
  <?php foreach ($faq as [$q, $steps, $href, $btn]): ?>
    <details data-help-item>
      <summary><?= h($q) ?></summary>
      <ol><?php foreach ($steps as $st): ?><li><?= $st ?></li><?php endforeach ?></ol>
      <p><?= $go($href, $btn) ?></p>
    </details>
  <?php endforeach ?>
  </div>
</div>
<?php endforeach ?>
<p class="muted" data-help-none hidden>Nothing matches. Try one shorter word, or ask an admin (below).</p>

<section data-help-hide>
<h2 class="home-sub">Words used on this site</h2>
<ul class="help-list"><?php foreach ($words as [$w, $m]): ?><?= $row(h($w), h($m)) ?><?php endforeach ?></ul>

<h2 class="home-sub">Who can do what</h2>
<ul class="help-list"><?php foreach ($roles as [$key, $label, $can]): ?><?= $row(h($label) . ($key === $r ? ' <span class="badge">you</span>' : ''), h($can)) ?><?php endforeach ?></ul>

<h2 class="home-sub">About you</h2>
<ul class="help-list">
  <?= $row('Name', h($user['first_name'] . ' ' . $user['last_name'])) ?>
  <?= $row('Role', h($user['role'] === 'support' ? 'Staff' : ucfirst($user['role']))) ?>
  <?= $row('Department', h($acct['dept'] ?? 'None')) ?>
  <?= $row('Last sign-in', h($acct['last_login_at'] ? date('j M Y, H:i', strtotime($acct['last_login_at'])) : 'Never')) ?>
</ul>
</section>

<?php if ($helpers): ?>
<h2 class="home-sub">Still stuck? Ask an admin</h2>
<ul class="help-list"><?php foreach ($helpers as $u): ?><?= $row(h($u['first_name'] . ' ' . $u['last_name']), h($u['email']), '<a class="btn ghost inline" href="mailto:' . h($u['email']) . '">Email</a>') ?><?php endforeach ?></ul>
<?php endif ?>
</div>
<?php require __DIR__ . '/../components/app_close.php';
