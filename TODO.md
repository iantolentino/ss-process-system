# TODO — Strata Staff Process & Policy System

Legend: `[-]` deferred on purpose · `[ ]` todo · `[~]` in progress · `[x]` done · `(?)` needs owner answer

## Open questions (owner)
1. [x] Stack: PHP 8 + MySQL
2. [x] Ponytail = DietrichGebert/ponytail
3. [x] Roles (changed 16 Nov 2026 with Sir Bones): superadmin, admin, manager, officer, executive, support. In code (migration 007). Still to build: private/confidential processes, comments, public staff view; see deliverables/ROLE_MATRIX.md
4. [x] Uploaded files, versioned
5. [x] Old versions stay downloadable forever; retention: backups 30d, app/error logs 90d, audit forever (confirmed)
6. [x] YES review-due dates + dashboard reminder
7. [x] NO acknowledgement UI for now (table kept)
8. [x] Form steps -> auto chart
9. [x] Login required for everything
10. [x] Email/password + reset by SMTP email; SSO later
11. [x] No new data is coming: users are added in the app (People & roles); `database/import_legacy_users.php` is optional. Employee data is never pushed to GitHub
12. [x] Public repo, code only
13. [x] Domain: decided 7 Dec 2026: the system is called **PPS** and lives in a folder on the company cPanel: `https://stratastaff.com/pps` (set `APP_URL`; nothing is hard-coded)
14. [x] Brand: approved design 4 Dec 2026: old layout + Strata logo + Notion-style type and colours (`docs/REDESIGN.md`, preview `docs/mockups/merged.html`)

## Phase 0 — Setup
- [x] Decide stack: PHP 8 + MySQL; ponytail = DietrichGebert/ponytail
- [x] Run AI Nexus installer into project
- [x] git init, .gitignore, remote set (code only, repo public)
- [x] Diff the two `SS_Pol_Portal.html` copies: the `PL Project` one is newer (see docs/LEGACY_NOTES.md)
- [x] Legacy moved to `_legacy/` (git-ignored)

## Phase 1 — Scaffold (folder layout)
```
process/
├─ frontend/        pages, css, js (GSAP mild), components, assets
├─ backend/         bootstrap, services, cron
├─ database/        schema, migrations, seeds, backups/
├─ authentication/  login, sessions, roles/permissions, reset password
├─ files/           uploads/ (policies, forms, manuals), exports/
├─ logs/            app, audit, error, access (rotated)
├─ docs/            architecture, deployment (cPanel), user guide, new-hire guide
├─ tests/
├─ _legacy/         original user files
├─ _brain/          AI Nexus
├─ PROGRESS.md  TODO.md  README.md
```
- [x] Create folders + README per folder (purpose, how to debug)
- [x] Config via `.env` (never committed) + `.env.example`
- [x] Router: front controller `index.php` with a page whitelist

## Phase 2 — Database
- [x] `users` (name, middle, last, email, hash, role, active, last_login, department, position)
- [x] `departments`
- [x] `positions` (title, dept, reports_to)
- [x] Document types (policy, memo, manual, form) are fixed in code; categories are free text on the document
- [x] `documents` (type, title, category, owner, status, review_due, current_version_id, memo fields)
- [x] `document_versions` (version no., file path, hash, changelog, effective_date, uploaded_by): never overwritten
- [x] `processes` (dept, name, purpose, owner position, cadence, kind, status, current_version_id)
- [x] `process_versions` hold the whole process (steps, who, tools, decisions) as JSON, one row per version
- [x] `change_requests` (from the ticketing page)
- [x] `acknowledgements` table kept; no screen for it (owner said no for now)
- [x] `audit_log` (who, what, entity, before/after JSON, IP, timestamp), append-only
- [x] `login_attempts`, `password_resets`
- [x] Migration runner + seed (`database/migrate.php`, `seed.php`)
- [x] Backup script `backend/cron/backup.php` (DB + uploads, 30-day prune, non-zero exit on failure); log cleanup `backend/cron/clean_logs.php`

## Phase 3 — Authentication
- [x] Login page (legacy design reused)
- [x] Secure sessions (httpOnly, SameSite, CSRF)
- [x] Password hashing + lockout (5 fails / 15 min)
- [x] Forgot/reset password (1h token, single use; local dev logs the link, production uses mail())
- [x] Role helpers: require_login(), require_role() (apply per route as pages are built)
- [x] Admin: user management (add/edit/disable; last-admin + self-demotion guards)
- [x] Log: login, logout, reset (audit_log + logs/)

