<?php
// Comments on published documents and processes, with @mentions (Sir Bones, 19 + 23 Nov 2026).
// A thread (first comment + replies) is seen by: its writers, people who can edit the item (owner side and admins)
// and anyone @mentioned in it. Writers edit their own (shown "edited"); only an admin removes one (kept, marked removed).
// Every comment, edit and removal is written to audit_log. Email for comments and mentions comes later.
require_once __DIR__ . '/../bootstrap.php';

const COMMENT_MAX = 2000;

// Active people who may see the item: the only ones who can be mentioned.
function item_people(array $item, string $creator): array {
    $all = db()->query('SELECT id, first_name, last_name, role, department_id FROM users WHERE active = 1 ORDER BY first_name, last_name')->fetchAll();
    return array_values(array_filter($all, fn($u) => can_see($u, $item, $creator)));
}

// "@First Last" anywhere in the text.
function find_mentions(string $body, array $people, int $me): array {
    $ids = [];
    foreach ($people as $p) if ((int) $p['id'] !== $me && mb_stripos($body, '@' . $p['first_name'] . ' ' . $p['last_name']) !== false) $ids[] = (int) $p['id'];
    return $ids;
}

// Threads this person may read: [first comment id => [comments...]].
function load_threads(array $user, string $entity, int $id, bool $canEdit): array {
    $s = db()->prepare('SELECT c.*, CONCAT(u.first_name, " ", u.last_name) AS who FROM comments c JOIN users u ON u.id = c.user_id WHERE c.entity = ? AND c.entity_id = ? ORDER BY c.id');
    $s->execute([$entity, $id]);
    $m = db()->prepare('SELECT m.comment_id FROM comment_mentions m JOIN comments c ON c.id = m.comment_id WHERE c.entity = ? AND c.entity_id = ? AND m.user_id = ?');
    $m->execute([$entity, $id, $user['id']]);
    $mentioned = array_flip($m->fetchAll(PDO::FETCH_COLUMN));
    $threads = [];
    foreach ($s->fetchAll() as $c) $threads[$c['parent_id'] ?? $c['id']][] = $c;
    return array_filter($threads, function (array $t) use ($user, $canEdit, $mentioned) {
        if ($canEdit) return true;
        foreach ($t as $c) if ((int) $c['user_id'] === (int) $user['id'] || isset($mentioned[$c['id']])) return true;
        return false;
    });
}

function comment_body(array $in): string {
    $b = trim((string) ($in['body'] ?? ''));
    if ($b === '') throw new UserError('Write something first.');
    if (mb_strlen($b) > COMMENT_MAX) throw new UserError('Keep a comment under ' . COMMENT_MAX . ' characters.');
    return $b;
}

function save_mentions(int $cid, array $ids): void {
    $i = db()->prepare('INSERT IGNORE INTO comment_mentions (comment_id, user_id) VALUES (?,?)');
    foreach ($ids as $u) $i->execute([$cid, $u]);
}

// New comment, or a reply when parent_id is given. $item = the document/process row; only published items take comments.
function add_comment(array $user, string $entity, array $item, string $creator, bool $canEdit, array $in): void {
    if ($item['status'] !== 'active') throw new UserError('Comments open once it is published.');
    $body = comment_body($in);
    $parent = (int) ($in['parent_id'] ?? 0) ?: null;
    if ($parent !== null && !isset(load_threads($user, $entity, (int) $item['id'], $canEdit)[$parent])) throw new UserError('That conversation is not open to you.');
    $pdo = db();
    $pdo->prepare('INSERT INTO comments (entity, entity_id, parent_id, user_id, body) VALUES (?,?,?,?,?)')->execute([$entity, $item['id'], $parent, $user['id'], $body]);
    $cid = (int) $pdo->lastInsertId();
    $ids = find_mentions($body, item_people($item, $creator), (int) $user['id']);
    save_mentions($cid, $ids);
    audit((int) $user['id'], 'comment', $entity, (int) $item['id'], null, ['comment_id' => $cid, 'reply_to' => $parent, 'body' => $body, 'mentions' => $ids]);
}

// Only the writer edits, and only while it is not removed. Old text is kept in the audit before/after.
function edit_comment(array $user, string $entity, array $item, string $creator, array $in): void {
    $body = comment_body($in);
    $s = db()->prepare('SELECT id, body FROM comments WHERE id = ? AND entity = ? AND entity_id = ? AND user_id = ? AND deleted_at IS NULL');
    $s->execute([(int) ($in['comment_id'] ?? 0), $entity, $item['id'], $user['id']]);
    if (!($c = $s->fetch())) throw new UserError('You can only edit your own comments.');
    db()->prepare('UPDATE comments SET body = ?, edited_at = NOW() WHERE id = ?')->execute([$body, $c['id']]);
    $ids = find_mentions($body, item_people($item, $creator), (int) $user['id']);
    save_mentions((int) $c['id'], $ids);   // a mention stays once made; new ones are added
    audit((int) $user['id'], 'comment_edit', $entity, (int) $item['id'], ['comment_id' => (int) $c['id'], 'body' => $c['body']], ['comment_id' => (int) $c['id'], 'body' => $body, 'mentions' => $ids]);
}

// Admin only. The comment is hidden as "removed"; the text stays in the database and the audit.
function remove_comment(array $user, string $entity, array $item, array $in): void {
    if (!is_admin($user)) throw new UserError('Only an admin can remove a comment.');
    $s = db()->prepare('SELECT id, body FROM comments WHERE id = ? AND entity = ? AND entity_id = ? AND deleted_at IS NULL');
    $s->execute([(int) ($in['comment_id'] ?? 0), $entity, $item['id']]);
    if (!($c = $s->fetch())) throw new UserError('That comment is already removed.');
    db()->prepare('UPDATE comments SET deleted_at = NOW(), deleted_by = ? WHERE id = ?')->execute([$user['id'], $c['id']]);
    audit((int) $user['id'], 'comment_remove', $entity, (int) $item['id'], ['comment_id' => (int) $c['id'], 'body' => $c['body']], ['comment_id' => (int) $c['id'], 'removed' => true]);
}

// One entry point for the document and process pages. Returns the message to flash.
function handle_comment_post(array $user, string $entity, array $item, string $creator, bool $canEdit, string $act): string {
    match ($act) {
        'comment' => add_comment($user, $entity, $item, $creator, $canEdit, $_POST),
        'comment_edit' => edit_comment($user, $entity, $item, $creator, $_POST),
        'comment_remove' => remove_comment($user, $entity, $item, $_POST),
    };
    return ['comment' => 'Comment posted.', 'comment_edit' => 'Comment updated.', 'comment_remove' => 'Comment removed.'][$act];
}
