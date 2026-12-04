<?php
// Usage: php database/backfill_text.php   Reads the text of files uploaded before migration 012, for search. Safe to run again.
require __DIR__ . '/../backend/bootstrap.php';
require __DIR__ . '/../backend/services/doctext.php';

$rows = db()->query('SELECT id, file_path FROM document_versions WHERE content_text IS NULL')->fetchAll();
$set = db()->prepare('UPDATE document_versions SET content_text = ? WHERE id = ?');
$found = 0;
foreach ($rows as $r) {
    $text = doc_text(ROOT . '/' . $r['file_path']);
    $set->execute([$text, $r['id']]);
    if ($text !== '') $found++;
}
echo count($rows) . " versions read, text found in $found\n";
