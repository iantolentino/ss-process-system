# Current State

> Compact active state only. Do not write a project history here. Every important fact should name its source when one exists.

## Current objective

Feature-complete v1 waiting for the owner's go-live inputs (domain, SMTP mailbox, cPanel access).

## Active work

- Feature/project: Strata Process & Policy System
- Implementation state: 2026-12-04 approved design applied (docs/REDESIGN.md; preview docs/mockups/merged.html), 14 suites pass; not committed, upload zip not rebuilt. LOCAL `.env` DB_NAME=ss_process_showcase (tests need ss_process). Walkthroughs for Manager, Officer, Executive, Support not recorded. MVP demo Fri 11 Dec.
- Relevant files/modules: `PROGRESS.md` (read first), `TODO.md`, `README.md`, `docs/DATA_MODEL.md`, `docs/GO_LIVE.md`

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

Owner rechecks the site locally, then approves committing all uncommitted work (UX round 2, logo, dark mode, private/confidential, comments, migrations 008-010).

## Last significant decision

2026-11-21: documents get an optional department (migration 008); actions live in a right side panel; Back buttons replace breadcrumbs. Source: `PROGRESS.md` log.

Last updated: 2026-11-21