## Phase 4 — Policy Portal (own page)
- [x] Landing with 4 tabs: Policies · Memos · Manuals · Forms
- [x] Browse: search, category filter, status, shows version + effective + review due
- [x] Document detail: version history table + download any version + activity timeline
- [x] Upload new document / new version (version no., effective date, change summary required)
- [x] Edit metadata (logged with before/after)
- [x] Archive instead of delete (restore = set active)
- [x] Compare versions (dates, size, change note; line diff for .txt/.csv; other types: download both)
- [x] Review-due dates + dashboard "Reviews due" panel
- [x] Read and confirm (acknowledgements): per-document switch, button for staff, "who has confirmed" for editors, list on Home (2026-11-12)
- [x] Approval before publishing: non-admin uploads and active process saves wait for an admin (`/approvals`, migration 006)
- [x] Document owner changeable by admins; PDF view in the browser; one search box (`/search`)
- [x] Memos: from, audience, expiry (migration 002; expired badge)
- [x] Forms: downloadable + category (same as other types)
- [-] Optional protected/no-copy viewer: deferred (not needed for launch)
- [x] SharePoint link field

## Phase 5 — Process Library (own page + flow)
- [x] Department grid (12) → department page → process list → process detail
- [x] Easy add process: guided form, no code (duplicate-from-template NOT done)
- [x] Add/edit steps: order (move up/down), who (position + name), what, tools, output, yes/no decision with "No → go to step N"
- [x] Auto flowchart (HTML/CSS, printable; "No" branch shown as a label; PNG/PDF = browser print)
- [x] Positions per department ("Who's who") + "People involved" per process + hierarchy chart
- [x] New-hire view: `/handbook` (printable packet incl. glossary) + `/onboarding` per-department/per-position checklist with progress + manager team view + dashboard cards
- [x] Link processes ↔ policies/forms/manuals (pick on process form; shown on process page + handbook; archived ones hidden)
- [x] Version history for processes (every save = new version, old versions viewable)
- [x] Change request workflow (open → approved/rejected/done; no email notification yet)
- [x] "Last reviewed" date + Mark reviewed (per-department owner = process_owner role)
- [x] Migrated 46 legacy processes (279 steps) as v1 via database/import_legacy_processes.php

