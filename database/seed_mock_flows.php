<?php
// LOCAL ONLY: php database/seed_mock_flows.php (after seed_mock.php)
// One swimlane process with 6-7 people per department, a fuller version 2 of "Supplier invoice payment", people for every department,
// and each document linked to its department. Fictional content. Saved through the normal services, so every change has a version and an audit row.
require __DIR__ . '/../backend/services/processes.php';
require __DIR__ . '/../backend/services/documents.php';

if (env('APP_ENV') !== 'local') exit("refusing: APP_ENV is not local\n");
$pdo = db();
if ($pdo->query("SELECT COUNT(*) FROM processes WHERE name = 'Office repair request'")->fetchColumn()) exit("mock flows already loaded\n");
$admin = $pdo->query("SELECT * FROM users WHERE email = 'admin@local.test'")->fetch() ?: exit("run database/seed_local_accounts.php first\n");
$dept = fn(string $slug) => (int) $pdo->query('SELECT id FROM departments WHERE slug = ' . $pdo->quote($slug))->fetchColumn();
$S = fn(string $t, string $r, string $d = '', array $x = []) => ['title' => $t, 'role' => $r, 'detail' => $d] + $x;
$yes = fn(int $no, array $x = []) => ['decision' => 1, 'no_goto' => $no] + $x;   // decision: "No" goes to step $no
$end = ['end' => 1];

