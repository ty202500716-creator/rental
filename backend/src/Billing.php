<?php
// Automatic rental billing. Idempotent: UNIQUE(agreement_id, bill_type, period_start) makes duplicate bills impossible.
class Billing {
  const LOOKAHEAD_DAYS = 15;      // bills are created this many days before their due date
  const DUE_SOON_DAYS = 7;        // status becomes 'Due' this many days before the due date
  const EXPIRING_DAYS = 30;

  static function addMonths(string $date, int $m): string {
    $d = new DateTimeImmutable($date); $day = (int)$d->format('j');
    $f = $d->modify('first day of this month')->modify(($m >= 0 ? '+' : '') . $m . ' month');
    return $f->setDate((int)$f->format('Y'), (int)$f->format('n'), min($day, (int)$f->format('t')))->format('Y-m-d');
  }
  static function endDate(string $start, int $months): string { return date('Y-m-d', strtotime(self::addMonths($start, $months) . ' -1 day')); }
  static function periodStart(array $a, int $i): string { return self::addMonths($a['start_date'], $i); }
  static function periodEnd(array $a, int $i): string { return date('Y-m-d', strtotime(self::addMonths($a['start_date'], $i + 1) . ' -1 day')); }
  static function dueDate(array $a, int $i): string {
    if ($i === 0) return $a['start_date'];
    $ps = new DateTimeImmutable(self::periodStart($a, $i));
    return $ps->setDate((int)$ps->format('Y'), (int)$ps->format('n'), min((int)$a['due_day'], (int)$ps->format('t')))->format('Y-m-d');
  }
  // Number of monthly-rent bills; the last advance_months months are covered by the advance-rent bill.
  static function rentBillCount(array $a): int { return max(0, (int)$a['duration_months'] - (int)$a['advance_months']); }

  private static function insertBill(array $a, string $type, string $ps, string $pe, string $due, float $amount): int {
    $s = Db::q('INSERT IGNORE INTO rental_bill (agreement_id, bill_type, period_start, period_end, due_date, amount_due, status) VALUES (?,?,?,?,?,?,?)',
      [$a['agreement_id'], $type, $ps, $pe, $due, $amount, 'Upcoming']);
    return $s->rowCount() === 1 ? Db::id() : 0;
  }
  private static function notifyBill(array $a, int $billId, string $label, string $due, float $amt): void {
    $tu = Notify::tenantUser((int)$a['tenant_id']);
    if ($tu) Notify::user($tu, 'bill_generated', 'New bill: ' . $label, $label . ' of ' . Fmt::peso($amt) . ' is due on ' . date('M j, Y', strtotime($due)) . '.', '/app/bills/' . $billId, 'bill:' . $billId);
  }

  // Called inside the activation transaction: deposit, advance rent and the first month.
  static function openInitial(array $a): void {
    $s = $a['start_date'];
    if ((float)$a['security_deposit'] > 0) { $id = self::insertBill($a, 'Security Deposit', $s, $s, $s, (float)$a['security_deposit']); if ($id) self::notifyBill($a, $id, 'Security deposit', $s, (float)$a['security_deposit']); }
    if ((int)$a['advance_months'] > 0) {
      $n = (int)$a['duration_months'] - (int)$a['advance_months']; $amt = round((float)$a['monthly_rent'] * (int)$a['advance_months'], 2);
      $id = self::insertBill($a, 'Advance Rent', self::periodStart($a, $n), $a['end_date'], $s, $amt); if ($id) self::notifyBill($a, $id, 'Advance rent', $s, $amt);
    }
    if (self::rentBillCount($a) > 0) { $id = self::insertBill($a, 'Monthly Rent', $s, self::periodEnd($a, 0), self::dueDate($a, 0), (float)$a['monthly_rent']); if ($id) self::notifyBill($a, $id, 'Monthly rent', self::dueDate($a, 0), (float)$a['monthly_rent']); }
  }

  static function generateRecurring(): int {
    $look = date('Y-m-d', strtotime('+' . self::LOOKAHEAD_DAYS . ' days')); $made = 0;
    foreach (Db::rows("SELECT * FROM rental_agreement WHERE status IN ('Active','Expiring')") as $a) {
      $n = self::rentBillCount($a);
      for ($i = 0; $i < $n; $i++) {
        $due = self::dueDate($a, $i); if ($due > $look) break;
        $id = self::insertBill($a, 'Monthly Rent', self::periodStart($a, $i), self::periodEnd($a, $i), $due, (float)$a['monthly_rent']);
        if ($id) { $made++; self::notifyBill($a, $id, 'Monthly rent', $due, (float)$a['monthly_rent']); }
      }
    }
    return $made;
  }

