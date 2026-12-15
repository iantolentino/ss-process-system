# Session Handoff

## Objective
Strata Process System (PHP 8 + MySQL, cPanel): merged Process Library + Policy Portal (+ document library). Repo: github.com/iantolentino/ss-process-system (public, code only). Owner works ALONE.

## Completed
- To 2026-11-12: feature-complete v1 locally (see PROGRESS.md), approval before publishing, read-and-confirm, search, PDF view. Release plan: MVP Fri 2026-12-11, go-live Tue 2027-01-12, announcement Fri 2027-01-22; break 2026-12-19..2027-01-03.
- 2026-11-16 week 1 closed: Gate 1 passed (scope + MVP agreed verbally, no written sign-off needed). Roles from Sir Bones recorded in deliverables/ROLE_MATRIX.md; scope in deliverables/SCOPE_SHEET.md; weekly reports in deliverables/WEEKLY_TRACKER.md (week 0 and 1 marked USED). Plan doc (Claude Docs) updated to six roles.
- 2026-11-16 week 2 started early: six roles in code (migration 007, committed f3a4fa9, not pushed). All 12 suites + restore drill pass, incl. new tests/roles_smoke.sh (17). Details in the newest PROGRESS.md entry.
- 2026-11-19: Sir Bones answered the 5 open questions (ROLE_MATRIX.md, SCOPE_SHEET.md v1.1). Progress deck for weeks 0+1: deliverables/Week0_Week1_Progress.pptx (no system screens, by owner's wish).
- 2026-11-19: swimlane flowchart (Sir Bones' format) replaces the old list flowchart; HWA sample via database/seed_hwa.php (both DBs); hosting paper deliverables/Hosting_Recommendation.docx. All 12 suites pass. Not committed.

- 2026-11-21: UX round 2 (16 owner items, TODO.md): less text, colours, Back buttons, right side panels, flowchart first, department menu, departments first in search, simpler process editor. Migration 008 (documents.department_id) on both DBs; local mock `database/seed_mock_flows.php` loaded into ss_process_demo. 12 suites pass. Not committed.

- 2026-11-23: week 2 data model review answered (Sir Bones via Ian, ROLE_MATRIX.md). Built private/confidential (migration 009) and comments with @mentions (migration 010) on both DBs; internal only (Workforce/sign-up dropped); mock CEO name replaced. 14 suites pass. Committed 7a959da.

- 2026-11-27: WEEK 2 DONE. Tue-Thu checks caught up today (tracker dates them 27 Nov): README.md (folders, run locally, switch DBs), .env.example notes, fresh install (18 tables, clean), six-role page check, phone-width CSS fix, docs/DATA_MODEL.md v1. 14 suites pass (282). Week 2 update drafted: deliverables/Week2_Update.txt (Ian sends). Next: week 3 per-role walkthroughs.

- 2026-12-01: week 3 started. Walkthroughs: deliverables/WALKTHROUGHS.md; Superadmin + Admin done (P1-P10). `.env` DB_NAME=ss_process_walk for the week (restore ss_process_demo after). Next: Wed Manager + Officer, Thu Executive + Support, Fri fixes.

- 2026-12-04: showcase polish committed; `.env` -> ss_process_showcase (bash database/make_showcase.sh rebuilds it). Next: walkthroughs for the other four roles, demo script for 11 Dec.

- 2026-12-04 (later): approved design applied (docs/REDESIGN.md, preview docs/mockups/merged.html): old layout + Strata logo + Notion-style type/colours, right-column boxes from DB data on every page. 14 suites pass. Not committed; upload zip not rebuilt.
- 2026-12-08: UI round 3 done and committed on branch `ui-round-3` (not merged to main, not pushed): menu drop-downs + pinned account box + hamburger/X, Documents rename, centred start cards, Home layout A, Approvals list, Settings list with pop-ups, readable activity log, handbook sections, checklist edit, aligned Edit/Delete, fonts +2px, GSAP 3.15.1 vendored. 15 suites pass. Open: demo docs are .txt (PDF?), checklist rights (admin-only?).

## Current State
- Read PROGRESS.md first, then TODO.md.
- Local env: `.env` DB_NAME = `ss_process_demo` (demo, for the owner to click through). Tests: switch DB_NAME to `ss_process`, run, switch back. Demo DB `ss_process_demo` also migrated to 007 (copy `.env.demo_active` over `.env` to use it).
- MySQL: the XAMPP panel failed to start it on 16 Nov (stop after crash recovery). Started by hand, checked clean, stopped with `mysqladmin shutdown`. Next start from the panel should work; if not, run `C:\xampp\mysql\bin\mysqld.exe --defaults-file=C:\xampp\mysql\bin\my.ini --console` to see why.
- PHP CLI is at C:\xampp\php (not on PATH in Git Bash: `export PATH=$PATH:/c/xampp/php:/c/xampp/mysql/bin`).

## Decisions
- Roles: superadmin, admin (Ian, Sir Bones), manager, officer, executive, support. Old: admin->admin, policy_owner/process_owner->manager, employee->support.
- One admin approves manager/officer items; superadmin approves private/confidential. Admin only: People & roles, glossary, checklists, change requests. Audit: admin + superadmin. Soft delete only.
- Role holders are added in the app after the system is finished (no name list).

## Blockers (external)
- cPanel access, domain, SMTP mailbox (owner, by Fri 18 Dec).

## Next
- pps-test package ready in deliverables/pps-test/ (owner uploads: UPLOAD_STEPS.md). Then SMTP via Settings > Email (docs/SMTP_SETUP.md). Nothing from 7 Dec committed yet (owner: prepare only).
- LATER (not before the demo, owner decides when): put PPS on the company cPanel at https://stratastaff.com/pps (folder `pps`); DB + migrations 001-012 by hand in phpMyAdmin; first Superadmin without committing a password. Steps: TODO.md "Later: put PPS on cPanel".
- 2026-12-14 week 5 (MVP week, 14-18 Dec) started; weeks 0-4 done (owner). Drafted deliverables/MVP_Announcement.txt and RESTART_NOTES_4JAN.md. Open, all owner/cPanel side: feedback list, before-MVP fixes, clear demo data + real Superadmin, real data, SMTP, host rehearsal, MVP Fri 18 Dec. Week 5 checklist in WEEKLY_TRACKER.md.
- 2026-12-07 week 4: all six role walkthroughs done, P14-P18 fixed, 14 suites pass, not committed. Left this week: process-to-document links on document pages, sample data (roles on steps, real PDFs), demo script + announcement for Fri 11 Dec.
- 2026-12-04 MVP improvements done (document list, search inside files via migration 012 + database/backfill_text.php, Open PDF); not committed. Deploy: migrate.php then backfill_text.php.
- Owner checks the new look on the real app; then commit (frontend, tests/portal+handbook, docs/REDESIGN.md, docs/mockups/merged.html) and rebuild the upload zip.
0. Owner rechecks the site locally, then approves committing everything uncommitted (swimlane, mock data, UX round 2, logo, dark mode, private/confidential, comments, migrations 008-010).
1. Open: internal sign-up page with admin approval, only if the owner wants it (default: admins add people).
2. Later: email for comments and mentions. Await hosting decision by Fri 18 Dec.

## Git Baseline

- Base commit: ec90134f2bdb111d788090e312ed2e85736f3c12
- Branch: ui-round-3
- Working tree at handoff: clean
- Verification: [tests/checks run, or not yet run]
