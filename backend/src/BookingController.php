<?php
// Tenant booking applications. The responsible landlord is derived from unit -> building -> landlord and enforced on every call.
class BookingController {
  const OPEN = ['Pending', 'Under Review', 'Information Required', 'Approved'];

  // Does another approved booking or live agreement overlap [in, out) on this unit?
  static function conflicts(int $unitId, string $in, string $out, int $excludeBooking = 0): bool {
    if (Db::val("SELECT 1 FROM booking WHERE unit_id = ? AND booking_id <> ? AND status IN ('Approved','Converted to Rental') AND move_in_date < ? AND move_out_date > ? LIMIT 1", [$unitId, $excludeBooking, $out, $in])) return true;
    return (bool)Db::val("SELECT 1 FROM rental_agreement WHERE unit_id = ? AND booking_id <> ? AND status IN ('Pending Agreement','Active','Expiring') AND start_date < ? AND DATE_ADD(end_date, INTERVAL 1 DAY) > ? LIMIT 1", [$unitId, $excludeBooking, $out, $in]);
  }
  static function history(int $bid, ?string $from, string $to, ?string $note): void {
    $u = Auth::user();
    Db::q('INSERT INTO booking_status_history (booking_id, from_status, to_status, actor_user_id, note) VALUES (?,?,?,?,?)', [$bid, $from, $to, $u['user_id'] ?? null, $note]);
  }
  private static function months(array $dur, ?int $custom): int { return $dur['is_custom'] ? (int)$custom : (int)$dur['months']; }

  // ---- list / detail ----
  static function index(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'bd.landlord_id', 'k.tenant_id'); $w = [$c];
    $st = $_GET['status'] ?? ''; if ($st !== '') { $w[] = 'k.status = ?'; $p[] = $st; }
    $q = trim((string)($_GET['q'] ?? '')); if ($q !== '') { $w[] = "(CONCAT(k.first_name, ' ', k.last_name) LIKE ? OR un.unit_number LIKE ? OR bd.name LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    $rows = Db::rows("SELECT k.booking_id, k.status, k.first_name, k.last_name, k.move_in_date, k.occupants, k.monthly_rent_snapshot, k.created_at, k.custom_months, d.label AS duration_label, d.is_custom,
        un.unit_id, un.unit_number, bd.name AS building_name,
        (SELECT file_name FROM property_photo WHERE unit_id = un.unit_id ORDER BY sort_order, photo_id LIMIT 1) AS photo,
        EXISTS (SELECT 1 FROM rental_agreement ra WHERE ra.booking_id = k.booking_id) AS has_agreement
      FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id JOIN rental_duration d ON d.duration_id = k.duration_id
      WHERE " . implode(' AND ', $w) . ' ORDER BY k.created_at DESC, k.booking_id DESC LIMIT 500', $p);
    Http::ok(['items' => $rows]);
  }
  static function load(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'bd.landlord_id', 'k.tenant_id');
    $r = Db::row("SELECT k.*, d.label AS duration_label, d.is_custom, un.unit_number, un.capacity, un.monthly_rent AS current_unit_rent, un.availability_status, bd.building_id, bd.name AS building_name, bd.address_line, bd.city, bd.province, bd.region_code, bd.province_code, bd.city_code, bd.barangay_code, bd.landlord_id,
        tu.email AS tenant_email, tu.user_id AS tenant_user_id, tu.profile_photo AS tenant_photo,
        CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name
      FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id JOIN rental_duration d ON d.duration_id = k.duration_id
      JOIN tenant_profile tp ON tp.tenant_id = k.tenant_id JOIN users tu ON tu.user_id = tp.user_id JOIN landlord_profile lp ON lp.landlord_id = bd.landlord_id JOIN users lu ON lu.user_id = lp.user_id
      WHERE k.booking_id = ? AND $c", array_merge([$id], $p));
    if (!$r) fail('Booking not found.', 404);
    $r['location'] = LocationData::labels($r);
    return $r;
  }
  static function actionsFor(array $u, array $k, bool $hasAgreement): array {
    $s = $k['status']; $a = [];
    if ($u['role'] === 'Tenant') {
      if ($s === 'Information Required') $a[] = 'resubmit';
      if (in_array($s, ['Pending', 'Under Review', 'Information Required'], true) || ($s === 'Approved' && !$hasAgreement)) $a[] = 'cancel';
    } else {
      if ($s === 'Pending') $a[] = 'review';
      if (in_array($s, ['Pending', 'Under Review'], true)) array_push($a, 'approve', 'request_info', 'reject');
      if ($s === 'Information Required') $a[] = 'reject';
      if ($s === 'Approved' && !$hasAgreement && $u['role'] === 'Landlord') $a[] = 'create_agreement';
    }
    return $a;
  }
  static function detail(array $b): void {
    $u = Auth::user(); $k = self::load((int)($_GET['id'] ?? 0)); $id = (int)$k['booking_id'];
    $k['documents'] = Db::rows('SELECT document_id, doc_type, original_name, uploaded_at FROM verification_document WHERE booking_id = ? ORDER BY uploaded_at DESC', [$id]);
    $k['history'] = Db::rows("SELECT h.from_status, h.to_status, h.note, h.created_at, CONCAT(x.first_name, ' ', x.last_name) AS actor FROM booking_status_history h LEFT JOIN users x ON x.user_id = h.actor_user_id WHERE h.booking_id = ? ORDER BY h.created_at DESC, h.history_id DESC", [$id]);
    $k['agreement'] = Db::row('SELECT agreement_id, status FROM rental_agreement WHERE booking_id = ?', [$id]);
    $k['actions'] = self::actionsFor($u, $k, (bool)$k['agreement']);
    $k['unit_photo'] = Db::val('SELECT file_name FROM property_photo WHERE unit_id = ? ORDER BY sort_order, photo_id LIMIT 1', [$k['unit_id']]);
    $k['conflict'] = in_array($k['status'], ['Pending', 'Under Review'], true) && self::conflicts((int)$k['unit_id'], $k['move_in_date'], $k['move_out_date'], $id);
    Http::ok(['booking' => $k]);
  }

