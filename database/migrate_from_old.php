<?php
/**
 * Migrates accounts and records from the OLD database (apartment_rental_system) into the NEW one (rentalsystem).
 *
 *   1. Import rent.sql first (creates the new schema + sample data).
 *   2. Run:   php database/migrate_from_old.php --old-uploads="C:\path\to\old\backend\storage\uploads"
 *      Options: --host=127.0.0.1 --port=3306 --user=root --pass= --old-db=apartment_rental_system --new-db=rentalsystem
 *
 * - Usernames, emails, roles, account statuses and password hashes are copied unchanged, so existing logins keep working
 *   (the old system used password_hash(), which the new system verifies with password_verify()).
 * - Existing emails/usernames in the new database (the seeded sample accounts) are never overwritten or duplicated.
 * - Maintenance requests, utility bills/payments, favorites, lease renewals and old notifications are NOT migrated.
 * - The script runs once (it records a marker). Everything is in one transaction: any error rolls the database back.
 * - A human-readable report is written to database/migration_report.txt.
 */
if (PHP_SAPI !== 'cli') { exit("Run this script from the command line.\n"); }
$o = getopt('', ['host::', 'port::', 'user::', 'pass::', 'old-db::', 'new-db::', 'old-uploads::', 'force']);
$host = $o['host'] ?? '127.0.0.1'; $port = $o['port'] ?? '3306'; $user = $o['user'] ?? 'root'; $pass = $o['pass'] ?? '';
$oldDb = $o['old-db'] ?? 'apartment_rental_system'; $newDb = $o['new-db'] ?? 'rentalsystem';
$oldUploads = rtrim($o['old-uploads'] ?? (__DIR__ . '/../../backend/storage/uploads'), '/\\');
$newPhotos = __DIR__ . '/../backend/storage/uploads/photos'; $newPrivate = __DIR__ . '/../backend/storage/private';
foreach ([$newPhotos, $newPrivate] as $d) if (!is_dir($d)) mkdir($d, 0775, true);
$opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
try {
  $old = new PDO("mysql:host=$host;port=$port;dbname=$oldDb;charset=utf8mb4", $user, $pass, $opt);
  $new = new PDO("mysql:host=$host;port=$port;dbname=$newDb;charset=utf8mb4", $user, $pass, $opt);
} catch (Throwable $e) { exit("Cannot connect: " . $e->getMessage() . "\n"); }

$rep = ['ok' => [], 'skip' => [], 'fail' => [], 'note' => []]; $count = [];
$inc = function ($k, $n = 1) use (&$count) { $count[$k] = ($count[$k] ?? 0) + $n; };
$q = fn($pdo, $sql, $p = []) => ($s = $pdo->prepare($sql)) && $s->execute($p) ? $s : null;
$all = fn($pdo, $sql, $p = []) => $q($pdo, $sql, $p)->fetchAll();
$tableExists = fn($pdo, $t) => (bool)$pdo->query("SHOW TABLES LIKE " . $pdo->quote($t))->fetch();

if (!isset($o['force']) && $new->query("SELECT 1 FROM system_state WHERE state_key = 'migration_from_old'")->fetch()) exit("Migration already ran on this database. Use --force to run again (may create duplicates).\n");

function months_between($a, $b) { $d1 = new DateTime($a); $d2 = new DateTime($b); $diff = $d1->diff($d2); return max(1, $diff->y * 12 + $diff->m + ($diff->d >= 15 ? 1 : 0)); }
function add_months($date, $m) { $d = new DateTimeImmutable($date); $day = (int)$d->format('j'); $f = $d->modify('first day of this month')->modify("+$m month"); return $f->setDate((int)$f->format('Y'), (int)$f->format('n'), min($day, (int)$f->format('t')))->format('Y-m-d'); }
function parse_list($v) { if ($v === null || $v === '') return []; $j = json_decode($v, true); if (is_array($j)) return array_values(array_filter(array_map('strval', $j))); return array_values(array_filter(array_map('trim', explode(',', $v)))); }
function find_file($base, $rel) { if (!$rel) return null; foreach ([$base . '/' . $rel, $base . '/' . basename($rel), $base . '/photos/' . basename($rel), dirname($base) . '/' . ltrim($rel, '/\\')] as $c) if (is_file($c)) return $c; return null; }
function ext_of($p) { $e = strtolower(pathinfo($p, PATHINFO_EXTENSION)); return in_array($e, ['jpg', 'jpeg', 'png', 'webp', 'pdf']) ? ($e === 'jpeg' ? 'jpg' : $e) : 'jpg'; }

