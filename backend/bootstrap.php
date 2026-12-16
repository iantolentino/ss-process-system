<?php
// Shared by every entry point: env, DB handle, log files, audit trail.
define('ROOT', dirname(__DIR__));

function env(string $key, string $default = ''): string {
    static $vars = null;
    if ($vars === null) {
        $vars = is_file(ROOT . '/.env') ? parse_ini_file(ROOT . '/.env') : [];
    }
    return (string) ($vars[$key] ?? getenv($key) ?: $default);
}

// One clock for PHP and MySQL, whatever the server is set to (XAMPP defaults to Berlin, MySQL to the computer).
date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Manila'));

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO(
        'mysql:host=' . env('DB_HOST', 'localhost') . ';dbname=' . env('DB_NAME') . ';charset=utf8mb4',
        env('DB_USER'), env('DB_PASS'),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    $pdo->exec("SET time_zone = '" . date('P') . "'");   // e.g. +08:00; offsets need no time zone tables
    return $pdo;
}

// One file per channel per day (logs/app-2026-11-09.log) = rotation for free. Never pass secrets in $ctx.
function log_line(string $channel, string $level, string $msg, array $ctx = []): void {
    $line = date('c') . " [$level] $msg" . ($ctx ? ' ' . json_encode($ctx, JSON_UNESCAPED_SLASHES) : '') . "\n";
    @file_put_contents(ROOT . "/logs/$channel-" . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
}

// Append-only history: who did what to which record, with before/after. Also mirrored to the audit log file.
function audit(?int $userId, string $action, string $entity, ?int $entityId, $before = null, $after = null): void {
    db()->prepare('INSERT INTO audit_log (user_id, action, entity, entity_id, before_json, after_json, ip)
                   VALUES (?,?,?,?,?,?,?)')
        ->execute([$userId, $action, $entity, $entityId,
            $before === null ? null : json_encode($before), $after === null ? null : json_encode($after),
            $_SERVER['REMOTE_ADDR'] ?? 'cli']);
    log_line('audit', 'INFO', "$action $entity#$entityId", ['user' => $userId]);
}

// Changes whenever someone adds or edits something (every change is in audit_log); open pages compare it to refresh themselves.
function content_stamp(): int {
    return (int) db()->query("SELECT id FROM audit_log WHERE action NOT IN ('login','logout','view','download','export','acknowledged','reset_requested','password_reset','password_changed','settings_changed') ORDER BY id DESC LIMIT 1")->fetchColumn();
}

// Email settings: a value saved on the Settings page (app_settings, migration 013) wins over .env.
// SMTP_PASS is stored encrypted (seal/unseal with APP_KEY). Missing table (before migration 013) = .env only.
function mail_setting(string $key, string $default = ''): string {
    static $saved = null;
    if ($saved === null) {
        try { $saved = db()->query('SELECT name, value FROM app_settings')->fetchAll(PDO::FETCH_KEY_PAIR); }
        catch (PDOException $e) { $saved = []; }
    }
    $v = (string) ($saved[$key] ?? '');
    if ($v !== '' && $key === 'SMTP_PASS') {
        try { $v = unseal($v); } catch (Throwable $e) { log_line('error', 'WARN', 'cannot read the saved SMTP password (APP_KEY changed?)'); $v = ''; }
    }
    return $v !== '' ? $v : env($key, $default);
}

// AES-256-GCM with APP_KEY (base64 of 32 random bytes, only in .env). Output: base64(iv . tag . ciphertext).
function app_key_bytes(): string {
    $k = base64_decode(env('APP_KEY'), true);
    if ($k === false || strlen($k) !== 32) throw new UserError('APP_KEY in .env is missing or not 32 bytes, so the password cannot be stored safely. See .env.example.');
    return $k;
}
function seal(string $plain): string {
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', app_key_bytes(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}
function unseal(string $sealed): string {
    $raw = base64_decode($sealed, true);
    $plain = $raw === false || strlen($raw) < 29 ? false : openssl_decrypt(substr($raw, 28), 'aes-256-gcm', app_key_bytes(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException('cannot decrypt');
    return $plain;
}

// Absolute link for emails and cron (no request there). APP_URL in .env, e.g. https://example.com/process
function app_url(string $path = ''): string {
    return rtrim(env('APP_URL'), '/') . '/' . ltrim($path, '/');
}

// Sends a plain-text email. Local dev has no mail server, so it goes to the app log instead.
// With SMTP_HOST set in .env it goes through that SMTP account, otherwise PHP mail().
// shortcut: no queue or retry; a failure is logged, never shown to the user.
function notify(string $to, string $subject, string $body): bool {
    $to = preg_replace('/[\r\n]+/', '', $to);          // no header injection through names in subjects
    $subject = preg_replace('/[\r\n]+/', ' ', $subject);
    if (env('APP_ENV') === 'local') { log_line('app', 'DEV', "mail to $to: $subject", ['body' => $body]); return true; }
    $from = mail_setting('MAIL_FROM');
    $ok = mail_setting('SMTP_HOST') !== '' ? smtp_send($to, $subject, $body) : @mail($to, $subject, $body, $from ? "From: $from" : '');
    if (!$ok) log_line('error', 'WARN', "mail to $to failed: $subject");
    return $ok;
}

// Roles (see ROLES in authentication/auth.php). Admin and Superadmin pass every admin check;
// only the Superadmin sees every private and confidential item (see secret_sql()).
function is_admin(array $user): bool {
    return in_array($user['role'], ['admin', 'superadmin'], true);
}

// Who can see a document or process (Sir Bones, 19 Nov 2026). Creator = documents.owner_id / processes.created_by.
const VISIBILITY = ['everyone' => 'Everyone', 'private' => 'Private: own department only', 'confidential' => 'Confidential: creator and Superadmin only'];
// Words people see for stored statuses (the database keeps the short values).
const STATUS_WORDS = ['draft' => 'Draft', 'active' => 'Published', 'archived' => 'Archived'];
const REQUEST_WORDS = ['open' => 'Open', 'approved' => 'Approved: to be updated', 'rejected' => 'Not taken', 'done' => 'Done'];

// SQL condition for table alias $a. Only integers from the signed-in user are put into the SQL.
function secret_sql(array $user, string $a, string $creator): string {
    if ($user['role'] === 'superadmin') return '1=1';
    $me = (int) $user['id'];
    $private = is_admin($user) ? '1=1' : "($a.department_id = " . (int) ($user['department_id'] ?? 0) . " OR $a.$creator = $me)";
    return "($a.visibility = 'everyone' OR ($a.visibility = 'private' AND $private) OR ($a.visibility = 'confidential' AND $a.$creator = $me))";
}

// Same rule for one row already loaded.
function can_see(array $user, array $row, string $creator): bool {
    $mine = (int) ($row[$creator] ?? 0) === (int) $user['id'];
    return match ($row['visibility'] ?? 'everyone') {
        'everyone' => true,
        'private' => is_admin($user) || $mine || (int) ($row['department_id'] ?? 0) === (int) ($user['department_id'] ?? -1),
        default => $user['role'] === 'superadmin' || $mine,
    };
}

// Who approves a waiting version: the Superadmin for private and confidential items, any admin otherwise.
function can_approve(array $user, string $visibility): bool {
    return $user['role'] === 'superadmin' || (is_admin($user) && $visibility === 'everyone');
}

// Managers and Officers create their own documents and processes; publishing waits for an admin.
function is_creator(array $user): bool {
    return in_array($user['role'], ['manager', 'officer'], true);
}

// Same message to every active admin and superadmin (approvals waiting, etc.).
// Private and confidential items go to the Superadmin only (they approve those).
function notify_admins(string $subject, string $body, string $visibility = 'everyone'): void {
    foreach (db()->query("SELECT email FROM users WHERE role IN (" . ($visibility === 'everyone' ? "'admin','superadmin'" : "'superadmin'") . ") AND active = 1")->fetchAll(PDO::FETCH_COLUMN) as $email) notify($email, $subject, $body);
}

// Minimal SMTP client: SMTP_SECURE=tls (STARTTLS, port 587, default) | ssl (port 465) | none; AUTH LOGIN when SMTP_USER is set.
function smtp_send(string $to, string $subject, string $body): bool {
    $host = mail_setting('SMTP_HOST'); $port = (int) mail_setting('SMTP_PORT', '587'); $secure = mail_setting('SMTP_SECURE', 'tls');
    $from = mail_setting('MAIL_FROM') ?: mail_setting('SMTP_USER');
    $addr = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from;
    $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . "$host:$port", $errno, $err, 15);
    if (!$fp) { log_line('error', 'WARN', "smtp connect failed: $err"); return false; }
    stream_set_timeout($fp, 15);
    $reply = function () use ($fp): string {
        $r = '';
        while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (($l[3] ?? ' ') === ' ') break; }
        return $r;
    };
    $say = function (string $cmd, string $want) use ($fp, $reply): bool {
        if ($cmd !== '') fwrite($fp, "$cmd\r\n");
        $r = $reply();
        if (!str_starts_with($r, $want)) { log_line('error', 'WARN', 'smtp unexpected reply', ['expected' => $want, 'got' => trim($r)]); return false; }
        return true;
    };
    $me = parse_url(env('APP_URL'), PHP_URL_HOST) ?: 'localhost';
    $ok = $say('', '220') && $say("EHLO $me", '250');
    if ($ok && $secure === 'tls') $ok = $say('STARTTLS', '220') && stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) && $say("EHLO $me", '250');
    if ($ok && mail_setting('SMTP_USER') !== '') $ok = $say('AUTH LOGIN', '334') && $say(base64_encode(mail_setting('SMTP_USER')), '334') && $say(base64_encode(mail_setting('SMTP_PASS')), '235');
    $ok = $ok && $say("MAIL FROM:<$addr>", '250') && $say("RCPT TO:<$to>", '25') && $say('DATA', '354');
    if ($ok) {
        $msg = "From: " . ($from ?: $addr) . "\r\nTo: $to\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nDate: " . date('r')
            . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
            . preg_replace('/^\./m', '..', preg_replace('/\r\n|\r|\n/', "\r\n", $body));
        fwrite($fp, "$msg\r\n.\r\n");
        $ok = str_starts_with($reply(), '250');
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

function h($s): string {
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

// Thrown for mistakes the user can fix; pages show the message instead of a 500.
class UserError extends Exception {}

// A friendly page for 400 / 403 / 404 instead of bare text. Sends the status code and stops.
function error_page(int $code, string $msg): void {
    http_response_code($code);
    $titles = [400 => 'Request problem', 403 => 'No access', 404 => 'Not found'];
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    $css = $base . '/frontend/css/base.css';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($titles[$code] ?? 'Error') . ' - PPS</title><link rel="stylesheet" href="' . h($css) . '"></head><body>'
        . '<main style="max-width:440px;margin:15vh auto;padding:0 16px"><div class="panel"><p class="muted">' . $code . '</p>'
        . '<h1 class="title">' . h($titles[$code] ?? 'Something went wrong') . '</h1><p class="lead" style="margin:8px 0 20px">' . h($msg) . '</p>'
        . '<a class="btn inline" href="' . h($base . '/dashboard') . '">Go to Home</a></div></main></body></html>';
    exit;
}
function flash(?string $msg = null): ?string {
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
    if ($msg !== null) { $_SESSION['flash'] = $msg; return null; }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

set_exception_handler(function (Throwable $e) {
    log_line('error', 'ERROR', $e->getMessage(), ['at' => $e->getFile() . ':' . $e->getLine()]);
    http_response_code(500);
    echo env('APP_DEBUG') === '1' ? $e : 'Something went wrong.';
});