## Phase 6 — Logging & audit (priority)
- [x] Central logger: log_line() daily files app/audit/error
- [x] audit_log writes on login/logout/reset, users, documents, processes, positions, change requests, exports
- [x] Admin Audit page: filter by user/record type/action/record #/date, paging, field-level changes, CSV export (export itself audited, formula-safe)
- [x] File logs: daily `app-`, `error-`, `audit-` files, never passwords or tokens (web access log is the host's own)
- [x] Timeline on each document (Activity); processes show version history
- [x] Debug mode switch via `.env` APP_DEBUG (documented in DEPLOY.md)

## Phase 7 — Frontend polish
- [x] Shared CSS/JS with design tokens; restyled to a shadcn/ui look (plain CSS, zinc theme) with a left sidebar layout (2026-11-11)
- [x] GSAP mild: page fade-in, card stagger, panel slide — respect `prefers-reduced-motion`
- [x] Keyboard accessible (skip link, focus outline, current page marked), print styles; responsive layout exists but is not re-checked on a phone
- [x] Empty and error states (friendly 400/403/404 pages, "nothing here yet" messages)

## Phase 8 — Quality & security
- [x] Upload validation (extension allow-list, 20 MB, content-type check, random stored name, served only through the PHP download page)
- [x] Input validation + output escaping (XSS), prepared statements (SQLi), CSRF
- [x] Security headers, HTTPS redirect block ready in `.htaccess`, no CORS `*`
- [x] Tests: auth, permissions, versioning, audit, approval (11 smoke suites + restore drill); GitHub checks PHP syntax on every push (`.github/workflows/php-lint.yml`)
- [-] Process review dates and reminders: not needed. Owner confirmed (2026-11-12) the check is the admin approving what a department uploads, which the approval step already does
- [x] Accessibility pass (axe-core: 0 violations on 10 signed-in pages; not tested with a real screen reader or the public sign-in pages)

## Phase 9 — Deployment (cPanel)
- [x] `docs/DEPLOY.md`: DB, code (git or zip), .env, PHP limits, migrate/seed, cron, HTTPS, verify checklist, restore, troubleshooting
- [x] `.htaccess`: routing + deny internals, dotfiles (keeps .well-known), config/source file types; HTTPS redirect block ready to uncomment
- [~] Staging check on subdomain before go-live (owner)
- [x] Rollback + restore steps documented (restore drill on the real host still TODO)

## Phase 10 — Handover
- [x] Admin guide, editor guide, new-hire guide (docs/GUIDE.md)
- [x] Seed realistic sample data (`seed_demo.php`, `seed_templates.php`, `seed_samples.php`)
- [x] Push to GitHub `iantolentino/ss-process-system` (code only: no db, no uploads, no `.env`)

## Recommendations (extra, not requested)
- Document owners + review reminders so policies don't silently go stale
- "Effective date" separate from "uploaded date" (policies often take effect later)
- Read-receipts/acknowledgements for compliance
- Global search across policies AND processes
- Glossary/acronyms page for new hires
- Per-process "last verified by" stamp
- Export a department's processes as a single PDF onboarding packet
- Weekly automatic DB + files backup, and a restore drill

## UX round 2 (owner feedback 2026-11-21): simpler, less text, colour, side panels
- [x] 1 Home: remove the home search box (sidebar has search)
- [x] 2 Home: remove the "This site shows how every department..." sentence
- [x] 3 Home: remove "Waiting for you", "Find something", "Add or update"; keep "Please read and confirm" and "Documents to review"
- [x] 4 Colour per section (processes, policies, departments, glossary) and per document type / department, instead of more text
- [x] 5 Sidebar brand: "Strata Staff Process & Policy Library System"
- [x] 6 Sidebar search: matching departments shown first, before documents
- [x] 7 Sign-in left panel: shorter, says what the system gives
- [x] 8 Processes page: remove intro text and the in-page search
- [x] 9 Department page: Back button (no crumbs), no intro text, no cadence chips, department menu: Processes / Policies & forms / People
- [x] 10 Process page: Back button, flowchart first, Edit / Confirm still correct / Remove / Print in a right side panel, clearer "About" box (owner, starts when, how often, version, last checked)
- [x] 11 Mock data: a swimlane process with 5-15 people in every department; still edited with the normal form
- [x] 12 New process page: simpler, less text, clear shapes, icons, colour
- [x] 13 Document page: Back button; Upload new version, Edit details or archive, Activity in a right side panel
- [x] 14 All departments: remove intro text; how-often tabs become a filter dropdown
- [x] 15 Glossary: small "Add a term" button beside the search box
- [x] 16 Looked for UX / ponytail skills: none in the skill catalog; applied the rules by hand (less text, colour, side panels, Back buttons)

## Weeks 3-4: from the data model review (Sir Bones via Ian, 2026-11-23)
- [x] Private / confidential processes and documents (confidential = creator + Superadmin; private = creator's department + Admins + Superadmin; change requested from Superadmin, logged)
- [x] Comments on published processes and documents, with @mentions (commenter edits = "edited", only Admin deletes, all logged)
- [-] Email on comments / mentions: later, not MVP
- [x] Internal only: no Workforce role, public view or self sign-up (nothing to remove: never built). Admins add people
- [x] Mock data: real name replaced (CEO = Paolo Reyes) in seed_mock_flows.php and the demo DB
- [-] Internal sign-up page: not needed (owner, 7 Dec). New accounts come from Claude as a ready SQL insert for phpMyAdmin (password hash made on this computer, never committed)

## Test copy on cPanel this week: https://stratastaff.com/pps-test (prepared 7 Dec, not uploaded)
- [x] Package in `deliverables/pps-test/` (git-ignored): `upload/` (code + demo files + `.env`), `pps_test_database.sql` (demo data, one phpMyAdmin import), `ACCOUNTS.txt` (private), `UPLOAD_STEPS.md`
- [x] One account per role with temporary passwords; every older account locked (their passwords are public in the repo)
- [x] Each copy keeps its own sign-in (cookie path + session tied to the copy), so pps-test and pps can share the domain
- [x] Settings page: own password; Select Theme (5 themes, light and dark); developer-only Email (SMTP), password stored encrypted (`APP_KEY`), see `docs/SMTP_SETUP.md`
- [ ] Owner: make the real database `<cpaneluser>_pps` and import the demo data (DATABASE_PREP.md), upload (UPLOAD_STEPS.md), hand out accounts
- [ ] After the Fri 11 Dec demo: clear the demo data (`pps_clear_demo_data.sql`, checked locally), delete demo files, make the Superadmin real
- [ ] Mailbox + SMTP on the Settings page (with Claude)

## Dates (owner, 7 Dec)
- [ ] Tue 8 Dec: pps-test on cPanel with the demo data and demo accounts; link + accounts to testers = beta / prototype test (learn what users need); the 6 role accounts are shared, testers keep the passwords (owner, 7 Dec)
- [ ] 8-10 Dec: add testers' UI requests and features
- [ ] Fri 11 Dec: full demo with the demo data; after it, clear the database (`pps_clear_demo_data.sql`) and start adding real data
- [ ] Next week: more real data
- [ ] Fri 18 Dec: MVP

## Later: the real copy at https://stratastaff.com/pps (owner decides when)
Same database as pps-test, cleared after the demos (`deliverables/pps-test/DATABASE_PREP.md` parts 3-4): no migration-by-migration import and no hand-made first Superadmin.
- [ ] Code: upload into `public_html/pps`, the same contents as pps-test's `upload/`
- [ ] `.env`: copy pps-test's, change `APP_URL` to `https://stratastaff.com/pps`, keep `APP_KEY` (unlocks the saved SMTP password)
- [ ] Writable: `logs/` and `files/uploads/`; check `/pps/.env`, `/pps/database/`, `/pps/files/uploads/` give 403
- [ ] Test on the server: add a person, upload a document, approve it, search a word inside it, download it, read-and-confirm
- [ ] Cron jobs (cPanel > *Cron Jobs*): backup, clean logs, review notices (`docs/DEPLOY.md`)
- [ ] Remove or lock `pps-test`, so two sites don't write to one database
- [-] Text backfill (`database/backfill_text.php`): not needed; the demo data already has the text and new uploads are read on upload


## UI round 3 (owner, 8 Dec 2026)
- [x] Sidebar: **Processes** opens a drop-down list of departments (no more "all processes" page to click through)
- [x] Processes page with no department picked: only a centred **Add new process** button; it asks for the department
- [x] Rename "Policies & forms" to **Documents** everywhere
- [x] Sidebar: **Documents** opens a drop-down: Policies, Memos, Manuals, Forms; the "All types" tab goes
- [x] Documents page with no type picked: only a centred **Add document** button; the type must be chosen first
- [x] All departments: only the "Processes per department" table, with Departments + Process check-ups on the right
- [x] Glossary: pages (Previous / Next)
- [x] People & roles: edit/add in a modal sliding in from the right, not a growing box on the page
- [x] Activity log: plain words (field names, department/position names) instead of raw codes and JSON
- [x] Settings: two columns so Select Theme is smaller
- [x] Help: better page (quick links, filter box, grouped questions, new menu names)
- [x] Menu (owner, later 8 Dec): Processes / Documents open their page; the arrow ▸ opens the list under them (GSAP slide once `frontend/js/vendor/gsap.min.js` is added); no scroll bar, a soft shadow at the bottom shows there is more
- [x] Every font size +2px (owner changed from +4): 15/16/18/20/24/30/38; menu 280px, right column 340px. Flowchart box text left as is (fixed box sizes)
- [x] GSAP 3.15.1 in `frontend/js/vendor/gsap.min.js` (official npm package via jsDelivr): menu lists slide open, start cards rise in; off for reduced motion
- [x] One chevron icon for every drop-down / open-close (menu, summaries, select boxes) instead of the ▸ text arrow
- [x] Processes and Documents start pages: centred card with counts, Add button, department links / four type tiles
- [x] Home "Read & confirm" rows: newest first (the 20-row limit cut off new ones; also fixed the flaky approval_smoke check)
- [x] Activity log moved into Settings (admins); the log page links back to Settings
- [x] Account box (name, Sign out, dark/light) stays at the bottom of the menu while it scrolls; shadow on it when more is below
- [x] Add new process: Existing department or New department (admins; logged; tests in process_smoke)
- [x] Bigger avatar circles (menu 40px, lists 30px); Approvals is one list (oldest first) with Approve / Reject-with-reason
- [x] Home page: owner chose A ("Today's to-do") from `docs/mockups/home-options.html`; built with the site's own panels, badges, colours and themes
- [x] Demo documents are real-looking files now (8 Dec): 27 PDF (letterhead, document control box, numbered sections, revision history), 4 Word forms, 2 Excel forms; made by `database/demo_files/make_demo_files.py`, applied with `apply_demo_files.php` (also run by `make_showcase.sh`). Search reads them (PDF reader fixed: no line break before `endstream`; check `tests/doctext_check.php`)
- [x] pps-test rebuilt 8 Dec: `pps_test_database.sql` re-exported (19 tables, 29 documents, 69 processes, 13 migrations; checked by importing into a fresh DB) and `upload/` has today's code + the 33 new files
- [x] Small screens: hamburger icon opens the menu; X (or Esc, or a tap outside) closes it
- [x] Approvals: right-side boxes removed; Settings: one list (Activity log first, Password, Theme, Email for the developer), each opens a pop-up; "ask nobody" note removed
- [x] My department (handbook): each process is a numbered box, section titles have a line, Contents marks the part you are reading
- [x] My checklist: "How this checklist works" note (staff and admin wording)
- [ ] Checklist: may staff add their own items, or managers edit their department's list? (asked 8 Dec; today only admins edit, agreed 16 Nov)
- [x] Document opened from a department's Documents tab: Back returns to that department (Documents tab open)
- [x] "Onboarding checklist" button in each department's Actions; Help: "Find the onboarding checklist"
- [x] Checklist items: Edit (pop-up, logged before/after, admin only; tests in features_smoke). Glossary Edit also a pop-up. Edit/Delete/Remove buttons: one right-aligned pair site-wide, delete in red
- [x] Right-side boxes all in the "Your account" style (Home's Library at a glance + New this week changed); Home department tiles equal height; Documents/Processes start-card wording; menu logo + search stick to the top with a shadow when scrolled; bigger reject-reason box; Glossary 10 per page with "Showing x–y of N" + page numbers (shared pager); every pop-up fades in
- [x] Right-side boxes: none taller than "Your account" (420px); long ones (document Activity, handbook Contents) scroll inside with the title kept visible
- [x] Documents: 10 per page in each type list (Policies, Memos, Manuals, Forms)
- [x] Department page Back returns to the page you came from (Referrer-Policy now same-origin: still never sent to other sites)
- [x] Help rebuilt again: "Start here" steps by role, "Where things are" menu map, answers updated to the current menu; search hides the rest while typing
- [x] Page links: "Showing x–y of N" once, below every list (Documents, Glossary, People & roles, Activity log); numbers hidden when there is one page; People & roles 10 per page
- [x] Home "Needs you today": first 5 rows, then "Show all N" (unfolds in place) and, for admins, "See all N waiting for approval"
- [x] One button size site-wide (36px, 16px text): small buttons, link-buttons, Edit toggles, pager and menu ☰/✕ all match (sign-in page keeps its larger button); to-do footer buttons centred
- [x] Help: "Start here" and "Where things are" are one-column lists in one box (like Settings), buttons on the right
- [x] Help is one column of lists: Start here, Where things are, Questions, Words, Who can do what, About you, Ask an admin (with Email buttons); no right-hand boxes
- [x] UI review fixes (8 Dec): one date style "21 Nov 2026" everywhere (`short_date()`); Approvals as cards on phones; all buttons one lighter size (32px); every Back link reads "Back" and returns where you came from; Home to-do colours calmer (red only for overdue)
- [x] Department page: Onboarding checklist is a 4th tab (opens in place, week by week; buttons to tick / edit); admins can Delete department, only when empty (logged; tests in process_smoke)
- [x] Department checklist tab: admins add / edit / delete items in place (pop-ups) and see team progress; staff tick their items in place; back to #checklist after each change. Shared form `frontend/components/checklist_form.php` (also used by the checklist page, whose Add is now a pop-up too)
- [x] 8 Dec: cPanel database `sscomadmin_pps` + user `sscomadmin_pps_admin` created, demo data imported (204 queries). Package now goes straight to **/pps** (not pps-test): `deliverables/pps-test/pps.zip` (115 files, `.env` set for /pps; only DB_PASS to fill on the server). Guide: `deliverables/pps-test/UPLOAD_STEPS.md`. After the demo: clear data in place, no move.
- [x] Favicon: the Strata icon only (no words), cut from the logo: favicon.ico (root), frontend/assets/favicon.png + apple-touch-icon.png, linked in components/head.php (every page and sign-in). In pps.zip; update zip deliverables/pps-test/pps-favicon-update.zip
- [x] 9 Dec: owner tested the database and took a backup in cPanel; all work pushed to GitHub main (28ca5ee). SMTP moved out of week 4. Feedback list: none yet
- [x] 9 Dec: "Used in processes" box on every document page (published processes that link the document, visibility rules applied; tests in process_smoke). Update zip: deliverables/pps-test/pps-used-in-processes-update.zip
