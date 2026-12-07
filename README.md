# Apartment Rental System (ARS) - revised

React + Vite frontend, PHP backend, MySQL database. Roles: Admin, Landlord, Tenant.
**Read `docs/TESTING_REPORT.md` first:** the PHP backend and SQL were written without being able to execute them (no PHP/MySQL was available while building). The frontend was bundled and smoke-tested in a browser against a mock API. Run the checks in section 5 before relying on it.

## 1. Requirements
PHP 8.0+ (extensions: pdo_mysql, fileinfo, mbstring, curl for the test script), MySQL 5.7+/8 or MariaDB 10.3+, Node.js 18+.

## 2. Database
1. Open phpMyAdmin > **Import** > choose `database/rent.sql` > Go. (CLI: `mysql -u root -p < database/rent.sql`.) It creates the database `rentalsystem` with sample data. **It drops and recreates every table, so it replaces whatever is in that database** - export a backup first if you need the old records. `rent.sql` is the only schema file: it already contains the Philippine location-code columns that the code reads and writes.
2. Existing data from your old system: **back it up first**, then follow `docs/MIGRATION_REPORT.md` (`php database/migrate_from_old.php`).
3. Only for a database that was created from an *older* SQL file (one without `region_code` / `province_code` / `city_code` / `barangay_code` on `landlord_profile`, `tenant_profile` and `building`): make a database backup first, then run `php backend/migrations/20261204_add_philippine_location_codes.php`. This migration only adds nullable location-code columns to landlord profiles, tenant profiles, and buildings; it does not rewrite existing address or phone values. Legacy addresses remain visible and building city/province values are matched when editing. The local PSGC catalog is bundled in `backend/data/psgc.json.gz`; refresh it with `powershell -File scripts\update-psgc-data.ps1`.

## 3. Backend (PHP)
Edit `backend/config/config.php` or create `backend/config/config.local.php` returning e.g. `['db' => ['user' => 'root', 'pass' => '']]`. **This copy ships a `config.local.php` that sets MySQL port `3307`** - delete it or change the port if your MySQL listens on the default 3306
(or set env vars `DB_HOST DB_PORT DB_NAME DB_USER DB_PASS`). Allowed browser origins are in `allowed_origins`.
- **Easiest:** `npm run dev` (below) also starts PHP on `http://localhost:8000` with the right upload limits.
- **XAMPP:** copy the project into `htdocs`, the API URL becomes `http://localhost/<folder>/backend/public/index.php`; set it in `frontend/.env` (`VITE_API_URL`). Make sure `backend/storage` is writable.
- Optional daily billing job (the app also runs billing automatically when dashboards load): `php backend/cron/run_billing.php`

## 4. Frontend
```
cd frontend
npm install
cp .env.example .env     # set VITE_API_URL if your backend URL differs
npm run dev              # starts PHP (port 8000) and Vite (http://localhost:5173)
```
Production build: `npm run build` (output in `frontend/dist`).

## 5. Verify
1. `sh scripts/check-php.sh` (Windows: `powershell -File scripts\check-php.ps1`) - PHP syntax check of every file.
2. With the app running on a fresh import: `php backend/tests/e2e.php http://localhost:8000/index.php` - full workflow test. Re-import the SQL afterwards for a clean demo.
3. Manual checklist: log in as each role; register a tenant (instantly active); register a landlord (pending, approve as admin); add a building/unit with photos; book a unit as a tenant (redirect through login keeps your unit); approve as landlord; create agreement; accept; activate; pay partially; verify; view receipt; check admin/landlord dashboards.

## 6. Sample accounts (from `rent.sql`; the password hashes were checked against these passwords)
| Role | Email | Username | Password |
|---|---|---|---|
| Admin | admin@ars.test | admin | `Admin@12345` |
| Landlord 1 (approved, verified, active) - Santos Residences, Garden Flats Tibanga | maria.santos@ars.test | maria.santos | `Landlord@123` |
| Landlord 2 (approved, verified, active) - Dela Cruz Apartments | roberto.delacruz@ars.test | roberto.delacruz | `Landlord@456` |
| Tenant (demo, no bookings) | tenant.demo@ars.test | tenant.demo | `Tenant@12345` |

Change these passwords before any real use. Seeded data: 3 buildings, 12 units, 42 photo files in `backend/storage/uploads/photos`. The seeded photos are illustrations (the build environment had no internet to download photographs); landlords can replace them from the app.

## 7. How the workflow runs
Landlord registers (ID required) > Pending > Admin: review / request information / approve / reject > landlord manages properties.
Tenant registers (active immediately) > browses > books (login redirect preserves the unit) > owning landlord reviews (approve / reject / request information) > landlord creates agreement (rent comes from the booking, not typed) > tenant accepts, which activates the rental immediately (unit Occupied, deposit + advance rent + first monthly bill generated, later months generated automatically; there is no separate landlord activation step) > tenant submits payment with proof > landlord (or admin) verifies > balance, history, receipt and dashboards update.
Advance rent covers the last month(s) of the term, so those months are not billed again.

Guards that keep the chain from stalling: a booking cannot be approved, and an agreement cannot be created or accepted, once its move-in/start date has passed (use *Request information* so the tenant picks a new date); an approved booking nobody turned into an agreement, or an agreement the tenant never accepted, is cancelled automatically after the move-in date so the unit is not blocked forever (runs with the billing sync); an occupied unit can be booked for dates after its current rental ends.

## 8. Known limitations
See `docs/TESTING_REPORT.md` and the end of the final summary. Highlights: untested PHP/SQL until you run the checks above; notifications are in-system only; no lease-renewal workflow (expiry reminders only); no security-deposit refund tracking; building coordinates are stored but not editable in the UI.
