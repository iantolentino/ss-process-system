<?php
// LOCAL TESTING ONLY: one sign-in per role, created by `php database/seed_local_accounts.php` (refuses unless APP_ENV=local).
// The login page lists these as quick sign-in buttons only when APP_ENV=local. Test password, never used on a real server.
const LOCAL_PASSWORD = 'LocalPass123';
const LOCAL_ACCOUNTS = [
    'superadmin' => 'superadmin@local.test',
    'admin' => 'admin@local.test',
    'manager' => 'manager@local.test',
    'officer' => 'officer@local.test',
    'executive' => 'executive@local.test',
    'support' => 'support@local.test',
];