  // ---- tenant: create / resubmit / cancel ----
  private static function validateForm(V $v, array $unit, bool $creating): array {
    $f = [];
    if ($creating) { $f['first'] = $v->str('first_name', 'First name', true, 80); $f['mid'] = $v->str('middle_name', 'Middle name', false, 80); $f['last'] = $v->str('last_name', 'Last name', true, 80); }
    $f['phone'] = $v->phone(); $f['in'] = $v->date('move_in_date', 'Preferred move-in date');
    if ($f['in'] && $f['in'] < date('Y-m-d')) $v->err['move_in_date'] = 'Move-in date cannot be in the past.';
    $f['did'] = $v->int('duration_id', 'Rental duration', true, 1);
    $f['occ'] = $v->int('occupants', 'Number of occupants', true, 1, 30);
    if ($f['occ'] && $f['occ'] > (int)$unit['capacity']) $v->err['occupants'] = 'This unit allows at most ' . $unit['capacity'] . ' occupants.';
    $f['idt'] = $v->str('id_type', 'ID type', true, 60); $f['idn'] = $v->str('id_number', 'ID number', true, 80);
    $f['req'] = $v->str('additional_requests', 'Additional requests', false, 1000);
    $dur = null;
    if ($f['did']) {
      $dur = Db::row('SELECT d.* FROM unit_rental_duration x JOIN rental_duration d ON d.duration_id = x.duration_id WHERE x.unit_id = ? AND d.duration_id = ?', [$unit['unit_id'], $f['did']]);
      if (!$dur) $v->err['duration_id'] = 'This duration is not offered for this unit.';
    }
    $f['custom'] = null;
    if ($dur && $dur['is_custom']) $f['custom'] = $v->int('custom_months', 'Custom duration (months)', true, 1, 60);
    $f['dur'] = $dur;
    return $f;
  }

