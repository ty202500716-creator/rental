
-- =====================================================================
--  rent.sql  -  Apartment Rental System (ARS), complete database (schema + demo data)
--  Import:  phpMyAdmin > Import,  or  mysql -u root -p < rent.sql
--  FRESH INSTALL: every table is dropped and recreated, so ALL existing data in the
--  `rentalsystem` database is replaced by the demo data at the bottom of this file.
--  Back up first if you have records you want to keep.
--  This file is the single source of truth for the schema. It already contains the
--  Philippine location-code columns (region/province/city/barangay) that the PHP code
--  reads and writes, so backend/migrations/20261204_add_philippine_location_codes.php
--  is only needed for databases created from older SQL files.
--  Targets MySQL 5.7+/8.x and MariaDB 10.3+.  Creates database `rentalsystem`.
--  Rules (booking overlap, billing, payments) are enforced by the PHP
--  services inside transactions; there are NO triggers/events to configure.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS `rentalsystem` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `rentalsystem`;
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS system_state, login_attempt, audit_log, announcement, notification, payment_receipt, payment,
  rental_bill, rental_agreement, verification_document, booking_status_history, booking, property_photo,
  unit_amenity, unit_rental_duration, unit, building_amenity, building, amenity, unit_type, rental_duration,
  tenant_profile, landlord_application_history, landlord_application, landlord_profile, admin_profile, users;

-- ---------- USERS AND ROLES ----------
-- One row per login. role decides which profile table (admin/landlord/tenant) extends it.
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username       VARCHAR(50)  NOT NULL,
  email          VARCHAR(150) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL COMMENT 'password_hash() bcrypt; migrated hashes are kept as-is',
  role           ENUM('Admin','Landlord','Tenant') NOT NULL,
  account_status ENUM('Pending','Active','Suspended','Deactivated','Rejected') NOT NULL DEFAULT 'Active',
  first_name     VARCHAR(80)  NOT NULL,
  middle_name    VARCHAR(80)  NULL,
  last_name      VARCHAR(80)  NOT NULL,
  contact_number VARCHAR(30)  NOT NULL DEFAULT '',
  profile_photo  VARCHAR(255) NULL,
  last_login_at  DATETIME NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_status (role, account_status)
) ENGINE=InnoDB;

CREATE TABLE admin_profile (
  admin_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  position   VARCHAR(100) NOT NULL DEFAULT 'System Administrator',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_id),
  UNIQUE KEY uq_admin_user (user_id),
  CONSTRAINT fk_admin_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- LANDLORDS AND VERIFICATION ----------
