#!/usr/bin/env bash
# Smoke test for live updates (LOCAL server; adds one glossary term).
# Usage: tests/live_smoke.sh http://localhost/process admin@example.test 'AdminPassword'
B=${1:?base url}; ADMIN=${2:?admin email}; APW=${3:?admin password}
T=$(mktemp -d); C="$T/c"; fail=0
check(){ [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1 (got '$2', want '$3')"; fail=1; }; }
tok(){ curl -s -c "$C" -b "$C" "$B/$1" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
stamp(){ curl -s -c "$C" -b "$C" "$B/live"; }

check "signed out: no number" "$(curl -s -o /dev/null -w '%{http_code}' "$B/live")" 302
curl -s -c "$C" -b "$C" -o /dev/null -d "csrf=$(tok login)&email=$ADMIN&password=$APW" "$B/login"
A=$(stamp)
check "signed in: a number" "$(echo "$A" | grep -cE '^[0-9]+$')" 1
check "pages carry the same number" "$(curl -s -b "$C" "$B/glossary" | grep -o 'data-live="[0-9]*"' | grep -o '[0-9]*')" "$A"
curl -s -c "$C" -b "$C" -o /dev/null "$B/glossary"
check "reading changes nothing" "$(stamp)" "$A"
curl -s -c "$C" -b "$C" -o /dev/null -d "csrf=$(tok glossary)&action=save&term=Live$RANDOM&definition=test" "$B/glossary"
check "a new item changes it" "$([ "$(stamp)" -gt "$A" ] && echo yes)" yes
rm -rf "$T"; exit $fail