// --- [department slug, name, cadence, owner, starts when, purpose, steps]
$flows = [
  ['building-and-facilities', 'Office repair request', 'as_needed', 'Facilities Manager', 'Someone reports a broken item in the office', 'How a broken item in the office is reported, approved, fixed and checked.', [
    $S('Report the problem', 'Employee', 'Facilities request form or email'),
    $S('Check the problem on site', 'Facilities Coordinator', 'Photo and short description'),
    $S('Can we fix it ourselves?', 'Facilities Coordinator', '', $yes(5, ['goto' => 9])),
    $S('(not used)', 'Facilities Coordinator', '', $end),
    $S('Get two quotes', 'Facilities Coordinator', 'From approved contractors', ['mark' => 'new']),
    $S('Cost within budget?', 'Facilities Manager', '', $yes(7, ['goto' => 8])),
    $S('Ask FAD for budget', 'FAD', 'FAD approves or rejects extra cost', ['mark' => 'highlight']),
    $S('Book the contractor', 'Contractor', 'Agree date; Security lets them in'),
    $S('Do the repair', 'Contractor', 'Escorted by Security'),
    $S('Check the work', 'Security', 'Sign the contractor out'),
    $S('Close the request', 'Facilities Manager', 'Tell the employee it is fixed')]],
  ['client-success', 'Client complaint handling', 'as_needed', 'Client Success Manager', 'A client sends a complaint', 'How a client complaint is logged, solved and closed within 3 working days.', [
    $S('Send the complaint', 'Client', 'Email, call or chat'),
    $S('Log the ticket', 'Support Agent', 'Within 1 hour'),
    $S('Can the agent solve it?', 'Support Agent', '', $yes(4, ['goto' => 8])),
    $S('Escalate to Team Lead', 'Team Lead', 'Add notes and screenshots', ['mark' => 'new']),
    $S('Legal risk?', 'Team Lead', '', $yes(7)),
    $S('Legal review', 'Legal', 'Advice within 1 day', ['mark' => 'highlight']),
    $S('Agree the fix with Operations', 'Operations', 'Who fixes, by when'),
    $S('Reply to the client', 'Client Success Manager', 'Explain the fix and next steps'),
    $S('Client satisfied?', 'Client', '', $yes(4, ['no_label' => 'Not yet'])),
    $S('Close the ticket', 'Support Agent', 'Record the root cause')]],
  ['executive-services', 'Board meeting preparation', 'quarterly', 'Executive Assistant', 'Six weeks before the board meeting', 'Getting the board pack ready and approved before each quarterly board meeting.', [
    $S('Set the date and agenda', 'CEO', 'With the Board Secretary'),
    $S('Ask for reports', 'Executive Assistant', 'Deadline: 3 weeks before'),
    $S('Write department reports', 'Department heads', 'Two pages each'),
    $S('Add the financials', 'CFO', 'Quarter results and forecast', ['mark' => 'highlight']),
    $S('Put the pack together', 'Executive Assistant', 'One PDF, page numbers'),
    $S('Pack approved by CEO?', 'CEO', '', $yes(5, ['no_label' => 'Changes'])),
    $S('Send to the board', 'Board Secretary', '1 week before the meeting', ['mark' => 'new']),
    $S('Hold the meeting', 'Board', 'Decisions recorded'),
    $S('Share the minutes', 'Board Secretary', 'Within 5 working days')]],
  ['hr-people-culture', 'Hiring a new employee', 'as_needed', 'HR Manager', 'A manager needs a new person', 'From job request to the new hire\'s first day: approvals, interviews, offer and set-up.', [
    $S('Request a new position', 'Hiring Manager', 'Job title, reason, budget'),
    $S('Budget approved?', 'Finance', '', $yes(3, ['goto' => 4])),
    $S('Request stopped', 'Finance', 'No budget this quarter', $end),
    $S('Post the job', 'HR Recruiter', 'Job boards and referrals'),
    $S('Screen and interview', 'HR Recruiter', 'Shortlist of 3', ['mark' => 'new']),
    $S('Final interview', 'Hiring Manager', 'With the Department Head'),
    $S('Make an offer', 'HR Manager', 'Salary within the band'),
    $S('Candidate accepts?', 'Candidate', '', $yes(4, ['no_label' => 'Declines'])),
    $S('Prepare laptop and accounts', 'IT', 'Ready before day one', ['mark' => 'highlight']),
    $S('First day welcome', 'Department Head', 'Team intro and checklist')]],
  ['information-technology', 'Security incident response', 'as_needed', 'IT Manager', 'Someone reports a suspicious email, lost laptop or hack', 'What to do, and who does it, when there may be a security incident.', [
    $S('Report the incident', 'Employee', 'Call the helpdesk within 1 hour'),
    $S('Log and triage', 'Helpdesk', 'Priority: low, high or critical'),
    $S('Critical?', 'Helpdesk', '', $yes(6)),
    $S('Contain the threat', 'Systems Administrator', 'Lock accounts, isolate the device', ['mark' => 'new']),
    $S('Personal data involved?', 'Data Protection Officer', '', $yes(6, ['goto' => 7])),
    $S('Fix and restore', 'Systems Administrator', 'Clean or replace, reset passwords', ['goto' => 8]),
    $S('Notify regulator if needed', 'Data Protection Officer', 'Within 72 hours', ['mark' => 'highlight', 'goto' => 8]),
    $S('Report to management', 'IT Manager', 'What happened, what we changed'),
    $S('Approve lessons learned', 'Management', 'Update policy if needed')]],
  ['legal-business-compliance', 'Contract review and signing', 'as_needed', 'Legal Manager', 'A department wants to sign a contract', 'How a contract is checked by Legal and Finance and signed by the right person.', [
    $S('Send draft contract', 'Requesting department', 'With a short summary'),
    $S('Review terms', 'Legal Officer', 'Within 3 working days'),
    $S('Check payment terms', 'Finance', 'Amounts, dates, penalties'),
    $S('Changes needed?', 'Legal Officer', '', $yes(6, ['goto' => 7, 'yes_label' => 'No changes', 'no_label' => 'Changes'])),
    $S('(not used)', 'Legal Officer', '', $end),
    $S('Negotiate changes', 'Counterparty', 'Legal sends a marked-up copy', ['mark' => 'new']),
    $S('Approve final version', 'Legal Manager', ''),
    $S('Above signing limit?', 'Legal Manager', '', $yes(10, ['goto' => 9])),
    $S('Sign', 'CEO', 'Above the limit', ['mark' => 'highlight', 'goto' => 11]),
    $S('Sign', 'Legal Manager', 'Within the limit'),
    $S('File the signed copy', 'Legal Officer', 'Contract register')]],
  ['marketing-and-webdev', 'Website content update', 'weekly', 'Marketing Manager', 'Someone asks for a change to the website', 'How a change to the company website is written, designed, checked and published.', [
    $S('Send the request', 'Requester', 'What page, what change, why'),
    $S('Write the text', 'Content Writer', 'Plain language'),
    $S('Make images', 'Designer', 'Brand colours, alt text'),
    $S('Build on staging', 'Web Developer', 'Test on phone and desktop', ['mark' => 'new']),
    $S('Approved?', 'Marketing Manager', '', $yes(2, ['no_label' => 'Changes'])),
    $S('Check claims and prices', 'Legal', 'Only for pages with prices or promises'),
    $S('Publish', 'Web Developer', 'Friday deploy', ['mark' => 'highlight']),
    $S('Tell the requester', 'Marketing Manager', 'Link to the live page')]],
  ['onboarding-and-implementation', 'New client implementation', 'as_needed', 'Implementation Lead', 'A client signs a contract', 'Getting a new client live: kickoff, set-up, training and hand-over to Client Success.', [
    $S('Hand over the signed deal', 'Sales', 'Contract and client contacts'),
    $S('Kickoff meeting', 'Implementation Lead', 'Agree timeline and owners'),
    $S('Send client data', 'Client', 'Users, sites, schedules'),
    $S('Set up systems', 'IT', 'Accounts and access', ['mark' => 'new']),
    $S('Train client users', 'Trainer', 'Two sessions'),
    $S('Ready to go live?', 'Implementation Lead', '', $yes(4, ['no_label' => 'Not yet'])),
    $S('Go live', 'Client', 'First working day'),
    $S('Hand over to Client Success', 'Client Success', 'After 30 days', ['mark' => 'highlight'])]],
  ['process-and-operations', 'Process change request', 'monthly', 'Operations Manager', 'Staff suggest a better way to do a task', 'How a suggested change to a process is checked, approved, published and taught.', [
    $S('Suggest a change', 'Staff', '"Suggest a change" on the process page'),
    $S('Study the change', 'Process Analyst', 'Time, cost, risk'),
    $S('Worth doing?', 'Operations Manager', '', $yes(4, ['goto' => 5])),
    $S('Tell staff why not', 'Process Analyst', '', $end),
    $S('Agree with the department', 'Department Head', 'Owner of the process'),
    $S('Update the process', 'Process Analyst', 'New version in this system', ['mark' => 'new']),
    $S('Approve the new version', 'Admin', 'Approvals page', ['mark' => 'highlight']),
    $S('Teach the change', 'Training', 'Short session or memo')]],
  ['sales-and-development', 'Lead to signed contract', 'weekly', 'Sales Manager', 'A new lead comes in', 'How a new lead becomes a signed client: qualify, propose, negotiate and sign.', [
    $S('Send the lead', 'Marketing', 'From the website or an event'),
    $S('Call within 1 day', 'Sales Rep', 'Needs, budget, timeline'),
    $S('Qualified?', 'Sales Rep', '', $yes(4, ['goto' => 5])),
    $S('Nurture list', 'Marketing', 'Monthly newsletter', $end),
    $S('Send proposal', 'Sales Rep', 'Price approved by the Sales Manager'),
    $S('Discount above 10%?', 'Sales Manager', '', $yes(7, ['goto' => 8, 'yes_label' => 'No', 'no_label' => 'Yes'])),
    $S('Approve the discount', 'Finance', 'Margin check', ['mark' => 'highlight']),
    $S('Client agrees?', 'Client', '', $yes(5, ['no_label' => 'Revise'])),
    $S('Contract review', 'Legal', 'See the Legal process', ['mark' => 'new']),
    $S('Sign and hand over', 'Sales Manager', 'To Onboarding and Implementation')]],
  ['training-and-development', 'Training program rollout', 'quarterly', 'Training Manager', 'A department asks for training', 'Planning, running and measuring a training program for a team.', [
    $S('Ask for training', 'Department Head', 'Who, what skill, by when'),
    $S('Plan the program', 'Training Coordinator', 'Dates, rooms, budget'),
    $S('Budget approved?', 'HR', '', $yes(2, ['no_label' => 'Re-plan'])),
    $S('Prepare material', 'Trainer', 'Slides, exercises', ['mark' => 'new']),
    $S('Attend the sessions', 'Employees', 'Sign the attendance sheet'),
    $S('Short test', 'Trainer', 'Pass mark 80%'),
    $S('Passed?', 'Employees', '', $yes(5, ['no_label' => 'Retake'])),
    $S('Report results', 'Training Manager', 'To the Department Head and HR', ['mark' => 'highlight'])]],
];
$n = 0;
foreach ($flows as [$slug, $name, $cad, $owner, $trigger, $purpose, $steps]) {
    // "(not used)" placeholders keep step numbers simple above; drop them and renumber the go-to links.
    $map = []; $k = 0;
    foreach ($steps as $i => $s) if ($s['title'] !== '(not used)') $map[$i + 1] = ++$k;
    $fix = fn($v) => $v ? ($map[$v] ?? '') : '';
    $clean = [];
    foreach ($steps as $i => $s) if (isset($map[$i + 1])) $clean[] = ['goto' => $fix($s['goto'] ?? 0), 'no_goto' => $fix($s['no_goto'] ?? 0)] + $s;
    save_process($admin, null, $dept($slug), ['name' => $name, 'status' => 'active', 'cadence' => $cad, 'owner_position' => $owner, 'trigger' => $trigger,
        'purpose' => $purpose, 'changelog' => 'Mock data', 'steps' => $clean]);
    $n++;
}