  // Status is derived from amounts and dates, never typed by hand.
  static function refreshStatuses(?int $billId = null): void {
    $t = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+' . self::DUE_SOON_DAYS . ' days'));
    $case = "CASE WHEN amount_paid >= amount_due THEN 'Paid' WHEN due_date < ? THEN 'Overdue' WHEN amount_paid > 0 THEN 'Partially Paid' WHEN due_date <= ? THEN 'Due' ELSE 'Upcoming' END";
    $sql = "UPDATE rental_bill SET status = $case WHERE status <> 'Paid'" . ($billId ? ' AND bill_id = ?' : '');
    Db::q($sql, array_merge([$t, $soon], $billId ? [$billId] : []));
    if ($billId) Db::q("UPDATE rental_bill SET status = 'Paid' WHERE bill_id = ? AND amount_paid >= amount_due", [$billId]);
  }

  static function reminders(): void {
    $rows = Db::rows("SELECT b.bill_id, b.bill_type, b.due_date, b.status, b.amount_due - b.amount_paid AS balance, tp.user_id AS tenant_user, lp.user_id AS landlord_user
      FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id
      JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id WHERE b.status IN ('Due','Overdue') AND a.status IN ('Active','Expiring','Completed')");
    foreach ($rows as $r) {
      $due = date('M j, Y', strtotime($r['due_date'])); $id = (int)$r['bill_id'];
      if ($r['status'] === 'Due') Notify::user((int)$r['tenant_user'], 'payment_due', 'Payment due soon', $r['bill_type'] . ' of ' . Fmt::peso($r['balance']) . ' is due on ' . $due . '.', '/app/bills/' . $id, 'due:' . $id);
      else {
        Notify::user((int)$r['tenant_user'], 'payment_overdue', 'Payment overdue', $r['bill_type'] . ' balance of ' . Fmt::peso($r['balance']) . ' was due on ' . $due . '.', '/app/bills/' . $id, 'overdue:' . $id);
        Notify::user((int)$r['landlord_user'], 'payment_overdue', 'Tenant payment overdue', $r['bill_type'] . ' balance of ' . Fmt::peso($r['balance']) . ' (due ' . $due . ') is overdue.', '/app/bills/' . $id, 'overdue-ll:' . $id);
      }
    }
  }

  // A unit must not stay reserved by something nobody finished: an agreement the tenant never accepted, or an approved
  // booking the landlord never turned into an agreement, once the move-in date has passed.
  static function expireStale(): void {
    $t = date('Y-m-d');
    $hist = 'INSERT INTO booking_status_history (booking_id, from_status, to_status, actor_user_id, note) VALUES (?, ?, ?, NULL, ?)';
    foreach (Db::rows("SELECT a.agreement_id, a.booking_id, un.unit_number, tp.user_id AS tenant_user, lp.user_id AS landlord_user FROM rental_agreement a
      JOIN unit un ON un.unit_id = a.unit_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id
      WHERE a.status = 'Pending Agreement' AND a.start_date < ?", [$t]) as $a) {
      $id = (int)$a['agreement_id'];
      Db::q("UPDATE rental_agreement SET status = 'Terminated', ended_reason = ? WHERE agreement_id = ? AND status = 'Pending Agreement'", ['Expired: not accepted before the start date.', $id]);
      Db::q("UPDATE booking SET status = 'Cancelled' WHERE booking_id = ? AND status = 'Approved'", [$a['booking_id']]);
      Db::q($hist, [$a['booking_id'], 'Approved', 'Cancelled', 'Agreement expired: not accepted before the start date']);
      $msg = 'The agreement for unit ' . $a['unit_number'] . ' was not accepted before its start date and was cancelled.';
      Notify::user((int)$a['tenant_user'], 'agreement_expired', 'Agreement expired', $msg . ' You can submit a new booking.', '/app/bookings/' . $a['booking_id'], 'agr-expired:' . $id);
      Notify::user((int)$a['landlord_user'], 'agreement_expired', 'Agreement expired', $msg . ' The unit is free again.', '/app/bookings/' . $a['booking_id'], 'agr-expired:' . $id);
    }
    foreach (Db::rows("SELECT k.booking_id, un.unit_number, tp.user_id AS tenant_user, lp.user_id AS landlord_user FROM booking k
      JOIN unit un ON un.unit_id = k.unit_id JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = k.tenant_id JOIN landlord_profile lp ON lp.landlord_id = bd.landlord_id
      WHERE k.status = 'Approved' AND k.move_in_date < ? AND NOT EXISTS (SELECT 1 FROM rental_agreement ra WHERE ra.booking_id = k.booking_id)", [$t]) as $k) {
      $id = (int)$k['booking_id'];
      Db::q("UPDATE booking SET status = 'Cancelled' WHERE booking_id = ? AND status = 'Approved'", [$id]);
      Db::q($hist, [$id, 'Approved', 'Cancelled', 'Expired: no rental agreement was created before the move-in date']);
      $msg = 'The approved booking for unit ' . $k['unit_number'] . ' expired because no rental agreement was created before the move-in date.';
      Notify::user((int)$k['tenant_user'], 'booking_expired', 'Booking expired', $msg . ' You can submit a new booking.', '/app/bookings/' . $id, 'bk-expired:' . $id);
      Notify::user((int)$k['landlord_user'], 'booking_expired', 'Booking expired', $msg, '/app/bookings/' . $id, 'bk-expired:' . $id);
    }
  }

  static function syncAgreements(): void {
    $t = date('Y-m-d'); $soon = date('Y-m-d', strtotime('+' . self::EXPIRING_DAYS . ' days'));
    foreach (Db::rows("SELECT a.*, tp.user_id AS tenant_user, lp.user_id AS landlord_user FROM rental_agreement a
      JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id WHERE a.status IN ('Active','Expiring')") as $a) {
      $id = (int)$a['agreement_id'];
      if ($a['end_date'] < $t) {
        Db::q("UPDATE rental_agreement SET status = 'Completed' WHERE agreement_id = ?", [$id]);
        self::releaseUnit((int)$a['unit_id']);
        Notify::user((int)$a['tenant_user'], 'rental_completed', 'Rental completed', 'Your rental agreement #' . $id . ' has ended.', '/app/agreement', 'completed:' . $id);
        Notify::user((int)$a['landlord_user'], 'rental_completed', 'Rental completed', 'Agreement #' . $id . ' has ended and the unit is available again.', '/app/agreements/' . $id, 'completed:' . $id);
      } elseif ($a['end_date'] <= $soon) {
        if ($a['status'] !== 'Expiring') Db::q("UPDATE rental_agreement SET status = 'Expiring' WHERE agreement_id = ?", [$id]);
        $d = date('M j, Y', strtotime($a['end_date']));
        Notify::user((int)$a['tenant_user'], 'rental_expiring', 'Rental ending soon', 'Your agreement ends on ' . $d . '. Contact your landlord about renewal.', '/app/agreement', 'expiring:' . $id);
        Notify::user((int)$a['landlord_user'], 'rental_expiring', 'Agreement expiring', 'Agreement #' . $id . ' ends on ' . $d . '.', '/app/agreements/' . $id, 'expiring:' . $id);
      }
    }
  }
  static function releaseUnit(int $unitId): void {
    Db::q("UPDATE unit SET availability_status = 'Available' WHERE unit_id = ? AND availability_status = 'Occupied'
      AND NOT EXISTS (SELECT 1 FROM rental_agreement WHERE unit_id = ? AND status IN ('Active','Expiring'))", [$unitId, $unitId]);
  }

  // Throttled entry point used by dashboards and the cron script. The UPDATE is atomic, so concurrent requests run it once.
  static function sync(bool $force = false): void {
    $cut = date('Y-m-d H:i:s', time() - 300); $now = date('Y-m-d H:i:s');
    $won = Db::q("UPDATE system_state SET state_value = ? WHERE state_key = 'billing_last_run' AND (state_value < ? OR ?)", [$now, $cut, $force ? 1 : 0])->rowCount();
    if ($won !== 1) return;
    self::expireStale(); self::syncAgreements(); self::generateRecurring(); self::refreshStatuses(); self::reminders();
  }
}
