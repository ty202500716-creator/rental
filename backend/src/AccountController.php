<?php
class AccountController {
  static function login(array $b): void {
    $id = strtolower(trim((string)($b['identifier'] ?? ''))); $pw = (string)($b['password'] ?? '');
    if ($id === '' || $pw === '') fail('Enter your email or username and your password.', 422);
    $ip = Http::ip();
    $tries = (int)Db::val('SELECT COUNT(*) FROM login_attempt WHERE (identifier = ? OR ip_address = ?) AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)', [$id, $ip]);
    if ($tries >= 8) fail('Too many failed attempts. Please wait 15 minutes and try again.', 429);
    $u = Db::row('SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(username) = ?', [$id, $id]);
    if (!$u || !password_verify($pw, $u['password_hash'])) {
      Db::q('INSERT INTO login_attempt (identifier, ip_address) VALUES (?,?)', [$id, $ip]);
      fail('Incorrect email/username or password.', 401);
    }
    if ($u['account_status'] === 'Suspended') fail('Your account is suspended. Please contact the administrator.', 403);
    if ($u['account_status'] === 'Deactivated') fail('Your account is deactivated. Please contact the administrator.', 403);
    if (!Auth::canLogin($u)) fail('Your account cannot log in right now.', 403);
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) Db::q('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($pw, PASSWORD_DEFAULT), $u['user_id']]);
    Db::q('DELETE FROM login_attempt WHERE identifier = ?', [$id]);
    Auth::login($u);
    Http::ok(['user' => Auth::safe(Auth::user())]);
  }
  static function logout(array $b): void { Auth::logout(); Http::ok(); }
  static function me(array $b): void {
    $u = Auth::user(); if (!$u) Http::ok(['user' => null]);
    $p = $u['role'] === 'Landlord' ? Db::row('SELECT address, date_of_birth, gender, occupation, emergency_contact_number, postal_code, bio, payment_instructions, region_code, province_code, city_code, barangay_code FROM landlord_profile WHERE landlord_id = ?', [$u['landlord_id']])
      : ($u['role'] === 'Tenant' ? Db::row('SELECT address, date_of_birth, gender, occupation, emergency_contact_name, emergency_contact_number, postal_code, region_code, province_code, city_code, barangay_code FROM tenant_profile WHERE tenant_id = ?', [$u['tenant_id']]) : []);
    if ($p) $p['location'] = LocationData::labels($p);
    Http::ok(['user' => Auth::safe($u), 'profile' => $p ?: new stdClass()]);
  }

