# Session Handoff

## Objective
Strata Process System (PHP 8 + MySQL, cPanel): merged Process Library + Policy Portal (+ document library). Repo: github.com/iantolentino/ss-process-system (public, code only). Owner works ALONE.

## Completed
- To 2026-11-12: feature-complete v1 locally (see PROGRESS.md), approval before publishing, read-and-confirm, search, PDF view. Release plan: MVP Fri 2026-12-11, go-live Tue 2027-01-12, announcement Fri 2027-01-22; break 2026-12-19..2027-01-03.
- 2026-11-16 week 1 closed: Gate 1 passed (scope + MVP agreed verbally, no written sign-off needed). Roles from Sir Bones recorded in deliverables/ROLE_MATRIX.md; scope in deliverables/SCOPE_SHEET.md; weekly reports in deliverables/WEEKLY_TRACKER.md (week 0 and 1 marked USED). Plan doc (Claude Docs) updated to six roles.
- 2026-11-16 week 2 started early: six roles in code (migration 007, committed f3a4fa9, not pushed). All 12 suites + restore drill pass, incl. new tests/roles_smoke.sh (17). Details in the newest PROGRESS.md entry.
- 2026-11-19: Sir Bones answered the 5 open questions (ROLE_MATRIX.md, SCOPE_SHEET.md v1.1). Progress deck for weeks 0+1: deliverables/Week0_Week1_Progress.pptx (no system screens, by owner's wish).
- 2026-11-19: swimlane flowchart (Sir Bones' format) replaces the old list flowchart; HWA sample via database/seed_hwa.php (both DBs); hosting paper deliverables/Hosting_Recommendation.docx. All 12 suites pass. Not committed.

## Current State
- Read PROGRESS.md first, then TODO.md.
- Local env: `.env` DB_NAME = `ss_process` (tests). Demo DB `ss_process_demo` also migrated to 007 (copy `.env.demo_active` over `.env` to use it).
- MySQL: the XAMPP panel failed to start it on 16 Nov (stop after crash recovery). Started by hand, checked clean, stopped with `mysqladmin shutdown`. Next start from the panel should work; if not, run `C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --console` to see why.
- PHP CLI is at C:\xampp\php (not on PATH in Git Bash: `export PATH=$PATH:/c/xampp/php:/c/xampp/mysql/bin`).

## Decisions
- Roles: superadmin (Sir Dan Fabros), admin (Ian, Sir Bones), manager, officer, executive, support. Old: admin->admin, policy_owner/process_owner->manager, employee->support.
- One admin approves manager/officer items; superadmin approves private/confidential. Admin only: People & roles, glossary, checklists, change requests. Audit: admin + superadmin. Soft delete only.
- Role holders are added in the app after the system is finished (no name list).

## Blockers (external)
- cPanel access, domain, SMTP mailbox (owner, by Fri 18 Dec).

## Next
0. Commit the swimlane change (owner to approve). Await hosting decision (A/B/C/C+/D) by Fri 18 Dec.
1. Build private/confidential (confidential = creator + superadmin only; private = creator's dept + admins + superadmin; viewer changes via superadmin request, logged; applies to processes and documents).
2. Sign-up page: choose Support or Workforce; inactive until admin approves. New role 'workforce' (published, non-private only).
3. Comments (commenter/owner/admins, email, edit tag, admin delete).

## Git Baseline

- Base commit: f3a4fa9abd8a4a1e88ebc91ae5f57504a9fd9a00
- Branch: main
- Working tree at handoff: has uncommitted changes
- Verification: 12 smoke suites pass on 2026-11-19 (process 26 incl. swimlane checks)
