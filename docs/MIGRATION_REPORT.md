# Data migration report

## Status
**The migration was written but NOT run.** Your real database was not included in the upload (only `schema.sql` and a sample seeder), so no actual accounts could be migrated or login-tested. Nothing about your records is claimed here.

## What the script does (`database/migrate_from_old.php`)
| Old | New | Notes |
|---|---|---|
| `users` | `users` | username, email, role, account status, names, contact and the **password hash are copied unchanged**. The old system used `password_hash()`, the new one checks with `password_verify()`, so original passwords keep working. |
| `landlord` | `landlord_profile` + `landlord_application` + history | Approved becomes Verified/Approved; Pending and Rejected keep their state and reason. GCash/bank fields become payment instructions. |
| `tenant` | `tenant_profile` | |
| `apartment_building`, `unit` | `building`, `unit`, amenity links, `property_photo` | Photos are copied from the old uploads folder into `backend/storage/uploads/photos`. Unit type is derived from bedrooms, all six durations are enabled. |
| `booking` | `booking` | Occupants and ID fields were not stored per booking in the old system, so they are set to 1 and "Not provided". |
| `rental` | `rental_agreement` | Draft, Active, Expired, Terminated map to Pending Agreement, Active, Completed, Terminated. |
| `rental_bill`, `payment` (rental only), `payment_receipt` | `rental_bill`, `payment`, `payment_receipt` | Proof files are copied to private storage. Statuses are recomputed from dates and amounts. |
| `user_documents` | `verification_document` | Files copied to private storage. Tenant IDs attach to the tenant's latest booking. |
| `announcement` | `announcement` | |

Not migrated by design: maintenance requests, utility bills and utility payments, favorites, lease renewals, old notifications.
Protection: existing emails/usernames in the new database (the seeded sample accounts) are never overwritten or duplicated; the whole run is one transaction (any error rolls back); a marker prevents a second run.

## How to run it
1. **Back up your old database first** (phpMyAdmin > Export, or `mysqldump -u root -p apartment_rental_system > backup_old.sql`).
2. Import `database/rent.sql`.
3. `php database/migrate_from_old.php --old-uploads="C:\path\to\old-project\backend\storage\uploads"`
   (options: `--host --port --user --pass --old-db --new-db`).
4. Read `database/migration_report.txt`: it lists accounts migrated, records skipped, files not found and manual actions.
5. Log in with an old account using its **original** password to confirm.

## Manual actions you may need
- A username that already exists in the new database is skipped and listed in the report; rename one and re-run on a copy.
- Photo/document files missing from the old uploads folder are listed; re-upload them in the app.
- Bookings migrated from the old system have placeholder ID info; tenants provide ID on their next booking.
