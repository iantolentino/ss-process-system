#!/usr/bin/env bash
# Smoke test for the six roles (migration 007): superadmin guard, managers/officers own their documents, executives read only.
# Runs against a LOCAL server (creates test rows!).
# Usage: tests/roles_smoke.sh http://localhost/process admin@example.test 'AdminPassword'
B=${1:?base url}; ADMIN=${2:?admin email}; APW=${3:?admin password}
S=$RANDOM; PW='SmokePass123'; T=$(mktemp -d); fail=0
q(){ /c/xampp/mysql/bin/mysql.exe -uroot ss_process -N -e "$1" | tr -d '\r'; }
check(){ [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1 (got '$2', want '$3')"; fail=1; }; }
tok(){ { curl -s -c "$1" -b "$1" "$B/$2"; curl -s -c "$1" -b "$1" "$B/settings"; } | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ curl -s -c "$1" -b "$1" -o /dev/null -d "csrf=$(tok "$1" login)&email=$2&password=$3" "$B/login"; }
code(){ curl -s -c "$T/$1" -b "$T/$1" -o /dev/null -w '%{http_code}' "$B/$2"; }
post(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' --data-urlencode "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
up(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' -F "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
D=$(q "SELECT id FROM departments WHERE slug='client-success'")
mk(){ post admin users -d "first_name=T" -d "last_name=$2" -d "email=$1" -d "role=$3" -d "department_id=${4-$D}" -d "password=$PW" -d "active=1"; }

login "$T/admin" "$ADMIN" "$APW"
# --- superadmin can only be given by a superadmin
check "admin cannot create a superadmin" "$(mk "sa$S@example.test" Super superadmin | grep -c 'Only a superadmin')" 1
check "no superadmin row was written" "$(q "SELECT COUNT(*) FROM users WHERE email='sa$S@example.test'")" 0
check "superadmin not offered to an admin" "$(curl -s -b "$T/admin" "$B/users?new=1" | grep -c 'value="superadmin"')" 0

for r in manager officer executive support; do mk "$r$S@example.test" "$r" "$r" >/dev/null; login "$T/$r" "$r$S@example.test" $PW; done
check "all four roles stored" "$(q "SELECT COUNT(DISTINCT role) FROM users WHERE email LIKE '%$S@example.test'")" 4
check "manager or officer needs a department" "$(mk "nd$S@example.test" NoDept officer "" | grep -c 'need a department')/$(q "SELECT COUNT(*) FROM users WHERE email='nd$S@example.test'")" "1/0"

# --- managers and officers upload; only the owner (and admins) see a waiting document
printf 'roles test' > "$T/a.txt"
R=$(up manager policies -F type=policy -F "title=Role Doc $S" -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.txt")
DOC=$(echo "$R" | tail -1 | grep -o 'id=[0-9]*' | cut -d= -f2)
check "manager's upload waits as a draft" "$(q "SELECT status FROM documents WHERE id=$DOC")" draft
check "owner opens own draft" "$(code manager "document?id=$DOC")" 200
check "another manager-level user cannot open it" "$(code officer "document?id=$DOC")" 404
check "officer does not see it in the list" "$(curl -s -b "$T/officer" "$B/policies" | grep -c "Role Doc $S")" 0
check "admin opens it" "$(code admin "document?id=$DOC")" 200
check "officer can upload too" "$(up officer policies -F type=policy -F "title=Officer Doc $S" -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.txt" | tail -1 | cut -d' ' -f1)" 302
check "officer cannot edit the manager's document" "$(post officer "document?id=$DOC" -d "id=$DOC" -d "title=Hacked" -d status=draft | tail -1 | cut -d' ' -f1)" 404

# --- executive and support read only
for r in executive support; do
  check "$r cannot upload" "$(up $r policies -F type=policy -F title=x -F version_no=1 -F effective_date=2026-01-01 -F "file=@$T/a.txt" | tail -1 | cut -d' ' -f1)" 403
  check "$r blocked from people page" "$(code $r users)" 403
  check "$r blocked from activity history" "$(code $r audit)" 403
done

rm -rf "$T"; exit $fail
