<?php
// Process Library: processes per department. Each save creates a new immutable version holding the
// whole process (details + ordered steps) as JSON, so history, handoff views and the flowchart share one source.
require_once __DIR__ . '/../bootstrap.php';

const PROC_STATUS = ['draft', 'active', 'archived'];
const MAX_STEPS = 60;
const CADENCE = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly', 'as_needed' => 'As needed'];

function can_edit_process(array $user, int $deptId): bool {
    return is_admin($user) || (is_creator($user) && (int) $user['department_id'] === $deptId);
}

// Only an admin publishes directly. A manager's or officer's save that staff would see waits for an admin;
// a private or confidential process waits for the Superadmin (an admin's too).
function needs_approval(array $user, string $status, string $visibility = 'everyone'): bool {
    return !can_approve($user, $visibility) && $status === 'active';
}

function text(array $a, string $k, int $max = 2000): string {
    return mb_substr(trim((string) ($a[$k] ?? '')), 0, $max);
}

// Normalises the posted form into the snapshot stored in process_versions.
function build_snapshot(array $in): array {
    $steps = [];
    foreach (array_values($in['steps'] ?? []) as $s) {
        if (!is_array($s) || text($s, 'title') === '') continue;   // blank rows are ignored
        $decision = !empty($s['decision']);
        $steps[] = [
            'title' => text($s, 'title', 200),
            'detail' => text($s, 'detail'),
            'role' => text($s, 'role', 160),
            'person' => text($s, 'person', 160),
            'tools' => text($s, 'tools', 300),
            'output' => text($s, 'output', 300),
            'time' => text($s, 'time', 80),
            'decision' => $decision,
            // For decisions: step number to jump to when the answer is "No" (blank = process ends).
            'no_goto' => $decision ? (int) ($s['no_goto'] ?? 0) : 0,
            // Swimlane chart (Sir Bones' format): chart part heading, colour tag, stop box, where the main/"Yes" path goes, branch labels.
            'section' => text($s, 'section', 120),
            'mark' => in_array($s['mark'] ?? '', ['new', 'highlight'], true) ? $s['mark'] : '',
            'end' => !empty($s['end']),
            'goto' => (int) ($s['goto'] ?? 0),
            'yes_label' => $decision ? text($s, 'yes_label', 40) : '',
            'no_label' => $decision ? text($s, 'no_label', 40) : '',
        ];
    }
    if (!$steps) throw new UserError('Add at least one step.');
    if (count($steps) > MAX_STEPS) throw new UserError('A process can have at most ' . MAX_STEPS . ' steps.');
    foreach ($steps as $i => $s) {
        if ($s['no_goto'] < 0 || $s['no_goto'] > count($steps) || $s['no_goto'] === $i + 1) {
            throw new UserError('Step ' . ($i + 1) . ': "No" must go to another existing step number (or blank to end).');
        }
        if ($s['goto'] < 0 || $s['goto'] > count($steps) || $s['goto'] === $i + 1) {
            throw new UserError('Step ' . ($i + 1) . ': "Then go to" must be another existing step number (or blank for the next step).');
        }
    }
    return [
        'trigger' => text($in, 'trigger', 500),
        'duration' => text($in, 'duration', 80),
        'frequency' => text($in, 'frequency', 80),
        'notes' => text($in, 'notes'),
        // The detailed template fields executives read first.
        'inputs' => text($in, 'inputs'),
        'kpi' => text($in, 'kpi'),
        'exceptions' => text($in, 'exceptions'),
        'escalation' => text($in, 'escalation'),
        // Policies / forms this process relies on (document ids). Shown as links; missing or archived ones are skipped on display.
        'docs' => array_slice(array_values(array_unique(array_filter(array_map('intval', (array) ($in['docs'] ?? []))))), 0, 30),
        'steps' => $steps,
    ];
}