// --- Finance: version 2 of the invoice process with more people involved
$inv = (int) $pdo->query("SELECT id FROM processes WHERE name = 'Supplier invoice payment'")->fetchColumn();
if ($inv) save_process($admin, $inv, $dept('accounting-and-finance'), ['name' => 'Supplier invoice payment', 'status' => 'active', 'cadence' => 'weekly', 'owner_position' => 'Finance Manager',
    'purpose' => 'How a supplier invoice is checked, approved and paid on time.', 'trigger' => 'A supplier sends an invoice', 'duration' => '5 working days',
    'changelog' => 'Added the requesting department, Treasury and the monthly audit check', 'steps' => [
    $S('Send the invoice', 'Supplier', 'Email to accounts payable'),
    $S('Check against the PO', 'Accounts Payable Clerk', 'Amounts, items, PO number', ['mark' => 'new']),
    $S('Matches the PO?', 'Accounts Payable Clerk', '', ['decision' => 1, 'no_goto' => 4, 'goto' => 5]),
    $S('Return to supplier', 'Accounts Payable Clerk', 'Ask for a corrected invoice', ['end' => 1]),
    $S('Confirm goods received', 'Requesting department', 'Within 2 working days', ['mark' => 'new']),
    $S('Approve payment', 'Finance Manager', 'Within the approval limit'),
    $S('Schedule the payment', 'Treasury', 'Weekly payment run', ['mark' => 'highlight']),
    $S('Release the transfer', 'Treasury', 'Two people sign'),
    $S('Record in the books', 'Accounts Payable Clerk', 'Attach invoice and proof'),
    $S('Monthly sample check', 'Internal Auditor', '10 invoices a month')]]);

