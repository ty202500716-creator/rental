<?php
// Dashboard statistics and reports. Everything is computed live from the database (single source of truth).
class ReportController {
  private static function card(string $key, string $label, $value, string $fmt, string $link, ?string $hint = null): array {
    return ['key' => $key, 'label' => $label, 'value' => $value, 'format' => $fmt, 'link' => $link, 'hint' => $hint];
  }
  private static function n(string $sql, array $p = []): int { return (int)Db::val($sql, $p); }
  private static function money(string $sql, array $p = []): float { return (float)Db::val($sql, $p); }

  static function dashboard(array $b): void {
    $u = Auth::user(); Billing::sync(); $role = $u['role']; $cards = [];
    if ($role === 'Admin') {
      $cards = [
        self::card('users', 'Total users', self::n('SELECT COUNT(*) FROM users'), 'int', '/app/users'),
        self::card('landlords', 'Landlords', self::n("SELECT COUNT(*) FROM users WHERE role = 'Landlord'"), 'int', '/app/landlords'),
        self::card('tenants', 'Tenants', self::n("SELECT COUNT(*) FROM users WHERE role = 'Tenant'"), 'int', '/app/tenants'),
        self::card('pending_approvals', 'Pending landlord approvals', self::n("SELECT COUNT(*) FROM landlord_application WHERE status IN ('Pending','Under Review')"), 'int', '/app/landlord-approvals', 'Needs review'),
        self::card('buildings', 'Buildings', self::n('SELECT COUNT(*) FROM building'), 'int', '/app/buildings'),
        self::card('units', 'Units', self::n('SELECT COUNT(*) FROM unit'), 'int', '/app/units'),
        self::card('available', 'Available units', self::n("SELECT COUNT(*) FROM unit WHERE availability_status = 'Available'"), 'int', '/app/units?status=Available'),
        self::card('occupied', 'Occupied units', self::n("SELECT COUNT(*) FROM unit WHERE availability_status = 'Occupied'"), 'int', '/app/units?status=Occupied'),
        self::card('pending_bookings', 'Pending bookings', self::n("SELECT COUNT(*) FROM booking WHERE status IN ('Pending','Under Review')"), 'int', '/app/bookings?status=Pending'),
        self::card('active_rentals', 'Active rentals', self::n("SELECT COUNT(*) FROM rental_agreement WHERE status IN ('Active','Expiring')"), 'int', '/app/agreements?status=Active'),
        self::card('pending_payments', 'Pending payment verifications', self::n("SELECT COUNT(*) FROM payment WHERE status = 'Pending Verification'"), 'int', '/app/payments?status=Pending Verification', 'Needs review'),
        self::card('collections', 'Total rental collections', self::money("SELECT COALESCE(SUM(amount),0) FROM payment WHERE status = 'Verified'"), 'money', '/app/payments?status=Verified'),
        self::card('overdue', 'Overdue payments', self::n("SELECT COUNT(*) FROM rental_bill WHERE status = 'Overdue'"), 'int', '/app/bills?status=Overdue'),
      ];
      Http::ok(['role' => $role, 'cards' => $cards]);
    }
    if ($role === 'Landlord') {
      $l = (int)$u['landlord_id']; $bl = 'JOIN unit un ON un.unit_id = a.unit_id'; $m = date('Y-m-01');
      $cards = [
        self::card('buildings', 'Buildings', self::n('SELECT COUNT(*) FROM building WHERE landlord_id = ?', [$l]), 'int', '/app/buildings'),
        self::card('units', 'Units', self::n('SELECT COUNT(*) FROM unit un JOIN building b ON b.building_id = un.building_id WHERE b.landlord_id = ?', [$l]), 'int', '/app/units'),
        self::card('available', 'Available units', self::n("SELECT COUNT(*) FROM unit un JOIN building b ON b.building_id = un.building_id WHERE b.landlord_id = ? AND un.availability_status = 'Available'", [$l]), 'int', '/app/units?status=Available'),
        self::card('occupied', 'Occupied units', self::n("SELECT COUNT(*) FROM unit un JOIN building b ON b.building_id = un.building_id WHERE b.landlord_id = ? AND un.availability_status = 'Occupied'", [$l]), 'int', '/app/units?status=Occupied'),
        self::card('pending_bookings', 'Pending bookings', self::n("SELECT COUNT(*) FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building b ON b.building_id = un.building_id WHERE b.landlord_id = ? AND k.status IN ('Pending','Under Review')", [$l]), 'int', '/app/bookings?status=Pending', 'Needs review'),
        self::card('active_tenants', 'Active tenants', self::n("SELECT COUNT(DISTINCT tenant_id) FROM rental_agreement WHERE landlord_id = ? AND status IN ('Active','Expiring')", [$l]), 'int', '/app/tenants'),
        self::card('monthly_collection', 'Collected this month', self::money("SELECT COALESCE(SUM(p.amount),0) FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.landlord_id = ? AND p.status = 'Verified' AND p.verified_at >= ?", [$l, $m]), 'money', '/app/payments?status=Verified'),
        self::card('pending_payments', 'Pending payment verifications', self::n("SELECT COUNT(*) FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.landlord_id = ? AND p.status = 'Pending Verification'", [$l]), 'int', '/app/payments?status=Pending Verification', 'Needs review'),
        self::card('overdue', 'Overdue payments', self::n("SELECT COUNT(*) FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.landlord_id = ? AND b.status = 'Overdue'", [$l]), 'int', '/app/bills?status=Overdue'),
      ];
      Http::ok(['role' => $role, 'cards' => $cards]);
    }
    // Tenant
    $t = (int)$u['tenant_id'];
    $ag = Db::row("SELECT a.agreement_id, a.monthly_rent, a.status, un.unit_number, bd.name AS building_name FROM rental_agreement a JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id
      WHERE a.tenant_id = ? AND a.status IN ('Active','Expiring','Pending Agreement') ORDER BY FIELD(a.status,'Active','Expiring','Pending Agreement'), a.agreement_id DESC LIMIT 1", [$t]);
    $next = Db::row("SELECT b.bill_id, b.due_date, (b.amount_due - b.amount_paid) AS balance, b.bill_type FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.tenant_id = ? AND b.amount_paid < b.amount_due ORDER BY b.due_date ASC, b.bill_id ASC LIMIT 1", [$t]);
    $out = self::money("SELECT COALESCE(SUM(b.amount_due - b.amount_paid),0) FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.tenant_id = ? AND b.status IN ('Due','Partially Paid','Overdue')", [$t]);
    $overdue = self::n("SELECT COUNT(*) FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.tenant_id = ? AND b.status = 'Overdue'", [$t]);
    $awaiting = self::n("SELECT COUNT(*) FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id WHERE a.tenant_id = ? AND p.status = 'Pending Verification'", [$t]);
    $status = $overdue ? 'Overdue' : ($awaiting ? 'Awaiting verification' : ($out > 0 ? 'Payment due' : ($ag ? 'Up to date' : 'No active rental')));
    $cards = [
      self::card('current', 'Current rental', $ag ? $ag['building_name'] . ' - Unit ' . $ag['unit_number'] : 'No active rental', 'text', $ag ? '/app/agreement' : '/', $ag ? $ag['status'] : 'Browse properties to get started'),
      self::card('rent', 'Monthly rent', $ag ? (float)$ag['monthly_rent'] : 0, $ag ? 'money' : 'text', '/app/agreement'),
      self::card('next_due', 'Next payment due', $next ? date('M j, Y', strtotime($next['due_date'])) : 'None', 'text', $next ? '/app/bills/' . $next['bill_id'] : '/app/bills', $next ? $next['bill_type'] . ': ' . Fmt::peso($next['balance']) : null),
      self::card('outstanding', 'Outstanding balance', $out, 'money', '/app/bills'),
      self::card('pending_bookings', 'Pending bookings', self::n("SELECT COUNT(*) FROM booking WHERE tenant_id = ? AND status IN ('Pending','Under Review','Information Required')", [$t]), 'int', '/app/bookings'),
      self::card('pay_status', 'Payment status', $status, 'text', '/app/payments'),
    ];
    Http::ok(['role' => $role, 'cards' => $cards]);
  }

  static function reports(array $b): void {
    $u = Auth::user(); $isL = $u['role'] === 'Landlord'; $l = $isL ? (int)$u['landlord_id'] : null;
    $ac = $isL ? 'a.landlord_id = ?' : '1=1'; $ap = $isL ? [$l] : [];
    $bc = $isL ? 'b.landlord_id = ?' : '1=1';
    $monthly = Db::rows("SELECT DATE_FORMAT(p.verified_at, '%Y-%m') AS month, SUM(p.amount) AS total, COUNT(*) AS payments FROM payment p JOIN rental_bill bl ON bl.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = bl.agreement_id
      WHERE p.status = 'Verified' AND p.verified_at >= ? AND $ac GROUP BY month ORDER BY month", array_merge([date('Y-m-01', strtotime('-11 months'))], $ap));
    $bills = Db::rows("SELECT bl.status, COUNT(*) AS bills, SUM(bl.amount_due) AS amount_due, SUM(bl.amount_paid) AS amount_paid FROM rental_bill bl JOIN rental_agreement a ON a.agreement_id = bl.agreement_id WHERE $ac GROUP BY bl.status", $ap);
    $units = Db::rows("SELECT un.availability_status AS status, COUNT(*) AS units FROM unit un JOIN building b ON b.building_id = un.building_id WHERE $bc GROUP BY un.availability_status", $isL ? [$l] : []);
    $bookings = Db::rows("SELECT k.status, COUNT(*) AS bookings FROM booking k JOIN unit un ON un.unit_id = k.unit_id JOIN building b ON b.building_id = un.building_id WHERE $bc GROUP BY k.status", $isL ? [$l] : []);
    $overdue = Db::rows("SELECT bl.bill_id, bl.bill_type, bl.due_date, (bl.amount_due - bl.amount_paid) AS balance, DATEDIFF(?, bl.due_date) AS days_overdue, un.unit_number, bd.name AS building_name, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name
      FROM rental_bill bl JOIN rental_agreement a ON a.agreement_id = bl.agreement_id JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id
      WHERE bl.status = 'Overdue' AND $ac ORDER BY bl.due_date LIMIT 100", array_merge([date('Y-m-d')], $ap));
    $perBuilding = Db::rows("SELECT b.building_id, b.name, COUNT(DISTINCT un.unit_id) AS units, COUNT(DISTINCT CASE WHEN un.availability_status = 'Occupied' THEN un.unit_id END) AS occupied,
        COALESCE((SELECT SUM(p.amount) FROM payment p JOIN rental_bill bl ON bl.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = bl.agreement_id JOIN unit u2 ON u2.unit_id = a.unit_id WHERE u2.building_id = b.building_id AND p.status = 'Verified'), 0) AS collected
      FROM building b LEFT JOIN unit un ON un.building_id = b.building_id WHERE $bc GROUP BY b.building_id, b.name ORDER BY b.name", $isL ? [$l] : []);
    Http::ok(['monthly_collection' => $monthly, 'bills' => $bills, 'units' => $units, 'bookings' => $bookings, 'overdue' => $overdue, 'buildings' => $perBuilding]);
  }
}
