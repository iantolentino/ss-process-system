<?php
// LOCAL ONLY: php database/seed_showcase.php
// Turns a COPY of the demo data into something presentable: fictional but realistic names and titles, no "Demo"/"Sample"
// labels, review dates in the future and a few recent updates. Runs only on a database whose name ends in "_showcase".
// Safe to re-run. Every change is written to audit_log; old audit rows and versions are not removed.
require __DIR__ . '/../backend/bootstrap.php';

if (env('APP_ENV') !== 'local' || !str_ends_with(env('DB_NAME'), '_showcase')) exit("refusing: use a local database named *_showcase\n");
$pdo = db();

$change = function (string $table, string $entity, int $id, array $set) use ($pdo): void {
    $s = $pdo->prepare('SELECT ' . implode(',', array_keys($set)) . " FROM $table WHERE id = ?");
    $s->execute([$id]);
    if (!($before = $s->fetch())) return;
    if (array_map('strval', $before) === array_map('strval', $set)) return;
    $pdo->prepare("UPDATE $table SET " . implode(', ', array_map(fn($k) => "$k = ?", array_keys($set))) . ' WHERE id = ?')->execute([...array_values($set), $id]);
    audit(null, 'update', $entity, $id, $before, $set + ['reason' => 'showcase data']);
};
$idOf = function (string $sql, string $v) use ($pdo): int { $s = $pdo->prepare($sql); $s->execute([$v]); return (int) $s->fetchColumn(); };

// People: [email => [first, last, position title or null]]
$people = [
    'superadmin@local.test' => ['Andrea', 'Morales', null], 'admin@local.test' => ['Patrick', 'Lim', null],
    'manager@local.test' => ['Maria', 'Santos', 'Client Success Manager'], 'officer@local.test' => ['Jon', 'Reyes', 'Team Lead'],
    'executive@local.test' => ['Paolo', 'Reyes', 'CEO'], 'support@local.test' => ['Ana', 'Cruz', 'Support Agent'],
    'admin@example.test' => ['Grace', 'Tan', null], 'demo.admin@example.test' => ['Miguel', 'Torres', null],
    'demo.policy@example.test' => ['Carla', 'Mendoza', null], 'demo.cs.owner@example.test' => ['Rina', 'Flores', null],
    'demo.cs.agent@example.test' => ['Bea', 'Navarro', null], 'demo.cs.lead@example.test' => ['Carlo', 'Diaz', null],
    'demo.it.agent@example.test' => ['Kim', 'Lopez', 'IT Support'],
];
foreach ($people as $email => [$first, $last, $position]) {
    if (!($id = $idOf('SELECT id FROM users WHERE email = ?', $email))) continue;
    $set = ['first_name' => $first, 'last_name' => $last];
    if ($position && ($p = $idOf('SELECT p.id FROM positions p JOIN users u ON u.department_id = p.department_id WHERE p.title = ? AND u.id = ' . $id . ' LIMIT 1', $position))) $set['position_id'] = $p;
    $change('users', 'user', $id, $set);
}
// The HR Officer shared the CEO's name.
if ($id = $idOf('SELECT id FROM positions WHERE title = ? AND holder_name = "Paolo Reyes"', 'HR Officer')) $change('positions', 'position', $id, ['holder_name' => 'Paula Reyes']);

if ($id = $idOf('SELECT id FROM documents WHERE title = ?', 'Sample: Leave Policy')) $change('documents', 'document', $id, ['title' => 'Annual Leave Policy']);
if ($id = $idOf('SELECT id FROM documents WHERE title = ?', 'Sample: Leave Request Form')) $change('documents', 'document', $id, ['title' => 'Leave Request Form (old)', 'status' => 'archived']);
if ($id = $idOf('SELECT id FROM processes WHERE name = ?', 'Sample: Weekly team report')) $change('processes', 'process', $id, ['name' => 'Weekly team report']);

// Version notes and comments that give the game away.
$pdo->exec("UPDATE document_versions SET changelog = 'First version' WHERE changelog IN ('Sample','Mock data')");
$pdo->exec("UPDATE process_versions SET changelog = 'First version' WHERE changelog IN ('Sample','Mock data','Sample from Sir Bones (swimlane format)','Imported from the original Process Library')");
$pdo->exec("UPDATE comments SET body = 'Is section 3 still right? @Patrick Lim' WHERE body LIKE '%@Admin User%'");

// Nothing should look neglected: one document due soon, the rest later.
$pdo->exec("UPDATE documents SET review_due = CURDATE() + INTERVAL (90 + id * 5) DAY WHERE review_due IS NOT NULL AND review_due < CURDATE() + INTERVAL 45 DAY");
$pdo->exec("UPDATE documents SET review_due = CURDATE() + INTERVAL 12 DAY WHERE title = 'Data Privacy Policy'");
// A few recent updates for "New this week".
$recent = $pdo->prepare('UPDATE document_versions v JOIN documents d ON d.current_version_id = v.id SET v.uploaded_at = NOW() - INTERVAL ? DAY, v.decided_at = NOW() - INTERVAL ? DAY WHERE d.title = ?');
foreach (['Holiday Schedule 2027' => 1, 'Hybrid Work Arrangement Policy' => 2, 'IT Helpdesk Guide' => 4] as $title => $days) $recent->execute([$days, $days, $title]);

echo "showcase data ready\n";