// --- people for departments that had none: [slug, title, holder, reports to]
$pos = [];
foreach ([['building-and-facilities', 'Facilities Manager', 'Tony Garcia', null], ['building-and-facilities', 'Facilities Coordinator', 'Mae Lopez', 'Facilities Manager'], ['building-and-facilities', 'Security Lead', 'Ben Aquino', 'Facilities Manager'],
          ['legal-business-compliance', 'Legal Manager', 'Atty. Sofia Reyes', null], ['legal-business-compliance', 'Legal Officer', 'Dan Ocampo', 'Legal Manager'], ['legal-business-compliance', 'Data Protection Officer', 'Ivy Chua', 'Legal Manager'],
          ['marketing-and-webdev', 'Marketing Manager', 'Paula Yu', null], ['marketing-and-webdev', 'Content Writer', 'Leo Cruz', 'Marketing Manager'], ['marketing-and-webdev', 'Designer', 'Nina Bautista', 'Marketing Manager'], ['marketing-and-webdev', 'Web Developer', 'Arvin Sy', 'Marketing Manager'],
          ['onboarding-and-implementation', 'Implementation Lead', 'Carlo Diaz', null], ['onboarding-and-implementation', 'Trainer', 'Joan Perez', 'Implementation Lead'],
          ['sales-and-development', 'Sales Manager', 'Rick Morales', null], ['sales-and-development', 'Sales Rep', 'Tina Gomez', 'Sales Manager'], ['sales-and-development', 'Sales Rep', 'Jay Marquez', 'Sales Manager'],
          ['training-and-development', 'Training Manager', 'Elena Ramos', null], ['training-and-development', 'Training Coordinator', 'Ken Uy', 'Training Manager'], ['training-and-development', 'Trainer', 'Liz Tan', 'Training Manager'],
          ['executive-services', 'CEO', 'Paolo Reyes', null], ['executive-services', 'CFO', 'Ruth Lim', 'CEO'], ['executive-services', 'Board Secretary', 'Gina Santos', 'CEO'],
          ['accounting-and-finance', 'Treasury Officer', 'Noel Villar', 'Finance Manager']] as [$slug, $title, $holder, $up]) {
    $d = $dept($slug);
    $upId = $up ? ($pos["$d|$up"] ?? $pdo->query("SELECT MAX(id) FROM positions WHERE department_id = $d AND title = " . $pdo->quote($up))->fetchColumn()) : '';
    add_position($admin, $d, ['title' => $title, 'holder_name' => $holder, 'reports_to_id' => $upId ?: '']);
    $pos["$d|$title"] ??= (int) $pdo->query('SELECT MAX(id) FROM positions')->fetchColumn();
}

