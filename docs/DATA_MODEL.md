# Data model v1.1

MySQL / MariaDB (InnoDB, utf8mb4). Built by `database/migrations/001` to `013`, run in order by `database/migrate.php`,
which records each one in `schema_migrations` and skips it next time.
Checked on 8 Dec 2026: **19 tables** (18 from the migrations + `schema_migrations`), **30 foreign keys**, all 13 updates applied.

**Where to start:** this page for the tables, `database/README.md` for the scripts, `docs/SECURITY.md` for who may see what.
**Changing the database:** never edit an applied migration; add the next numbered file (`014_….sql`) with a comment saying why,
then add the change to this page.

## The rules behind it (Sir Bones, 19 and 23 Nov 2026)

- **One department and one role per person.** An admin moves a person to another department when needed.
- **Six roles:** superadmin, admin, manager, officer, executive, support. Admins (and the Superadmin) manage people; managers and officers create and edit in their own department; executive and support read.
- **Who can see an item** (`visibility` on documents and processes):
  - `everyone`: all signed-in staff.
  - `private`: the item's department, the admins and the Superadmin (and its creator).
  - `confidential`: its creator and the Superadmin only.
  - Only the Superadmin approves private and confidential items, and only the Superadmin changes visibility.
- **Processes and documents are never overwritten or deleted.** Every change makes a new version; old versions stay; items are archived, not deleted. People are turned off (`active = 0`), not deleted. Comments are marked removed, the text is kept.
- **Small reference items can be deleted:** checklist items, glossary terms and org chart positions. Each deletion writes the old content to the activity log first.
- **History is kept forever:** versions and the activity log are never cleared.
- **Read and confirm is per person:** one row per person per document version.
- **Internal only:** every page needs a sign-in; there is no public view.

## Tables

### People and structure
| Table | What it holds | Links |
|---|---|---|
| `departments` | Name, short name for links (`slug`), menu order. Admins can add one from Processes > Add new process (logged) | |
| `users` | Name, email (unique), password hash, role, active, last sign-in | department, position |
| `positions` | Job titles and who holds them; the org chart | department; reports to another position |

### Processes
| Table | What it holds | Links |
|---|---|---|
| `processes` | Name, purpose, owner, how often (daily to yearly, or as needed), process or template, draft/active/archived, visibility, last reviewed | department; creator (`created_by`); current version |
| `process_versions` | Every saved version: number, what changed, approval (pending/approved/rejected) and who decided. `snapshot` holds the whole process as JSON: trigger, inputs, KPI, exceptions, escalation, linked documents and the steps (title, role/swimlane, person, tools, output, time, yes/no decisions and where they go) | process; who saved it |
| `change_requests` | Staff suggestions on a process: open, approved, rejected or done, and the admin's answer (`reply`, needed to reject) | process; who asked; who reviewed |

### Documents (policies, memos, manuals, forms)
| Table | What it holds | Links |
|---|---|---|
| `documents` | Type (policy, memo, manual, form), title, category, draft/active/archived, visibility, review date, memo fields, whether staff must read and confirm | department (empty = company-wide); owner; current version |
| `document_versions` | Every uploaded file: version number, file path, original name, SHA-256 checksum, size, what changed, effective date, approval and who decided. `content_text` holds the words found inside the file, for search (012) | document; who uploaded it |
| `acknowledgements` | Who confirmed reading which version, and when | person; document version |

### Comments
| Table | What it holds | Links |
|---|---|---|
| `comments` | Comments on a published document or process. A reply points at the first comment of its thread. Edited and removed times are kept | item (`entity` + `entity_id`); writer; first comment of the thread; admin who removed it |
| `comment_mentions` | Who was @mentioned in which comment (shown on their Home page; email later) | comment; person |

### New staff
| Table | What it holds | Links |
|---|---|---|
| `onboarding_items` | Checklist items by week (0 = ongoing) for a department, optionally for one position. Admins add, edit and delete them (all logged) | department; position; a process or document to read |
| `onboarding_progress` | Which person ticked which item, and when | person; item |
| `glossary` | Terms and their meaning, company-wide or for one department | department |

### Security and history
| Table | What it holds | Links |
|---|---|---|
| `audit_log` | Every change: when, who, what action, which item, before and after (JSON), IP address. Never cleared | person (empty for system jobs) |
| `login_attempts` | Every sign-in attempt (email, IP, success) for the lockout | |
| `password_resets` | Reset links: only a hash of the token is stored; each link expires and works once | person |
| `schema_migrations` | Which database updates have run (made by `migrate.php`, not by a migration file) | |
| `app_settings` | Settings changed in the app (today: email/SMTP). A value here wins over `.env`; the SMTP password is stored encrypted with `APP_KEY` (013) | who changed it (`updated_by`, not enforced) |

## The updates, in order

| File | What it did |
|---|---|
| `001_init.sql` | People, departments, positions, documents and versions, processes and versions, change requests, audit log, sign-in tables |
| `002_memo_fields.sql` | Memo fields on documents (from, audience, expires) |
| `003_onboarding_glossary.sql` | Onboarding checklist and progress, glossary |
| `004_scaling_indexes.sql` | Indexes for long lists and search |
| `005_cadence_templates.sql` | How often a process runs; process templates |
| `006_approval_ack.sql` | Approval on versions; read-and-confirm |
| `007_six_roles.sql` | The six roles (old role names moved over) |
| `008_document_department.sql` | A document can belong to a department |
| `009_visibility.sql` | Everyone / private / confidential |
| `010_comments.sql` | Comments and @mentions |
| `011_request_reply.sql` | The admin's answer to a staff suggestion |
| `012_document_text.sql` | Words inside each file, for search |
| `013_app_settings.sql` | Settings saved from the app |

## How the main parts connect

```
departments ─┬─ users ── positions (org chart: reports_to)
             ├─ processes ── process_versions (snapshot = steps and swimlanes)
             │       └─ change_requests
             ├─ documents ── document_versions ── acknowledgements (per person)
             ├─ onboarding_items ── onboarding_progress (per person)
             └─ glossary
comments (on a document or a process) ── comment_mentions
audit_log: one row for every change anywhere
```

## Notes

- `documents.current_version_id` and `processes.current_version_id` point at the live version. They are set by the code, not enforced by the database (a version needs its document first).
- Uploaded files live in `files/uploads/<document id>/`, outside the database. The checksum in `document_versions` proves a file has not changed.
- The visibility filter is one function in `backend/bootstrap.php` (`secret_sql`, `can_see`), used by every list, search, download and the activity log.
- `comments` points at its item with `entity` (`document` or `process`) + `entity_id`, so the database cannot enforce that link; the code checks it. `audit_log` works the same way.
- A process's steps live in `process_versions.snapshot` (JSON), one whole copy per version, so any old version shows exactly as it was. To read steps in SQL use `JSON_EXTRACT(snapshot, '$.steps')`.
- Names: tables are plural, lower case; links are `<thing>_id`; who did something is `created_by` / `uploaded_by` / `decided_by` / `updated_by`.
  Time columns grew over time: `created_at` / `updated_at` on most tables, `uploaded_at` on document versions, plain `at` on `audit_log` and `login_attempts`. New tables should use `created_at` / `updated_at`.
- Text sorting: 16 tables use `utf8mb4_general_ci`; `comments`, `comment_mentions` and `schema_migrations` use `utf8mb4_unicode_ci` (the server default when they were made). It does not break anything; a later migration can make them the same.
- The activity log shows field names in plain words (`frontend/pages/audit.php`, `FIELD_WORDS`). When you add a column that is logged, add its label there too.