$copied = [];
try {
  $new->beginTransaction();
  $umap = []; $lmap = []; $tmap = []; $amap = []; $bmap = []; $unitmap = []; $bookmap = []; $rentmap = []; $billmap = []; $paymap = [];

  /* ---- users ---- */
  foreach ($all($old, 'SELECT * FROM users ORDER BY user_id') as $u) {
    $email = strtolower(trim($u['email']));
    $ex = $q($new, 'SELECT user_id FROM users WHERE email = ?', [$email])->fetch();
    if ($ex) { $umap[$u['user_id']] = (int)$ex['user_id']; $rep['skip'][] = "User {$u['username']} <$email>: email already exists in new database; mapped to existing account (not duplicated)."; $inc('users_skipped'); continue; }
    $un = $u['username']; if ($q($new, 'SELECT 1 FROM users WHERE LOWER(username) = ?', [strtolower($un)])->fetch()) { $rep['skip'][] = "User $un <$email>: username already taken in new database; account NOT migrated (manual action: rename one of them)."; $inc('users_skipped'); continue; }
    $q($new, 'INSERT INTO users (username, email, password_hash, role, account_status, first_name, middle_name, last_name, contact_number, profile_photo, last_login_at, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
      [$un, $email, $u['password_hash'], $u['role'], $u['account_status'], $u['first_name'], $u['middle_name'], $u['last_name'], $u['contact_number'] ?: '', null, $u['last_login_at'], $u['created_at']]);
    $umap[$u['user_id']] = (int)$new->lastInsertId(); $inc('users_migrated');
    $rep['ok'][] = "User {$u['username']} ({$u['role']}, {$u['account_status']}) migrated with original password hash.";
    if ($u['profile_photo']) { $f = find_file($oldUploads, $u['profile_photo']); if ($f) { $nm = 'avatar-m' . $umap[$u['user_id']] . '.' . ext_of($f); copy($f, "$newPhotos/$nm"); $copied[] = "$newPhotos/$nm"; $q($new, 'UPDATE users SET profile_photo = ? WHERE user_id = ?', [$nm, $umap[$u['user_id']]]); } }
  }
  $admins = $new->query("SELECT user_id FROM users WHERE role = 'Admin'")->fetchAll();
  foreach ($admins as $a) if (!$new->query('SELECT 1 FROM admin_profile WHERE user_id = ' . (int)$a['user_id'])->fetch()) $new->exec('INSERT INTO admin_profile (user_id) VALUES (' . (int)$a['user_id'] . ')');

  /* ---- landlords ---- */
  foreach ($all($old, 'SELECT * FROM landlord ORDER BY landlord_id') as $l) {
    $nu = $umap[$l['user_id']] ?? null; if (!$nu) { $rep['fail'][] = "Landlord #{$l['landlord_id']}: its user account was not migrated."; continue; }
    $ex = $q($new, 'SELECT landlord_id FROM landlord_profile WHERE user_id = ?', [$nu])->fetch();
    if ($ex) { $lmap[$l['landlord_id']] = (int)$ex['landlord_id']; $rep['skip'][] = "Landlord #{$l['landlord_id']}: already has a profile in the new database."; continue; }
    $pi = []; if (!empty($l['gcash_number'])) $pi[] = 'GCash: ' . $l['gcash_number']; if (!empty($l['bank_name'])) $pi[] = trim("Bank: {$l['bank_name']} {$l['bank_account_name']} {$l['bank_account_number']}"); if (!empty($l['accepts_cash'])) $pi[] = 'Cash accepted';
    $addr = $l['complete_address'] ?: $l['street_address'] ?: '';
    $ver = $l['verification_status'] === 'Approved' ? 'Verified' : 'Unverified';
    $q($new, 'INSERT INTO landlord_profile (user_id, address, date_of_birth, bio, payment_instructions, verification_status, verified_at) VALUES (?,?,?,?,?,?,?)', [$nu, $addr, $l['date_of_birth'], null, $pi ? implode("\n", $pi) : null, $ver, $ver === 'Verified' ? ($l['reviewed_at'] ?: date('Y-m-d H:i:s')) : null]);
    $lmap[$l['landlord_id']] = $nl = (int)$new->lastInsertId();
    $st = ['Approved' => 'Approved', 'Rejected' => 'Rejected'][$l['verification_status']] ?? 'Pending';
    $rev = $l['reviewed_by'] ? ($umap[$l['reviewed_by']] ?? null) : null;
    $q($new, 'INSERT INTO landlord_application (landlord_id, status, id_type, id_number, reviewed_by_user_id, reviewed_at, decision_reason) VALUES (?,?,?,?,?,?,?)', [$nl, $st, $l['id_type'] ?: 'Not provided', $l['id_number'] ?: 'Not provided', $rev, $l['reviewed_at'], $l['rejection_reason']]);
    $aid = (int)$new->lastInsertId(); $amap[$l['landlord_id']] = $aid;
    $q($new, 'INSERT INTO landlord_application_history (application_id, from_status, to_status, actor_user_id, note) VALUES (?,?,?,?,?)', [$aid, null, $st, $rev, 'Migrated from the previous system']);
    // keep account status consistent with approval status
    if ($st === 'Approved') $q($new, "UPDATE users SET account_status = 'Active' WHERE user_id = ? AND account_status = 'Pending'", [$nu]);
    if ($st === 'Pending') $q($new, "UPDATE users SET account_status = 'Pending' WHERE user_id = ? AND account_status = 'Active'", [$nu]);
    $inc('landlords_migrated'); $rep['ok'][] = "Landlord #{$l['landlord_id']} migrated (application status: $st).";
  }
  /* ---- tenants ---- */
  foreach ($all($old, 'SELECT * FROM tenant ORDER BY tenant_id') as $t) {
    $nu = $umap[$t['user_id']] ?? null; if (!$nu) { $rep['fail'][] = "Tenant #{$t['tenant_id']}: its user account was not migrated."; continue; }
    $ex = $q($new, 'SELECT tenant_id FROM tenant_profile WHERE user_id = ?', [$nu])->fetch();
    if ($ex) { $tmap[$t['tenant_id']] = (int)$ex['tenant_id']; continue; }
    $q($new, 'INSERT INTO tenant_profile (user_id, address, date_of_birth, occupation, emergency_contact_name, emergency_contact_number) VALUES (?,?,?,?,?,?)', [$nu, $t['complete_address'] ?: $t['street_address'] ?: '', $t['date_of_birth'], $t['occupation'], $t['emergency_contact_name'], $t['emergency_contact_number']]);
    $tmap[$t['tenant_id']] = (int)$new->lastInsertId(); $inc('tenants_migrated');
  }
  // users with Landlord/Tenant role but no profile row in the old DB
  foreach ($umap as $oldId => $nid) {
    $r = $new->query('SELECT role FROM users WHERE user_id = ' . (int)$nid)->fetch();
    if ($r['role'] === 'Tenant' && !$new->query('SELECT 1 FROM tenant_profile WHERE user_id = ' . (int)$nid)->fetch()) { $new->exec('INSERT INTO tenant_profile (user_id) VALUES (' . (int)$nid . ')'); $rep['note'][] = "Tenant user #$nid had no profile row; an empty profile was created."; }
  }

  /* ---- buildings & units ---- */
  $amenityId = function ($name, $scope) use ($new, $q) { $r = $q($new, 'SELECT amenity_id FROM amenity WHERE applies_to = ? AND LOWER(name) = LOWER(?)', [$scope, $name])->fetch(); if ($r) return (int)$r['amenity_id']; $q($new, 'INSERT INTO amenity (name, applies_to) VALUES (?,?)', [mb_substr($name, 0, 80), $scope]); return (int)$new->lastInsertId(); };
  $copyPhotos = function ($list, $col, $oid, $prefix) use ($q, $new, $oldUploads, $newPhotos, &$copied, &$rep, $inc) {
    $n = 0; foreach ($list as $i => $rel) { $f = find_file($oldUploads, $rel); if (!$f) { $rep['fail'][] = "Photo file not found for $prefix #$oid: $rel (copy it into backend/storage/uploads/photos and re-upload from the app)."; continue; }
      $nm = "$prefix-m$oid-" . ($i + 1) . '.' . ext_of($f); copy($f, "$newPhotos/$nm"); $copied[] = "$newPhotos/$nm";
      $q($new, "INSERT INTO property_photo ($col, file_name, sort_order) VALUES (?,?,?)", [$oid, $nm, $i]); $n++; $inc('photos_migrated'); } return $n; };
  foreach ($all($old, 'SELECT * FROM apartment_building ORDER BY building_id') as $b) {
    $nl = $lmap[$b['landlord_id']] ?? null; if (!$nl) { $rep['fail'][] = "Building #{$b['building_id']} {$b['building_name']}: landlord not migrated."; continue; }
    $name = $b['building_name']; $ex = $q($new, 'SELECT building_id FROM building WHERE landlord_id = ? AND name = ?', [$nl, $name])->fetch();
    if ($ex) { $bmap[$b['building_id']] = (int)$ex['building_id']; $rep['skip'][] = "Building '$name' already exists for this landlord."; continue; }
    $q($new, 'INSERT INTO building (landlord_id, name, description, address_line, city, province, floors, status) VALUES (?,?,?,?,?,?,?,?)',
      [$nl, $name, $b['description'], $b['street_address'] ?: $b['complete_address'] ?: 'Not provided', $b['city'] ?: 'Not provided', $b['province'] ?: 'Not provided', max(1, (int)$b['floor_count']), $b['status'] === 'Inactive' || $b['deactivated_by_admin'] ? 'Inactive' : 'Active']);
    $nb = (int)$new->lastInsertId(); $bmap[$b['building_id']] = $nb; $inc('buildings_migrated');
    foreach (parse_list($b['amenities']) as $a) $q($new, 'INSERT IGNORE INTO building_amenity (building_id, amenity_id) VALUES (?,?)', [$nb, $amenityId($a, 'Building')]);
    $copyPhotos(parse_list($b['photos']), 'building_id', $nb, 'building');
  }
  $types = ['Studio' => 1, '1-Bedroom' => 2, '2-Bedroom' => 3, '3-Bedroom' => 4];
  foreach ($all($old, 'SELECT * FROM unit ORDER BY unit_id') as $u) {
    $nb = $bmap[$u['building_id']] ?? null; if (!$nb) { $rep['fail'][] = "Unit #{$u['unit_id']} {$u['unit_number']}: building not migrated."; continue; }
    $ex = $q($new, 'SELECT unit_id FROM unit WHERE building_id = ? AND unit_number = ?', [$nb, $u['unit_number']])->fetch();
    if ($ex) { $unitmap[$u['unit_id']] = (int)$ex['unit_id']; $rep['skip'][] = "Unit {$u['unit_number']} already exists in its building."; continue; }
    $bed = (int)$u['bedrooms']; $tid = $bed <= 0 ? $types['Studio'] : ($bed == 1 ? $types['1-Bedroom'] : ($bed == 2 ? $types['2-Bedroom'] : $types['3-Bedroom']));
    $q($new, 'INSERT INTO unit (building_id, unit_number, type_id, floor_number, description, monthly_rent, bedrooms, bathrooms, capacity, area_sqm, availability_status) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
      [$nb, $u['unit_number'], $tid, (int)$u['floor_number'], $u['description'], $u['monthly_rent'], $bed, max(1, (int)$u['bathrooms']), max(2, $bed * 2), $u['floor_area_sqm'], $u['deactivated_by_admin'] ? 'Unavailable' : $u['availability_status']]);
    $nu = (int)$new->lastInsertId(); $unitmap[$u['unit_id']] = $nu; $inc('units_migrated');
    foreach (parse_list($u['amenities']) as $a) $q($new, 'INSERT IGNORE INTO unit_amenity (unit_id, amenity_id) VALUES (?,?)', [$nu, $amenityId($a, 'Unit')]);
    foreach ([1, 2, 3, 4, 5, 6] as $d) $q($new, 'INSERT INTO unit_rental_duration (unit_id, duration_id) VALUES (?,?)', [$nu, $d]);
    $copyPhotos(parse_list($u['photos']), 'unit_id', $nu, 'unit');
  }

  /* ---- bookings ---- */
  $bookingFor = []; $bkStatus = ['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled', 'Completed' => 'Converted to Rental'];
  $rentals = $all($old, 'SELECT * FROM rental'); $rentalByBooking = []; foreach ($rentals as $r) if ($r['booking_id']) $rentalByBooking[$r['booking_id']] = $r;
  $mkBooking = function ($unitNew, $tenantNew, $in, $out, $status, $reason, $rent, $created) use ($q, $new, $inc) {
    $tu = $new->query('SELECT u.first_name, u.last_name, u.contact_number, tp.tenant_id FROM tenant_profile tp JOIN users u ON u.user_id = tp.user_id WHERE tp.tenant_id = ' . (int)$tenantNew)->fetch();
    $m = months_between($in, $out); $dur = [1 => 1, 3 => 2, 6 => 3, 12 => 4, 24 => 5][$m] ?? 6; $out = add_months($in, $m);
    $q($new, 'INSERT INTO booking (unit_id, tenant_id, first_name, last_name, contact_number, move_in_date, move_out_date, duration_id, custom_months, occupants, id_type, id_number, monthly_rent_snapshot, status, decision_reason, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$unitNew, $tenantNew, $tu['first_name'], $tu['last_name'], $tu['contact_number'] ?: '-', $in, $out, $dur, $dur === 6 ? $m : null, 1, 'Not provided', 'Not provided', $rent, $status, $reason, $created]);
    $id = (int)$new->lastInsertId(); $q($new, 'INSERT INTO booking_status_history (booking_id, from_status, to_status, note) VALUES (?,?,?,?)', [$id, null, $status, 'Migrated from the previous system']); $inc('bookings_migrated'); return $id;
  };
  foreach ($all($old, 'SELECT * FROM booking ORDER BY booking_id') as $b) {
    $nu = $unitmap[$b['unit_id']] ?? null; $nt = $tmap[$b['tenant_id']] ?? null; if (!$nu || !$nt) { $rep['fail'][] = "Booking #{$b['booking_id']}: unit or tenant not migrated."; continue; }
    $r = $rentalByBooking[$b['booking_id']] ?? null; $rent = $r['monthly_rent'] ?? $new->query('SELECT monthly_rent FROM unit WHERE unit_id = ' . (int)$nu)->fetchColumn();
    $in = $r['start_date'] ?? $b['preferred_move_in_date']; $out = $r['end_date'] ?? ($b['preferred_move_out_date'] ?: add_months($in, 12));
    $status = $r ? 'Converted to Rental' : ($bkStatus[$b['booking_status']] ?? 'Pending');
    $bookmap[$b['booking_id']] = $mkBooking($nu, $nt, $in, date('Y-m-d', strtotime($out . ' +1 day')), $status, $b['rejection_reason'], $rent, $b['created_at']);
  }

  /* ---- rentals -> agreements ---- */
  $rStatus = ['Draft' => 'Pending Agreement', 'Active' => 'Active', 'Expired' => 'Completed', 'Terminated' => 'Terminated'];
  foreach ($rentals as $r) {
    $nu = $unitmap[$r['unit_id']] ?? null; $nt = $tmap[$r['tenant_id']] ?? null; if (!$nu || !$nt) { $rep['fail'][] = "Rental #{$r['rental_id']}: unit or tenant not migrated."; continue; }
    $bk = $bookmap[$r['booking_id']] ?? $mkBooking($nu, $nt, $r['start_date'], date('Y-m-d', strtotime($r['end_date'] . ' +1 day')), 'Converted to Rental', null, $r['monthly_rent'], $r['created_at']);
    $ll = (int)$new->query('SELECT b.landlord_id FROM unit u JOIN building b ON b.building_id = u.building_id WHERE u.unit_id = ' . (int)$nu)->fetchColumn();
    $st = $rStatus[$r['rental_status']] ?? 'Pending Agreement'; $months = months_between($r['start_date'], date('Y-m-d', strtotime($r['end_date'] . ' +1 day')));
    $live = $st !== 'Pending Agreement';
    if ($new->query("SELECT 1 FROM rental_agreement WHERE booking_id = " . (int)$bk)->fetch()) continue;
    $q($new, 'INSERT INTO rental_agreement (booking_id, unit_id, tenant_id, landlord_id, monthly_rent, security_deposit, advance_months, start_date, end_date, duration_months, due_day, terms, status, tenant_accepted_at, activated_at, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$bk, $nu, $nt, $ll, $r['monthly_rent'], $r['security_deposit'] ?: 0, 0, $r['start_date'], $r['end_date'], $months, min(28, max(1, (int)$r['due_day'])), $r['terms'] ?: 'Migrated agreement. Original terms were not recorded.', $st, $live ? $r['created_at'] : null, $live ? $r['created_at'] : null, $r['created_at']]);
    $rentmap[$r['rental_id']] = (int)$new->lastInsertId(); $inc('agreements_migrated');
    if (in_array($st, ['Active'])) $q($new, "UPDATE unit SET availability_status = 'Occupied' WHERE unit_id = ?", [$nu]);
  }
  // units flagged Occupied in the old DB without a live rental become Available
  $fixed = $new->exec("UPDATE unit SET availability_status = 'Available' WHERE availability_status = 'Occupied' AND NOT EXISTS (SELECT 1 FROM rental_agreement a WHERE a.unit_id = unit.unit_id AND a.status IN ('Active','Expiring'))");
  if ($fixed) $rep['note'][] = "$fixed unit(s) were marked Occupied without an active rental and were set to Available.";

  /* ---- bills, payments, receipts ---- */
  foreach ($all($old, 'SELECT * FROM rental_bill ORDER BY rental_bill_id') as $b) {
    $ag = $rentmap[$b['rental_id']] ?? null; if (!$ag) { $rep['fail'][] = "Bill #{$b['rental_bill_id']}: agreement not migrated."; continue; }
    $ps = date('Y-m-01', strtotime($b['billing_month'])); $ps = date('Y-m-d', strtotime($b['billing_month']));
    $pe = date('Y-m-d', strtotime(add_months($ps, 1) . ' -1 day'));
    $s = $q($new, "INSERT IGNORE INTO rental_bill (agreement_id, bill_type, period_start, period_end, due_date, amount_due, amount_paid, status) VALUES (?, 'Monthly Rent', ?,?,?,?,?, 'Upcoming')", [$ag, $ps, $pe, $b['due_date'], $b['amount_due'], $b['amount_paid']]);
    if ($s->rowCount() !== 1) { $rep['skip'][] = "Bill #{$b['rental_bill_id']}: duplicate billing period for the same agreement; skipped."; continue; }
    $billmap[$b['rental_bill_id']] = (int)$new->lastInsertId(); $inc('bills_migrated');
  }
  $pm = ['Pending' => 'Pending Verification', 'Verified' => 'Verified', 'Rejected' => 'Rejected'];
  foreach ($all($old, "SELECT * FROM payment ORDER BY payment_id") as $p) {
    if (empty($p['rental_bill_id']) || ($p['bill_category'] ?? 'Rental') !== 'Rental') { $inc('payments_skipped_utility'); continue; }
    $bid = $billmap[$p['rental_bill_id']] ?? null; if (!$bid) { $rep['fail'][] = "Payment #{$p['payment_id']}: bill not migrated."; continue; }
    $tuid = $new->query('SELECT tp.user_id FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id WHERE b.bill_id = ' . (int)$bid)->fetchColumn();
    $proof = null; $proofOrig = null; if (!empty($p['proof_file'])) { $f = find_file($oldUploads, $p['proof_file']); if ($f) { $proof = 'proof-m' . $p['payment_id'] . '.' . ext_of($f); copy($f, "$newPrivate/$proof"); $copied[] = "$newPrivate/$proof"; $proofOrig = basename($p['proof_file']); } else $rep['fail'][] = "Payment #{$p['payment_id']}: proof file not found ({$p['proof_file']})."; }
    $q($new, 'INSERT INTO payment (bill_id, amount, method, reference_number, paid_on, proof_stored_name, proof_original_name, status, submitted_by_user_id, verified_by_user_id, verified_at, rejection_reason, idempotency_key, created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$bid, $p['amount_paid'], $p['payment_method'], $p['reference_number'], $p['payment_date'] ?: substr($p['created_at'], 0, 10), $proof, $proofOrig, $pm[$p['payment_status']] ?? 'Pending Verification', $tuid, ($p['verified_by'] ? ($umap[$p['verified_by']] ?? null) : null), $p['verified_at'], $p['rejection_reason'], 'migrated-' . $p['payment_id'], $p['created_at']]);
    $paymap[$p['payment_id']] = (int)$new->lastInsertId(); $inc('payments_migrated');
  }
  foreach ($all($old, 'SELECT * FROM payment_receipt') as $r) {
    $np = $paymap[$r['payment_id']] ?? null; if (!$np) continue;
    $no = $r['receipt_number']; if ($new->query('SELECT 1 FROM payment_receipt WHERE receipt_number = ' . $new->quote($no))->fetch()) $no .= '-M';
    $bal = $new->query('SELECT b.amount_due - b.amount_paid FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id WHERE p.payment_id = ' . (int)$np)->fetchColumn();
    $q($new, 'INSERT INTO payment_receipt (payment_id, receipt_number, amount, balance_after, issued_at) VALUES (?,?,?,?,?)', [$np, $no, $r['amount_received'], $bal, $r['issued_at']]); $inc('receipts_migrated');
  }
  // recompute bill statuses from the amounts and dates
  $t = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+7 days'));
  $q($new, "UPDATE rental_bill SET status = CASE WHEN amount_paid >= amount_due THEN 'Paid' WHEN due_date < ? THEN 'Overdue' WHEN amount_paid > 0 THEN 'Partially Paid' WHEN due_date <= ? THEN 'Due' ELSE 'Upcoming' END", [$t, $soon]);

  /* ---- documents (landlord IDs, tenant IDs) ---- */
  if ($tableExists($old, 'user_documents')) foreach ($all($old, 'SELECT * FROM user_documents ORDER BY document_id') as $d) {
    if (!empty($d['is_sample'])) { $inc('documents_skipped_sample'); continue; }
    $nu = $umap[$d['user_id']] ?? null; if (!$nu) continue; $f = find_file($oldUploads, $d['file_path']);
    if (!$f) { $rep['fail'][] = "Document #{$d['document_id']} ({$d['original_filename']}): file not found; user must re-upload."; continue; }
    $role = $new->query('SELECT role FROM users WHERE user_id = ' . (int)$nu)->fetchColumn(); $app = null; $bk = null;
    if ($role === 'Landlord') { $app = $new->query('SELECT a.application_id FROM landlord_application a JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id WHERE lp.user_id = ' . (int)$nu)->fetchColumn() ?: null; }
    else { $bk = $new->query('SELECT b.booking_id FROM booking b JOIN tenant_profile tp ON tp.tenant_id = b.tenant_id WHERE tp.user_id = ' . (int)$nu . ' ORDER BY b.booking_id DESC LIMIT 1')->fetchColumn() ?: null; if (!$bk) { $rep['note'][] = "Tenant document #{$d['document_id']} has no booking to attach to; not migrated (tenants upload ID per booking in the new system)."; continue; } }
    $nm = 'doc-m' . $d['document_id'] . '.' . ext_of($f); copy($f, "$newPrivate/$nm"); $copied[] = "$newPrivate/$nm";
    $q($new, 'INSERT INTO verification_document (user_id, application_id, booking_id, doc_type, original_name, stored_name, mime_type, file_size, uploaded_at) VALUES (?,?,?,?,?,?,?,?,?)',
      [$nu, $app, $bk, $d['document_type'] ?: 'ID', $d['original_filename'] ?: basename($f), $nm, mime_content_type($f) ?: 'application/octet-stream', filesize($f), $d['uploaded_at']]); $inc('documents_migrated');
  }
  /* ---- announcements ---- */
  foreach ($all($old, 'SELECT * FROM announcement ORDER BY announcement_id') as $a) {
    $q($new, 'INSERT INTO announcement (author_user_id, audience, title, body, is_active, created_at) VALUES (?,?,?,?,?,?)', [$a['posted_by'] ? ($umap[$a['posted_by']] ?? null) : null, $a['audience'], $a['title'], $a['content'], (int)$a['is_published'], $a['created_at']]); $inc('announcements_migrated');
    if (!empty($a['target_landlord_id'])) $rep['note'][] = "Announcement '{$a['title']}' was targeted at one landlord; it is now visible to the whole '{$a['audience']}' audience.";
  }
  foreach (['maintenance_request', 'utility_bill', 'tenant_favorite_building', 'lease_renewal', 'notification'] as $t2) if ($tableExists($old, $t2)) { $n = (int)$old->query("SELECT COUNT(*) FROM $t2")->fetchColumn(); $rep['note'][] = "Not migrated by design: $n row(s) in old table $t2."; }
  $new->exec("INSERT INTO system_state (state_key, state_value) VALUES ('migration_from_old', NOW()) ON DUPLICATE KEY UPDATE state_value = NOW()");
  $new->commit();
} catch (Throwable $e) {
  if ($new->inTransaction()) $new->rollBack(); foreach ($copied as $f) @unlink($f);
  exit("MIGRATION FAILED and was rolled back: " . $e->getMessage() . "\n  at " . $e->getFile() . ':' . $e->getLine() . "\n");
}
$out = "ARS data migration report - " . date('c') . "\nOld DB: $oldDb   New DB: $newDb   Old uploads: $oldUploads\n\nCOUNTS\n";
foreach ($count as $k => $v) $out .= sprintf("  %-32s %d\n", $k, $v);
foreach (['ok' => 'MIGRATED', 'skip' => 'SKIPPED (kept existing / duplicate)', 'fail' => 'COULD NOT MIGRATE (manual action needed)', 'note' => 'NOTES'] as $k => $title) { $out .= "\n$title (" . count($rep[$k]) . ")\n"; foreach ($rep[$k] as $line) $out .= "  - $line\n"; }
file_put_contents(__DIR__ . '/migration_report.txt', $out); echo $out;
echo "\nTest each migrated account by logging in with its ORIGINAL password. Report saved to database/migration_report.txt\n";