CREATE TABLE landlord_profile (
  landlord_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id              INT UNSIGNED NOT NULL,
  address              VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Street / house details only; the rest comes from the codes below',
  region_code          VARCHAR(10) NULL COMMENT 'PSGC region code (backend/data/psgc.json.gz)',
  province_code        VARCHAR(10) NULL COMMENT 'PSGC province code; NCR for Metro Manila',
  city_code            VARCHAR(10) NULL COMMENT 'PSGC city / municipality code',
  barangay_code        VARCHAR(10) NULL COMMENT 'PSGC barangay code',
  postal_code          VARCHAR(20) NULL,
  date_of_birth        DATE NULL,
  gender               ENUM('Male','Female') NULL,
  occupation           VARCHAR(120) NULL,
  emergency_contact_number VARCHAR(30) NULL,
  bio                  TEXT NULL,
  payment_instructions TEXT NULL COMMENT 'Shown to tenants (GCash number, bank account, etc.)',
  verification_status  ENUM('Unverified','Verified') NOT NULL DEFAULT 'Unverified',
  verified_at          DATETIME NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (landlord_id),
  UNIQUE KEY uq_landlord_user (user_id),
  CONSTRAINT fk_landlord_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Current approval record of a landlord (one per landlord). History is kept separately.
CREATE TABLE landlord_application (
  application_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  landlord_id          INT UNSIGNED NOT NULL,
  status               ENUM('Pending','Under Review','Approved','Rejected','Information Required') NOT NULL DEFAULT 'Pending',
  id_type              VARCHAR(60)  NOT NULL,
  id_number            VARCHAR(80)  NOT NULL,
  submitted_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  reviewed_by_user_id  INT UNSIGNED NULL COMMENT 'Admin who approved/rejected/requested info',
  reviewed_at          DATETIME NULL,
  decision_reason      TEXT NULL,
  info_requested_at    DATETIME NULL,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_application_landlord (landlord_id),
  KEY idx_application_status (status),
  CONSTRAINT fk_app_landlord FOREIGN KEY (landlord_id) REFERENCES landlord_profile(landlord_id) ON DELETE CASCADE,
  CONSTRAINT fk_app_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE landlord_application_history (
  history_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id INT UNSIGNED NOT NULL,
  from_status   VARCHAR(30) NULL,
  to_status     VARCHAR(30) NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  note          TEXT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (history_id),
  KEY idx_hist_app (application_id, created_at),
  CONSTRAINT fk_hist_app FOREIGN KEY (application_id) REFERENCES landlord_application(application_id) ON DELETE CASCADE,
  CONSTRAINT fk_hist_actor FOREIGN KEY (actor_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE tenant_profile (
  tenant_id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id                  INT UNSIGNED NOT NULL,
  address                  VARCHAR(255) NOT NULL DEFAULT '' COMMENT 'Street / house details only',
  region_code              VARCHAR(10) NULL COMMENT 'PSGC region code (backend/data/psgc.json.gz)',
  province_code            VARCHAR(10) NULL COMMENT 'PSGC province code; NCR for Metro Manila',
  city_code                VARCHAR(10) NULL COMMENT 'PSGC city / municipality code',
  barangay_code            VARCHAR(10) NULL COMMENT 'PSGC barangay code',
  postal_code              VARCHAR(20) NULL,
  date_of_birth            DATE NULL,
  gender                   ENUM('Male','Female') NULL,
  occupation               VARCHAR(120) NULL,
  emergency_contact_name   VARCHAR(120) NULL,
  emergency_contact_number VARCHAR(30)  NULL,
  created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tenant_id),
  UNIQUE KEY uq_tenant_user (user_id),
  CONSTRAINT fk_tenant_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- REFERENCE DATA ----------
CREATE TABLE unit_type (
  type_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name    VARCHAR(50) NOT NULL,
  PRIMARY KEY (type_id), UNIQUE KEY uq_unit_type_name (name)
) ENGINE=InnoDB;

CREATE TABLE rental_duration (
  duration_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  label       VARCHAR(40) NOT NULL,
  months      SMALLINT UNSIGNED NULL COMMENT 'NULL for the custom option',
  is_custom   TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (duration_id), UNIQUE KEY uq_duration_label (label)
) ENGINE=InnoDB;

CREATE TABLE amenity (
  amenity_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(80) NOT NULL,
  applies_to ENUM('Building','Unit') NOT NULL,
  PRIMARY KEY (amenity_id), UNIQUE KEY uq_amenity (applies_to, name)
) ENGINE=InnoDB;

-- ---------- BUILDINGS AND UNITS ----------
CREATE TABLE building (
  building_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  landlord_id  INT UNSIGNED NOT NULL,
  name         VARCHAR(150) NOT NULL,
  description  TEXT NULL,
  address_line VARCHAR(255) NOT NULL,
  city         VARCHAR(100) NOT NULL COMMENT 'Name copied from the PSGC city code when saved',
  province     VARCHAR(100) NOT NULL COMMENT 'Name copied from the PSGC province code when saved',
  region_code  VARCHAR(10) NULL COMMENT 'PSGC region code (backend/data/psgc.json.gz)',
  province_code VARCHAR(10) NULL COMMENT 'PSGC province code; NCR for Metro Manila',
  city_code    VARCHAR(10) NULL COMMENT 'PSGC city / municipality code',
  barangay_code VARCHAR(10) NULL COMMENT 'PSGC barangay code',
  latitude     DECIMAL(10,7) NULL,
  longitude    DECIMAL(10,7) NULL,
  floors       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  status       ENUM('Active','Inactive') NOT NULL DEFAULT 'Active' COMMENT 'Inactive buildings are hidden from the public site',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (building_id),
  UNIQUE KEY uq_building_name (landlord_id, name),
  KEY idx_building_city (city, status),
  CONSTRAINT fk_building_landlord FOREIGN KEY (landlord_id) REFERENCES landlord_profile(landlord_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE building_amenity (
  building_id INT UNSIGNED NOT NULL,
  amenity_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (building_id, amenity_id),
  CONSTRAINT fk_ba_building FOREIGN KEY (building_id) REFERENCES building(building_id) ON DELETE CASCADE,
  CONSTRAINT fk_ba_amenity  FOREIGN KEY (amenity_id)  REFERENCES amenity(amenity_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE unit (
  unit_id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  building_id         INT UNSIGNED NOT NULL,
  unit_number         VARCHAR(30) NOT NULL,
  type_id             INT UNSIGNED NOT NULL,
  floor_number        SMALLINT NOT NULL DEFAULT 1,
  description         TEXT NULL,
  monthly_rent        DECIMAL(10,2) NOT NULL COMMENT 'Advertised price; agreements keep their own snapshot',
  bedrooms            TINYINT UNSIGNED NOT NULL DEFAULT 1,
  bathrooms           TINYINT UNSIGNED NOT NULL DEFAULT 1,
  capacity            TINYINT UNSIGNED NOT NULL DEFAULT 2,
  area_sqm            DECIMAL(6,2) NULL,
  availability_status ENUM('Available','Occupied','Unavailable') NOT NULL DEFAULT 'Available'
      COMMENT 'Occupied is set only when an agreement is activated',
  created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (unit_id),
  UNIQUE KEY uq_unit_number (building_id, unit_number),
  KEY idx_unit_search (availability_status, monthly_rent),
  CONSTRAINT fk_unit_building FOREIGN KEY (building_id) REFERENCES building(building_id) ON DELETE CASCADE,
  CONSTRAINT fk_unit_type FOREIGN KEY (type_id) REFERENCES unit_type(type_id)
) ENGINE=InnoDB;

CREATE TABLE unit_amenity (
  unit_id    INT UNSIGNED NOT NULL,
  amenity_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (unit_id, amenity_id),
  CONSTRAINT fk_ua_unit FOREIGN KEY (unit_id) REFERENCES unit(unit_id) ON DELETE CASCADE,
  CONSTRAINT fk_ua_amenity FOREIGN KEY (amenity_id) REFERENCES amenity(amenity_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Which durations a landlord offers for each unit.
CREATE TABLE unit_rental_duration (
  unit_id     INT UNSIGNED NOT NULL,
  duration_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (unit_id, duration_id),
  CONSTRAINT fk_urd_unit FOREIGN KEY (unit_id) REFERENCES unit(unit_id) ON DELETE CASCADE,
  CONSTRAINT fk_urd_duration FOREIGN KEY (duration_id) REFERENCES rental_duration(duration_id)
) ENGINE=InnoDB;

-- Files live in backend/storage/uploads/photos; only the file name is stored.
-- A photo belongs to exactly one building OR one unit.
CREATE TABLE property_photo (
  photo_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  building_id INT UNSIGNED NULL,
  unit_id     INT UNSIGNED NULL,
  file_name   VARCHAR(190) NOT NULL,
  caption     VARCHAR(150) NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (photo_id),
  UNIQUE KEY uq_photo_file (file_name),
  KEY idx_photo_building (building_id, sort_order),
  KEY idx_photo_unit (unit_id, sort_order),
  CONSTRAINT fk_photo_building FOREIGN KEY (building_id) REFERENCES building(building_id) ON DELETE CASCADE,
  CONSTRAINT fk_photo_unit FOREIGN KEY (unit_id) REFERENCES unit(unit_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- BOOKINGS ----------
-- The responsible landlord is derived: booking -> unit -> building -> landlord.
CREATE TABLE booking (
  booking_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  unit_id              INT UNSIGNED NOT NULL,
  tenant_id            INT UNSIGNED NOT NULL,
  first_name           VARCHAR(80) NOT NULL,
  middle_name          VARCHAR(80) NULL,
  last_name            VARCHAR(80) NOT NULL,
  contact_number       VARCHAR(30) NOT NULL,
  move_in_date         DATE NOT NULL,
  move_out_date        DATE NOT NULL COMMENT 'move_in + duration; used for overlap checks',
  duration_id          INT UNSIGNED NOT NULL,
  custom_months        SMALLINT UNSIGNED NULL,
  occupants            TINYINT UNSIGNED NOT NULL DEFAULT 1,
  id_type              VARCHAR(60) NOT NULL,
  id_number            VARCHAR(80) NOT NULL,
  additional_requests  TEXT NULL,
  monthly_rent_snapshot DECIMAL(10,2) NOT NULL COMMENT 'Unit price at submission time (server-set)',
  status               ENUM('Pending','Under Review','Approved','Rejected','Information Required','Converted to Rental','Cancelled') NOT NULL DEFAULT 'Pending',
  decision_reason      TEXT NULL,
  reviewed_by_user_id  INT UNSIGNED NULL,
  reviewed_at          DATETIME NULL,
  created_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (booking_id),
  KEY idx_booking_unit (unit_id, status, move_in_date, move_out_date),
  KEY idx_booking_tenant (tenant_id, status),
  CONSTRAINT fk_booking_unit FOREIGN KEY (unit_id) REFERENCES unit(unit_id),
  CONSTRAINT fk_booking_tenant FOREIGN KEY (tenant_id) REFERENCES tenant_profile(tenant_id),
  CONSTRAINT fk_booking_duration FOREIGN KEY (duration_id) REFERENCES rental_duration(duration_id),
  CONSTRAINT fk_booking_reviewer FOREIGN KEY (reviewed_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE booking_status_history (
  history_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id    INT UNSIGNED NOT NULL,
  from_status   VARCHAR(30) NULL,
  to_status     VARCHAR(30) NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  note          TEXT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (history_id),
  KEY idx_bsh_booking (booking_id, created_at),
  CONSTRAINT fk_bsh_booking FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE,
  CONSTRAINT fk_bsh_actor FOREIGN KEY (actor_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Private files (landlord IDs and booking IDs). Stored outside the public folder.
CREATE TABLE verification_document (
  document_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL COMMENT 'owner who uploaded it',
  application_id INT UNSIGNED NULL,
  booking_id     INT UNSIGNED NULL,
  doc_type       VARCHAR(60) NOT NULL,
  original_name  VARCHAR(190) NOT NULL,
  stored_name    VARCHAR(190) NOT NULL,
  mime_type      VARCHAR(80)  NOT NULL,
  file_size      INT UNSIGNED NOT NULL DEFAULT 0,
  uploaded_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (document_id),
  UNIQUE KEY uq_doc_stored (stored_name),
  KEY idx_doc_app (application_id), KEY idx_doc_booking (booking_id),
  CONSTRAINT fk_doc_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
  CONSTRAINT fk_doc_app FOREIGN KEY (application_id) REFERENCES landlord_application(application_id) ON DELETE CASCADE,
  CONSTRAINT fk_doc_booking FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- RENTAL AGREEMENTS ----------
CREATE TABLE rental_agreement (
  agreement_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_id        INT UNSIGNED NOT NULL,
  unit_id           INT UNSIGNED NOT NULL,
  tenant_id         INT UNSIGNED NOT NULL,
  landlord_id       INT UNSIGNED NOT NULL,
  monthly_rent      DECIMAL(10,2) NOT NULL COMMENT 'Snapshot of the agreed rent; later unit price changes never touch it',
  security_deposit  DECIMAL(10,2) NOT NULL DEFAULT 0,
  advance_months    TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Advance rent months; applied to the LAST months of the term',
  start_date        DATE NOT NULL,
  end_date          DATE NOT NULL,
  duration_months   SMALLINT UNSIGNED NOT NULL,
  due_day           TINYINT UNSIGNED NOT NULL DEFAULT 5 COMMENT 'Day of month rent is due (1-28)',
  terms             TEXT NOT NULL,
  status            ENUM('Pending Agreement','Active','Expiring','Completed','Terminated') NOT NULL DEFAULT 'Pending Agreement',
  tenant_accepted_at DATETIME NULL,
  activated_at      DATETIME NULL,
  ended_reason      VARCHAR(255) NULL,
  created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (agreement_id),
  UNIQUE KEY uq_agreement_booking (booking_id),
  KEY idx_agreement_unit (unit_id, status),
  KEY idx_agreement_tenant (tenant_id, status),
  KEY idx_agreement_landlord (landlord_id, status),
  CONSTRAINT fk_agr_booking FOREIGN KEY (booking_id) REFERENCES booking(booking_id),
  CONSTRAINT fk_agr_unit FOREIGN KEY (unit_id) REFERENCES unit(unit_id),
  CONSTRAINT fk_agr_tenant FOREIGN KEY (tenant_id) REFERENCES tenant_profile(tenant_id),
  CONSTRAINT fk_agr_landlord FOREIGN KEY (landlord_id) REFERENCES landlord_profile(landlord_id)
) ENGINE=InnoDB;

-- ---------- BILLS AND PAYMENTS ----------
-- Security deposit and advance rent are separate bill types (never merged with rent).
-- UNIQUE(agreement, type, period) is what makes automatic generation duplicate-proof.
CREATE TABLE rental_bill (
  bill_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  agreement_id INT UNSIGNED NOT NULL,
  bill_type    ENUM('Monthly Rent','Advance Rent','Security Deposit') NOT NULL DEFAULT 'Monthly Rent',
  period_start DATE NOT NULL,
  period_end   DATE NOT NULL,
  due_date     DATE NOT NULL,
  amount_due   DECIMAL(10,2) NOT NULL,
  amount_paid  DECIMAL(10,2) NOT NULL DEFAULT 0 COMMENT 'Sum of VERIFIED payments only',
  status       ENUM('Upcoming','Due','Partially Paid','Paid','Overdue') NOT NULL DEFAULT 'Upcoming',
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (bill_id),
  UNIQUE KEY uq_bill_period (agreement_id, bill_type, period_start),
  KEY idx_bill_status_due (status, due_date),
  CONSTRAINT fk_bill_agreement FOREIGN KEY (agreement_id) REFERENCES rental_agreement(agreement_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE payment (
  payment_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  bill_id          INT UNSIGNED NOT NULL,
  amount           DECIMAL(10,2) NOT NULL,
  method           ENUM('GCash','Bank Transfer','Cash') NOT NULL,
  reference_number VARCHAR(100) NULL,
  paid_on          DATE NOT NULL,
  proof_stored_name VARCHAR(190) NULL COMMENT 'private file under storage/private',
  proof_original_name VARCHAR(190) NULL,
  status           ENUM('Pending Verification','Verified','Rejected') NOT NULL DEFAULT 'Pending Verification',
  submitted_by_user_id INT UNSIGNED NOT NULL,
  verified_by_user_id  INT UNSIGNED NULL,
  verified_at      DATETIME NULL,
  rejection_reason TEXT NULL,
  idempotency_key  VARCHAR(64) NOT NULL COMMENT 'blocks duplicate submissions of the same form',
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id),
  UNIQUE KEY uq_payment_idem (idempotency_key),
  KEY idx_payment_bill (bill_id, status),
  KEY idx_payment_status (status, created_at),
  CONSTRAINT fk_payment_bill FOREIGN KEY (bill_id) REFERENCES rental_bill(bill_id),
  CONSTRAINT fk_payment_submitter FOREIGN KEY (submitted_by_user_id) REFERENCES users(user_id),
  CONSTRAINT fk_payment_verifier FOREIGN KEY (verified_by_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE payment_receipt (
  receipt_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_id     INT UNSIGNED NOT NULL,
  receipt_number VARCHAR(30) NOT NULL,
  amount         DECIMAL(10,2) NOT NULL,
  balance_after  DECIMAL(10,2) NOT NULL,
  issued_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (receipt_id),
  UNIQUE KEY uq_receipt_payment (payment_id),
  UNIQUE KEY uq_receipt_number (receipt_number),
  CONSTRAINT fk_receipt_payment FOREIGN KEY (payment_id) REFERENCES payment(payment_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- NOTIFICATIONS, ANNOUNCEMENTS, SYSTEM RECORDS ----------
CREATE TABLE notification (
  notification_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  type       VARCHAR(40) NOT NULL,
  title      VARCHAR(150) NOT NULL,
  message    VARCHAR(500) NOT NULL,
  link       VARCHAR(190) NULL COMMENT 'frontend route, e.g. /app/bookings/12',
  dedupe_key VARCHAR(120) NULL COMMENT 'prevents repeating reminders',
  is_read    TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  UNIQUE KEY uq_notification_dedupe (user_id, dedupe_key),
  KEY idx_notification_user (user_id, is_read, created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE announcement (
  announcement_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_user_id  INT UNSIGNED NULL,
  audience        ENUM('All','Landlords','Tenants') NOT NULL DEFAULT 'All',
  title           VARCHAR(150) NOT NULL,
  body            TEXT NOT NULL,
  is_active       TINYINT(1) NOT NULL DEFAULT 1,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (announcement_id),
  KEY idx_announcement (is_active, audience, created_at),
  CONSTRAINT fk_announcement_author FOREIGN KEY (author_user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  audit_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NULL,
  action     VARCHAR(60) NOT NULL,
  entity     VARCHAR(40) NOT NULL,
  entity_id  INT UNSIGNED NULL,
  details    VARCHAR(500) NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (audit_id),
  KEY idx_audit_entity (entity, entity_id), KEY idx_audit_user (user_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE login_attempt (
  attempt_id   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identifier   VARCHAR(150) NOT NULL,
  ip_address   VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id), KEY idx_attempt (identifier, attempted_at)
) ENGINE=InnoDB;

-- Small key/value store (e.g. when billing last ran). Reports are computed live from the tables above.
CREATE TABLE system_state (
  state_key   VARCHAR(60) NOT NULL,
  state_value VARCHAR(190) NOT NULL,
  updated_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (state_key)
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================  SEED DATA  =====================
INSERT INTO unit_type (type_id,name) VALUES (1,'Studio'),(2,'1-Bedroom'),(3,'2-Bedroom'),(4,'3-Bedroom');
INSERT INTO rental_duration (duration_id,label,months,is_custom) VALUES (1,'1 Month',1,0),(2,'3 Months',3,0),(3,'6 Months',6,0),(4,'12 Months (1 Year)',12,0),(5,'24 Months (2 Years)',24,0),(6,'Custom Duration',NULL,1);
INSERT INTO amenity (amenity_id,name,applies_to) VALUES (1,'24/7 Security','Building'),(2,'CCTV','Building'),(3,'Elevator','Building'),(4,'Parking','Building'),(5,'Rooftop Deck','Building'),(6,'Laundry Area','Building'),(7,'Backup Generator','Building'),(8,'Water Tank','Building'),(9,'Garden','Building'),(10,'Fiber Internet Ready','Building'),(11,'Air Conditioning','Unit'),(12,'Furnished','Unit'),(13,'Balcony','Unit'),(14,'Hot Shower','Unit'),(15,'Kitchenette','Unit'),(16,'Washer Space','Unit'),(17,'Refrigerator','Unit'),(18,'Closet / Storage','Unit'),(19,'Study Desk','Unit'),(20,'Cable TV Ready','Unit');
INSERT INTO users (user_id,username,email,password_hash,role,account_status,first_name,middle_name,last_name,contact_number,last_login_at) VALUES
(1,'admin','admin@ars.test','$2y$10$VxbBrHahkT1cWEbAN0X51uwf5HzU0sKFEyoMjSAMDJjlDJdc62/Ge','Admin','Active','Angelica',NULL,'Reyes','+639171234501',NOW()),
(2,'maria.santos','maria.santos@ars.test','$2y$10$Yd9iipdUVLOrJ.okRFwToOS4gifQlvR1fyrt9poQ4OLPUECq6jimO','Landlord','Active','Maria','Luz','Santos','+639171234502',NOW()),
(3,'roberto.delacruz','roberto.delacruz@ars.test','$2y$10$OH0bXF2VW0rAAp6hNqswY.2NVzTUK2YS5Hcx/9J/Da1l9kfoo7Bcq','Landlord','Active','Roberto','Mendoza','Dela Cruz','+639171234503',NOW()),
(4,'tenant.demo','tenant.demo@ars.test','$2y$10$MZH8624EaDadyja0NxT5yeBfLRYHjmuV2SLfLmyL1Q0Z25UOyEfTy','Tenant','Active','Juan',NULL,'Ramos','+639171234504',NOW());
INSERT INTO admin_profile (admin_id,user_id,position) VALUES (1,1,'System Administrator');
INSERT INTO landlord_profile (landlord_id,user_id,address,region_code,province_code,city_code,barangay_code,date_of_birth,bio,payment_instructions,verification_status,verified_at) VALUES
(1,2,'Block 4 Lot 12, Tibanga Heights','100000000','103500000','103504000','103504037','1978-03-14','Property owner for more than 15 years. I keep my buildings clean, secure and well maintained for long-term tenants.','GCash 0917 123 4502 (Maria L. Santos) or BDO Savings 0012 3456 7890. Please include your unit number as reference.','Verified',NOW()),
(2,3,'22 Quezon Avenue','100000000','103500000','103504000','103504016','1982-09-02','Family-run rental business serving students and working professionals near the city center.','GCash 0917 123 4503 (Roberto M. Dela Cruz) or BPI Savings 1234 5678 90.','Verified',NOW());
INSERT INTO landlord_application (application_id,landlord_id,status,id_type,id_number,submitted_at,reviewed_by_user_id,reviewed_at,decision_reason) VALUES
(1,1,'Approved','Driver''s License','N04-12-345678',DATE_SUB(NOW(),INTERVAL 30 DAY),1,DATE_SUB(NOW(),INTERVAL 29 DAY),'Documents verified. Approved by the system administrator.'),
(2,2,'Approved','UMID','CRN-0033-1234567-8',DATE_SUB(NOW(),INTERVAL 28 DAY),1,DATE_SUB(NOW(),INTERVAL 27 DAY),'Documents verified. Approved by the system administrator.');
INSERT INTO landlord_application_history (application_id,from_status,to_status,actor_user_id,note,created_at) VALUES
(1,NULL,'Pending',2,'Application submitted',DATE_SUB(NOW(),INTERVAL 30 DAY)),
(1,'Pending','Approved',1,'Documents verified. Approved by the system administrator.',DATE_SUB(NOW(),INTERVAL 29 DAY)),
(2,NULL,'Pending',3,'Application submitted',DATE_SUB(NOW(),INTERVAL 28 DAY)),
(2,'Pending','Approved',1,'Documents verified. Approved by the system administrator.',DATE_SUB(NOW(),INTERVAL 27 DAY));
INSERT INTO tenant_profile (tenant_id,user_id,address,region_code,province_code,city_code,barangay_code,occupation) VALUES (1,4,'','100000000','103500000','103504000','103504016','Call center agent');
INSERT INTO building (building_id,landlord_id,name,description,address_line,city,province,region_code,province_code,city_code,barangay_code,latitude,longitude,floors,status) VALUES
(1,1,'Santos Residences','A secure four-storey residence in Tibanga, a short ride from MSU-IIT and the city center. Quiet, well lit and managed on site by the owner.','Block 4 Lot 12, Tibanga Heights','City of Iligan','Lanao Del Norte','100000000','103500000','103504000','103504037',8.228,124.2452,4,'Active'),
(2,1,'Garden Flats Tibanga','Low-rise garden apartments with a shared courtyard. Ideal for small families who want green space close to schools and markets.','Purok 3','City of Iligan','Lanao Del Norte','100000000','103500000','103504000','103504037',8.2315,124.249,3,'Active'),
(3,2,'Dela Cruz Apartments','Modern apartments in the heart of Pala-o, walking distance to Gaisano, schools and jeepney routes. Secure gated parking and a rooftop deck.','22 Quezon Avenue','City of Iligan','Lanao Del Norte','100000000','103500000','103504000','103504016',8.2358,124.2433,5,'Active');
INSERT INTO building_amenity (building_id,amenity_id) VALUES (1,1),(1,2),(1,3),(1,4),(1,6),(1,10),(2,2),(2,4),(2,9),(2,8),(2,7),(3,1),(3,2),(3,3),(3,4),(3,5),(3,7),(3,10);
INSERT INTO unit (unit_id,building_id,unit_number,type_id,floor_number,description,monthly_rent,bedrooms,bathrooms,capacity,area_sqm,availability_status) VALUES
(1,1,'101',1,1,'Bright studio with a compact kitchenette and private bathroom. Good for one or two occupants.',6500,0,1,2,22,'Available'),
(2,1,'102',2,1,'One-bedroom unit with a separate sleeping area, living room and full kitchen. Ground floor with easy access.',8500,1,1,2,32,'Available'),
(3,1,'201',3,2,'Spacious two-bedroom with a balcony overlooking the street. Fits a small family or roommates.',12000,2,1,4,48,'Available'),
(4,1,'202',3,2,'Two-bedroom corner unit, partially furnished, with natural light in every room.',12500,2,2,4,52,'Unavailable'),
(5,2,'A1',2,1,'Garden-facing one-bedroom with its own entrance and a small patio.',7800,1,1,2,30,'Available'),
(6,2,'A2',3,1,'Two-bedroom garden flat with a large living area, great for families with children.',10500,2,1,4,45,'Available'),
(7,2,'B1',3,2,'Upper-floor two-bedroom with cross ventilation and a view of the courtyard.',10800,2,1,4,46,'Available'),
(8,2,'B2',1,2,'Efficient studio on the upper floor, quiet and ideal for a single professional.',5800,0,1,1,20,'Available'),
(9,3,'301',1,3,'Fully furnished studio near the elevator with air conditioning and fiber internet ready.',7200,0,1,2,24,'Available'),
(10,3,'302',2,3,'Modern one-bedroom with a full kitchen and a dedicated work corner.',9500,1,1,2,34,'Available'),
(11,3,'401',3,4,'Large two-bedroom with balcony and city view, close to the rooftop deck.',14000,2,2,4,56,'Available'),
(12,3,'501',4,5,'Top-floor three-bedroom penthouse-style unit with two bathrooms, ideal for families.',18500,3,2,6,78,'Available');
INSERT INTO unit_amenity (unit_id,amenity_id) VALUES (1,11),(1,15),(1,14),(1,18),(2,11),(2,14),(2,17),(2,20),(3,11),(3,13),(3,14),(3,17),(3,16),(4,11),(4,12),(4,13),(4,14),(5,14),(5,15),(5,17),(5,18),(6,14),(6,15),(6,16),(6,20),(7,11),(7,14),(7,13),(8,14),(8,15),(8,19),(9,11),(9,12),(9,15),(9,14),(9,19),(10,11),(10,14),(10,17),(10,19),(10,20),(11,11),(11,13),(11,14),(11,17),(11,16),(11,18),(12,11),(12,13),(12,14),(12,17),(12,16),(12,18),(12,20);
INSERT INTO unit_rental_duration (unit_id,duration_id) VALUES (1,1),(1,2),(1,3),(1,4),(1,5),(1,6),(2,1),(2,2),(2,3),(2,4),(2,5),(2,6),(3,2),(3,3),(3,4),(3,5),(3,6),(4,3),(4,4),(4,5),(5,1),(5,2),(5,3),(5,4),(5,5),(5,6),(6,2),(6,3),(6,4),(6,5),(6,6),(7,3),(7,4),(7,5),(8,1),(8,2),(8,3),(8,4),(8,6),(9,1),(9,2),(9,3),(9,4),(9,5),(9,6),(10,1),(10,2),(10,3),(10,4),(10,5),(10,6),(11,2),(11,3),(11,4),(11,5),(11,6),(12,4),(12,5),(12,6);
INSERT INTO property_photo (photo_id,building_id,unit_id,file_name,caption,sort_order) VALUES
(1,1,NULL,'building-1-1.jpg','Santos Residences exterior',0),
(2,1,NULL,'building-1-2.jpg','Santos Residences view',1),
(3,2,NULL,'building-2-1.jpg','Garden Flats Tibanga exterior',0),
(4,2,NULL,'building-2-2.jpg','Garden Flats Tibanga view',1),
(5,3,NULL,'building-3-1.jpg','Dela Cruz Apartments exterior',0),
(6,3,NULL,'building-3-2.jpg','Dela Cruz Apartments view',1),
(7,NULL,1,'unit-1-1.jpg','Unit 101 - Kitchen',0),
(8,NULL,1,'unit-1-2.jpg','Unit 101 - Bathroom',1),
(9,NULL,1,'unit-1-3.jpg','Unit 101 - Kitchen',2),
(10,NULL,2,'unit-2-1.jpg','Unit 102 - Bedroom',0),
(11,NULL,2,'unit-2-2.jpg','Unit 102 - Living area',1),
(12,NULL,2,'unit-2-3.jpg','Unit 102 - Bedroom',2),
(13,NULL,3,'unit-3-1.jpg','Unit 201 - Bathroom',0),
(14,NULL,3,'unit-3-2.jpg','Unit 201 - Kitchen',1),
(15,NULL,3,'unit-3-3.jpg','Unit 201 - Living area',2),
(16,NULL,4,'unit-4-1.jpg','Unit 202 - Living area',0),
(17,NULL,4,'unit-4-2.jpg','Unit 202 - Bedroom',1),
(18,NULL,4,'unit-4-3.jpg','Unit 202 - Kitchen',2),
(19,NULL,5,'unit-5-1.jpg','Unit A1 - Kitchen',0),
(20,NULL,5,'unit-5-2.jpg','Unit A1 - Living area',1),
(21,NULL,5,'unit-5-3.jpg','Unit A1 - Bedroom',2),
(22,NULL,6,'unit-6-1.jpg','Unit A2 - Bedroom',0),
(23,NULL,6,'unit-6-2.jpg','Unit A2 - Kitchen',1),
(24,NULL,6,'unit-6-3.jpg','Unit A2 - Bathroom',2),
(25,NULL,7,'unit-7-1.jpg','Unit B1 - Living area',0),
(26,NULL,7,'unit-7-2.jpg','Unit B1 - Bedroom',1),
(27,NULL,7,'unit-7-3.jpg','Unit B1 - Living area',2),
(28,NULL,8,'unit-8-1.jpg','Unit B2 - Kitchen',0),
(29,NULL,8,'unit-8-2.jpg','Unit B2 - Bathroom',1),
(30,NULL,8,'unit-8-3.jpg','Unit B2 - Kitchen',2),
(31,NULL,9,'unit-9-1.jpg','Unit 301 - Bedroom',0),
(32,NULL,9,'unit-9-2.jpg','Unit 301 - Living area',1),
(33,NULL,9,'unit-9-3.jpg','Unit 301 - Bedroom',2),
(34,NULL,10,'unit-10-1.jpg','Unit 302 - Bathroom',0),
(35,NULL,10,'unit-10-2.jpg','Unit 302 - Kitchen',1),
(36,NULL,10,'unit-10-3.jpg','Unit 302 - Living area',2),
(37,NULL,11,'unit-11-1.jpg','Unit 401 - Living area',0),
(38,NULL,11,'unit-11-2.jpg','Unit 401 - Bedroom',1),
(39,NULL,11,'unit-11-3.jpg','Unit 401 - Kitchen',2),
(40,NULL,12,'unit-12-1.jpg','Unit 501 - Kitchen',0),
(41,NULL,12,'unit-12-2.jpg','Unit 501 - Living area',1),
(42,NULL,12,'unit-12-3.jpg','Unit 501 - Bedroom',2);
INSERT INTO announcement (author_user_id,audience,title,body) VALUES
(1,'All','Welcome to the Apartment Rental System','Browse verified listings, book a unit online and pay your monthly rent with proof of payment. Contact the administrator if you need help with your account.'),
(1,'Landlords','Reminder: verify tenant payments promptly','Tenants are notified once you verify or reject a submitted payment. Please review pending verifications at least once a week.');
INSERT INTO notification (user_id,type,title,message,link) VALUES
(2,'landlord_approved','Landlord account approved','Your landlord application was approved. You can now manage your buildings and units.','/app/dashboard'),
(3,'landlord_approved','Landlord account approved','Your landlord application was approved. You can now manage your buildings and units.','/app/dashboard');
INSERT INTO system_state (state_key,state_value) VALUES ('billing_last_run','2000-01-01 00:00:00');
