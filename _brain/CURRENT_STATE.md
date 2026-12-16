# Current State

> Compact active state only. Do not write a project history here. Every important fact should name its source when one exists.

## Current objective

Managers and officers are testing the live MVP (https://stratastaff.com/pps); collect feedback. Go-live 12 Jan.

## Active work

- Feature/project: Strata Process & Policy System
- Implementation state: redesign, live updates and new sign-in page are live; committed and pushed 16 Dec. LOCAL `.env` DB_NAME=ss_process_showcase (tests need ss_process).
- Relevant files/modules: `PROGRESS.md` (read first), `_brain/sessions/LATEST_HANDOFF.md`, `docs/GO_LIVE.md`

## Important facts

- Only admins publish: non-admin uploads and active process saves wait on `/approvals`.
  Source: `backend/services/documents.php`, `backend/services/processes.php`, migration 006
- Private/confidential: secret_sql()/can_see()/can_approve() in bootstrap; every new list query must use secret_sql(). Superadmin approves non-everyone items.
  Source: `backend/bootstrap.php`, migration 009
- Tests need `.env` DB_NAME=ss_process and admin@example.test.
  Source: `tests/README.md`

## Blockers and bugs

- None. (Process review reminders: owner confirmed not needed; admin approval covers the check.)

## Immediate next action

Act on tester feedback; commit and push when the owner approves.

## Last significant decision

2026-11-21: documents get an optional department (migration 008); actions live in a right side panel; Back buttons replace breadcrumbs. Source: `PROGRESS.md` log.

Last updated: 2026-12-16