// --- link documents to their department by category (audited like any edit)
$byCat = ['HR' => 'hr-people-culture', 'IT' => 'information-technology', 'Finance' => 'accounting-and-finance', 'Legal' => 'legal-business-compliance', 'Client Success' => 'client-success'];
foreach ($pdo->query('SELECT id, category FROM documents WHERE department_id IS NULL')->fetchAll() as $doc) {
    if (!isset($byCat[$doc['category']])) continue;
    $d = $dept($byCat[$doc['category']]);
    $pdo->prepare('UPDATE documents SET department_id = ? WHERE id = ?')->execute([$d, $doc['id']]);
    audit((int) $admin['id'], 'update', 'document', (int) $doc['id'], ['department_id' => null], ['department_id' => $d, 'mock' => true]);
}
// --- one policy for each department that has none (file written directly, like seed_mock.php)
foreach (['building-and-facilities' => ['Office Safety and Visitor Policy', 'Facilities'], 'marketing-and-webdev' => ['Brand and Website Policy', 'Marketing'],
          'sales-and-development' => ['Discount Approval Policy', 'Sales'], 'training-and-development' => ['Training Attendance Policy', 'Training'],
          'process-and-operations' => ['Process Change Policy', 'Operations'], 'executive-services' => ['Delegation of Authority Policy', 'Executive'],
          'onboarding-and-implementation' => ['Client Go-Live Checklist', 'Onboarding']] as $slug => [$title, $cat]) {
    $type = str_contains($title, 'Checklist') ? 'form' : 'policy';
    $pdo->prepare("INSERT INTO documents (type, title, category, department_id, owner_id, status, review_due) VALUES (?,?,?,?,?, 'active', CURDATE() + INTERVAL 200 DAY)")
        ->execute([$type, $title, $cat, $dept($slug), $admin['id']]);
    $id = (int) $pdo->lastInsertId();
    audit((int) $admin['id'], 'create', 'document', $id, null, ['type' => $type, 'title' => $title, 'department_id' => $dept($slug), 'mock' => true]);
    @mkdir(ROOT . "/files/uploads/$id", 0750, true);
    $file = bin2hex(random_bytes(8)) . '.txt';
    file_put_contents(ROOT . "/files/uploads/$id/$file", "$title\nVersion 1.0\n\nMock policy text for $cat.\n");
    $pdo->prepare("INSERT INTO document_versions (document_id, version_no, file_path, original_name, sha256, size_bytes, changelog, effective_date, uploaded_by, approval, decided_by, decided_at)
                   VALUES (?, '1.0', ?, ?, ?, ?, 'First version', CURDATE(), ?, 'approved', ?, NOW())")
        ->execute([$id, "files/uploads/$id/$file", "$title v1.0.txt", hash_file('sha256', ROOT . "/files/uploads/$id/$file"), filesize(ROOT . "/files/uploads/$id/$file"), $admin['id'], $admin['id']]);
    $pdo->prepare('UPDATE documents SET current_version_id = ? WHERE id = ?')->execute([(int) $pdo->lastInsertId(), $id]);
    audit((int) $admin['id'], 'new_version', 'document', $id, null, ['version_no' => '1.0', 'approval' => 'approved', 'mock' => true]);
}
echo "mock flows loaded: $n processes, invoice v2, " . count($pos) . " positions, documents linked to departments\n";
