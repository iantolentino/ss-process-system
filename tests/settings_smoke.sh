#!/usr/bin/env bash
# Settings smoke test (LOCAL server): own password change, who may reset whose password, the developer-only email (SMTP)
# settings (stored encrypted, audited), and the login cookie limited to this copy's folder.
# Needs .env: SETTINGS_DEV_EMAILS includes the admin below, and APP_KEY set (see .env.example).
# Usage: tests/settings_smoke.sh http://localhost/process admin@example.test 'AdminPassword'
B=${1:?base url}; ADMIN=${2:?admin email}; APW=${3:?admin password}
S=$RANDOM; PW='SmokePass123'; T=$(mktemp -d); fail=0
M="/c/xampp/mysql/bin/mysql.exe -uroot ss_process -N -e"
check(){ [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1 (got '$2', want '$3')"; fail=1; }; }
tok(){ { curl -s -c "$1" -b "$1" "$B/$2"; curl -s -c "$1" -b "$1" "$B/settings"; } | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ curl -s -c "$1" -b "$1" -o /dev/null -w '%{redirect_url}' --data-urlencode "csrf=$(tok "$1" login)" --data-urlencode "email=$2" --data-urlencode "password=$3" "$B/login"; }
post(){ local j=$1 pg=$2; shift 2; curl -s -c "$j" -b "$j" --data-urlencode "csrf=$(tok "$j" "$pg")" "$@" "$B/$pg"; }
code(){ curl -s -o /dev/null -w '%{http_code}' "$@"; }

START=$($M "SELECT COALESCE(MAX(id), 0) FROM audit_log")   # only count log rows made by this run
check "login cookie only for this folder" "$(curl -sI "$B/login" | grep -io 'set-cookie: ssps=[^;]*; path=[^;]*' | sed 's/.*path=//')" "$(echo "$B" | sed 's#https\?://[^/]*##')/"

login "$T/admin" "$ADMIN" "$APW" >/dev/null
# two people made by the admin: another admin and a staff member
post "$T/admin" users -d first_name=Second -d last_name="Admin$S" -d "email=adm$S@example.test" -d role=admin -d active=1 --data-urlencode "password=$PW" >/dev/null
post "$T/admin" users -d first_name=Staff -d last_name="Member$S" -d "email=staff$S@example.test" -d role=support -d active=1 --data-urlencode "password=$PW" >/dev/null
A2=$($M "SELECT id FROM users WHERE email='adm$S@example.test'"); ST=$($M "SELECT id FROM users WHERE email='staff$S@example.test'")
check "admin cannot reset another admin's password" "$(post "$T/admin" users -d id=$A2 -d first_name=Second -d last_name="Admin$S" -d "email=adm$S@example.test" -d role=admin -d active=1 -d password=NewOne12345 | grep -c 'alert error">Only the Superadmin can reset another admin')" 1
check "admin still resets a staff password" "$(post "$T/admin" users -d id=$ST -d first_name=Staff -d last_name="Member$S" -d "email=staff$S@example.test" -d role=support -d active=1 --data-urlencode "password=Reset$PW" -o /dev/null -w '%{http_code}')" 302
check "staff signs in with the reset password" "$(login "$T/st" "staff$S@example.test" "Reset$PW" | grep -c dashboard)" 1

# own password (Settings)
check "wrong current password refused" "$(post "$T/st" settings -d action=password -d current=wrong -d new=Brandnew123 -d confirm=Brandnew123 | grep -c 'current password is not right')" 1
check "different new passwords refused" "$(post "$T/st" settings -d action=password --data-urlencode "current=Reset$PW" -d new=Brandnew123 -d confirm=Brandnew124 | grep -c 'not the same')" 1
check "own password changed" "$(post "$T/st" settings -d action=password --data-urlencode "current=Reset$PW" -d new=Brandnew123 -d confirm=Brandnew123 -o /dev/null -w '%{http_code}')" 302
check "new password signs in, old does not" "$(login "$T/st2" "staff$S@example.test" Brandnew123 | grep -c dashboard)$(login "$T/st3" "staff$S@example.test" "Reset$PW" | grep -c dashboard)" 10
check "password change is logged" "$($M "SELECT COUNT(*) FROM audit_log WHERE action='password_changed' AND entity_id=$ST")" 1

# email (SMTP) settings: developer only, password encrypted, audited
check "staff sees no email settings" "$(curl -s -b "$T/st2" "$B/settings" | grep -c 'Email (SMTP)')" 0
check "staff cannot save email settings" "$(post "$T/st2" settings -d action=mail -d SMTP_HOST=evil.example -o /dev/null -w '%{http_code}')" 403
check "developer sees email settings" "$(curl -s -b "$T/admin" "$B/settings" | grep -c 'id="sheet-email"')" 1
check "developer saves email settings" "$(post "$T/admin" settings -d action=mail -d SMTP_HOST=mail.example.test -d SMTP_PORT=587 -d SMTP_SECURE=tls -d SMTP_USER=no-reply@example.test --data-urlencode "SMTP_PASS=Secret$S" --data-urlencode "MAIL_FROM=PPS <no-reply@example.test>" -o /dev/null -w '%{http_code}')" 302
check "password stored encrypted" "$($M "SELECT value = 'Secret$S' OR value = '' FROM app_settings WHERE name='SMTP_PASS'")" 0
check "log shows 'changed', never the password" "$($M "SELECT COUNT(*) FROM audit_log WHERE id > $START AND action='settings_changed' AND after_json LIKE '%\"SMTP_PASS\":\"changed\"%' AND after_json NOT LIKE '%Secret$S%'")" 1
check "bad port refused" "$(post "$T/admin" settings -d action=mail -d SMTP_HOST=mail.example.test -d SMTP_PORT=99999 -d SMTP_SECURE=tls | grep -c 'Port: a number')" 1
$M "DELETE FROM app_settings"   # leave .env in charge again
rm -rf "$T"; exit $fail