// Creates ($id null) or updates a process, always adding a new version. Returns the process id.
function save_process(array $user, ?int $id, int $deptId, array $in): int {
    $name = text($in, 'name', 255);
    $purpose = text($in, 'purpose', 4000);
    $status = $in['status'] ?? 'active';
    $changelog = text($in, 'changelog');
    if ($name === '' || $purpose === '') throw new UserError('Name and purpose are required.');
    if (!in_array($status, PROC_STATUS, true)) throw new UserError('Pick a status.');
    $cadence = ($in['cadence'] ?? '') === '' ? 'as_needed' : (string) $in['cadence'];
    if (!isset(CADENCE[$cadence])) throw new UserError('Pick how often it happens.');
    $kind = ($in['kind'] ?? 'process') === 'template' ? 'template' : 'process';
    $snap = build_snapshot($in);
    // The name, purpose etc. travel with the version, so a waiting version can be applied later exactly as it was sent.
    $meta = ['name' => $name, 'purpose' => $purpose, 'owner_position' => text($in, 'owner_position', 160), 'status' => $status, 'cadence' => $cadence, 'kind' => $kind];
    $snap['meta'] = $meta;
    $isNew = $id === null;
    $wantVis = (string) ($in['visibility'] ?? 'everyone');
    if (!isset(VISIBILITY[$wantVis])) throw new UserError('Pick who can see it.');

    $pdo = db();
    $before = null;
    if ($id !== null) {
        $s = $pdo->prepare('SELECT p.name, p.purpose, p.owner_position, p.status, p.visibility, p.cadence, p.kind, v.version_no, v.snapshot
                            FROM processes p LEFT JOIN process_versions v ON v.id = p.current_version_id WHERE p.id = ?');
        $s->execute([$id]);
        if (!($before = $s->fetch())) throw new UserError('Process not found.');
        // Only the Superadmin changes who can see an existing process; others ask the Superadmin.
        if ($user['role'] !== 'superadmin' || !isset($in['visibility'])) $wantVis = $before['visibility'];
        $before['snapshot'] = json_decode($before['snapshot'] ?? 'null', true);
        if ($changelog === '') throw new UserError('Describe what changed in this version.');
        $w = $pdo->prepare("SELECT id FROM process_versions WHERE process_id = ? AND approval = 'pending'");
        $w->execute([$id]);
        if ($w->fetch()) throw new UserError('A change to this process is already waiting for approval. Ask an admin to approve or reject it first.');
    } elseif ($changelog === '') {
        $changelog = 'Initial version';
    }

    $pending = needs_approval($user, $status, $wantVis);

    $pdo->beginTransaction();
    try {
        if ($id === null) {
            $pdo->prepare('INSERT INTO processes (department_id, name, purpose, owner_position, status, visibility, created_by, cadence, kind) VALUES (?,?,?,?,?,?,?,?,?)')
                ->execute([$deptId, $name, $purpose, $meta['owner_position'], $pending ? 'draft' : $status, $wantVis, $user['id'], $cadence, $kind]);   // waiting for approval = still a draft
            $id = (int) $pdo->lastInsertId();
            $no = 1;
        } else {
            if (!$pending) apply_process_meta($id, $meta);
            if ($wantVis !== $before['visibility']) $pdo->prepare('UPDATE processes SET visibility = ? WHERE id = ?')->execute([$wantVis, $id]);   // a waiting change leaves the live process exactly as staff see it now
            $no = (int) $pdo->query("SELECT COALESCE(MAX(version_no),0)+1 FROM process_versions WHERE process_id = $id")->fetchColumn();
        }
        $pdo->prepare('INSERT INTO process_versions (process_id, version_no, snapshot, changelog, created_by, approval) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $no, json_encode($snap, JSON_UNESCAPED_UNICODE), $changelog, $user['id'], $pending ? 'pending' : 'approved']);
        if (!$pending || $isNew) $pdo->prepare('UPDATE processes SET current_version_id = ? WHERE id = ?')->execute([$pdo->lastInsertId(), $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    audit((int) $user['id'], $before ? 'new_version' : 'create', 'process', $id, $before,
        ['name' => $name, 'status' => $status, 'visibility' => $wantVis, 'cadence' => $cadence, 'kind' => $kind, 'version_no' => $no, 'changelog' => $changelog, 'approval' => $pending ? 'pending' : 'approved', 'snapshot' => $snap]);
    if ($pending) {
        notify_admins("Waiting for your approval: $name", "{$user['first_name']} {$user['last_name']} saved version $no of the process \"$name\".\nWhat changed: $changelog\n\n" . app_url('approvals'), $wantVis);
    }
    return $id;
}

function apply_process_meta(int $id, array $m): void {
    db()->prepare('UPDATE processes SET name=?, purpose=?, owner_position=?, status=?, cadence=?, kind=? WHERE id=?')
        ->execute([$m['name'], $m['purpose'], $m['owner_position'], $m['status'], $m['cadence'], $m['kind'], $id]);
}

// Admin decision on a waiting version. Approving applies it: it becomes the version staff see.
function decide_process_version(array $user, int $vid, bool $approve, string $note): void {
    $pdo = db();
    $s = $pdo->prepare("SELECT v.process_id, v.version_no, v.snapshot, p.name, p.visibility, u.email FROM process_versions v JOIN processes p ON p.id = v.process_id JOIN users u ON u.id = v.created_by
                        WHERE v.id = ? AND v.approval = 'pending'");
    $s->execute([$vid]);
    if (!($v = $s->fetch())) throw new UserError('That item is no longer waiting for approval.');
    if (!can_approve($user, $v['visibility'])) throw new UserError('Only the Superadmin approves private and confidential items.');
    $note = mb_substr(trim($note), 0, 500);
    if (!$approve && $note === '') throw new UserError('Say why it is rejected, so the person can fix it.');

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE process_versions SET approval = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')
        ->execute([$approve ? 'approved' : 'rejected', $user['id'], $note, $vid]);
    if ($approve) {
        apply_process_meta((int) $v['process_id'], json_decode($v['snapshot'], true)['meta']);
        $pdo->prepare('UPDATE processes SET current_version_id = ? WHERE id = ?')->execute([$vid, $v['process_id']]);
    }
    $pdo->commit();
    $word = $approve ? 'approved' : 'rejected';
    audit((int) $user['id'], $word, 'process', (int) $v['process_id'], null, ['version_no' => (int) $v['version_no'], 'note' => $note]);
    notify($v['email'], "Your change was $word: {$v['name']}", "Version {$v['version_no']} of \"{$v['name']}\" was $word." . ($note !== '' ? "\nNote: $note" : '') . "\n\n" . app_url('process?id=' . $v['process_id']));
}

// Active documents for a list of ids (silently drops archived/deleted ones and those this person may not see).
// The other direction: published processes whose current version links this document (only those this person may see).
function processes_using_document(array $user, int $docId): array {
    $s = db()->prepare("SELECT p.id, p.name, d.name AS dept FROM processes p JOIN process_versions v ON v.id = p.current_version_id
        JOIN departments d ON d.id = p.department_id
        WHERE p.status = 'active' AND p.kind = 'process' AND " . secret_sql($user, 'p', 'created_by') . "
          AND JSON_CONTAINS(JSON_EXTRACT(v.snapshot, '$.docs'), ?) ORDER BY d.sort, p.name");
    $s->execute([(string) $docId]);
    return $s->fetchAll();
}

function related_documents(array $user, array $ids): array {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $s = db()->prepare("SELECT d.id, d.type, d.title FROM documents d WHERE d.status = 'active' AND " . secret_sql($user, 'd', 'owner_id') . " AND d.id IN ($in) ORDER BY d.type, d.title");
    $s->execute($ids);
    return $s->fetchAll();
}

// "Remove" = archive (hidden from staff, kept with all versions, can be restored). Nothing is ever hard-deleted.
function set_process_status(array $user, int $id, string $status): void {
    if (!in_array($status, ['active', 'archived'], true)) throw new UserError('Invalid status.');
    $s = db()->prepare('SELECT status, visibility FROM processes WHERE id = ?');
    $s->execute([$id]);
    if (!($row = $s->fetch())) throw new UserError('Process not found.');
    $old = $row['status'];
    if (needs_approval($user, $status, $row['visibility'])) $status = 'draft';   // a process owner restores to a draft; saving it as active sends it for approval
    db()->prepare('UPDATE processes SET status = ? WHERE id = ?')->execute([$status, $id]);
    audit((int) $user['id'], $status === 'archived' ? 'archive' : 'restore', 'process', $id, ['status' => $old], ['status' => $status]);
}

function mark_reviewed(array $user, int $id): void {
    db()->prepare('UPDATE processes SET last_reviewed_at = CURDATE() WHERE id = ?')->execute([$id]);
    audit((int) $user['id'], 'reviewed', 'process', $id, null, ['date' => date('Y-m-d')]);
}

function add_position(array $user, int $deptId, array $in): void {
    $title = text($in, 'title', 160);
    if ($title === '') throw new UserError('Position title is required.');
    $parent = ($in['reports_to_id'] ?? '') === '' ? null : (int) $in['reports_to_id'];
    db()->prepare('INSERT INTO positions (department_id, title, holder_name, reports_to_id) VALUES (?,?,?,?)')
        ->execute([$deptId, $title, text($in, 'holder_name', 160), $parent]);
    audit((int) $user['id'], 'create', 'position', (int) db()->lastInsertId(), null, ['title' => $title, 'department_id' => $deptId]);
}

// New department (admins only), added at the end of the list. Returns its slug for the address bar.
function add_department(array $user, string $name): string {
    if (!is_admin($user)) throw new UserError('Only an admin can add a department.');
    [$name, $slug] = department_name($name, 0);
    db()->prepare('INSERT INTO departments (name, slug, sort) SELECT ?, ?, COALESCE(MAX(sort), 0) + 1 FROM departments')->execute([$name, $slug]);
    audit((int) $user['id'], 'create', 'department', (int) db()->lastInsertId(), null, ['name' => $name]);
    return $slug;
}

// Renames a department (admins only). The address (slug) follows the new name; everything in it stays linked by id.
function rename_department(array $user, int $deptId, string $name): string {
    if (!is_admin($user)) throw new UserError('Only an admin can rename a department.');
    $s = db()->prepare('SELECT id, name, slug FROM departments WHERE id = ?');
    $s->execute([$deptId]);
    if (!($dept = $s->fetch())) throw new UserError('Department not found.');
    [$name, $slug] = department_name($name, $deptId);
    if ($name === $dept['name']) return $dept['slug'];
    db()->prepare('UPDATE departments SET name = ?, slug = ? WHERE id = ?')->execute([$name, $slug, $deptId]);
    audit((int) $user['id'], 'update', 'department', $deptId, ['name' => $dept['name']], ['name' => $name]);
    return $slug;
}

// Checks a department name and makes its slug. $exceptId = the department being renamed (0 when adding).
function department_name(string $name, int $exceptId): array {
    $name = trim(preg_replace('/\s+/', ' ', $name));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) throw new UserError('Give the department a name (2 to 120 characters).');
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    if ($slug === '') throw new UserError('Use letters or numbers in the department name.');
    $dup = db()->prepare('SELECT COUNT(*) FROM departments WHERE (name = ? OR slug = ?) AND id <> ?');
    $dup->execute([$name, $slug, $exceptId]);
    if ($dup->fetchColumn()) throw new UserError('A department with that name already exists.');
    return [$name, $slug];
}

// Deletes an empty department (admins only). Processes and documents are never deleted, and people would lose their
// department, so anything still in it blocks the delete and is named in the message. The old row goes to audit_log first.
function delete_department(array $user, int $deptId): void {
    if (!is_admin($user)) throw new UserError('Only an admin can delete a department.');
    $s = db()->prepare('SELECT * FROM departments WHERE id = ?');
    $s->execute([$deptId]);
    if (!($dept = $s->fetch())) throw new UserError('Department not found.');
    $left = [];
    foreach (['processes' => 'processes', 'documents' => 'documents', 'users' => 'people', 'positions' => 'positions',
              'onboarding_items' => 'checklist items', 'glossary' => 'glossary terms'] as $table => $words) {
        $n = (int) db()->query("SELECT COUNT(*) FROM $table WHERE department_id = $deptId")->fetchColumn();
        if ($n) $left[] = "$n $words";
    }
    if ($left) throw new UserError('This department still has ' . implode(', ', $left) . '. Move them to another department (or remove them) first.');
    audit((int) $user['id'], 'delete', 'department', $deptId, $dept, null);
    db()->prepare('DELETE FROM departments WHERE id = ?')->execute([$deptId]);
}

function remove_position(array $user, int $deptId, int $id): void {
    $s = db()->prepare('SELECT * FROM positions WHERE id = ? AND department_id = ?');
    $s->execute([$id, $deptId]);
    if (!($p = $s->fetch())) throw new UserError('Position not found.');
    $used = db()->prepare('SELECT COUNT(*) FROM onboarding_items WHERE position_id = ?');
    $used->execute([$id]);
    if ($used->fetchColumn()) throw new UserError('Onboarding checklist items still use this position. Delete or change them first.');
    db()->prepare('UPDATE positions SET reports_to_id = NULL WHERE reports_to_id = ?')->execute([$id]);
    db()->prepare('DELETE FROM positions WHERE id = ?')->execute([$id]);
    audit((int) $user['id'], 'delete', 'position', $id, $p, null);
}

function add_change_request(array $user, int $processId, array $in): void {
    $t = text($in, 'title', 255);
    $d = text($in, 'details');
    if ($t === '' || $d === '') throw new UserError('Give the request a title and details.');
    db()->prepare('INSERT INTO change_requests (process_id, requested_by, title, details) VALUES (?,?,?,?)')
        ->execute([$processId, $user['id'], $t, $d]);
    audit((int) $user['id'], 'create', 'change_request', (int) db()->lastInsertId(), null, ['process_id' => $processId, 'title' => $t]);

    // Tell the department's process owners (managers and officers; admins see requests on the page).
    $p = db()->prepare('SELECT name, department_id FROM processes WHERE id = ?');
    $p->execute([$processId]);
    $p = $p->fetch();
    $o = db()->prepare("SELECT email FROM users WHERE role IN ('manager','officer') AND department_id = ? AND active = 1 AND id <> ?");
    $o->execute([$p['department_id'], $user['id']]);
    foreach ($o->fetchAll(PDO::FETCH_COLUMN) as $email) {
        notify($email, "Change request: {$p['name']}", "{$user['first_name']} {$user['last_name']} suggests a change to \"{$p['name']}\":\n\n$t\n$d\n\n" . app_url("process?id=$processId"));
    }
}

// Admin answers a staff suggestion. A reply is optional, but needed to reject. The person who asked is emailed the answer;
// when approved, the department's process owners are asked to update the process. The request must belong to this process.
function resolve_change_request(array $user, int $processId, int $id, string $status, string $reply = ''): void {
    if (!in_array($status, ['approved', 'rejected', 'done'], true)) throw new UserError('Invalid status.');
    $reply = mb_substr(trim($reply), 0, 500);
    if ($status === 'rejected' && $reply === '') throw new UserError('Say why the suggestion is not taken, so the person understands.');
    $r = db()->prepare('SELECT c.title, c.status, c.reply, c.requested_by, u.email, u.active, p.name, p.department_id FROM change_requests c JOIN users u ON u.id = c.requested_by JOIN processes p ON p.id = c.process_id WHERE c.id = ? AND c.process_id = ?');
    $r->execute([$id, $processId]);
    if (!($r = $r->fetch())) throw new UserError('Request not found.');
    $keep = $reply !== '' ? $reply : $r['reply'];   // "Mark done" without a new note keeps the earlier reply
    db()->prepare('UPDATE change_requests SET status = ?, reply = ?, reviewed_by = ?, resolved_at = NOW() WHERE id = ?')->execute([$status, $keep, $user['id'], $id]);
    audit((int) $user['id'], "request_$status", 'change_request', $id, ['status' => $r['status'], 'reply' => $r['reply']], ['status' => $status, 'reply' => $keep]);

    $link = app_url("process?id=$processId#requests");
    $note = $reply !== '' ? "\n\nReply: $reply" : '';
    $words = ['approved' => 'approved: the process will be updated', 'rejected' => 'not taken', 'done' => 'done: the process is updated'][$status];
    if ($r['active']) notify($r['email'], "Your change request was $status", "Your request \"{$r['title']}\" for \"{$r['name']}\" is $words.$note\n\n$link");
    if ($status === 'approved') {   // someone has to make the change
        $o = db()->prepare("SELECT email FROM users WHERE role IN ('manager','officer') AND department_id = ? AND active = 1");
        $o->execute([$r['department_id']]);
        foreach ($o->fetchAll(PDO::FETCH_COLUMN) as $email) {
            notify($email, "Please update: {$r['name']}", "An admin approved the suggestion \"{$r['title']}\" for \"{$r['name']}\". Please update the process; an admin then marks the suggestion done.$note\n\n$link");
        }
    }
}

// Plain-language list of what differs between two process snapshots, e.g. "+ Added step: Send offer".
// shortcut: steps are matched by title, so two steps with the same title are compared as one.
function diff_snapshots(array $old, array $new): array {
    $out = [];
    foreach (['trigger' => 'Starts when', 'frequency' => 'How often', 'duration' => 'How long', 'notes' => 'Tips for new hires', 'inputs' => 'What is needed to start', 'kpi' => 'How success is measured', 'exceptions' => 'What can go wrong', 'escalation' => 'Who to ask when stuck'] as $k => $label) {
        if (($old[$k] ?? '') !== ($new[$k] ?? '')) $out[] = "~ $label changed";
    }
    $a = array_map('intval', $old['docs'] ?? []); $b = array_map('intval', $new['docs'] ?? []);
    sort($a); sort($b);
    if ($a !== $b) $out[] = '~ Related documents changed';

    $o = array_column($old['steps'], null, 'title');
    $n = array_column($new['steps'], null, 'title');
    foreach ($n as $t => $s) if (!isset($o[$t])) $out[] = "+ Added step: $t";
    foreach ($o as $t => $s) if (!isset($n[$t])) $out[] = "- Removed step: $t";
    $labels = ['detail' => 'what they do', 'role' => 'who', 'person' => 'person', 'tools' => 'tools', 'output' => 'output', 'time' => 'time', 'decision' => 'decision', 'no_goto' => '"No" target', 'section' => 'chart part', 'mark' => 'colour', 'end' => 'stop', 'goto' => '"then go to"', 'yes_label' => '"Yes" label', 'no_label' => '"No" label'];
    foreach ($n as $t => $s) {
        if (!isset($o[$t])) continue;
        $v = fn($x) => in_array($x, [null, '', 0, '0', false], true) ? '' : (string) $x;   // older versions left empty fields out
        $f = array_keys(array_filter($labels, fn($k) => $v($o[$t][$k] ?? null) !== $v($s[$k] ?? null), ARRAY_FILTER_USE_KEY));
        if ($f) $out[] = "~ Step \"$t\": " . implode(', ', array_map(fn($k) => $labels[$k], $f)) . ' changed';
    }
    if (array_keys(array_intersect_key($o, $n)) !== array_keys(array_intersect_key($n, $o))) $out[] = '~ Step order changed';
    return $out;
}
