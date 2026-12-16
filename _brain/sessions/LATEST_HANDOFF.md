# Handoff â€” end of 16 Dec 2026

## State
- LIVE and checked: redesign, live updates (15 s poll of `/live`), sign-in design B, 33 demo sample files.
- Test-invite email with the user manual SENT by the owner. Now waiting on manager/officer feedback. No Teams message needed.
- Committed and pushed to main on 16 Dec (owner asked). Help page label fix still needs uploading to live.
- Manual `deliverables/PPS_User_Manual_v1.0.docx` was edited by the owner: do NOT regenerate or overwrite it.

## Open
- Real two-account live-update check on live not done.
- Demo SQL also holds active `@example.test` accounts (incl. admins): deactivate on the Users page.
- SMTP mailbox + `SETTINGS_DEV_EMAILS` in live `.env` not confirmed.
- MVP announcement Fri 18 Dec. Go-live 12 Jan. Real data from Sir Bones.

## Test notes
Run `bash tests/<name>_smoke.sh http://localhost/process admin@example.test <local test pw>` with `.env` DB_NAME=ss_process, then restore `DB_NAME=ss_process_showcase`.
Never type passwords on live; never commit .env, *.db, _legacy/, uploads, logs, deliverables/.

## Git Baseline

- Base commit: 7c8644c4a0fa936fcd18d04f548e585eb1548a3a
- Branch: main
- Working tree at handoff: has uncommitted changes
- Verification: 16 smoke suites pass after live updates; live, auth, security re-run after the sign-in change (16 Dec)

