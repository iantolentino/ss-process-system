# Strata Process & Policy Library System

Internal site for company processes (drawn as swimlane flowcharts) and policies, forms and documents.
PHP 8 + MySQL, no framework. Internal only: no public pages.

## Folders
 
| Folder | What is in it |
|---|---|
| `index.php` | The router: every page goes through it |
| `frontend/` | Pages, shared page parts (components), CSS, JavaScript, logo |
| `backend/` | `bootstrap.php` (settings, database, roles, who can see what) and `services/` (documents, processes, comments, ...); `cron/` jobs |
| `authentication/` | Sign-in, password reset, local quick sign-in accounts |
| `database/` | `migrations/` (database updates, run in order), `migrate.php`, seed scripts for sample data, legacy importers |
| `files/` | Uploaded documents and exports (never committed) |
| `logs/` | Error and mail logs (never committed) |
| `docs/` | Deploy guide, go-live sheet, user guide, security, scaling, data model |
| `tests/` | Smoke tests (bash + curl) against a local copy |

Each folder has its own README with more detail. The data model is in `docs/DATA_MODEL.md`.

## Run it locally (XAMPP)

1. Copy `.env.example` to `.env` and set `APP_ENV=local`, `APP_DEBUG=1`, `DB_USER=root`, `DB_PASS=""`, `APP_URL=http://localhost/process`.
2. Create an empty database, put its name in `DB_NAME`, then run the database updates:
   `C:\xampp\php\php.exe database/migrate.php`
3. Add sample data (local only), in this order: `seed_demo.php`, `seed_hwa.php`, `seed_local_accounts.php`, `seed_mock.php`, `seed_mock_flows.php` (each with `php database/<name>`).
4. Open http://localhost/process. With `APP_ENV=local` the sign-in page shows one quick sign-in button per role. They never show on the live site.

## Showing it to people (local)

`bash database/make_showcase.sh` copies the demo data to `ss_process_showcase` with realistic fictional names and points `.env` at it. Set `QUICK_LOGIN=0` in `.env` to hide the test sign-in buttons.

## Switching databases (local)

Only `DB_NAME` in `.env` changes:

| Database | Use |
|---|---|
| `ss_process_demo` | Browsing and demos, full sample data |
| `ss_process` | Running the smoke tests (they add test rows) |

To run the tests: set `DB_NAME=ss_process`, run the suites (see `tests/README.md`), then set it back to `ss_process_demo`.

## Never committed

`.env` and `.env.*` (except `.env.example`), database files and backups, `_legacy/`, uploads, exports, logs and `deliverables/`. The repository is public.
