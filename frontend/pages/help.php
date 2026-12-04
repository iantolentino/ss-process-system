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

// [question, steps, button href, button label, who sees it]
$faq = [
    ['Find a policy, form or memo', ['Type a word in <strong>Search</strong> (top left), e.g. "leave" or "overtime".', 'Or open <strong>Policies &amp; forms</strong> and pick Policies, Memos, Manuals or Forms.', 'Open the document to read it or download it.'], 'policies', 'Open Policies & forms', true],
    ['See how a job is done', ['Open <strong>Processes</strong> and pick a department.', 'Open a process. The <strong>Flowchart</strong> tab shows who does each step: each row is a team, read left to right.', 'The <strong>Steps in detail</strong> tab lists tools, results and time for each step.'], 'process-library', 'Open Processes', true],
    ['Start as a new employee', ['Open <strong>My department</strong>: who is who and every process, in one page you can print.', 'Open <strong>My checklist</strong> and tick items off as you finish them.'], 'handbook', 'Open My department', (bool) $user['department_id']],
    ['Read and confirm a document', ['On <strong>Home</strong>, look at "Please read and confirm".', 'Open the document, read it, then press <strong>I have read and understood this</strong>.'], 'dashboard', 'Go to Home', true],
    ['Report something wrong or out of date', ['Open the process.', 'Go to the <strong>Requests</strong> tab and press <strong>Suggest a change</strong>.', 'The owner gets an email, and you get the answer by email.'], 'process-library', 'Open Processes', true],
    ['Look up a word or acronym', ['Open <strong>Glossary</strong>, or type the word in Search.'], 'glossary', 'Open Glossary', true],
    ['Add a new policy, form or memo', ['Open <strong>Policies &amp; forms</strong> and press <strong>Add a document</strong>.', 'Give a title, version number (e.g. 1.0), the date it starts to apply, and the file.', $admin ? 'It is published at once.' : 'An admin approves it before staff can see it. You get an email with the answer.'], 'policies?add=1', 'Add a document', $editor],
    ['Update a document (new version)', ['Open the document and press <strong>Upload a new version</strong>.', 'Say what changed. The old version is kept; nothing is overwritten.', $admin ? 'The new version is published at once.' : 'Staff keep seeing the current version until an admin approves the new one.'], 'policies', 'Open Policies & forms', $editor],
    ['Write down or update a process', ['Open <strong>Processes</strong>, pick your department, press <strong>New process</strong> (or open one and press <strong>Edit</strong>).', 'Add each step: what happens and who does it. Tick "yes/no question" and pick where Yes and No go.', 'Press <strong>Preview flowchart</strong> to check the chart. Extras (person, tools, colour, chart parts) are under <strong>More options</strong>.', $admin ? 'Saving publishes it.' : 'An admin approves it before staff see it. Drafts need no approval.'], 'process-library', 'Open Processes', $editor],
    ['Approve or reject a change', ['Open <strong>Approvals</strong>. Each item shows what changed.', 'Press <strong>Approve</strong>, or <strong>Reject</strong> with a short reason. The sender gets an email.'], 'approvals', 'Open Approvals', $admin],
    ['Add a person or change a role', ['Open <strong>People &amp; roles</strong> and press <strong>Add a person</strong>, or open someone to change their role.', 'To remove someone, turn them off. Their name stays in the history.'], 'users', 'Open People & roles', $admin],
    ['See who changed what', ['Open <strong>Activity log</strong>. Every sign-in, upload, approval and change is listed with its date. Nothing in it can be edited.'], 'audit', 'Open Activity log', $admin],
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
<div class="page-head"><div>
  <h1 class="title" data-animate>Help: how to use this site</h1>
</div></div>
<div class="with-side"><div>

<div class="home-grid">
<div class="panel" data-animate>
  <h2>How do I…?</h2>
  <div class="faq">
  <?php foreach ($faq as [$q, $steps, $href, $btn, $show]): if (!$show) continue; ?>
    <details>
      <summary><?= h($q) ?></summary>
      <ol><?php foreach ($steps as $st): ?><li><?= $st ?></li><?php endforeach ?></ol>
      <p><?= $go($href, $btn) ?></p>
    </details>
  <?php endforeach ?>
  </div>
</div>

<div class="panel" data-animate>
  <h2>Who can do what</h2>
  <div class="table-wrap"><table class="tbl">
    <tr><th>Role</th><th>Can</th></tr>
    <?php foreach ($roles as [$key, $label, $can]): ?>
    <tr<?= $key === $r ? ' class="you"' : '' ?>><td><strong><?= h($label) ?></strong><?= $key === $r ? ' <span class="badge">you</span>' : '' ?></td><td><?= h($can) ?></td></tr>
    <?php endforeach ?>
  </table></div>
</div>
</div>

<div class="panel" data-animate>
  <h2>Words used on this site</h2>
  <ul class="plain">
    <li><strong>Process</strong>: how a job is done, step by step, and who does each step.</li>
    <li><strong>Policy, memo, manual, form</strong>: company documents. Every older version is kept.</li>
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
<aside class="side-panel" aria-label="Your account">
  <?= glance('Your account', 'user', 'blue', [['Name', $user['first_name'] . ' ' . $user['last_name']], ['Role', $user['role'] === 'support' ? 'Staff' : ucfirst($user['role'])],
      ['Department', $acct['dept'] ?? 'None'], ['Last sign-in', $acct['last_login_at'] ? date('j M Y, H:i', strtotime($acct['last_login_at'])) : 'Never']]) ?>
</aside>
</div>
<?php require __DIR__ . '/../components/app_close.php';