  static function register(array $b): void {
    $role = $b['role'] ?? ''; if (!in_array($role, ['Tenant', 'Landlord'], true)) fail('Choose whether you are a tenant or a landlord.', 422, ['role' => 'Choose an account type.']);
    $v = new V($b);
    $first = $v->str('first_name', 'First name', true, 80); $mid = $v->str('middle_name', 'Middle name', false, 80); $last = $v->str('last_name', 'Last name', true, 80);
    $user = $v->str('username', 'Username', true, 30, 3); $email = $v->email(); $phone = $v->phone();
    $pw = (string)($b['password'] ?? '');
    if ($user !== null && !preg_match('/^[A-Za-z0-9._-]+$/', $user)) $v->err['username'] = 'Use letters, numbers, dots, dashes or underscores only.';
    if (!Auth::hashOk($pw)) $v->err['password'] = 'Password must be at least 8 characters and include a letter and a number.';
    if ($pw !== (string)($b['confirm_password'] ?? '')) $v->err['confirm_password'] = 'Passwords do not match.';
    $dateOfBirth = $v->date('date_of_birth', 'Date of Birth');
    if ($dateOfBirth !== null && $dateOfBirth > date('Y-m-d')) $v->err['date_of_birth'] = 'Date of Birth cannot be in the future.';
    $gender = $v->enum('gender', 'Gender', ['Male', 'Female']);
    $occupation = $v->str('occupation', 'Occupation', true, 120);
    $emergencyContactNumber = $v->phone('emergency_contact_number', false);
    $emergencyRaw = $b['emergency_contact_number'] ?? '';
    if (!is_scalar($emergencyRaw) || trim((string)$emergencyRaw) === '') $v->err['emergency_contact_number'] = 'Emergency Contact Number is required.';
    $addr = $v->str('address', 'Street / House Number', true, 255);
    $postalCode = $v->str('postal_code', 'Postal Code', true, 20);
    $location = LocationData::validate($v, true);
    $ownershipTypes = [
      'land_title' => 'Land Title (TCT/CCT) – Preferred',
      'tax_declaration' => 'Tax Declaration',
      'deed_of_sale' => 'Deed of Sale',
      'other_supporting_document' => 'Other Supporting Document',
    ];
    $ownershipDocType = null;
    if ($role === 'Landlord') {
      $idType = $v->str('id_type', 'ID type', true, 60); $idNo = $v->str('id_number', 'ID number', true, 80);
      if (!Upload::present('id_file')) $v->err['id_file'] = 'Upload a clear photo or PDF of your valid ID.';
      $ownershipDocType = $v->enum('ownership_doc_type', 'Type of Property Ownership Document', array_keys($ownershipTypes));
      if (!Upload::present('ownership_file')) $v->err['ownership_file'] = 'Upload proof of property ownership.';
    }
    $v->done();
    if (Db::val('SELECT 1 FROM users WHERE email = ?', [$email])) $v->err['email'] = 'This email is already registered.';
    if (Db::val('SELECT 1 FROM users WHERE LOWER(username) = ?', [strtolower($user)])) $v->err['username'] = 'This username is taken.';
    $v->done();
    $doc = null; $ownershipDoc = null;
    try {
      if ($role === 'Landlord') {
        $idFiles = Upload::files('id_file'); $doc = Upload::document($idFiles[0], 'landlord-id');
        $ownershipFiles = Upload::files('ownership_file'); $ownershipDoc = Upload::document($ownershipFiles[0], 'landlord-ownership');
      }
      $uid = Db::tx(function () use ($role, $first, $mid, $last, $user, $email, $phone, $pw, $addr, $location, $occupation, $emergencyContactNumber, $dateOfBirth, $gender, $postalCode, $b, $doc, $ownershipDoc, $ownershipDocType, $ownershipTypes) {
        Db::q('INSERT INTO users (username, email, password_hash, role, account_status, first_name, middle_name, last_name, contact_number) VALUES (?,?,?,?,?,?,?,?,?)',
          [$user, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $role === 'Tenant' ? 'Active' : 'Pending', $first, $mid, $last, $phone]);
        $uid = Db::id();
        if ($role === 'Tenant') {
          Db::q('INSERT INTO tenant_profile (user_id, address, region_code, province_code, city_code, barangay_code, date_of_birth, gender, occupation, emergency_contact_number, postal_code) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$uid, $addr, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $dateOfBirth, $gender, $occupation, $emergencyContactNumber, $postalCode]);
          return $uid;
        }
        Db::q('INSERT INTO landlord_profile (user_id, address, region_code, province_code, city_code, barangay_code, date_of_birth, gender, occupation, emergency_contact_number, postal_code) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$uid, $addr, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $dateOfBirth, $gender, $occupation, $emergencyContactNumber, $postalCode]);
        $lid = Db::id();
        Db::q("INSERT INTO landlord_application (landlord_id, status, id_type, id_number) VALUES (?, 'Pending', ?, ?)", [$lid, trim($b['id_type']), trim($b['id_number'])]);
        $aid = Db::id();
        Db::q('INSERT INTO verification_document (user_id, application_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?,?)',
          [$uid, $aid, trim($b['id_type']), $doc['original'], $doc['stored'], $doc['mime'], $doc['size']]);
        Db::q('INSERT INTO verification_document (user_id, application_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?,?)',
          [$uid, $aid, 'proof_of_ownership', $ownershipDoc['original'], $ownershipDoc['stored'], $ownershipDoc['mime'], $ownershipDoc['size']]);
        $note = 'Application submitted';
        if ($role === 'Landlord') $note .= '. Proof of property ownership document type: ' . $ownershipTypes[$ownershipDocType];
        Db::q("INSERT INTO landlord_application_history (application_id, from_status, to_status, actor_user_id, note) VALUES (?, NULL, 'Pending', ?, ?)", [$aid, $uid, $note]);
        Notify::admins('landlord_registered', 'New landlord application', "$first $last submitted a landlord application for review.", '/app/landlord-approvals/' . $aid);
        return $uid;
      });
    } catch (Throwable $e) {
      if ($doc) Upload::delete($doc['stored'], true);
      if ($ownershipDoc) Upload::delete($ownershipDoc['stored'], true);
      throw $e;
    }
    if ($role === 'Tenant') { Auth::login(Db::row('SELECT * FROM users WHERE user_id = ?', [$uid])); Http::ok(['user' => Auth::safe(Auth::user()), 'logged_in' => true]); }
    Http::ok(['logged_in' => false, 'message' => 'Application submitted. An administrator will review your documents before you can manage properties. You can log in at any time to check the status.']);
  }

  // ---- profile ----
  static function saveProfile(array $b): void {
    $u = Auth::user(); $v = new V($b);
    $first = $v->str('first_name', 'First name', true, 80); $mid = $v->str('middle_name', 'Middle name', false, 80); $last = $v->str('last_name', 'Last name', true, 80);
    $phone = $v->phone();
    $hasProfile = in_array($u['role'], ['Tenant', 'Landlord'], true);
    $addr = $v->str('address', 'Street / House Number', $hasProfile, 255);
    $location = LocationData::validate($v, $hasProfile);
    $dateOfBirth = null; $gender = null; $occupation = null; $postalCode = null;
    if ($hasProfile) {
      $dateOfBirth = $v->date('date_of_birth', 'Date of Birth');
      if ($dateOfBirth !== null && $dateOfBirth > date('Y-m-d')) $v->err['date_of_birth'] = 'Date of Birth cannot be in the future.';
      $gender = $v->enum('gender', 'Gender', ['Male', 'Female']);
      $occupation = $v->str('occupation', 'Occupation', true, 120);
      $postalCode = $v->str('postal_code', 'Postal Code', true, 20);
    }
    $emergencyPhone = $v->phone('emergency_contact_number', false);
    if ($hasProfile) {
      $emergencyRaw = $b['emergency_contact_number'] ?? '';
      if (!is_scalar($emergencyRaw) || trim((string)$emergencyRaw) === '') $v->err['emergency_contact_number'] = 'Emergency Contact Number is required.';
    }
    $v->done();
    Db::tx(function () use ($u, $first, $mid, $last, $phone, $addr, $location, $emergencyPhone, $dateOfBirth, $gender, $occupation, $postalCode, $b) {
      Db::q('UPDATE users SET first_name=?, middle_name=?, last_name=?, contact_number=? WHERE user_id=?', [$first, $mid, $last, $phone, $u['user_id']]);
      if ($u['role'] === 'Landlord') Db::q('UPDATE landlord_profile SET address=?, date_of_birth=?, gender=?, occupation=?, emergency_contact_number=?, postal_code=?, region_code=?, province_code=?, city_code=?, barangay_code=?, bio=?, payment_instructions=? WHERE landlord_id=?',
        [$addr, $dateOfBirth, $gender, $occupation, $emergencyPhone, $postalCode, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], mb_substr(trim((string)($b['bio'] ?? '')), 0, 2000) ?: null, mb_substr(trim((string)($b['payment_instructions'] ?? '')), 0, 1000) ?: null, $u['landlord_id']]);
      if ($u['role'] === 'Tenant') {
        Db::q('UPDATE tenant_profile SET address=?, date_of_birth=?, gender=?, occupation=?, emergency_contact_name=?, emergency_contact_number=?, postal_code=?, region_code=?, province_code=?, city_code=?, barangay_code=? WHERE tenant_id=?',
          [$addr, $dateOfBirth, $gender, $occupation, trim((string)($b['emergency_contact_name'] ?? '')) ?: null, $emergencyPhone, $postalCode, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $u['tenant_id']]);
      }
    });
    self::me([]);
  }
  static function changePassword(array $b): void {
    $u = Auth::user(); $new = (string)($b['new_password'] ?? '');
    if (!password_verify((string)($b['current_password'] ?? ''), $u['password_hash'])) fail('Current password is incorrect.', 422, ['current_password' => 'Current password is incorrect.']);
    if (!Auth::hashOk($new)) fail('Weak password.', 422, ['new_password' => 'Use at least 8 characters with a letter and a number.']);
    if ($new !== (string)($b['confirm_password'] ?? '')) fail('Passwords do not match.', 422, ['confirm_password' => 'Passwords do not match.']);
    Db::q('UPDATE users SET password_hash = ? WHERE user_id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['user_id']]);
    Audit::log('password_changed', 'user', (int)$u['user_id']);
    Http::ok(['message' => 'Password updated.']);
  }
  static function savePhoto(array $b): void {
    $u = Auth::user(); $f = Upload::files('photo'); if (!$f) fail('Choose a photo to upload.', 422, ['photo' => 'Choose a photo.']);
    $name = Upload::photo($f[0], 'avatar'); $old = $u['profile_photo'];
    try { Db::q('UPDATE users SET profile_photo = ? WHERE user_id = ?', [$name, $u['user_id']]); } catch (Throwable $e) { Upload::delete($name); throw $e; }
    Upload::delete($old);
    Http::ok(['profile_photo' => $name]);
  }

  // ---- landlord application status / resubmission ----
  static function myApplication(array $b): void {
    $u = Auth::user();
    $a = Db::row('SELECT * FROM landlord_application WHERE landlord_id = ?', [$u['landlord_id']]);
    $a['history'] = Db::rows('SELECT h.*, CONCAT(x.first_name, " ", x.last_name) AS actor FROM landlord_application_history h LEFT JOIN users x ON x.user_id = h.actor_user_id WHERE application_id = ? ORDER BY h.created_at DESC, h.history_id DESC', [$a['application_id']]);
    $a['documents'] = Db::rows('SELECT document_id, doc_type, original_name, uploaded_at FROM verification_document WHERE application_id = ? ORDER BY uploaded_at DESC', [$a['application_id']]);
    Http::ok(['application' => $a]);
  }
  static function resubmitApplication(array $b): void {
    $u = Auth::user(); $a = Db::row('SELECT * FROM landlord_application WHERE landlord_id = ?', [$u['landlord_id']]);
    if (!in_array($a['status'], ['Information Required', 'Rejected'], true)) fail('Your application cannot be edited in its current status.', 409);
    $v = new V($b); $idType = $v->str('id_type', 'ID type', true, 60); $idNo = $v->str('id_number', 'ID number', true, 80);
    $addr = $v->str('address', 'Street / house details', true, 255); $phone = $v->phone();
    $location = LocationData::validate($v, true); $v->done();
    $doc = null; if (Upload::present('id_file')) { $f = Upload::files('id_file'); $doc = Upload::document($f[0], 'landlord-id'); }
    try {
      Db::tx(function () use ($u, $a, $idType, $idNo, $addr, $phone, $location, $doc, $b) {
        Db::q('UPDATE users SET contact_number = ?, account_status = ? WHERE user_id = ?', [$phone, 'Pending', $u['user_id']]);
        Db::q('UPDATE landlord_profile SET address = ?, region_code=?, province_code=?, city_code=?, barangay_code=? WHERE landlord_id = ?',
          [$addr, $location['region_code'], $location['province_code'], $location['city_code'], $location['barangay_code'], $u['landlord_id']]);
        Db::q("UPDATE landlord_application SET status = 'Pending', id_type = ?, id_number = ?, submitted_at = NOW() WHERE application_id = ?", [$idType, $idNo, $a['application_id']]);
        if ($doc) Db::q('INSERT INTO verification_document (user_id, application_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?,?)', [$u['user_id'], $a['application_id'], $idType, $doc['original'], $doc['stored'], $doc['mime'], $doc['size']]);
        $note = trim((string)($b['note'] ?? '')) ?: 'Updated information submitted';
        Db::q("INSERT INTO landlord_application_history (application_id, from_status, to_status, actor_user_id, note) VALUES (?,?, 'Pending', ?, ?)", [$a['application_id'], $a['status'], $u['user_id'], $note]);
        Notify::admins('landlord_resubmitted', 'Landlord application updated', Fmt::name($u) . ' submitted updated information.', '/app/landlord-approvals/' . $a['application_id']);
      });
    } catch (Throwable $e) { if ($doc) Upload::delete($doc['stored'], true); throw $e; }
    Http::ok(['message' => 'Updated information submitted for review.']);
  }

  // ---- notifications & announcements ----
  static function notifications(array $b): void {
    $u = Auth::user(); Billing::sync();
    $rows = Db::rows('SELECT notification_id, type, title, message, link, is_read, created_at FROM notification WHERE user_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100', [$u['user_id']]);
    $unread = (int)Db::val('SELECT COUNT(*) FROM notification WHERE user_id = ? AND is_read = 0', [$u['user_id']]);
    Http::ok(['items' => $rows, 'unread' => $unread]);
  }
  static function markRead(array $b): void {
    $u = Auth::user();
    if (!empty($b['all'])) Db::q('UPDATE notification SET is_read = 1 WHERE user_id = ?', [$u['user_id']]);
    else Db::q('UPDATE notification SET is_read = 1 WHERE notification_id = ? AND user_id = ?', [(int)($b['id'] ?? 0), $u['user_id']]);
    Http::ok();
  }
  static function announcements(array $b): void {
    $u = Auth::user(); $aud = $u['role'] === 'Landlord' ? 'Landlords' : ($u['role'] === 'Tenant' ? 'Tenants' : null);
    $sql = 'SELECT a.announcement_id, a.audience, a.title, a.body, a.is_active, a.created_at, CONCAT(x.first_name, " ", x.last_name) AS author FROM announcement a LEFT JOIN users x ON x.user_id = a.author_user_id';
    $rows = $aud ? Db::rows("$sql WHERE a.is_active = 1 AND a.audience IN ('All', ?) ORDER BY a.created_at DESC LIMIT 50", [$aud]) : Db::rows("$sql ORDER BY a.created_at DESC LIMIT 100");
    Http::ok(['items' => $rows]);
  }

  // ---- private files (IDs, payment proofs) with authorization ----
  static function file(array $b): void {
    $u = Auth::user(); $id = (int)($_GET['id'] ?? 0); $kind = $_GET['kind'] ?? '';
    if ($kind === 'doc') {
      $d = Db::row('SELECT d.*, a.landlord_id AS app_landlord, un.unit_id, bld.landlord_id AS book_landlord, bk.tenant_id AS book_tenant
        FROM verification_document d LEFT JOIN landlord_application a ON a.application_id = d.application_id
        LEFT JOIN booking bk ON bk.booking_id = d.booking_id LEFT JOIN unit un ON un.unit_id = bk.unit_id LEFT JOIN building bld ON bld.building_id = un.building_id WHERE d.document_id = ?', [$id]);
      if (!$d) fail('File not found.', 404);
      $ok = $u['role'] === 'Admin' || (int)$d['user_id'] === (int)$u['user_id']
        || ($u['role'] === 'Landlord' && $d['book_landlord'] && (int)$d['book_landlord'] === (int)$u['landlord_id']);
      if (!$ok) fail('You do not have access to this file.', 403);
      Upload::serve(PRIVATE_DIR . '/' . $d['stored_name'], $d['original_name']);
    }
    if ($kind === 'proof') {
      $p = Db::row('SELECT p.*, a.tenant_id, a.landlord_id FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE p.payment_id = ?', [$id]);
      if (!$p || !$p['proof_stored_name']) fail('File not found.', 404);
      $ok = $u['role'] === 'Admin' || ($u['role'] === 'Landlord' && (int)$p['landlord_id'] === (int)$u['landlord_id']) || ($u['role'] === 'Tenant' && (int)$p['tenant_id'] === (int)$u['tenant_id']);
      if (!$ok) fail('You do not have access to this file.', 403);
      Upload::serve(PRIVATE_DIR . '/' . $p['proof_stored_name'], $p['proof_original_name'] ?: 'proof');
    }
    fail('File not found.', 404);
  }
}
