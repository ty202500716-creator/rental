# Workflow audit: problems found and what was changed

Source: static review of the original project (`ORIGINAL_project_backup_babybaby.zip`). Items marked **(untested)** are implemented in PHP/SQL that could not be executed
in the build environment; verify with `php backend/tests/e2e.php`.

| # | Problem in the original | Change in the revised system |
|---|---|---|
| 1 | Listing photos were served only to logged-in users, so visitors saw broken images; the homepage used hardcoded Unsplash images | `public/photo` serves property photos to everyone (name-validated, no path traversal). Homepage and listings read buildings, prices and photos from the database. Seeded photos are real files in `backend/storage/uploads/photos`. |
| 2 | Photos stored as JSON arrays in the building/unit rows | `property_photo` table (one row per file, sort order, main photo). Upload validates type/size, rolls back files if the save fails, deletes replaced files, never stores preview URLs. |
| 3 | Upload limits depended on Apache-only settings | Dev server is started with the right `-d upload_max_filesize` flags; `.htaccess` kept for Apache. |
| 4 | Landlord approval had only Pending/Approved/Rejected, no history, ID optional | Pending, Under Review, Information Required, Approved, Rejected; resubmission loop; `landlord_application_history`; ID type, number and file are required; approving admin and date recorded; verification status separate from account status. |
| 5 | Pending landlords were not clearly blocked from property management | Backend gate on every landlord route (`landlord_not_approved`), frontend shows an Application Status page with reason and resubmission form. |
| 6 | Booking lacked duration, occupants, ID fields, "information required", conversion status | Full booking form, 6 duration options (custom needs landlord approval), per-unit configurable durations, confirmation step, statuses Pending, Under Review, Information Required, Approved, Rejected, Converted to Rental, Cancelled, tenant resubmission. |
| 7 | Double booking possible; approval did not recheck availability | Date-overlap check at submission, approval, agreement creation and activation, inside transactions with a row lock on the unit **(untested)**. |
| 8 | Booking could be approved for the wrong landlord only by frontend filtering | Every query is scoped by `Scope::cond` (landlord id / tenant id) in PHP; foreign ids return 404. |
| 9 | Landlord typed the monthly rent into the agreement; no advance rent; no tenant acceptance | Rent is copied server-side from the booking snapshot and cannot be edited; deposit, advance months, due day and terms; tenant accepts; landlord activates; unit becomes Occupied only then. |
| 10 | Rent bills entered manually; overdue depended on a MySQL event that is off by default | Bills are generated automatically on activation and then recurring (`Billing::sync`, throttled, also runnable by cron). Statuses Upcoming/Due/Partially Paid/Paid/Overdue are derived from dates and amounts. No triggers or events required. |
| 11 | Business rules hidden in triggers and a stored procedure | All rules moved into PHP services inside transactions; schema contains no triggers. |
| 12 | Landlord could record cash as already verified; no rejection reason trail | Every payment starts Pending Verification; verify/reject by the owning landlord (or Admin) only; rejection keeps the record and shows the reason; balance changes only on verification; receipt issued; duplicate submission blocked by idempotency key and reference-number check. |
| 13 | Security deposit and advance rent not tracked | Separate bill types with their own payments; agreement page shows required vs paid for each. |
| 14 | Maintenance Requests and Utility Bills present in ~35 files | Removed from schema, backend, frontend, reports and docs. |
| 15 | ID documents lived next to public photos | IDs and payment proofs are in `storage/private` (access denied by `.htaccess`), served only through an authorization check. |
| 16 | No master-detail workspace, emojis in the UI | Reusable master-detail workspace (search, filters, selection highlight, detail tabs, mobile list-to-detail), inline SVG icons, navy/white design system. |
| 17 | No CSRF protection, no login throttling | POSTs require `X-Requested-With`; failed logins throttled; passwords hashed with `password_hash`. |

## Second review (this revision)

Found by reading every backend, frontend and SQL file against each other. PHP and MySQL were still not available, so the SQL was validated with a script (every table, foreign key, seed row and every column name used in the PHP queries), the frontend with a Babel parse and undefined-identifier check, and the PHP edits with a bracket check. Run `php backend/tests/e2e.php` for the real test.

| # | Problem | Fix |
|---|---|---|
| 18 | `rentalsystem.sql` lacked the four location-code columns on `landlord_profile`, `tenant_profile` and `building`, while queries in 7 PHP controllers select or write them. A fresh import failed on register, login profile, listings, building detail, booking, agreement and receipt pages. | New `database/rent.sql` contains the columns; the old file was removed so there is one schema. |
| 19 | Demo data had no location codes, `Iligan City` does not match the PSGC name `City of Iligan` (the edit form could not pre-select it), addresses repeated the city, phones were in the old `09...` format. | Demo rows use PSGC codes, PSGC names, street-only addresses and `+63` numbers. |
| 20 | A booking could be approved, turned into an agreement and accepted after its move-in date, producing instantly overdue bills. | Guards in `BookingController::decide`, `AgreementController::create` and `accept`. |
| 21 | An approved booking without an agreement, or an unaccepted agreement, blocked the unit for those dates forever. | `Billing::expireStale()` cancels them after the move-in date and notifies both sides. |
| 22 | "Occupied until ..." was shown but the Rent button stayed disabled, so the future-booking logic in the server was unreachable. | The button and form allow dates after the current rental ends. |
| 23 | The landlord resubmission form started empty although the data was already stored. | Pre-filled from the application and profile. |
| 24 | `toISOString()` was used for local dates: the date picker's minimum/maximum was yesterday before 8 AM in the Philippines, and the booking detail "Estimated end" produced an invalid date. | `ymd`, `addDays`, `todayStr` and `fdate` in `utils.js` work on the local calendar day. |
| 25 | README said the landlord activates the rental after acceptance; the code (and e2e test) activate it when the tenant accepts. | README corrected. `agreements/activate` is kept (the e2e test calls it) but always rejects, because acceptance already activates the rental. |
