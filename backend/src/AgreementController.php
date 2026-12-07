<?php
// Rental agreements: created by the landlord and activated when the tenant accepts.
class AgreementController {
  const DEFAULT_TERMS = "1. The tenant shall pay the monthly rent on or before the due day each month.\n2. The security deposit is held by the landlord and refunded at the end of the rental, less any lawful deductions for damage or unpaid balances.\n3. Advance rent, if any, is applied to the final month(s) of the rental period.\n4. The tenant shall keep the unit clean and in good condition and shall not sublease it without the landlord's written consent.\n5. The number of occupants shall not exceed the unit's stated capacity.\n6. Either party must give at least 30 days' written notice before ending the agreement early.\n7. Late payments may be reported as overdue in the system and may affect renewal.";

  static function index(array $b): void {
    $u = Auth::user(); Billing::sync(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id'); $w = [$c];
    if (($st = $_GET['status'] ?? '') !== '') { $w[] = 'a.status = ?'; $p[] = $st === 'Pending' ? 'Pending Agreement' : $st; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(tu.first_name, ' ', tu.last_name) LIKE ? OR un.unit_number LIKE ? OR bd.name LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    Http::ok(['items' => Db::rows("SELECT a.agreement_id, a.status, a.start_date, a.end_date, a.duration_months, a.monthly_rent, a.tenant_accepted_at, un.unit_number, bd.name AS building_name,
        CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name, tu.profile_photo AS tenant_photo
      FROM rental_agreement a JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id
      WHERE " . implode(' AND ', $w) . ' ORDER BY a.created_at DESC, a.agreement_id DESC LIMIT 500', $p)]);
  }
  static function load(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id');
    $r = Db::row("SELECT a.*, un.unit_number, un.capacity, ty.name AS unit_type, bd.building_id, bd.name AS building_name, bd.address_line, bd.city, bd.province, bd.region_code, bd.province_code, bd.city_code, bd.barangay_code,
        CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name, tu.email AS tenant_email, tu.contact_number AS tenant_contact, tu.user_id AS tenant_user_id,
        CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name, lu.email AS landlord_email, lu.contact_number AS landlord_contact, lp.payment_instructions
      FROM rental_agreement a JOIN unit un ON un.unit_id = a.unit_id JOIN unit_type ty ON ty.type_id = un.type_id JOIN building bd ON bd.building_id = un.building_id
      JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id JOIN users lu ON lu.user_id = lp.user_id
      WHERE a.agreement_id = ? AND $c", array_merge([$id], $p));
    if (!$r) fail('Agreement not found.', 404);
    $r['location'] = LocationData::labels($r);
    return $r;
  }
  static function detail(array $b): void {
    $u = Auth::user(); Billing::sync(); $a = self::load((int)($_GET['id'] ?? 0)); $id = (int)$a['agreement_id'];
    $a['bills'] = Db::rows('SELECT bill_id, bill_type, period_start, period_end, due_date, amount_due, amount_paid, status FROM rental_bill WHERE agreement_id = ? ORDER BY due_date, bill_id', [$id]);
    $paid = fn($type) => (float)Db::val("SELECT COALESCE(SUM(amount_paid),0) FROM rental_bill WHERE agreement_id = ? AND bill_type = ?", [$id, $type]);
    $a['deposit_paid'] = $paid('Security Deposit'); $a['advance_paid'] = $paid('Advance Rent');
    $a['advance_required'] = round((float)$a['monthly_rent'] * (int)$a['advance_months'], 2);
    $a['balance'] = (float)Db::val("SELECT COALESCE(SUM(amount_due - amount_paid),0) FROM rental_bill WHERE agreement_id = ? AND bill_type = 'Monthly Rent'", [$id]);
    $a['actions'] = [];
    if ($a['status'] === 'Pending Agreement') {
      if ($u['role'] === 'Landlord') { if (!$a['tenant_accepted_at']) $a['actions'][] = 'edit'; $a['actions'][] = 'terminate'; }
      if ($u['role'] === 'Tenant' && !$a['tenant_accepted_at']) $a['actions'][] = 'accept';
      if ($u['role'] === 'Admin') $a['actions'][] = 'terminate';
    } elseif (in_array($a['status'], ['Active', 'Expiring'], true) && $u['role'] !== 'Tenant') $a['actions'][] = 'terminate';
    unset($a['tenant_user_id']);
    Http::ok(['agreement' => $a]);
  }

  private static function terms(V $v, array $b): array {
    $dep = $v->money('security_deposit', 'Security deposit', true, 0, 1000000); $adv = $v->int('advance_months', 'Advance rent (months)', true, 0, 3);
    $due = $v->int('due_day', 'Payment due day', true, 1, 28); $terms = $v->str('terms', 'Terms and conditions', false, 8000) ?: self::DEFAULT_TERMS;
    return [$dep, $adv, $due, $terms];
  }

  static function create(array $b): void {
    $u = Auth::user(); $k = BookingController::load((int)($b['booking_id'] ?? 0));
    if ($k['status'] !== 'Approved') fail('Only approved bookings can become agreements.', 409);
    if (Db::val('SELECT 1 FROM rental_agreement WHERE booking_id = ?', [$k['booking_id']])) fail('An agreement already exists for this booking.', 409);
    if ($k['move_in_date'] < date('Y-m-d')) fail('The move-in date of this booking has already passed. Ask the tenant to submit a new booking with a new date.', 409);
    $v = new V($b); [$dep, $adv, $due, $terms] = self::terms($v, $b); $v->done();
    $months = $k['is_custom'] ? (int)$k['custom_months'] : (int)Db::val('SELECT months FROM rental_duration WHERE duration_id = ?', [$k['duration_id']]);
    if ($adv >= $months) fail('Advance rent months must be fewer than the rental duration.', 422, ['advance_months' => 'Must be fewer than the duration.']);
    $end = Billing::endDate($k['move_in_date'], $months);
    $aid = Db::tx(function () use ($u, $k, $dep, $adv, $due, $terms, $months, $end) {
      Db::q('SELECT unit_id FROM unit WHERE unit_id = ? FOR UPDATE', [$k['unit_id']]);
      if (BookingController::conflicts((int)$k['unit_id'], $k['move_in_date'], $k['move_out_date'], (int)$k['booking_id'])) fail('The unit is no longer free for this period.', 409);
      // Rent is copied from the booking snapshot (server-side), never from the request.
      Db::q("INSERT INTO rental_agreement (booking_id, unit_id, tenant_id, landlord_id, monthly_rent, security_deposit, advance_months, start_date, end_date, duration_months, due_day, terms, status)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?, 'Pending Agreement')", [$k['booking_id'], $k['unit_id'], $k['tenant_id'], $u['landlord_id'], $k['monthly_rent_snapshot'], $dep, $adv, $k['move_in_date'], $end, $months, $due, $terms]);
      $aid = Db::id();
      Notify::user((int)$k['tenant_user_id'], 'agreement_ready', 'Rental agreement ready', 'Review and accept the agreement for unit ' . $k['unit_number'] . '.', '/app/agreement');
      return $aid;
    });
    Audit::log('agreement_created', 'agreement', $aid); $_GET['id'] = $aid; self::detail([]);
  }

  static function update(array $b): void {
    $a = self::load((int)($b['agreement_id'] ?? 0));
    if ($a['status'] !== 'Pending Agreement' || $a['tenant_accepted_at']) fail('This agreement can no longer be edited.', 409);
    $v = new V($b); [$dep, $adv, $due, $terms] = self::terms($v, $b); $v->done();
    if ($adv >= (int)$a['duration_months']) fail('Advance rent months must be fewer than the rental duration.', 422, ['advance_months' => 'Must be fewer than the duration.']);
    Db::q('UPDATE rental_agreement SET security_deposit=?, advance_months=?, due_day=?, terms=? WHERE agreement_id=?', [$dep, $adv, $due, $terms, $a['agreement_id']]);
    Audit::log('agreement_updated', 'agreement', (int)$a['agreement_id']); $_GET['id'] = $a['agreement_id']; self::detail([]);
  }

  static function accept(array $b): void {
    $a = self::load((int)($b['agreement_id'] ?? 0));
    $u = Auth::user();
    Db::tx(function () use ($a, $u) {
      $unit = Db::row('SELECT unit_id, unit_number FROM unit WHERE unit_id = ? FOR UPDATE', [$a['unit_id']]);
      if (!$unit) fail('Unit not found.', 404);
      $locked = Db::row('SELECT * FROM rental_agreement WHERE agreement_id = ? FOR UPDATE', [$a['agreement_id']]);
      if (!$locked || (int)$locked['tenant_id'] !== (int)$u['tenant_id']) fail('Agreement not found.', 404);
      if ($locked['status'] !== 'Pending Agreement' || $locked['tenant_accepted_at']) fail('This agreement cannot be accepted.', 409);
      if ($locked['start_date'] < date('Y-m-d')) fail('The start date of this agreement has already passed. Ask the landlord to cancel it and create a new booking.', 409);
      $locked['unit_number'] = $unit['unit_number'];
      self::activateLocked($locked, true);

      $lu = Db::val('SELECT user_id FROM landlord_profile WHERE landlord_id = ?', [$locked['landlord_id']]);
      if ($lu) Notify::user((int)$lu, 'agreement_accepted', 'Tenant accepted the agreement', $a['tenant_name'] . ' accepted the agreement. The rental is now active and initial bills are ready.', '/app/agreements/' . $a['agreement_id']);
    });
    Audit::log('agreement_accepted', 'agreement', (int)$a['agreement_id']);
    Audit::log('agreement_activated', 'agreement', (int)$a['agreement_id']);
    $_GET['id'] = $a['agreement_id']; self::detail([]);
  }

  private static function activateLocked(array $a, bool $accepting = false): void {
    if ($a['status'] !== 'Pending Agreement' || ($accepting ? !empty($a['tenant_accepted_at']) : empty($a['tenant_accepted_at'])))
      fail($accepting ? 'This agreement cannot be accepted.' : 'The tenant must accept the agreement before it can be activated.', 409);
    if (Db::val("SELECT 1 FROM rental_agreement WHERE unit_id = ? AND agreement_id <> ? AND status IN ('Active','Expiring') AND start_date <= ? AND end_date >= ? LIMIT 1", [$a['unit_id'], $a['agreement_id'], $a['end_date'], $a['start_date']]))
      fail('Another active rental overlaps these dates.', 409);

    if ($accepting) {
      Db::q("UPDATE rental_agreement SET tenant_accepted_at = NOW(), status = 'Active', activated_at = NOW() WHERE agreement_id = ? AND status = 'Pending Agreement' AND tenant_accepted_at IS NULL", [$a['agreement_id']]);
    } else {
      Db::q("UPDATE rental_agreement SET status = 'Active', activated_at = NOW() WHERE agreement_id = ? AND status = 'Pending Agreement' AND tenant_accepted_at IS NOT NULL", [$a['agreement_id']]);
    }
    Db::q("UPDATE unit SET availability_status = 'Occupied' WHERE unit_id = ?", [$a['unit_id']]);
    Db::q("UPDATE booking SET status = 'Converted to Rental' WHERE booking_id = ?", [$a['booking_id']]);
    BookingController::history((int)$a['booking_id'], 'Approved', 'Converted to Rental', 'Agreement activated');
    Billing::openInitial($a);
    Billing::refreshStatuses();
    $tu = Notify::tenantUser((int)$a['tenant_id']);
    if ($tu) Notify::user($tu, 'rental_active', 'Your rental is active', 'Your rental for unit ' . $a['unit_number'] . ' is now active. Your first bills are ready.', '/app/bills');
  }

  static function activate(array $b): void {
    $a0 = self::load((int)($b['agreement_id'] ?? 0));
    Db::tx(function () use ($a0) {
      $unit = Db::row('SELECT unit_id, unit_number FROM unit WHERE unit_id = ? FOR UPDATE', [$a0['unit_id']]);
      if (!$unit) fail('Unit not found.', 404);
      $a = Db::row('SELECT * FROM rental_agreement WHERE agreement_id = ? FOR UPDATE', [$a0['agreement_id']]);
      if (!$a) fail('Agreement not found.', 404);
      $a['unit_number'] = $unit['unit_number'];
      self::activateLocked($a);
    });
    Audit::log('agreement_activated', 'agreement', (int)$a0['agreement_id']); $_GET['id'] = $a0['agreement_id']; self::detail([]);
  }

  static function terminate(array $b): void {
    $a = self::load((int)($b['agreement_id'] ?? 0)); $reason = trim((string)($b['reason'] ?? ''));
    if (!in_array($a['status'], ['Pending Agreement', 'Active', 'Expiring'], true)) fail('This agreement is already closed.', 409);
    if (mb_strlen($reason) < 5) fail('Please give a reason.', 422, ['reason' => 'Please give a reason (at least 5 characters).']);
    Db::tx(function () use ($a, $reason) {
      $wasLive = $a['status'] !== 'Pending Agreement';
      Db::q("UPDATE rental_agreement SET status = 'Terminated', ended_reason = ? WHERE agreement_id = ?", [mb_substr($reason, 0, 255), $a['agreement_id']]);
      if ($wasLive) {
        Billing::releaseUnit((int)$a['unit_id']);
        // Stop billing: remove future bills nobody has paid or submitted a payment for.
        Db::q('DELETE FROM rental_bill WHERE agreement_id = ? AND amount_paid = 0 AND due_date > ? AND NOT EXISTS (SELECT 1 FROM payment p WHERE p.bill_id = rental_bill.bill_id)', [$a['agreement_id'], date('Y-m-d')]);
      } else {
        Db::q("UPDATE booking SET status = 'Cancelled' WHERE booking_id = ?", [$a['booking_id']]);
        BookingController::history((int)$a['booking_id'], 'Approved', 'Cancelled', 'Agreement cancelled: ' . $reason);
      }
      Notify::user((int)$a['tenant_user_id'], 'agreement_terminated', 'Rental agreement ended', 'Your agreement for unit ' . $a['unit_number'] . ' was terminated. Reason: ' . $reason, '/app/agreement');
    });
    Audit::log('agreement_terminated', 'agreement', (int)$a['agreement_id'], $reason); $_GET['id'] = $a['agreement_id']; self::detail([]);
  }

  // Tenant shortcut: their current (or latest) agreement.
  static function mine(array $b): void {
    $u = Auth::user(); Billing::sync();
    $id = Db::val("SELECT agreement_id FROM rental_agreement WHERE tenant_id = ? ORDER BY FIELD(status,'Active','Expiring','Pending Agreement','Completed','Terminated'), agreement_id DESC LIMIT 1", [$u['tenant_id']]);
    if (!$id) Http::ok(['agreement' => null]);
    $_GET['id'] = $id; self::detail([]);
  }
}
