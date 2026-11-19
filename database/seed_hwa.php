<?php
// LOCAL ONLY sample: php database/seed_hwa.php
// Adds the Hybrid Work Arrangement (HWA) process Sir Bones sent as the swimlane format to follow (HR department).
// Saved through save_process(), so it gets a version and an activity-history row like any process. Safe to re-run: stops if it exists.
require __DIR__ . '/../backend/services/processes.php';

if (env('APP_ENV') !== 'local') exit("refusing: APP_ENV is not local\n");
$pdo = db();
$name = 'Hybrid Work Arrangement (HWA): enrollment and deployment';
if ($pdo->query('SELECT COUNT(*) FROM processes WHERE name = ' . $pdo->quote($name))->fetchColumn()) exit("HWA sample already exists\n");
$admin = $pdo->query("SELECT * FROM users WHERE role IN ('admin','superadmin') AND active = 1 ORDER BY id LIMIT 1")->fetch();
$hr = (int) $pdo->query("SELECT id FROM departments WHERE slug = 'hr-people-culture'")->fetchColumn();
if (!$admin || !$hr) exit("needs an admin and the HR department\n");

// [title, who, what they do, extra fields]
$S = fn(string $t, string $r, string $d = '', array $x = []) => ['title' => $t, 'role' => $r, 'detail' => $d] + $x;
$fadAlt = 'FAD – Alternative options'; $fadProc = 'FAD – Procurement (client-paid)'; $cs = 'Client Success / CX / Operations';
$steps = [
    // 1.1 steps 1 and 2
    $S('Start: HR lists candidates', 'HR', 'HR submits employee list and HR Eligibility Form', ['section' => '1.1 Enrollment: eligibility and client agreement']),
    $S('IT Homework Space Assessment', 'IT', 'IT Home Requirement Form', ['mark' => 'new']),
    $S('Eligible and home space passed?', 'IT', '', ['mark' => 'new', 'decision' => 1, 'no_goto' => 4]),
    $S('Not eligible', 'IT', 'Fix home setup and reassess, or stay office-based', ['end' => 1]),
    $S('Step 2 – Client Agreement', $cs, "Client confirms employee's HWA participation"),
    $S('Client approves HWA participation?', 'Client', '', ['decision' => 1, 'no_goto' => 7]),
    $S('HWA does not commence', 'Client', 'Client approval required', ['end' => 1]),
    $S('Continue to laptop funding', 'FAD', 'See the next chart part', ['mark' => 'highlight']),
    // 1.1 laptop funding
    $S('Client agrees to shoulder laptop cost?', 'Client', '', ['section' => '1.1 Enrollment: FAD laptop procurement and payment options', 'mark' => 'new',
        'decision' => 1, 'yes_label' => 'Yes: client pays', 'goto' => 15, 'no_goto' => 10]),
    $S('Offer staggered payment or rental', $fadAlt, 'FAD presents options to the client', ['mark' => 'highlight']),
    $S('Client accepts an option?', 'Client', '', ['mark' => 'new', 'decision' => 1, 'no_goto' => 12]),
    $S('HWA does not proceed', 'Client', 'Client declined all options', ['end' => 1]),
    $S('Staggered payment or rental?', 'Client', '', ['mark' => 'new', 'decision' => 1, 'yes_label' => 'Staggered', 'no_label' => 'Rental', 'no_goto' => 18]),
    $S('Staggered payment', $fadAlt, 'FAD buys laptop; instalment schedule and agreement; bills per schedule', ['mark' => 'highlight', 'goto' => 19]),
    $S('Procurement', $fadProc, 'Receive approved request; confirm specs and budget; issue quotation / PO', ['mark' => 'highlight']),
    $S('Purchase and invoice', $fadProc, 'Buy laptop; invoice client; record asset and payment', ['mark' => 'highlight']),
    $S('FAD hands over to IT', 'IT', 'Laptop released for asset tagging', ['mark' => 'highlight', 'goto' => 19]),
    $S('Rental', $fadAlt, 'FAD arranges rental unit; rental agreement; periodic rental invoice', ['mark' => 'highlight']),
    $S('Continue to Step 3', 'IT', 'Management Approval'),
    // 1.1 steps 3 and 4, 1.2 step 1
    $S('Step 3 – Management Approval', 'Management / Operations', 'Period, schedule, KPIs, location, equipment', ['section' => 'Approval, agreement and IT equipment release']),
    $S('Step 4 – Employee Agreement', 'HR', 'Handbook, policies, data privacy, cybersecurity and equipment terms'),
    $S('Deployment Step 1: IT Equipment Release', 'IT', 'Release laptop (FAD-procured or rental); log asset no., security config, receipt', ['mark' => 'new']),
    $S('FAD – Ongoing and Exit', 'FAD', 'In parallel: bill instalments or rental per schedule; track asset and balance; on HWA end settle balance and recover or reassign unit', ['mark' => 'highlight']),
    // 1.2 steps 2 to 6
    $S('Step 2 – Attendance Set-Up', 'HR', 'HR / Operations / CSC', ['section' => '1.2 Deployment: steps 2 to 6']),
    $S('Step 3 – Work Arrangement', 'Operations / CX', 'Operations / CX / CSC'),
    $S('Step 4 – HWA Onboarding', 'Onboarding and Implementation Dept.', 'Onboarding and Implementation Dept.'),
    $S('Step 5 – Technical Support', 'IT', 'IT'),
    $S('Step 6 – Productivity Monitoring', 'CSC', 'CSC / Operations. Then 1.3 Ongoing Management, then 1.4 Termination or 1.5 Return to Office'),
];
$id = save_process($admin, null, $hr, [
    'name' => $name, 'status' => 'active', 'cadence' => 'as_needed', 'owner_position' => 'HR',
    'purpose' => 'How an employee is enrolled in and deployed to a hybrid work arrangement: HR eligibility, IT home space check, client approval, FAD laptop funding, approvals and deployment.',
    'trigger' => 'HR lists employees who want to work hybrid', 'changelog' => 'Sample from Sir Bones (swimlane format)', 'steps' => $steps,
]);
echo "HWA sample saved as process $id\n";
