<?php
// LOCAL ONLY mock data so every part of the site has something to click: php database/seed_mock.php
// Run after seed_demo.php, seed_hwa.php and seed_local_accounts.php. Fictional people and content; safe to re-run (stops if loaded).
// Documents are written straight to files/uploads (uploads normally need a web request), with an audit row each, like seed_demo.php.
require __DIR__ . '/../backend/services/users.php';
require __DIR__ . '/../backend/services/processes.php';
require __DIR__ . '/../backend/services/onboarding.php';
require __DIR__ . '/../backend/services/documents.php';

if (env('APP_ENV') !== 'local') exit("refusing: APP_ENV is not local\n");
$pdo = db();
if ($pdo->query("SELECT COUNT(*) FROM documents WHERE title = 'Information Security Policy'")->fetchColumn()) exit("mock data already loaded\n");
$who = function (string $email) use ($pdo): array {
    $s = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $s->execute([$email]);
    return $s->fetch() ?: exit("missing $email: run database/seed_local_accounts.php first\n");
};
$admin = $who('admin@local.test'); $manager = $who('manager@local.test'); $officer = $who('officer@local.test');
$dept = fn(string $slug) => (int) $pdo->query('SELECT id FROM departments WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
$hr = $dept('hr-people-culture'); $it = $dept('information-technology'); $fin = $dept('accounting-and-finance');
$ops = $dept('process-and-operations'); $exec = $dept('executive-services'); $cs = $dept('client-success'); $legal = $dept('legal-business-compliance');

// --- org charts: [department, title, holder, reports to (title)]
$posId = [];
foreach ([[$hr, 'HR Manager', 'Carla Mendoza', null], [$hr, 'HR Officer', 'Paolo Reyes', 'HR Manager'], [$hr, 'Recruitment Specialist', 'Bea Santos', 'HR Manager'], [$hr, 'Payroll Specialist', 'Mark Villanueva', 'HR Manager'],
          [$it, 'IT Manager', 'Ramon Cruz', null], [$it, 'Systems Administrator', 'Joy Navarro', 'IT Manager'], [$it, 'Helpdesk Technician', 'Kevin Lim', 'IT Manager'],
          [$fin, 'Finance Manager', 'Grace Tan', null], [$fin, 'Accounts Payable Clerk', 'Liza Ramos', 'Finance Manager'], [$fin, 'Billing Officer', 'Jun Castillo', 'Finance Manager'],
          [$ops, 'Operations Manager', 'Miguel Torres', null], [$ops, 'Process Analyst', 'Ana Dizon', 'Operations Manager'],
          [$exec, 'Executive Assistant', 'Rina Flores', null]] as [$d, $title, $holder, $up]) {
    add_position($admin, $d, ['title' => $title, 'holder_name' => $holder, 'reports_to_id' => $up ? $posId["$d|$up"] : '']);
    $posId["$d|$title"] = (int) $pdo->query('SELECT MAX(id) FROM positions')->fetchColumn();
}

// --- documents: one version each (some with an older version first), files written directly
$addVersion = function (int $docId, string $title, string $ver, string $body, array $by, string $approval, string $changelog) use ($pdo): int {
    @mkdir(ROOT . "/files/uploads/$docId", 0750, true);
    $name = bin2hex(random_bytes(8)) . '.txt';
    $path = ROOT . "/files/uploads/$docId/$name";
    file_put_contents($path, "$title\nVersion $ver\n\n$body\n");
    $pdo->prepare('INSERT INTO document_versions (document_id, version_no, file_path, original_name, sha256, size_bytes, changelog, effective_date, uploaded_by, approval, decided_by, decided_at)
                   VALUES (?,?,?,?,?,?,?,CURDATE(),?,?,?,?)')
        ->execute([$docId, $ver, "files/uploads/$docId/$name", "$title v$ver.txt", hash_file('sha256', $path), filesize($path), $changelog, $by['id'],
            $approval, $approval === 'approved' ? $by['id'] : null, $approval === 'approved' ? date('Y-m-d H:i:s') : null]);
    $vid = (int) $pdo->lastInsertId();
    if ($approval === 'approved') $pdo->prepare('UPDATE documents SET current_version_id = ? WHERE id = ?')->execute([$vid, $docId]);
    else $pdo->prepare('UPDATE documents SET current_version_id = COALESCE(current_version_id, ?) WHERE id = ?')->execute([$vid, $docId]);
    audit((int) $by['id'], 'new_version', 'document', $docId, null, ['version_no' => $ver, 'approval' => $approval, 'changelog' => $changelog, 'mock' => true]);
    return $vid;
};
// [type, title, category, review in days (null = none), read-and-confirm, versions [[no, changelog]], text, memo [from, audience, expires]]
$docs = [
    ['policy', 'Information Security Policy', 'IT', 150, 1, [['1.0', 'First version'], ['2.0', 'Added MFA and password rules']],
     "1. Purpose: protect company and client information.\n2. Use a strong password (12+ characters) and turn on MFA.\n3. Lock your screen when you leave your desk.\n4. Report lost laptops or suspicious emails to IT within 1 hour.\n5. Do not store client files on personal devices.", null],
    ['policy', 'Data Privacy Policy', 'Legal', 20, 1, [['1.0', 'First version']],
     "1. We collect only the personal data we need for work.\n2. Personal data is shared only with people who need it.\n3. Report a possible data breach to the Data Protection Officer immediately.\n4. Requests from staff or clients about their data go to Legal.", null],
    ['policy', 'Hybrid Work Arrangement Policy', 'HR', 300, 0, [['1.0', 'First version'], ['1.1', 'Added FAD laptop payment options']],
     "1. Who can apply: regular employees approved by HR and the client.\n2. Home setup must pass the IT Home Space Assessment.\n3. Laptops: client-paid, staggered payment or rental through FAD.\n4. Attendance and productivity are monitored as in the office.", null],
    ['policy', 'Overtime and Holiday Pay Policy', 'Finance', -10, 0, [['1.0', 'First version']],
     "1. Overtime must be approved by your manager before it is worked.\n2. File the Overtime Request Form within 3 working days.\n3. Holiday pay follows the national holiday calendar.", null],
    ['policy', 'Acceptable Use of Company Equipment', 'IT', 200, 0, [['1.0', 'First version']],
     "1. Company laptops are for work.\n2. Do not install software without IT approval.\n3. Return all equipment on your last day.", null],
    ['policy', 'Expense Reimbursement Policy', 'Finance', 240, 0, [['1.0', 'First version'], ['1.2', 'Raised the meal limit; receipts can be photos']],
     "1. Submit the Expense Claim Form with receipts within 30 days.\n2. Your manager approves, then Finance pays on the next payroll.\n3. Meals during client visits: up to the approved daily limit.", null],
    ['manual', 'New Hire Orientation Manual', 'HR', 180, 0, [['3.0', 'Updated for hybrid work']],
     "Welcome to Strata!\n- Day 1: IT gives you your laptop and accounts.\n- Week 1: meet your team and read your department handbook in this system.\n- Week 2: complete your onboarding checklist.", null],
    ['manual', 'IT Helpdesk Guide', 'IT', 210, 0, [['1.0', 'First version']],
     "How to ask IT for help:\n1. Email the helpdesk or call extension 200.\n2. Say what you were doing and what you saw.\n3. Urgent (cannot work): call. Not urgent: email.", null],
    ['form', 'Overtime Request Form', 'HR', null, 0, [['1.0', 'First version']], "Name / Department / Date / Hours / Reason / Manager approval", null],
    ['form', 'Expense Claim Form', 'Finance', null, 0, [['1.0', 'First version']], "Name / Date / Amount / Purpose / Receipts attached (yes/no) / Manager approval", null],
    ['form', 'IT Access Request Form', 'IT', null, 0, [['1.0', 'First version']], "Name / System needed / Access level / Reason / Manager approval / IT notes", null],
    ['form', 'HWA Home Space Checklist', 'IT', null, 0, [['1.0', 'First version']], "Internet speed test result / Quiet workspace (yes/no) / Power backup (yes/no) / Photo of workspace", null],
    ['memo', 'Holiday Schedule 2027', 'Announcements', null, 0, [['1.0', 'First version']], "The office is closed on the regular holidays listed in this memo. Plan leaves early.", ['HR - People & Culture', 'All staff', '2027-12-31']],
    ['memo', 'System Maintenance Notice', 'Announcements', null, 0, [['1.0', 'First version']], "Email and VPN will be unavailable on Saturday from 10:00 to 14:00 for maintenance.", ['IT Department', 'All staff', '2026-12-31']],
];
$docId = [];
foreach ($docs as [$type, $title, $cat, $review, $ack, $versions, $body, $memo]) {
    $pdo->prepare('INSERT INTO documents (type, title, category, owner_id, status, ack_required, review_due, memo_from, audience, expires_on) VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$type, $title, $cat, $admin['id'], 'active', $ack, $review === null ? null : date('Y-m-d', strtotime("$review days")), $memo[0] ?? null, $memo[1] ?? null, $memo[2] ?? null]);
    $id = $docId[$title] = (int) $pdo->lastInsertId();
    audit((int) $admin['id'], 'create', 'document', $id, null, ['type' => $type, 'title' => $title, 'mock' => true]);
    foreach ($versions as [$no, $log]) $addVersion($id, $title, $no, $body, $admin, 'approved', $log);
}

// --- waiting for approval: a manager's new document, and a new version of a published one
$pdo->prepare("INSERT INTO documents (type, title, category, owner_id, status) VALUES ('manual', 'Client Escalation Guide', 'Client Success', ?, 'draft')")->execute([$manager['id']]);
$esc = (int) $pdo->lastInsertId();
audit((int) $manager['id'], 'create', 'document', $esc, null, ['type' => 'manual', 'title' => 'Client Escalation Guide', 'mock' => true]);
$addVersion($esc, 'Client Escalation Guide', '1.0', "When to escalate a client issue, to whom, and how fast.", $manager, 'pending', 'First version');
$addVersion($docId['IT Helpdesk Guide'], 'IT Helpdesk Guide', '1.1', "Added the new helpdesk chat link.", $officer, 'pending', 'Added the helpdesk chat link');

// --- glossary
foreach ([['HWA', 'Hybrid Work Arrangement: working partly from home and partly in the office.', $hr], ['FAD', 'Finance and Admin Department: buys equipment and bills clients.', $fin],
          ['CSC', 'Client Service Center: the team that monitors attendance and productivity.', $ops], ['KPI', 'Key Performance Indicator: a number that shows how well work is going.', null],
          ['SOP', 'Standard Operating Procedure: the agreed way to do a task. In this system, a process.', null], ['PO', 'Purchase Order: Finance\'s approval to buy something.', $fin],
          ['NDA', 'Non-Disclosure Agreement: a promise to keep information confidential.', $legal], ['OT', 'Overtime: approved work beyond regular hours.', $hr],
          ['CX', 'Client Experience: everything a client sees and feels when working with us.', $cs], ['MFA', 'Multi-Factor Authentication: a password plus a code from your phone.', $it],
          ['DPO', 'Data Protection Officer: the person responsible for personal data and breaches.', $legal], ['Asset tag', 'The sticker number IT puts on company equipment.', $it],
          ['Onboarding', 'Everything a new hire does in their first weeks.', null], ['Escalation', 'Passing an issue to someone more senior when it cannot be solved.', null]] as [$term, $def, $d]) {
    save_term($admin, null, ['term' => $term, 'definition' => $def, 'department_id' => $d ?: '']);
}

// --- processes in Sir Bones' swimlane format (admin: published at once)
$S = fn(string $t, string $r, string $d = '', array $x = []) => ['title' => $t, 'role' => $r, 'detail' => $d] + $x;
save_process($admin, null, $fin, ['name' => 'Supplier invoice payment', 'status' => 'active', 'cadence' => 'weekly', 'owner_position' => 'Finance Manager',
    'purpose' => 'How a supplier invoice is checked, approved and paid on time.', 'trigger' => 'A supplier sends an invoice', 'changelog' => 'Mock data', 'steps' => [
    $S('Invoice received', 'Supplier', 'Supplier emails the invoice to Finance'),
    $S('Check invoice against PO', 'Accounts Payable Clerk', 'Amounts, items and PO number match', ['mark' => 'new']),
    $S('Matches the PO?', 'Accounts Payable Clerk', '', ['decision' => 1, 'no_goto' => 4]),
    $S('Return to supplier', 'Accounts Payable Clerk', 'Ask for a corrected invoice', ['end' => 1]),
    $S('Approve payment', 'Finance Manager', 'Within 2 working days'),
    $S('Release payment', 'Finance Manager', 'Bank transfer on the weekly payment run', ['mark' => 'highlight']),
    $S('Record in the books', 'Accounts Payable Clerk', 'Attach invoice and proof of payment')]]);
save_process($admin, null, $it, ['name' => 'New employee account setup', 'status' => 'active', 'cadence' => 'as_needed', 'owner_position' => 'IT Manager',
    'purpose' => 'Gives a new hire a working laptop and accounts on day one.', 'trigger' => 'HR confirms a start date', 'changelog' => 'Mock data', 'steps' => [
    $S('Send new hire details', 'HR', 'Name, department, start date, role'),
    $S('Create email and system accounts', 'Systems Administrator', 'Email, chat, this system (Support role)'),
    $S('Laptop in stock?', 'Helpdesk Technician', '', ['decision' => 1, 'goto' => 5, 'no_goto' => 4]),
    $S('Request laptop purchase', 'FAD', 'FAD buys or rents a unit', ['mark' => 'highlight', 'goto' => 5]),
    $S('Prepare laptop', 'Helpdesk Technician', 'Install software, asset tag, security settings', ['mark' => 'new']),
    $S('Sign equipment form', 'Employee', 'Acceptable Use of Company Equipment'),
    $S('First-day IT briefing', 'Helpdesk Technician', 'MFA set-up and helpdesk contacts')]]);
save_process($admin, null, $exec, ['name' => 'Monthly management report', 'status' => 'active', 'cadence' => 'monthly', 'owner_position' => 'Executive Assistant',
    'purpose' => 'One report for management with every department\'s KPIs.', 'trigger' => 'First working day of the month', 'changelog' => 'Mock data', 'steps' => [
    $S('Send KPIs', 'Department heads', 'By the 3rd working day'),
    $S('Compile the report', 'Executive Assistant', 'One page per department'),
    $S('Review with management', 'Management', 'Monthly meeting'),
    $S('Report approved?', 'Management', '', ['decision' => 1, 'no_label' => 'Changes needed', 'no_goto' => 2]),
    $S('Share the final report', 'Executive Assistant', 'Email to all department heads')]]);

// --- a manager's new process, waiting for an admin
save_process($manager, null, $cs, ['name' => 'Client onboarding call', 'status' => 'active', 'cadence' => 'as_needed', 'owner_position' => 'Client Success Manager',
    'purpose' => 'The first call with a new client, so they know who to contact and what happens next.', 'changelog' => 'First version', 'steps' => [
    $S('Schedule the call', 'Client Success Manager', 'Within 2 days of contract signing'),
    $S('Hold the call', 'Client Success Manager', 'Introduce the team, agree on reporting'),
    $S('Send the summary', 'Client Success Manager', 'Email within 24 hours')]]);

// --- onboarding checklists
$item = fn(int $d, int $wk, string $t, string $detail = '', ?int $docRef = null) => add_item($admin, $d, ['title' => $t, 'week_no' => $wk, 'detail' => $detail, 'document_id' => $docRef ?? '']);
$item($hr, 1, 'Read the New Hire Orientation Manual', '', $docId['New Hire Orientation Manual']);
$item($hr, 1, 'Meet the HR team', 'Ask about payroll dates and leave filing');
$item($hr, 2, 'Learn how overtime is filed', '', $docId['Overtime and Holiday Pay Policy']);
$item($hr, 0, 'Confirm the Data Privacy Policy every year', '', $docId['Data Privacy Policy']);
$item($it, 1, 'Set up MFA on your account', '', $docId['Information Security Policy']);
$item($it, 1, 'Read the IT Helpdesk Guide', '', $docId['IT Helpdesk Guide']);
$item($it, 2, 'Shadow a laptop set-up');
$item($fin, 1, 'Read the Expense Reimbursement Policy', '', $docId['Expense Reimbursement Policy']);
$item($fin, 2, 'Process a supplier invoice with your lead');

echo "mock data loaded: 13 positions, " . (count($docs) + 1) . " documents (2 versions waiting), 14 glossary terms, 4 processes (1 waiting), 9 checklist items\n";
