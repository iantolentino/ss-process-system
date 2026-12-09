<?php
// LOCAL ONLY: points the demo document versions of one database at the files made by make_demo_files.py.
// Usage: php database/demo_files/apply_demo_files.php <database name> [<uploads root, default files/uploads>]
// For each version in out/manifest.json: copies the file to <uploads>/<document id>/<random>.<ext>, updates
// file_path, original_name, sha256, size_bytes and content_text (read with the site's own reader, so search works).
// Only file columns change: version ids, approvals and read receipts stay. Old files are left on disk.
require __DIR__ . '/../../backend/bootstrap.php';
require __DIR__ . '/../../backend/services/doctext.php';

if (env('APP_ENV') !== 'local') exit("refusing: APP_ENV is not local\n");
$dbName = $argv[1] ?? exit("usage: php apply_demo_files.php <database> [uploads root]\n");
if (!preg_match('/^\w+$/', $dbName)) exit("bad database name\n");
$root = rtrim($argv[2] ?? ROOT . '/files/uploads', '/\\');
$out = __DIR__ . '/out';
$manifest = json_decode((string) file_get_contents("$out/manifest.json"), true) ?: exit("run make_demo_files.py first\n");

$pdo = new PDO('mysql:host=' . env('DB_HOST', '127.0.0.1') . ";dbname=$dbName;charset=utf8mb4", env('DB_USER'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$find = $pdo->prepare('SELECT document_id FROM document_versions WHERE id = ?');
$upd = $pdo->prepare('UPDATE document_versions SET file_path = ?, original_name = ?, sha256 = ?, size_bytes = ?, content_text = ? WHERE id = ?');
$n = 0;
foreach ($manifest as $vid => $m) {
    $find->execute([$vid]);
    if (!($doc = $find->fetchColumn())) { echo "skip version $vid (not in $dbName)\n"; continue; }
    @mkdir("$root/$doc", 0775, true);
    $name = bin2hex(random_bytes(8)) . '.' . pathinfo($m['file'], PATHINFO_EXTENSION);
    copy("$out/{$m['file']}", "$root/$doc/$name") ?: exit("copy failed for version $vid\n");
    $abs = "$root/$doc/$name";
    $upd->execute(["files/uploads/$doc/$name", $m['name'], hash_file('sha256', $abs), filesize($abs), doc_text($abs), $vid]);
    $n++;
}
echo "$dbName: $n versions now point at the new files in $root\n";
