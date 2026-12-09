#!/usr/bin/env bash
# LOCAL ONLY (XAMPP): copies the demo database to ss_process_showcase, makes it presentable and points .env at it.
# Usage: bash database/make_showcase.sh        (to go back: set DB_NAME in .env again)
set -e
cd "$(dirname "$0")/.."
M=/c/xampp/mysql/bin
$M/mysql.exe -uroot -e "DROP DATABASE IF EXISTS ss_process_showcase; CREATE DATABASE ss_process_showcase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
$M/mysqldump.exe -uroot --single-transaction ss_process_demo | $M/mysql.exe -uroot ss_process_showcase
sed -i 's/^DB_NAME=.*/DB_NAME=ss_process_showcase/' .env
/c/xampp/php/php.exe database/migrate.php
/c/xampp/php/php.exe database/seed_showcase.php
# Real-looking demo files (PDF / Word / Excel) instead of plain text: database/demo_files/
python database/demo_files/make_demo_files.py && /c/xampp/php/php.exe database/demo_files/apply_demo_files.php ss_process_showcase
