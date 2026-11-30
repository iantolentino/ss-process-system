# Data model v1

MySQL (InnoDB, utf8mb4). Built by `database/migrations/001` to `010`, run in order by `database/migrate.php`.
Checked against a fresh install on 27 Nov 2026: 18 tables, all 10 updates applied (011 added 1 Dec: `change_requests.reply`), a second run changes nothing.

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
| `departments` | Name, short name for links (`slug`), menu order | |
| `users` | Name, email (unique), password hash, role, active, last sign-in | department, position |
| `positions` | Job titles and who holds them; the org chart | department; reports to another position |

### Processes
| Table | What it holds | Links |
|---|---|---|
| `processes` | Name, purpose, owner, how often (daily to yearly, or as needed), process or template, draft/active/archived, visibility, last reviewed | department; creator (`created_by`); current version |
| `process_versions` | Every saved version: number, what changed, approval (pending/approved/rejected) and who decided. `snapshot` holds the whole process as JSON: trigger, inputs, KPI, exceptions, escalation, linked documents and the steps (title, role/swimlane, person, tools, output, time, yes/no decisions and where they go) | process; who saved it |
| `change_requests` | Staff suggestions on a process: open, approved, rejected or done, and the admin's answer (`reply`, needed to reject) | process; who asked; who reviewed |

### Policies, forms and documents
| Table | What it holds | Links |
|---|---|---|
| `documents` | Type (policy, memo, manual, form), title, category, draft/active/archived, visibility, review date, memo fields, whether staff must read and confirm | department (empty = company-wide); owner; current version |
| `document_versions` | Every uploaded file: version number, file path, original name, SHA-256 checksum, size, what changed, effective date, approval and who decided | document; who uploaded it |
| `acknowledgements` | Who confirmed reading which version, and when | person; document version |

### Comments
| Table | What it holds | Links |
|---|---|---|
| `comments` | Comments on a published document or process. A reply points at the first comment of its thread. Edited and removed times are kept | item (`entity` + `entity_id`); writer; first comment of the thread; admin who removed it |
| `comment_mentions` | Who was @mentioned in which comment (shown on their Home page; email later) | comment; person |

### New staff
| Table | What it holds | Links |
|---|---|---|
| `onboarding_items` | Checklist items by week for a department, optionally for one position | department; position; a process or document to read |
| `onboarding_progress` | Which person ticked which item, and when | person; item |
| `glossary` | Terms and their meaning, company-wide or for one department | department |

### Security and history
| Table | What it holds | Links |
|---|---|---|
| `audit_log` | Every change: when, who, what action, which item, before and after (JSON), IP address. Never cleared | person (empty for system jobs) |
| `login_attempts` | Every sign-in attempt (email, IP, success) for the lockout | |
| `password_resets` | Reset links: only a hash of the token is stored; each link expires and works once | person |
| `schema_migrations` | Which database updates have run | |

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
