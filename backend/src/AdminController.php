<?php
// Admin: user management, landlord approvals, announcements. Plus tenant lookup shared with landlords (scoped).
class AdminController {
  // ---------- users ----------
  static function users(array $b): void {
    $w = ['1=1']; $p = [];
    if (in_array($_GET['role'] ?? '', ['Admin', 'Landlord', 'Tenant'], true)) { $w[] = 'u.role = ?'; $p[] = $_GET['role']; }
    if (($st = $_GET['status'] ?? '') !== '') { $w[] = 'u.account_status = ?'; $p[] = $st; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR u.username LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    Http::ok(['items' => Db::rows('SELECT u.user_id, u.username, u.email, u.role, u.account_status, u.first_name, u.last_name, u.contact_number, u.profile_photo, u.created_at, u.last_login_at, lp.verification_status
      FROM users u LEFT JOIN landlord_profile lp ON lp.user_id = u.user_id WHERE ' . implode(' AND ', $w) . ' ORDER BY u.created_at DESC, u.user_id DESC LIMIT 1000', $p)]);
  }
  static function userDetail(array $b): void {
    $id = (int)($_GET['id'] ?? 0);
    $u = Db::row('SELECT u.user_id, u.username, u.email, u.role, u.account_status, u.first_name, u.middle_name, u.last_name, u.contact_number, u.profile_photo, u.created_at, u.last_login_at,
        lp.landlord_id, lp.address AS landlord_address, lp.region_code AS landlord_region_code, lp.province_code AS landlord_province_code, lp.city_code AS landlord_city_code, lp.barangay_code AS landlord_barangay_code, lp.date_of_birth AS landlord_date_of_birth, lp.gender AS landlord_gender, lp.postal_code AS landlord_postal_code, lp.occupation AS landlord_occupation, lp.emergency_contact_number AS landlord_emergency_contact_number, lp.bio, lp.verification_status, lp.verified_at, lp.payment_instructions,
        tp.tenant_id, tp.address AS tenant_address, tp.region_code AS tenant_region_code, tp.province_code AS tenant_province_code, tp.city_code AS tenant_city_code, tp.barangay_code AS tenant_barangay_code, tp.date_of_birth AS tenant_date_of_birth, tp.gender AS tenant_gender, tp.postal_code AS tenant_postal_code, tp.occupation AS tenant_occupation, tp.emergency_contact_name AS tenant_emergency_contact_name, tp.emergency_contact_number AS tenant_emergency_contact_number
      FROM users u LEFT JOIN landlord_profile lp ON lp.user_id = u.user_id LEFT JOIN tenant_profile tp ON tp.user_id = u.user_id WHERE u.user_id = ?', [$id]);
    if (!$u) fail('User not found.', 404);
    $u['landlord_location'] = LocationData::labels(['region_code' => $u['landlord_region_code'], 'province_code' => $u['landlord_province_code'], 'city_code' => $u['landlord_city_code'], 'barangay_code' => $u['landlord_barangay_code']]);
    $u['tenant_location'] = LocationData::labels(['region_code' => $u['tenant_region_code'], 'province_code' => $u['tenant_province_code'], 'city_code' => $u['tenant_city_code'], 'barangay_code' => $u['tenant_barangay_code']]);
    if ($u['role'] === 'Landlord') {
      $lid = (int)$u['landlord_id'];
      $u['application'] = Db::row("SELECT a.*, CONCAT(r.first_name, ' ', r.last_name) AS reviewer FROM landlord_application a LEFT JOIN users r ON r.user_id = a.reviewed_by_user_id WHERE a.landlord_id = ?", [$lid]);
      if ($u['application']) {
        $aid = (int)$u['application']['application_id'];
        $u['history'] = Db::rows("SELECT h.from_status, h.to_status, h.note, h.created_at, CONCAT(x.first_name, ' ', x.last_name) AS actor FROM landlord_application_history h LEFT JOIN users x ON x.user_id = h.actor_user_id WHERE h.application_id = ? ORDER BY h.created_at DESC, h.history_id DESC", [$aid]);
        $u['documents'] = Db::rows('SELECT document_id, doc_type, original_name, uploaded_at FROM verification_document WHERE application_id = ? ORDER BY uploaded_at DESC', [$aid]);
      }
      $u['buildings'] = Db::rows("SELECT b.building_id, b.name, b.city, b.status, (SELECT COUNT(*) FROM unit x WHERE x.building_id = b.building_id) AS unit_count,
        (SELECT COUNT(*) FROM unit x WHERE x.building_id = b.building_id AND x.availability_status = 'Occupied') AS occupied_count,
        (SELECT file_name FROM property_photo WHERE building_id = b.building_id ORDER BY sort_order, photo_id LIMIT 1) AS photo FROM building b WHERE b.landlord_id = ? ORDER BY b.name", [$lid]);
    }
    if ($u['role'] === 'Tenant') { $u += self::tenantRecords((int)$u['tenant_id'], null); }
    Http::ok(['user' => $u]);
  }
  // Tenant history; $landlordId limits everything to one landlord's properties.
  private static function tenantRecords(int $tid, ?int $landlordId): array {
    $lw = $landlordId ? ' AND bd.landlord_id = ' . (int)$landlordId : '';
    $out = [];
    $out['bookings'] = Db::rows("SELECT k.booking_id, k.status, k.move_in_date, k.created_at, un.unit_number, bd.name AS building_name FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE k.tenant_id = ? $lw ORDER BY k.created_at DESC LIMIT 20", [$tid]);
    $out['agreements'] = Db::rows("SELECT a.agreement_id, a.status, a.start_date, a.end_date, a.monthly_rent, un.unit_number, bd.name AS building_name FROM rental_agreement a JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE a.tenant_id = ? $lw ORDER BY a.created_at DESC LIMIT 10", [$tid]);
    $out['outstanding'] = (float)Db::val("SELECT COALESCE(SUM(b.amount_due - b.amount_paid), 0) FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE a.tenant_id = ? AND b.status IN ('Due','Partially Paid','Overdue') $lw", [$tid]);
    $out['payments'] = Db::rows("SELECT p.payment_id, p.amount, p.status, p.paid_on, b.bill_type FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE a.tenant_id = ? $lw ORDER BY p.created_at DESC LIMIT 10", [$tid]);
    return $out;
  }
  static function setUserStatus(array $b): void {
    $me = Auth::user(); $id = (int)($b['user_id'] ?? 0); $s = $b['status'] ?? '';
    if (!in_array($s, ['Active', 'Suspended', 'Deactivated'], true)) fail('Invalid status.', 422);
    if ($id === (int)$me['user_id']) fail('You cannot change your own account status.', 409);
    $t = Db::row('SELECT u.*, la.status AS app_status FROM users u LEFT JOIN landlord_profile lp ON lp.user_id = u.user_id LEFT JOIN landlord_application la ON la.landlord_id = lp.landlord_id WHERE u.user_id = ?', [$id]);
    if (!$t) fail('User not found.', 404);
    if ($t['role'] === 'Landlord' && $s === 'Active' && $t['app_status'] !== 'Approved') fail('Approve the landlord application first (Landlord Approvals).', 409);
    Db::q('UPDATE users SET account_status = ? WHERE user_id = ?', [$s, $id]);
    Notify::user($id, 'account_status', 'Account ' . strtolower($s), 'Your account status was changed to ' . $s . ' by an administrator.', '/app/dashboard');
    Audit::log('user_status', 'user', $id, $s); $_GET['id'] = $id; self::userDetail([]);
  }

  // ---------- tenants (Admin: all; Landlord: only people who applied to / rent from them) ----------
  static function tenants(array $b): void {
    $u = Auth::user(); $w = ['1=1']; $p = [];
    if ($u['role'] === 'Landlord') { $w[] = 'EXISTS (SELECT 1 FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE k.tenant_id = tp.tenant_id AND bd.landlord_id = ?)'; $p[] = $u['landlord_id']; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(tu.first_name, ' ', tu.last_name) LIKE ? OR tu.email LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l); }
    $ll = $u['role'] === 'Landlord' ? ' AND bd2.landlord_id = ' . (int)$u['landlord_id'] : '';
    $rows = Db::rows("SELECT tp.tenant_id, tu.user_id, tu.first_name, tu.last_name, tu.email, tu.contact_number, tu.profile_photo, tu.account_status,
        (SELECT COUNT(*) FROM booking k2 JOIN unit u2 ON u2.unit_id = k2.unit_id JOIN building bd2 ON bd2.building_id = u2.building_id WHERE k2.tenant_id = tp.tenant_id $ll) AS bookings,
        (SELECT CONCAT(bd2.name, ' - ', u2.unit_number) FROM rental_agreement a2 JOIN unit u2 ON u2.unit_id = a2.unit_id JOIN building bd2 ON bd2.building_id = u2.building_id WHERE a2.tenant_id = tp.tenant_id AND a2.status IN ('Active','Expiring') $ll ORDER BY a2.agreement_id DESC LIMIT 1) AS current_unit
      FROM tenant_profile tp JOIN users tu ON tu.user_id = tp.user_id WHERE " . implode(' AND ', $w) . ' ORDER BY tu.first_name, tu.last_name LIMIT 1000', $p);
    Http::ok(['items' => $rows]);
  }
  static function tenantDetail(array $b): void {
    $u = Auth::user(); $tid = (int)($_GET['id'] ?? 0);
    $privateProfile = $u['role'] === 'Admin' ? ', tp.date_of_birth, tp.gender, tp.postal_code' : '';
    $t = Db::row('SELECT tp.tenant_id, tu.user_id, tu.first_name, tu.middle_name, tu.last_name, tu.email, tu.contact_number, tu.profile_photo, tu.account_status, tu.created_at, tp.address, tp.region_code, tp.province_code, tp.city_code, tp.barangay_code, tp.occupation, tp.emergency_contact_name, tp.emergency_contact_number' . $privateProfile . '
      FROM tenant_profile tp JOIN users tu ON tu.user_id = tp.user_id WHERE tp.tenant_id = ?', [$tid]);
    if (!$t) fail('Tenant not found.', 404);
    $t['location'] = LocationData::labels($t);
    $ll = null;
    if ($u['role'] === 'Landlord') {
      $ll = (int)$u['landlord_id'];
      if (!Db::val('SELECT 1 FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id WHERE k.tenant_id = ? AND bd.landlord_id = ? LIMIT 1', [$tid, $ll])) fail('Tenant not found.', 404);
    }
    Http::ok(['tenant' => $t + self::tenantRecords($tid, $ll)]);
  }
  static function setTenantStatus(array $b): void {
    $u = Auth::user(); $tid = (int)($b['tenant_id'] ?? 0); $s = $b['status'] ?? '';
    if (!$u || $u['role'] !== 'Landlord') fail('You do not have permission to do that.', 403);
    if (!in_array($s, ['Active', 'Deactivated'], true)) fail('Invalid status.', 422);
    if ($tid < 1) fail('Tenant not found.', 404);
    $tenant = Db::tx(function () use ($u, $tid, $s) {
      $t = Db::row("SELECT tp.tenant_id, tu.user_id, tu.account_status FROM tenant_profile tp JOIN users tu ON tu.user_id = tp.user_id
        WHERE tp.tenant_id = ? AND tu.role = 'Tenant' AND EXISTS (
          SELECT 1 FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id
          WHERE k.tenant_id = tp.tenant_id AND bd.landlord_id = ?
        ) FOR UPDATE", [$tid, $u['landlord_id']]);
      if (!$t) fail('Tenant not found.', 404);
      $expected = $s === 'Deactivated' ? 'Active' : 'Deactivated';
      if ($t['account_status'] !== $expected) fail('The tenant account status has changed. Refresh and try again.', 409);
      Db::q('UPDATE users SET account_status = ? WHERE user_id = ? AND account_status = ?', [$s, $t['user_id'], $expected]);
      return $t;
    });
    Notify::user((int)$tenant['user_id'], 'account_status', 'Account ' . strtolower($s), 'Your account status was changed to ' . $s . ' by your landlord.', '/app/dashboard');
    Audit::log('user_status', 'user', (int)$tenant['user_id'], $s);
    $_GET['id'] = $tid; self::tenantDetail([]);
  }

  // ---------- landlord approvals ----------
  static function applications(array $b): void {
    $w = ['1=1']; $p = [];
    if (($st = $_GET['status'] ?? '') !== '') { $w[] = 'a.status = ?'; $p[] = $st; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l); }
    Http::ok(['items' => Db::rows('SELECT a.application_id, a.status, a.id_type, a.submitted_at, a.reviewed_at, u.user_id, u.first_name, u.last_name, u.email, u.profile_photo
      FROM landlord_application a JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id JOIN users u ON u.user_id = lp.user_id WHERE ' . implode(' AND ', $w) .
      " ORDER BY FIELD(a.status, 'Pending','Under Review','Information Required','Rejected','Approved'), a.submitted_at DESC LIMIT 500", $p)]);
  }
  static function applicationDetail(array $b): void {
    $a = Db::row('SELECT a.application_id, lp.user_id FROM landlord_application a JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id WHERE a.application_id = ?', [(int)($_GET['id'] ?? 0)]);
    if (!$a) fail('Application not found.', 404);
    $_GET['id'] = $a['user_id']; self::userDetail([]);
  }
  static function decideApplication(array $b): void {
    $admin = Auth::user(); $aid = (int)($b['application_id'] ?? 0); $act = $b['action'] ?? ''; $reason = trim((string)($b['reason'] ?? ''));
    $a = Db::row('SELECT a.*, lp.user_id, lp.landlord_id AS lid FROM landlord_application a JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id WHERE a.application_id = ?', [$aid]);
    if (!$a) fail('Application not found.', 404);
    $allowed = ['Pending' => ['start_review', 'approve', 'reject', 'request_info'], 'Under Review' => ['approve', 'reject', 'request_info'], 'Information Required' => ['reject']];
    if (!in_array($act, $allowed[$a['status']] ?? [], true)) fail('That action is not allowed for an application that is ' . $a['status'] . '.', 409);
    if (in_array($act, ['reject', 'request_info'], true) && mb_strlen($reason) < 5) fail('Please give a reason.', 422, ['reason' => 'Please give a reason (at least 5 characters).']);
    $to = ['start_review' => 'Under Review', 'approve' => 'Approved', 'reject' => 'Rejected', 'request_info' => 'Information Required'][$act];
    Db::tx(function () use ($admin, $a, $act, $to, $reason) {
      $cur = Db::val('SELECT status FROM landlord_application WHERE application_id = ? FOR UPDATE', [$a['application_id']]);
      if ($cur !== $a['status']) fail('This application was just updated. Refresh and try again.', 409);
      Db::q('UPDATE landlord_application SET status = ?, reviewed_by_user_id = ?, reviewed_at = NOW(), decision_reason = ?, info_requested_at = ? WHERE application_id = ?',
        [$to, $admin['user_id'], $reason ?: null, $act === 'request_info' ? date('Y-m-d H:i:s') : $a['info_requested_at'], $a['application_id']]);
      if ($act === 'approve') {
        Db::q("UPDATE landlord_profile SET verification_status = 'Verified', verified_at = NOW() WHERE landlord_id = ?", [$a['lid']]);
        Db::q("UPDATE users SET account_status = 'Active' WHERE user_id = ?", [$a['user_id']]);
      } elseif ($act === 'reject') {
        Db::q("UPDATE landlord_profile SET verification_status = 'Unverified', verified_at = NULL WHERE landlord_id = ?", [$a['lid']]);
        Db::q("UPDATE users SET account_status = 'Rejected' WHERE user_id = ?", [$a['user_id']]);
      }
      Db::q('INSERT INTO landlord_application_history (application_id, from_status, to_status, actor_user_id, note) VALUES (?,?,?,?,?)', [$a['application_id'], $a['status'], $to, $admin['user_id'], $reason ?: null]);
      $m = ['start_review' => ['Application under review', 'An administrator started reviewing your landlord application.'],
        'approve' => ['Landlord account approved', 'Your landlord application was approved. You can now manage your buildings and units.'],
        'reject' => ['Landlord application rejected', 'Your application was rejected. Reason: ' . $reason . ' Open your application to see next steps.'],
        'request_info' => ['More information required', 'The administrator needs more information: ' . $reason]][$act];
      Notify::user((int)$a['user_id'], 'landlord_' . $act, $m[0], $m[1], '/app/dashboard');
    });
    Audit::log('landlord_' . $act, 'landlord_application', $aid, $reason);
    $_GET['id'] = $aid; self::applicationDetail([]);
  }

  // ---------- announcements ----------
  static function saveAnnouncement(array $b): void {
    $u = Auth::user(); $v = new V($b); $id = $v->int('announcement_id', 'Announcement', false, 1);
    $t = $v->str('title', 'Title', true, 150); $body = $v->str('body', 'Message', true, 3000); $aud = $v->enum('audience', 'Audience', ['All', 'Landlords', 'Tenants']); $v->done();
    if ($id) Db::q('UPDATE announcement SET title=?, body=?, audience=? WHERE announcement_id=?', [$t, $body, $aud, $id]);
    else {
      Db::q('INSERT INTO announcement (author_user_id, audience, title, body) VALUES (?,?,?,?)', [$u['user_id'], $aud, $t, $body]); $id = Db::id();
      $roles = ['All' => ['Landlord', 'Tenant'], 'Landlords' => ['Landlord'], 'Tenants' => ['Tenant']][$aud];
      foreach ($roles as $r) foreach (Db::rows("SELECT user_id FROM users WHERE role = ? AND account_status = 'Active'", [$r]) as $x) Notify::user((int)$x['user_id'], 'announcement', 'Announcement: ' . $t, mb_substr($body, 0, 200), '/app/announcements');
    }
    Audit::log('announcement_saved', 'announcement', $id); Http::ok(['announcement_id' => $id]);
  }
  static function toggleAnnouncement(array $b): void { Db::q('UPDATE announcement SET is_active = 1 - is_active WHERE announcement_id = ?', [(int)($b['announcement_id'] ?? 0)]); Http::ok(); }
  static function deleteAnnouncement(array $b): void { Db::q('DELETE FROM announcement WHERE announcement_id = ?', [(int)($b['announcement_id'] ?? 0)]); Audit::log('announcement_deleted', 'announcement', (int)($b['announcement_id'] ?? 0)); Http::ok(); }
}
