# UI design (approved 4 Dec 2026)

Approved by the owner after several static previews. The approved preview, with every screen, is `docs/mockups/merged.html`
(opens on its own; sample data only). The live app uses the same look on top of the existing pages.

## What it is
- **Layout kept from the old version:** left sidebar (Start, Find, Admin, Help), the same pages, wording, Back buttons and side panels.
- **Logo:** the Strata Staff logo, 40px high, with "Process & Policy Library System" under it.
- **Type:** the system font stack Notion uses (Segoe UI on Windows, San Francisco on Mac): nothing to download.
  One scale: 13 / 14 / 16 / 18 / 22 / 28 / 36px. Page titles 36px bold; nothing below 13px.
- **Colour:** Notion's warm greys (text `#37352F`, sidebar `#F7F7F5`) and its "select" colours (light background, dark text) for tags:
  document types (Policy blue, Memo orange, Manual purple, Form green), how often, status, departments (dot next to the name).
  Buttons use the logo blue `#094BC1`. Colour never stands alone: every tag and status also says it in words.
- **Right column on wide screens:** every page has a box in the "Library at a glance" style, counted from the database with the
  same visibility rules as the page (helper `glance()` in `frontend/components/app_open.php`).
  Home: Library at a glance · Search: results, documents by type · Policies & forms: by status, review dates · Processes: by how often,
  check-ups · All departments: departments, check-ups · Department: at a glance · Handbook: contents, this department ·
  My checklist: progress, your department · Glossary · Approvals: approvals, staff suggestions · People & roles: accounts, by role ·
  Activity log: today, this month · Help: your account. Below 1200px wide the column drops under the content.
- **Document page:** facts as Notion-style property rows (status, version, effective, department, category, owner, review date, memo fields);
  "What changed" in a blue box, "Read and confirm" in a yellow box; Print in the Actions panel.
- **My checklist:** one list grouped by week, done items struck through, team progress with small bars.
- **Removed (AI-slop clean-up):** rainbow colour per site section, shadows on panels, the GSAP fade-in (script no longer loaded),
  the Inter web font, subtitle lines under page titles, role badge on the Home title.
- **Kept:** dark mode, print styles, the sign-in page with the library photo, every feature, route and form field.

## Tests changed with it
- `tests/portal_smoke.sh`: the version note now also shows under "What changed" (3 lines, was 2).
- `tests/handbook_smoke.sh`: memo "from" is a property row (`Memo from</dt><dd>CEO`).
