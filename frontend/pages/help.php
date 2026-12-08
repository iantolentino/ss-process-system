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

// Groups of [question, steps, button href, button label, who sees it].
$groups = [
  'Finding things' => [
    ['Find a policy, memo, manual or form', ['Type a word in <strong>Search</strong> (top left), e.g. "leave" or "overtime". It also searches the words inside the files.', 'Or press the arrow beside <strong>Documents</strong> in the menu and pick Policies, Memos, Manuals or Forms.', 'Open the document to read it or download it.'], 'policies?type=policy', 'Open Policies', true],
    ['See how a job is done', ['Press the arrow beside <strong>Processes</strong> in the menu: the departments open beside it. Pick one.', 'Open a process. The <strong>Flowchart</strong> tab shows who does each step: each row is a team, read left to right.', 'The <strong>Steps in detail</strong> tab lists tools, results and time for each step.'], 'overview', 'Open All departments', true],
    ['Compare departments', ['Open <strong>All departments</strong>: how many processes each department has, by how often they happen.', 'On the right: which processes were not checked for a long time.'], 'overview', 'Open All departments', true],
    ['Look up a word or acronym', ['Open <strong>Glossary</strong>, or type the word in Search.', 'Use <strong>Next</strong> at the bottom to see more terms.'], 'glossary', 'Open Glossary', true],
  ],
  'Your work' => [
    ['Start as a new employee', ['Open <strong>My department</strong>: who is who and every process, in one page you can print.', 'Open <strong>My checklist</strong> and tick items off as you finish them.'], 'handbook', 'Open My department', (bool) $user['department_id']],
    ['Find the onboarding checklist', ['Your own: <strong>My checklist</strong> in the menu (shown when your account has a department).', 'Any department: open <strong>Processes</strong>, pick the department, then press <strong>Onboarding checklist</strong> on the right.', $admin ? 'Admins edit it there under <strong>Edit the checklist</strong>, and see how far everyone is.' : 'Tick each item when it is done; an admin sets the list.'], $user['department_id'] ? 'onboarding' : 'process-library', $user['department_id'] ? 'Open My checklist' : 'Open Processes', true],
    ['Read and confirm a document', ['On <strong>Home</strong>, look at "Please read and confirm".', 'Open the document, read it, then press <strong>I have read and understood this</strong>.'], 'dashboard', 'Go to Home', true],
    ['Report something wrong or out of date', ['Open the process.', 'Go to the <strong>Requests</strong> tab and press <strong>Suggest a change</strong>.', 'The owner gets an email, and you get the answer by email.'], 'overview', 'Find the process', true],
    ['Change your password or the colours', ['Open <strong>Settings</strong> (bottom of the menu).', 'Change your password on the left; pick a theme and light or dark on the right.'], 'settings', 'Open Settings', true],
  ],
  'Adding and changing' => [
    ['Add a new document', ['Click <strong>Documents</strong> in the menu and press <strong>Add document</strong>.', 'First choose the type (policy, memo, manual or form), then give a title, the date it starts to apply, and the file.', $admin ? 'It is published at once.' : 'An admin approves it before staff can see it. You get an email with the answer.'], 'policies?add=1', 'Add a document', $editor],
    ['Update a document (new version)', ['Open the document and press <strong>Upload a new version</strong>.', 'Say what changed. The old version is kept; nothing is overwritten.', $admin ? 'The new version is published at once.' : 'Staff keep seeing the current version until an admin approves the new one.'], 'policies?type=policy', 'Open Policies', $editor],
    ['Write down a new process', ['Click <strong>Processes</strong> in the menu and press <strong>Add new process</strong>.', 'Choose the department, then add each step: what happens and who does it. Tick "yes/no question" and pick where Yes and No go.', 'Press <strong>Preview flowchart</strong> to check the chart.', $admin ? 'Saving publishes it.' : 'An admin approves it before staff see it. Drafts need no approval.'], 'process-library', 'Add new process', $editor],
    ['Update a process', ['Open the process and press <strong>Edit</strong>.', 'Say what changed. Every older version is kept and you can see what changed between them.'], 'overview', 'Find the process', $editor],
  ],
  'Admin' => [
    ['Approve or reject a change', ['Open <strong>Approvals</strong>. Each item shows what changed.', 'Press <strong>Approve</strong>, or <strong>Reject</strong> with a short reason. The sender gets an email.'], 'approvals', 'Open Approvals', $admin],
    ['Add a person or change a role', ['Open <strong>People &amp; roles</strong> and press <strong>Add a person</strong>, or <strong>Edit</strong> beside someone. The form opens on the right.', 'To remove someone, untick <strong>Can sign in</strong>. Their name stays in the history.'], 'users', 'Open People & roles', $admin],
    ['See who changed what', ['Open <strong>Settings</strong> and press <strong>Open activity log</strong>. Every sign-in, upload, approval and change is listed with its date and what changed, in plain words.', 'Filter by person, type of item or dates; <strong>Export CSV</strong> downloads the list. Nothing in it can be edited.'], 'audit', 'Open Activity log', $admin],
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
<div class="page-head"><h1 class="title">Help</h1></div>
<div class="with-side"><div>

<div class="cards help-cards">
  <a class="card" href="<?= base_url('overview') ?>"><?= icon('flow') ?><h2>Processes</h2><p class="muted">How each job is done</p></a>
  <a class="card" href="<?= base_url('policies?type=policy') ?>"><?= icon('file') ?><h2>Documents</h2><p class="muted">Policies, memos, manuals, forms</p></a>
  <a class="card" href="<?= base_url('glossary') ?>"><?= icon('tag') ?><h2>Glossary</h2><p class="muted">Words and acronyms</p></a>
  <?php if ($user['department_id']): ?><a class="card" href="<?= base_url('onboarding') ?>"><?= icon('check') ?><h2>My checklist</h2><p class="muted">For new employees</p></a><?php endif ?>
</div>

<input class="form-input help-filter" type="search" placeholder="What do you want to do? e.g. password, upload, approve" aria-label="Filter the help questions" data-help-filter>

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
<p class="muted" data-help-none hidden>Nothing matches. Try one shorter word, or ask an admin (right).</p>

<div class="panel">
  <h2>Words used on this site</h2>
  <ul class="plain">
    <li><strong>Process</strong>: how a job is done, step by step, and who does each step.</li>
    <li><strong>Document</strong>: a policy, memo, manual or form. Every older version is kept.</li>
    <li><strong>Version</strong>: each update is saved as a new version with a date; you can always see older ones.</li>
    <li><strong>Private</strong>: only its department, the admins and the Superadmin can see it. <strong>Confidential</strong>: only the person who made it and the Superadmin. The Superadmin approves both.</li>
    <li><strong>Comments</strong>: at the bottom of a document, or the Comments tab of a process. Seen by the people in the conversation, the owner, the admins and anyone you @mention.</li>
    <li><strong>Waiting for approval</strong>: a change from a manager or officer that an admin has not approved yet. Staff do not see it until then.</li>
    <li><strong>Read and confirm</strong>: a document everyone must read; it asks you to press a button when done.</li>
    <li><strong>Archived</strong>: hidden from staff but never deleted.</li>
  </ul>
</div>
</div>
<?php
$acct = db()->prepare('SELECT u.last_login_at, d.name AS dept FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?');
$acct->execute([$user['id']]);
$acct = $acct->fetch();
?>
<?php $helpers = db()->query("SELECT first_name, last_name, email FROM users WHERE active = 1 AND role IN ('admin', 'superadmin') ORDER BY role DESC, first_name LIMIT 5")->fetchAll(); ?>
<aside class="side-panel" aria-label="About you and who to ask">
  <?= glance('You', [['Name', $user['first_name'] . ' ' . $user['last_name']], ['Role', $user['role'] === 'support' ? 'Staff' : ucfirst($user['role'])],
      ['Department', $acct['dept'] ?? 'None'], ['Last sign-in', $acct['last_login_at'] ? date('j M Y, H:i', strtotime($acct['last_login_at'])) : 'Never']]) ?>
  <?= glance('Who can do what', array_map(fn($x) => [($x[0] === $r ? '<b>' . h($x[1]) . '</b> <span class="badge">you</span>' : h($x[1])), h($x[2])], $roles), true) ?>
  <?php if ($helpers): ?><?= glance('Still stuck? Ask an admin', array_map(fn($u) => [h($u['first_name'] . ' ' . $u['last_name']), '<a href="mailto:' . h($u['email']) . '">' . h($u['email']) . '</a>'], $helpers), true) ?><?php endif ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
