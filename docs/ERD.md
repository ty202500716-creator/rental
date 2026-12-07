# Database relationships (ERD) - `rent.sql`

All tables are InnoDB / utf8mb4 with primary keys, foreign keys and indexes. The schema is in 3NF: amenities, unit types and rental durations are reference tables;
photos, documents and status history are separate tables; the responsible landlord of a booking is derived (booking -> unit -> building -> landlord) instead of being stored twice.

```mermaid
erDiagram
  users ||--o| admin_profile : "is"
  users ||--o| landlord_profile : "is"
  users ||--o| tenant_profile : "is"
  landlord_profile ||--|| landlord_application : "has current"
  landlord_application ||--o{ landlord_application_history : "audit trail"
  landlord_application ||--o{ verification_document : "ID files"
  landlord_profile ||--o{ building : owns
  building ||--o{ unit : contains
  building ||--o{ property_photo : "has"
  unit ||--o{ property_photo : "has"
  building }o--o{ amenity : building_amenity
  unit }o--o{ amenity : unit_amenity
  unit }o--|| unit_type : "is of"
  unit }o--o{ rental_duration : unit_rental_duration
  tenant_profile ||--o{ booking : submits
  unit ||--o{ booking : "applied for"
  booking }o--|| rental_duration : "requested"
  booking ||--o{ booking_status_history : "audit trail"
  booking ||--o{ verification_document : "tenant ID"
  booking ||--o| rental_agreement : "becomes"
  rental_agreement }o--|| unit : "for"
  rental_agreement }o--|| tenant_profile : "tenant"
  rental_agreement }o--|| landlord_profile : "landlord"
  rental_agreement ||--o{ rental_bill : "generates"
  rental_bill ||--o{ payment : "paid by"
  payment ||--o| payment_receipt : "issues"
  users ||--o{ notification : receives
  users ||--o{ announcement : "authors (admin)"
  users ||--o{ audit_log : "acts"
```

## Tables

| Area | Table | Purpose |
|---|---|---|
| Users and roles | `users` | One login per person. `role` = Admin / Landlord / Tenant. `account_status` Pending/Active/Suspended/Deactivated/Rejected. Password hash is bcrypt. |
| | `admin_profile`, `landlord_profile`, `tenant_profile` | Role-specific details. Landlord and tenant profiles keep a street line in `address` plus PSGC `region_code`, `province_code`, `city_code`, `barangay_code`. |
| Landlord approval | `landlord_application` | Current approval record: status, ID type/number, reviewing admin, review date, reason. |
| | `landlord_application_history` | Every status change (who, when, note). |
| | `verification_document` | Private ID files for landlord applications and tenant bookings. |
| Properties | `building`, `unit` | Owned by a landlord; unit price is the advertised price only. A building has `address_line` plus the same four PSGC codes; `city` and `province` hold the names copied from those codes. |
| | `unit_type`, `rental_duration`, `amenity` | Reference data. |
| | `building_amenity`, `unit_amenity`, `unit_rental_duration` | Many-to-many links. |
| | `property_photo` | One row per photo file (building OR unit), with sort order (first = main photo). |
| Booking | `booking` | Application with applicant snapshot, dates, duration, occupants, ID, `monthly_rent_snapshot`. |
| | `booking_status_history` | Audit trail of booking decisions. |
| Agreements | `rental_agreement` | Snapshot of agreed rent, deposit, advance months, dates, due day, terms; status Pending Agreement/Active/Expiring/Completed/Terminated. |
| Billing | `rental_bill` | Types: Monthly Rent, Advance Rent, Security Deposit (kept separate). `UNIQUE(agreement_id, bill_type, period_start)` makes duplicate bills impossible. `amount_paid` = sum of VERIFIED payments. |
| Payments | `payment` | Pending Verification / Verified / Rejected, proof file, reviewer, reason, `idempotency_key` (unique) against duplicate submissions. |
| | `payment_receipt` | Receipt number, amount, balance after payment. |
| System | `notification`, `announcement`, `audit_log`, `login_attempt`, `system_state` | In-system notices (read/unread, deep link, de-duplication key), admin announcements, security audit trail, login throttling, billing last-run marker. Reports are computed live from the tables above. |

Removed completely: `maintenance_request`, `utility_bill`, utility bill categories/views, favorites and lease renewals.
