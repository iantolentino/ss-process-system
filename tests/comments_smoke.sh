#!/usr/bin/env bash
# Smoke test for comments with @mentions (Sir Bones, 19 + 23 Nov 2026).
# A thread is seen by its writers, the owner side, admins and anyone @mentioned. Writers edit their own; only an admin removes.
# Runs against a LOCAL server (creates test rows!).
# Usage: tests/comments_smoke.sh http://localhost/process admin@example.test 'AdminPassword'
B=${1:?base url}; ADMIN=${2:?admin email}; APW=${3:?admin password}
S=$RANDOM; PW='SmokePass123'; T=$(mktemp -d); fail=0
q(){ /c/xampp/mysql/bin/mysql.exe -uroot ss_process -N -e "$1" | tr -d '\r'; }
check(){ [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1 (got '$2', want '$3')"; fail=1; }; }
tok(){ { curl -s -c "$1" -b "$1" "$B/$2"; curl -s -c "$1" -b "$1" "$B/settings"; } | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ curl -s -c "$1" -b "$1" -o /dev/null -d "csrf=$(tok "$1" login)&email=$2&password=$3" "$B/login"; }
page(){ curl -s -b "$T/$1" "$B/$2"; }
post(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' --data-urlencode "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
up(){ curl -s -c "$T/$1" -b "$T/$1" -w '\n%{http_code} %{redirect_url}' -F "csrf=$(tok "$T/$1" dashboard)" "${@:3}" "$B/$2"; }
say(){ post "$1" "document?id=$DOC" -d "id=$DOC" -d action=comment --data-urlencode "body=$2" "${@:3}"; }

D1=$(q "SELECT id FROM departments WHERE slug='client-success'")
login "$T/admin" "$ADMIN" "$APW"
mk(){ post admin users -d "first_name=T" -d "last_name=$2" -d "email=$1" -d "role=$3" -d "department_id=$4" -d "password=$PW" -d "active=1" >/dev/null; }
mk "cm$S@example.test" "Owner$S" manager "$D1"; mk "c1$S@example.test" "Asker$S" support "$D1"
mk "c2$S@example.test" "Named$S" support ""; mk "ce$S@example.test" "Exec$S" executive ""
for u in m 1 2 e; do login "$T/c$u" "c$u$S@example.test" $PW; done
printf '%%PDF-1.4\n%%%%EOF\n' > "$T/a.pdf"

R=$(up cm policies -F type=policy -F "title=Cmt $S" -F version_no=1.0 -F effective_date=2026-01-01 -F "file=@$T/a.pdf")
DOC=$(echo "$R" | tail -1 | grep -o 'id=[0-9]*' | cut -d= -f2)
check "no comments on a draft" "$(say cm "Early $S" | grep -c 'alert error">Comments open once')" 1
post admin approvals -d kind=document -d "vid=$(q "SELECT id FROM document_versions WHERE document_id=$DOC")" -d decision=approve -d note= >/dev/null

say c1 "Step 2 is old $S, see @T Named$S <script>x</script>" >/dev/null
C1=$(q "SELECT id FROM comments WHERE entity='document' AND entity_id=$DOC ORDER BY id LIMIT 1")
check "comment and mention saved, audited" "$(q "SELECT COUNT(*) FROM comment_mentions WHERE comment_id=$C1 AND user_id=(SELECT id FROM users WHERE email='c2$S@example.test')")/$(q "SELECT COUNT(*) FROM audit_log WHERE entity='document' AND entity_id=$DOC AND action='comment'")" "1/1"
see(){ page "$1" "document?id=$DOC" | grep -c "$2"; }   # comment text is matched as "<p>text" (the Edit box holds it too)
check "writer, owner, admin and the mentioned person see it" "$(see c1 "<p>Step 2 is old $S")/$(see cm "<p>Step 2 is old $S")/$(see admin "<p>Step 2 is old $S")/$(see c2 "<p>Step 2 is old $S")" "1/1/1/1"
check "someone else does not" "$(see ce "Step 2 is old $S")" 0
check "text is escaped, mention in bold" "$(see cm "&lt;script&gt;x")/$(see cm "<b class=\"mention\">@T Named$S</b>")" "1/1"
check "mentioned person is told on Home" "$(page c2 dashboard | grep -c "mentioned you on <a href=\"[^\"]*document?id=$DOC#comments\">Cmt $S")" 1

say ce "Exec note $S" >/dev/null
check "a second thread is private to its writer" "$(see c1 "Exec note $S")/$(see cm "Exec note $S")" "0/1"
check "outsider cannot reply to another thread" "$(say ce "Butting in $S" -d "parent_id=$C1" | grep -c 'not open to you')" 1
say cm "Fixed it $S" -d "parent_id=$C1" >/dev/null
check "owner reply is in the thread" "$(q "SELECT COUNT(*) FROM comments WHERE parent_id=$C1")/$(see c1 "Fixed it $S")" "1/1"

post c1 "document?id=$DOC" -d "id=$DOC" -d action=comment_edit -d "comment_id=$C1" --data-urlencode "body=Step 2 is outdated $S" >/dev/null
check "writer edits: shown edited, old text in the audit" "$(see c1 'edited')/$(q "SELECT COUNT(*) FROM audit_log WHERE entity='document' AND entity_id=$DOC AND action='comment_edit' AND before_json LIKE '%Step 2 is old%'")" "1/1"
check "nobody else edits it" "$(post ce "document?id=$DOC" -d "id=$DOC" -d action=comment_edit -d "comment_id=$C1" -d "body=Hacked" | grep -c 'only edit your own')" 1
check "only an admin removes" "$(post cm "document?id=$DOC" -d "id=$DOC" -d action=comment_remove -d "comment_id=$C1" | grep -c 'Only an admin')" 1
post admin "document?id=$DOC" -d "id=$DOC" -d action=comment_remove -d "comment_id=$C1" >/dev/null
check "removed: hidden but kept" "$(see c1 'Removed by an admin')/$(see c1 "outdated $S")/$(q "SELECT COUNT(*) FROM comments WHERE id=$C1 AND deleted_at IS NOT NULL AND body LIKE '%outdated%'")" "1/0/1"

# --- on a process (Comments tab)
P=$(q "SELECT id FROM processes WHERE department_id=$D1 AND status='active' AND kind='process' AND visibility='everyone' ORDER BY id LIMIT 1")
post c1 "process?id=$P" -d "id=$P" -d action=comment --data-urlencode "body=Proc note $S" >/dev/null
check "process comment saved and shown in its tab" "$(q "SELECT COUNT(*) FROM comments WHERE entity='process' AND entity_id=$P AND body='Proc note $S'")/$(page c1 "process?id=$P" | grep -c "<p>Proc note $S")" "1/1"

rm -rf "$T"; exit $fail