  static function create(array $b): void {
    $u = Auth::user(); $v = new V($b); $uid = $v->int('unit_id', 'Unit', true, 1); $v->done();
    $unit = Db::row("SELECT un.*, bd.status AS building_status, bd.landlord_id, lu.account_status AS ll_status, lp.verification_status AS ll_ver FROM unit un JOIN building bd ON bd.building_id = un.building_id
      JOIN landlord_profile lp ON lp.landlord_id = bd.landlord_id JOIN users lu ON lu.user_id = lp.user_id WHERE un.unit_id = ?", [$uid]);
    if (!$unit || $unit['building_status'] !== 'Active' || $unit['ll_status'] !== 'Active' || $unit['ll_ver'] !== 'Verified' || $unit['availability_status'] === 'Unavailable') fail('This unit is not available for booking.', 422);
    $f = self::validateForm($v, $unit, true);
    if (!Upload::present('id_file')) $v->err['id_file'] = 'Upload a clear photo or PDF of your valid ID.';
    $v->done();
    $months = self::months($f['dur'], $f['custom']); $out = Billing::addMonths($f['in'], $months);
    $doc = null; $fl = Upload::files('id_file'); $doc = Upload::document($fl[0], 'booking-id');
    try {
      $bid = Db::tx(function () use ($u, $uid, $f, $out, $doc) {
        Db::q('SELECT unit_id FROM unit WHERE unit_id = ? FOR UPDATE', [$uid]);      // serialize competing submissions per unit
        $un = Db::row('SELECT monthly_rent, availability_status FROM unit WHERE unit_id = ?', [$uid]);
        if ($un['availability_status'] === 'Unavailable') fail('This unit is not available for booking.', 422);
        if (Db::val('SELECT 1 FROM booking WHERE unit_id = ? AND tenant_id = ? AND status IN (\'Pending\',\'Under Review\',\'Information Required\',\'Approved\')', [$uid, $u['tenant_id']]))
          fail('You already have an open application for this unit.', 409);
        if (self::conflicts($uid, $f['in'], $out)) fail('This unit is already reserved for part of that period. Choose different dates.', 409, ['move_in_date' => 'Dates conflict with an existing reservation.']);
        Db::q("INSERT INTO booking (unit_id, tenant_id, first_name, middle_name, last_name, contact_number, move_in_date, move_out_date, duration_id, custom_months, occupants, id_type, id_number, additional_requests, monthly_rent_snapshot, status)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'Pending')",
          [$uid, $u['tenant_id'], $f['first'], $f['mid'], $f['last'], $f['phone'], $f['in'], $out, $f['did'], $f['custom'], $f['occ'], $f['idt'], $f['idn'], $f['req'], $un['monthly_rent']]);
        $bid = Db::id();
        Db::q('INSERT INTO verification_document (user_id, booking_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?,?)', [$u['user_id'], $bid, $f['idt'], $doc['original'], $doc['stored'], $doc['mime'], $doc['size']]);
        self::history($bid, null, 'Pending', 'Application submitted');
        $lu = Notify::landlordUserOfUnit($uid);
        if ($lu) Notify::user($lu, 'booking_submitted', 'New booking application', $f['first'] . ' ' . $f['last'] . ' applied for a unit. Review the application.', '/app/bookings/' . $bid);
        return $bid;
      });
    } catch (Throwable $e) { Upload::delete($doc['stored'], true); throw $e; }
    Audit::log('booking_created', 'booking', $bid);
    Http::ok(['booking_id' => $bid]);
  }

  static function resubmit(array $b): void {
    $u = Auth::user(); $k = self::load((int)($b['booking_id'] ?? 0));
    if ($k['status'] !== 'Information Required') fail('This application cannot be edited right now.', 409);
    $unit = Db::row('SELECT * FROM unit WHERE unit_id = ?', [$k['unit_id']]);
    $v = new V($b); $f = self::validateForm($v, $unit, false); $v->done();
    $months = self::months($f['dur'], $f['custom']); $out = Billing::addMonths($f['in'], $months);
    $doc = null; if (Upload::present('id_file')) { $fl = Upload::files('id_file'); $doc = Upload::document($fl[0], 'booking-id'); }
    try {
      Db::tx(function () use ($u, $k, $f, $out, $doc, $b) {
        Db::q('SELECT unit_id FROM unit WHERE unit_id = ? FOR UPDATE', [$k['unit_id']]);
        if (self::conflicts((int)$k['unit_id'], $f['in'], $out, (int)$k['booking_id'])) fail('This unit is already reserved for part of that period. Choose different dates.', 409);
        Db::q("UPDATE booking SET contact_number=?, move_in_date=?, move_out_date=?, duration_id=?, custom_months=?, occupants=?, id_type=?, id_number=?, additional_requests=?, status='Pending' WHERE booking_id=?",
          [$f['phone'], $f['in'], $out, $f['did'], $f['custom'], $f['occ'], $f['idt'], $f['idn'], $f['req'], $k['booking_id']]);
        if ($doc) Db::q('INSERT INTO verification_document (user_id, booking_id, doc_type, original_name, stored_name, mime_type, file_size) VALUES (?,?,?,?,?,?,?)', [$u['user_id'], $k['booking_id'], $f['idt'], $doc['original'], $doc['stored'], $doc['mime'], $doc['size']]);
        self::history((int)$k['booking_id'], 'Information Required', 'Pending', trim((string)($b['note'] ?? '')) ?: 'Updated information submitted');
        $lu = Notify::landlordUserOfUnit((int)$k['unit_id']);
        if ($lu) Notify::user($lu, 'booking_updated', 'Booking information updated', Fmt::name($k) . ' submitted the requested information.', '/app/bookings/' . $k['booking_id']);
      });
    } catch (Throwable $e) { if ($doc) Upload::delete($doc['stored'], true); throw $e; }
    $_GET['id'] = $k['booking_id']; self::detail([]);
  }

  static function cancel(array $b): void {
    $u = Auth::user(); $k = self::load((int)($b['booking_id'] ?? 0));
    $has = (bool)Db::val('SELECT 1 FROM rental_agreement WHERE booking_id = ?', [$k['booking_id']]);
    if (!in_array('cancel', self::actionsFor($u, $k, $has), true)) fail('This application can no longer be cancelled.', 409);
    Db::tx(function () use ($k) {
      Db::q("UPDATE booking SET status = 'Cancelled' WHERE booking_id = ?", [$k['booking_id']]);
      self::history((int)$k['booking_id'], $k['status'], 'Cancelled', 'Cancelled by tenant');
      $lu = Notify::landlordUserOfUnit((int)$k['unit_id']);
      if ($lu) Notify::user($lu, 'booking_cancelled', 'Booking cancelled', Fmt::name($k) . ' cancelled the application for unit ' . $k['unit_number'] . '.', '/app/bookings/' . $k['booking_id']);
    });
    Audit::log('booking_cancelled', 'booking', (int)$k['booking_id']); $_GET['id'] = $k['booking_id']; self::detail([]);
  }

  // ---- landlord (or Admin intervention): review / approve / reject / request info ----
  static function decide(array $b): void {
    $u = Auth::user(); $k = self::load((int)($b['booking_id'] ?? 0)); $act = $b['action'] ?? '';
    $has = (bool)Db::val('SELECT 1 FROM rental_agreement WHERE booking_id = ?', [$k['booking_id']]);
    if (!in_array($act, ['review', 'approve', 'reject', 'request_info'], true) || !in_array($act, self::actionsFor($u, $k, $has), true)) fail('That action is not allowed for this application.', 409);
    $reason = trim((string)($b['reason'] ?? ''));
    if (in_array($act, ['reject', 'request_info'], true) && mb_strlen($reason) < 5) fail('Please give a reason.', 422, ['reason' => 'Please give a reason (at least 5 characters).']);
    $to = ['review' => 'Under Review', 'approve' => 'Approved', 'reject' => 'Rejected', 'request_info' => 'Information Required'][$act];
    Db::tx(function () use ($u, $k, $act, $to, $reason, $b) {
      Db::q('SELECT unit_id FROM unit WHERE unit_id = ? FOR UPDATE', [$k['unit_id']]);
      $cur = Db::row('SELECT status, move_in_date, move_out_date, custom_months, duration_id FROM booking WHERE booking_id = ? FOR UPDATE', [$k['booking_id']]);
      if ($cur['status'] !== $k['status']) fail('This application was just updated by someone else. Refresh and try again.', 409);
      if ($act === 'approve') {
        if ($cur['move_in_date'] < date('Y-m-d')) fail('The preferred move-in date has already passed. Use "Request information" so the tenant can choose a new date before you approve.', 409);
        $out = $cur['move_out_date'];
        if ($k['is_custom'] && !empty($b['approved_months'])) {
          $m = (int)$b['approved_months']; if ($m < 1 || $m > 60) fail('Approved duration must be between 1 and 60 months.', 422, ['approved_months' => 'Enter 1 to 60 months.']);
          $out = Billing::addMonths($cur['move_in_date'], $m); Db::q('UPDATE booking SET custom_months = ?, move_out_date = ? WHERE booking_id = ?', [$m, $out, $k['booking_id']]);
        }
        $un = Db::row('SELECT availability_status FROM unit WHERE unit_id = ?', [$k['unit_id']]);
        if ($un['availability_status'] === 'Unavailable') fail('This unit is marked Unavailable. Make it available before approving.', 409);
        if (self::conflicts((int)$k['unit_id'], $cur['move_in_date'], $out, (int)$k['booking_id'])) fail('Another approved booking or rental already covers part of this period. This application cannot be approved.', 409);
      }
      Db::q('UPDATE booking SET status = ?, decision_reason = ?, reviewed_by_user_id = ?, reviewed_at = NOW() WHERE booking_id = ?', [$to, $reason ?: null, $u['user_id'], $k['booking_id']]);
      self::history((int)$k['booking_id'], $k['status'], $to, $reason ?: null);
      $msgs = ['review' => ['Application under review', 'Your application for unit ' . $k['unit_number'] . ' is now being reviewed.'],
        'approve' => ['Application approved', 'Your application for unit ' . $k['unit_number'] . ' was approved. The landlord will prepare your rental agreement.'],
        'reject' => ['Application rejected', 'Your application for unit ' . $k['unit_number'] . ' was rejected. Reason: ' . $reason],
        'request_info' => ['More information needed', 'The landlord needs more information for unit ' . $k['unit_number'] . ': ' . $reason]][$act];
      Notify::user((int)$k['tenant_user_id'], 'booking_' . $act, $msgs[0], $msgs[1], '/app/bookings/' . $k['booking_id']);
    });
    Audit::log('booking_' . $act, 'booking', (int)$k['booking_id'], $reason); $_GET['id'] = $k['booking_id']; self::detail([]);
  }
}
