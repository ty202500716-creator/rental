# Files added, updated, removed

## Added / replaced (new project layout)
- `database/rent.sql` (schema + seed), `database/migrate_from_old.php`, `database/ORIGINAL_old_schema.sql` (reference copy of the old schema)
- `backend/src/*` : `bootstrap`, `Db`, `Http` (router, validator), `Upload`, `Services` (Auth, Scope, Notify, Audit), `Billing`, controllers `Account`, `Public`, `Property`, `Booking`, `Agreement`, `Payment`, `Admin`, `Report`, `routes.php`
- `backend/public/index.php` + `.htaccess`, `backend/config/config.php`, `backend/cron/run_billing.php`, `backend/tests/e2e.php`
- `backend/storage/uploads/photos/` (42 seeded property photos), `backend/storage/private/` (IDs and payment proofs, web access denied)
- `frontend/src/*`: `ui`, `router`, `auth`, `api`, `Shell`, `MasterDetail`, `public`, `pages`, `workflow`, `admin`, `properties`, `styles.css`
- `scripts/check-php.sh|ps1`, `docs/*`

## Replaced / removed from the original
- Old backend (controllers, models, services, validators, routes, PSGC location data), old `schema.sql` triggers/procedure/event/view, seeders, old frontend features and CSS, stale `dist/`.
- **Removed features:** Maintenance Requests and Utility Bills (tables, routes, pages, dashboard cards, navigation, forms, reports), plus favorites and lease renewals.
- The original project remains untouched in `backups/ORIGINAL_project_backup_babybaby.zip`.

## Behavior intentionally different from the original
- Login accepts email or username.
- Addresses use a street/house text field plus the Philippine Region > Province > City > Barangay dropdowns (PSGC data in `backend/data/psgc.json.gz`, codes stored in `region_code`, `province_code`, `city_code`, `barangay_code`).
- Notifications are in-system only (no email/SMS).

## Second review (database/process fixes)
- `database/rentalsystem.sql` is replaced by `database/rent.sql`. The old file did not create the location-code columns that the PHP code already used, so a fresh import broke registration, listings, buildings, bookings, agreements and receipts. Demo data now carries real PSGC codes (City of Iligan; Tibanga and Palao), `+63` phone numbers and street-only addresses.
- Booking approval, agreement creation and agreement acceptance refuse a move-in/start date that has already passed.
- `Billing::expireStale()` (part of the throttled billing sync and the cron job) cancels approved bookings with no agreement and agreements that were never accepted once the move-in date passes, with history entries and notifications to both sides.
- The landlord resubmission form is pre-filled with the data already submitted.
- Occupied units can be booked for dates after the current rental ends (the form enforces the earliest date; the server still checks overlaps).
- Date helpers use the local calendar day instead of UTC (a date picker defaulted to yesterday before 8 AM in the Philippines); the booking "Estimated end" no longer shows an invalid date.
