<?php
// Email (SMTP) settings edited on the Settings page. Only the people listed in SETTINGS_DEV_EMAILS (.env) see and change them,
// so the developer can fix mail without editing files. Saved values win over .env (see mail_setting()); every change is audited.
require_once __DIR__ . '/../bootstrap.php';

function can_edit_mail(array $user): bool {
    $list = array_filter(array_map('trim', explode(',', strtolower(env('SETTINGS_DEV_EMAILS')))));
    return in_array(strtolower($user['email']), $list, true);
}

// $in: form fields. Blank password = keep the saved one; clear_pass = remove it. Throws UserError with a fixable message.
function save_mail_settings(array $user, array $in): void {
    $host = trim($in['SMTP_HOST'] ?? '');
    $port = trim($in['SMTP_PORT'] ?? '');
    $secure = $in['SMTP_SECURE'] ?? 'tls';
    $smtpUser = trim($in['SMTP_USER'] ?? '');
    $from = trim($in['MAIL_FROM'] ?? '');
    $pass = (string) ($in['SMTP_PASS'] ?? '');
    if ($host !== '' && !preg_match('/^[A-Za-z0-9.-]{1,190}$/', $host)) throw new UserError('Server: a host name such as mail.stratastaff.com.');
    if ($port !== '' && (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535)) throw new UserError('Port: a number, usually 587 (TLS) or 465 (SSL).');
    if (!in_array($secure, ['tls', 'ssl', 'none'], true)) throw new UserError('Pick a security type.');
    if (strlen($smtpUser) > 190) throw new UserError('Username is too long.');
    if ($from !== '' && !filter_var(preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from, FILTER_VALIDATE_EMAIL)) throw new UserError('From: an email address, or "Name <email@address>".');
    if (preg_match('/[\r\n]/', $host . $smtpUser . $from)) throw new UserError('Line breaks are not allowed.');

    $pdo = db();
    $old = $pdo->query('SELECT name, value FROM app_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $new = ['SMTP_HOST' => $host, 'SMTP_PORT' => $port, 'SMTP_SECURE' => $secure, 'SMTP_USER' => $smtpUser, 'MAIL_FROM' => $from,
            'SMTP_PASS' => !empty($in['clear_pass']) ? '' : ($pass !== '' ? seal($pass) : ($old['SMTP_PASS'] ?? ''))];
    $set = $pdo->prepare('INSERT INTO app_settings (name, value, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_by = VALUES(updated_by)');
    foreach ($new as $k => $v) $set->execute([$k, $v, $user['id']]);

    // Log what changed; the password only as set / changed / removed.
    $show = fn(array $a) => array_merge($a, ['SMTP_PASS' => ($a['SMTP_PASS'] ?? '') !== '' ? 'set' : 'not set']);   // app_settings holds only these mail keys
    $after = $show($new);
    if ($pass !== '' && empty($in['clear_pass'])) $after['SMTP_PASS'] = 'changed';
    audit((int) $user['id'], 'settings_changed', 'settings', null, $show($old), $after);
}
