#!/usr/bin/env bash
# Smoke test for private and confidential items (Sir Bones, 19 Nov 2026):
# private = the item's department + Admins + Superadmin; confidential = creator + Superadmin; both approved by the Superadmin.
# Runs against a LOCAL server (creates test rows!).
# Usage: tests/visibility_smoke.sh http://localhost/process admin@example.test 'AdminPassword'
B=${1:?base url}; ADMIN=${2:?admin email}; APW=${3:?admin password}
S=$RANDOM; PW='SmokePass123'; T=$(mktemp -d); fail=0
q(){ /c/xampp/mysql/bin/mysql.exe -uroot ss_process -N -e "$1" | tr -d '\r'; }
check(){ [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1 (got '$2', want '$3')"; fail=1; }; }
tok(){ { curl -s -c "$1" -b "$1" "$B/$2"; curl -s -c "$1" -b "$1" "$B/settings"; } | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ curl -s -c "$1" -b "$1" -o /dev/null -d "csrf=$(tok "$1" login)&email=$2&password=$3" "$B/login"; }
code(){ curl -s -c "$T/$1" -b "$T/$1" -o /dev/null -w '%{http_code}' "$B/$2"; }
page(){ curl -s -b "$T/$1" "$B/$2"; }
post(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' --data-urlencode "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
up(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' -F "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
decide(){ post "$1" approvals -d "kind=$2" -d "vid=$3" -d "decision=approve" -d "note="; }

D1=$(q "SELECT id FROM departments WHERE slug='client-success'"); D2=$(q "SELECT id FROM departments WHERE slug<>'client-success' ORDER BY id LIMIT 1")
login "$T/admin" "$ADMIN" "$APW"
mk(){ post admin users -d "first_name=T" -d "last_name=$2" -d "email=$1" -d "role=$3" -d "department_id=$4" -d "password=$PW" -d "active=1" >/dev/null; }
mk "vm1$S@example.test" Mgr manager "$D1"; mk "vm2$S@example.test" Mgr2 manager "$D1"
mk "vs1$S@example.test" Same support "$D1"; mk "vs2$S@example.test" Other support "$D2"; mk "vsa$S@example.test" Super support ""
q "UPDATE users SET role='superadmin' WHERE email='vsa$S@example.test'"   # test fixture: an admin cannot give this role
for u in m1 m2 s1 s2 sa; do login "$T/$u" "v$u$S@example.test" $PW; done
printf '%%PDF-1.4\n%%%%EOF\n' > "$T/a.pdf"

# --- a private document: its department, admins and the Superadmin
check "private needs a department" "$(up m1 policies -F type=policy -F "title=Priv $S" -F visibility=private -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.pdf" | grep -c 'needs a department: only')" 1
R=$(up m1 policies -F type=policy -F "title=Priv $S" -F visibility=private -F "department_id=$D1" -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.pdf")
PD=$(echo "$R" | tail -1 | grep -o 'id=[0-9]*' | cut -d= -f2); PV=$(q "SELECT id FROM document_versions WHERE document_id=$PD")
check "private document waits" "$(q "SELECT CONCAT(status,'/',visibility) FROM documents WHERE id=$PD")" "draft/private"
check "admin does not get it to approve" "$(page admin approvals | grep -c "Priv $S")" 0
check "admin cannot approve it" "$(decide admin document "$PV" | grep -c 'Only the Superadmin approves')" 1
check "Superadmin sees it to approve" "$(page sa approvals | grep -c "Priv $S")" 1
decide sa document "$PV" >/dev/null
check "approved by the Superadmin" "$(q "SELECT status FROM documents WHERE id=$PD")" active
check "same department sees it" "$(code s1 "document?id=$PD")" 200
check "other department does not" "$(code s2 "document?id=$PD")/$(code s2 "download?v=$PV")" "404/404"
check "not in the other department's list or search" "$(page s2 'policies?type=policy' | grep -c "Priv $S")/$(page s2 "search?q=Priv+$S" | grep -c "document?id=$PD\"")" "0/0"
check "admin sees it" "$(code admin "document?id=$PD")" 200

# --- a confidential document: creator and Superadmin only
R=$(up m1 policies -F type=policy -F "title=Conf $S" -F visibility=confidential -F "department_id=$D1" -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.pdf")
CD=$(echo "$R" | tail -1 | grep -o 'id=[0-9]*' | cut -d= -f2); CV=$(q "SELECT id FROM document_versions WHERE document_id=$CD")
decide sa document "$CV" >/dev/null
check "creator and Superadmin see it" "$(code m1 "document?id=$CD")/$(code sa "document?id=$CD")" "200/200"
check "admin, same-department manager and staff do not" "$(code admin "document?id=$CD")/$(code m2 "document?id=$CD")/$(code s1 "document?id=$CD")" "404/404/404"
check "admin cannot download it" "$(code admin "download?v=$CV")" 404
check "admin's activity log hides it" "$(page admin "audit?entity=document&id=$CD" | grep -c "Conf $S")" 0

# --- only the Superadmin changes who can see it (logged)
post m1 "document?id=$CD" -d "id=$CD" -d "title=Conf $S" -d status=active -d "department_id=$D1" -d visibility=everyone >/dev/null
check "creator cannot change it" "$(q "SELECT visibility FROM documents WHERE id=$CD")" confidential
post sa "document?id=$CD" -d "id=$CD" -d "title=Conf $S" -d status=active -d "department_id=$D1" -d visibility=private >/dev/null
check "Superadmin changes it, before/after logged" "$(q "SELECT visibility FROM documents WHERE id=$CD")/$(q "SELECT COUNT(*) FROM audit_log WHERE entity='document' AND entity_id=$CD AND after_json LIKE '%visibility%private%'")" "private/1"

# --- a confidential process
steps=(-d "steps[0][title]=First step")
post m1 "process-edit?dept=client-success" -d dept=client-success -d "name=Conf Proc $S" -d "purpose=Test" -d status=active -d visibility=confidential "${steps[@]}" >/dev/null
P=$(q "SELECT id FROM processes WHERE name='Conf Proc $S'"); VV=$(q "SELECT id FROM process_versions WHERE process_id=$P")
check "creator is recorded" "$(q "SELECT CONCAT(visibility,'/',created_by=(SELECT id FROM users WHERE email='vm1$S@example.test')) FROM processes WHERE id=$P")" "confidential/1"
check "admin cannot approve the process" "$(decide admin process "$VV" | grep -c 'Only the Superadmin approves')" 1
decide sa process "$VV" >/dev/null
check "process is live" "$(q "SELECT status FROM processes WHERE id=$P")" active
check "creator and Superadmin see the process" "$(code m1 "process?id=$P")/$(code sa "process?id=$P")" "200/200"
check "admin and same department do not" "$(code admin "process?id=$P")/$(code s1 "process?id=$P")/$(code admin "process-edit?id=$P")" "404/404/404"
check "not in the department list or overview" "$(page s1 'process-library?dept=client-success' | grep -c "Conf Proc $S")/$(page s1 overview | grep -c "Conf Proc $S")" "0/0"
check "creator sees it in the list, with a badge" "$(page m1 'process-library?dept=client-success' | grep -c "Conf Proc $S</a> <span class=\"badge vis-confidential\"")" 1

rm -rf "$T"; exit $fail
