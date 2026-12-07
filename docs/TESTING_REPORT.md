# Testing report (honest status)

The build environment had **no PHP and no MySQL/MariaDB** and no network, so the backend and database could not be executed here. Nothing below is claimed beyond what was actually run.

## Actually verified in the build environment

| Check | How | Result |
|---|---|---|
| All frontend files parse as valid JSX/JS | Babel parser | Pass |
| Every import resolves to a real export; no undefined identifiers | Babel AST script | Pass |
| Frontend bundles for the browser | esbuild (Linux) full bundle with React | Pass, no errors |
| Public pages render without runtime errors: Home, Properties (filters/sort UI), Property Details with unit cards and gallery, Register (landlord form with ID upload), Login | Headless Chromium against a **mock API** | Pass, 0 console/page errors |
| Admin shell, dashboard cards, User Management master-detail (list + detail tabs), Buildings master-detail, Notifications, Announcements | Headless Chromium against a mock API | Pass, 0 errors |
| Mobile (390px): list first, selecting opens detail with a Back button | Headless Chromium screenshots | Pass |
| Seed data: 4 accounts, 3 buildings, 12 units, 42 photo files present, bcrypt hashes generated, SQL text generated consistently with the schema | Generator script | Generated; **not imported** |

Limits of that evidence: the mock API returns canned data, so these runs prove the UI renders and routes correctly, not that the PHP behind it is correct.

## NOT verified here (must be run on your machine)

- Importing `rent.sql` (MySQL 5.7+/8, MariaDB 10.3+).
- Syntax of every PHP file (`sh scripts/check-php.sh` or `scripts\check-php.ps1`).
- All backend behavior: logins, approvals, bookings, double-booking prevention, agreements, automatic billing, payments, uploads, authorization.
- The data migration script against your real database.
- `npm run build` with Vite (esbuild bundling passed, Vite itself could not run because the supplied `node_modules` is Windows-only).

## How to run the real end-to-end test

1. Import `database/rent.sql` (fresh).
2. Start the backend (`npm run dev` in `frontend/` starts PHP on port 8000, or use XAMPP).
3. Run:  `php backend/tests/e2e.php http://localhost:8000/index.php`

The script (about 112 assertions) covers: public listing and photo access, seeded logins, landlord scoping, tenant auto-activation, landlord registration/pending/information required/resubmission/approval, unauthorized access attempts,
photo upload/replace/invalid file, public appearance of new properties, booking routing to the correct landlord only, conflicting booking blocked, agreement creation with rent snapshot, tenant acceptance, activation, occupancy, automatic bills,
duplicate-bill prevention, partial payment, duplicate payment prevention, overpayment rejection, verification, rejection with reason, receipts, dashboards, and termination.

Not covered by the script: overdue status (requires dates in the past), expiry reminders, rejected landlord applications, browser UI clicks, and the migration. Test those manually using the checklist in README.md.

## Static checks run on the second revision (still no PHP/MySQL available)

| Check | Result |
|---|---|
| `rent.sql`: 27 tables parsed, every foreign key target exists, 237 seed rows match their column lists | Pass |
| Every `alias.column` used in `backend/src/*.php` exists in the schema | Pass |
| Seed bcrypt hashes verified against the passwords in README section 6 | Pass (4 of 4) |
| All `frontend/src` files parse (Babel) and reference no undefined identifiers | Pass |
| Bracket balance of edited PHP files | Pass |
| Date helper behaviour (`ymd`, `addDays`, `fdate`) in Node | Pass |

Not run: importing the SQL into a real server, executing any PHP, `vite build`, the e2e script. These are still your first steps.
