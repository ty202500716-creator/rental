<?php
// Rental bills, payment submission/verification and receipts. Bill balances change ONLY when a payment is verified.
class PaymentController {
  private static function billSelect(): string {
    return "b.bill_id, b.agreement_id, b.bill_type, b.period_start, b.period_end, b.due_date, b.amount_due, b.amount_paid, (b.amount_due - b.amount_paid) AS balance, b.status,
        un.unit_number, bd.name AS building_name, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name";
  }
  private static function billFrom(): string {
    return "FROM rental_bill b JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id
        JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id";
  }
  static function bills(array $b): void {
    $u = Auth::user(); Billing::sync(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id'); $w = [$c];
    if (($st = $_GET['status'] ?? '') !== '') { $w[] = 'b.status = ?'; $p[] = $st; }
    if (($t = $_GET['type'] ?? '') !== '') { $w[] = 'b.bill_type = ?'; $p[] = $t; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(tu.first_name, ' ', tu.last_name) LIKE ? OR un.unit_number LIKE ? OR bd.name LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    Http::ok(['items' => Db::rows('SELECT ' . self::billSelect() . ' ' . self::billFrom() . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY b.due_date DESC, b.bill_id DESC LIMIT 500', $p)]);
  }
  static function loadBill(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id');
    $r = Db::row('SELECT ' . self::billSelect() . ', a.status AS agreement_status, a.landlord_id, a.tenant_id, lp.payment_instructions, CONCAT(lu.first_name, " ", lu.last_name) AS landlord_name ' . self::billFrom() .
      ' JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id JOIN users lu ON lu.user_id = lp.user_id WHERE b.bill_id = ? AND ' . $c, array_merge([$id], $p));
    if (!$r) fail('Bill not found.', 404); return $r;
  }
  static function billDetail(array $b): void {
    $u = Auth::user(); Billing::sync(); $r = self::loadBill((int)($_GET['id'] ?? 0)); $id = (int)$r['bill_id'];
    $r['payments'] = Db::rows("SELECT p.payment_id, p.amount, p.method, p.reference_number, p.paid_on, p.status, p.rejection_reason, p.created_at, p.verified_at, (p.proof_stored_name IS NOT NULL) AS has_proof, rc.receipt_id, rc.receipt_number
      FROM payment p LEFT JOIN payment_receipt rc ON rc.payment_id = p.payment_id WHERE p.bill_id = ? ORDER BY p.created_at DESC, p.payment_id DESC", [$id]);
    $pending = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payment WHERE bill_id = ? AND status = 'Pending Verification'", [$id]);
    $r['pending_amount'] = $pending; $r['payable'] = max(0, round((float)$r['balance'] - $pending, 2));
    $r['can_pay'] = $u['role'] === 'Tenant' && $r['agreement_status'] !== 'Pending Agreement' && $r['payable'] > 0;
    if ($u['role'] !== 'Tenant') unset($r['payment_instructions']);
    Http::ok(['bill' => $r]);
  }

  static function submit(array $b): void {
    $u = Auth::user(); $v = new V($b);
    $bid = $v->int('bill_id', 'Bill', true, 1); $amt = $v->money('amount', 'Payment amount', true, 1);
    $method = $v->enum('method', 'Payment method', ['GCash', 'Bank Transfer', 'Cash']); $ref = $v->str('reference_number', 'Reference number', false, 100);
    $paidOn = $v->date('paid_on', 'Payment date'); $key = $v->str('idempotency_key', 'Request key', true, 64);
    if ($paidOn && $paidOn > date('Y-m-d')) $v->err['paid_on'] = 'Payment date cannot be in the future.';
    if ($method && $method !== 'Cash' && !$ref) $v->err['reference_number'] = 'Enter the transaction reference number.';
    if ($method && $method !== 'Cash' && !Upload::present('proof')) $v->err['proof'] = 'Upload your proof of payment (screenshot, receipt or PDF).';
    $v->done();
    $bill = self::loadBill($bid);
    if ($bill['agreement_status'] === 'Pending Agreement') fail('This rental has not been activated yet.', 409);
    $dup = Db::row('SELECT payment_id FROM payment WHERE idempotency_key = ?', [$key]);
    if ($dup) Http::ok(['payment_id' => (int)$dup['payment_id'], 'duplicate' => true]);
    $proof = null; if (Upload::present('proof')) { $f = Upload::files('proof'); $proof = Upload::document($f[0], 'proof'); }
    try {
      $pid = Db::tx(function () use ($u, $bid, $amt, $method, $ref, $paidOn, $key, $proof, $bill) {
        $row = Db::row('SELECT amount_due, amount_paid FROM rental_bill WHERE bill_id = ? FOR UPDATE', [$bid]);   // serialize payments on this bill
        $pending = (float)Db::val("SELECT COALESCE(SUM(amount),0) FROM payment WHERE bill_id = ? AND status = 'Pending Verification'", [$bid]);
        $payable = round((float)$row['amount_due'] - (float)$row['amount_paid'] - $pending, 2);
        if ($payable <= 0) fail('This bill has nothing left to pay (a payment may be awaiting verification).', 409);
        if ($amt > $payable + 0.001) fail('The amount is more than the payable balance of ' . Fmt::peso($payable) . '.', 422, ['amount' => 'Maximum payable: ' . Fmt::peso($payable)]);
        if ($ref && Db::val("SELECT 1 FROM payment WHERE bill_id = ? AND reference_number = ? AND status <> 'Rejected'", [$bid, $ref])) fail('A payment with this reference number was already submitted for this bill.', 409, ['reference_number' => 'Already submitted.']);
        Db::q("INSERT INTO payment (bill_id, amount, method, reference_number, paid_on, proof_stored_name, proof_original_name, status, submitted_by_user_id, idempotency_key) VALUES (?,?,?,?,?,?,?, 'Pending Verification', ?, ?)",
          [$bid, $amt, $method, $ref, $paidOn, $proof['stored'] ?? null, $proof['original'] ?? null, $u['user_id'], $key]);
        $pid = Db::id();
        $lu = Db::val('SELECT user_id FROM landlord_profile WHERE landlord_id = ?', [$bill['landlord_id']]);
        if ($lu) Notify::user((int)$lu, 'payment_submitted', 'Payment awaiting verification', Fmt::name($u) . ' submitted ' . Fmt::peso($amt) . ' for unit ' . $bill['unit_number'] . '.', '/app/payments/' . $pid);
        return $pid;
      });
    } catch (Throwable $e) { if ($proof) Upload::delete($proof['stored'], true); throw $e; }
    Audit::log('payment_submitted', 'payment', $pid, (string)$amt);
    Http::ok(['payment_id' => $pid]);
  }

  static function payments(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id'); $w = [$c];
    if (($st = $_GET['status'] ?? '') !== '') { $w[] = 'p.status = ?'; $p[] = $st; }
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(CONCAT(tu.first_name, ' ', tu.last_name) LIKE ? OR un.unit_number LIKE ? OR p.reference_number LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    Http::ok(['items' => Db::rows("SELECT p.payment_id, p.bill_id, p.amount, p.method, p.reference_number, p.paid_on, p.status, p.created_at, b.bill_type, un.unit_number, bd.name AS building_name,
        CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name, rc.receipt_id, rc.receipt_number
      FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id
      JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id
      LEFT JOIN payment_receipt rc ON rc.payment_id = p.payment_id WHERE " . implode(' AND ', $w) . ' ORDER BY (p.status = \'Pending Verification\') DESC, p.created_at DESC LIMIT 500', $p)]);
  }
  private static function loadPayment(int $id): array {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id');
    $r = Db::row("SELECT p.*, (p.proof_stored_name IS NOT NULL) AS has_proof, b.bill_type, b.period_start, b.period_end, b.due_date, b.amount_due, b.amount_paid, (b.amount_due - b.amount_paid) AS bill_balance, b.status AS bill_status,
        a.agreement_id, a.landlord_id, a.tenant_id, un.unit_number, bd.name AS building_name, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name, tu.contact_number AS tenant_contact, tu.user_id AS tenant_user_id,
        CONCAT(vu.first_name, ' ', vu.last_name) AS verified_by, rc.receipt_id, rc.receipt_number
      FROM payment p JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id JOIN building bd ON bd.building_id = un.building_id
      JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id LEFT JOIN users vu ON vu.user_id = p.verified_by_user_id LEFT JOIN payment_receipt rc ON rc.payment_id = p.payment_id
      WHERE p.payment_id = ? AND $c", array_merge([$id], $p));
    if (!$r) fail('Payment not found.', 404);
    unset($r['proof_stored_name'], $r['idempotency_key']); return $r;
  }
  static function paymentDetail(array $b): void {
    $u = Auth::user(); $r = self::loadPayment((int)($_GET['id'] ?? 0));
    $r['can_verify'] = $u['role'] !== 'Tenant' && $r['status'] === 'Pending Verification';
    Http::ok(['payment' => $r]);
  }

  static function verify(array $b): void {
    $u = Auth::user(); $p0 = self::loadPayment((int)($b['payment_id'] ?? 0)); $d = $b['decision'] ?? ''; $reason = trim((string)($b['reason'] ?? ''));
    if (!in_array($d, ['verify', 'reject'], true)) fail('Invalid decision.', 422);
    if ($d === 'reject' && mb_strlen($reason) < 5) fail('Please give a reason for rejecting this payment.', 422, ['reason' => 'Please give a reason (at least 5 characters).']);
    $rid = Db::tx(function () use ($u, $p0, $d, $reason) {
      $p = Db::row('SELECT * FROM payment WHERE payment_id = ? FOR UPDATE', [$p0['payment_id']]);
      if ($p['status'] !== 'Pending Verification') fail('This payment was already reviewed.', 409);
      $bill = Db::row('SELECT * FROM rental_bill WHERE bill_id = ? FOR UPDATE', [$p['bill_id']]);
      if ($d === 'reject') {
        Db::q("UPDATE payment SET status = 'Rejected', rejection_reason = ?, verified_by_user_id = ?, verified_at = NOW() WHERE payment_id = ?", [$reason, $u['user_id'], $p['payment_id']]);
        Notify::user((int)$p0['tenant_user_id'], 'payment_rejected', 'Payment rejected', 'Your payment of ' . Fmt::peso($p['amount']) . ' was rejected. Reason: ' . $reason, '/app/bills/' . $p['bill_id']);
        return 0;
      }
      $newPaid = round((float)$bill['amount_paid'] + (float)$p['amount'], 2);
      if ($newPaid > (float)$bill['amount_due'] + 0.001) fail('Verifying this payment would exceed the bill amount.', 409);
      Db::q("UPDATE payment SET status = 'Verified', verified_by_user_id = ?, verified_at = NOW() WHERE payment_id = ?", [$u['user_id'], $p['payment_id']]);
      Db::q('UPDATE rental_bill SET amount_paid = ? WHERE bill_id = ?', [$newPaid, $bill['bill_id']]);
      Billing::refreshStatuses((int)$bill['bill_id']);
      $no = 'RCT-' . date('Ym') . '-' . str_pad((string)$p['payment_id'], 6, '0', STR_PAD_LEFT);
      Db::q('INSERT INTO payment_receipt (payment_id, receipt_number, amount, balance_after) VALUES (?,?,?,?)', [$p['payment_id'], $no, $p['amount'], round((float)$bill['amount_due'] - $newPaid, 2)]);
      $rid = Db::id();
      Notify::user((int)$p0['tenant_user_id'], 'payment_verified', 'Payment verified', 'Your payment of ' . Fmt::peso($p['amount']) . ' was verified. Receipt ' . $no . ' is available.', '/app/receipts/' . $rid);
      return $rid;
    });
    Audit::log('payment_' . $d, 'payment', (int)$p0['payment_id'], $reason);
    $_GET['id'] = $p0['payment_id']; self::paymentDetail([]);
  }

  static function receipts(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id'); $w = [$c];
    if (($q = trim((string)($_GET['q'] ?? ''))) !== '') { $w[] = "(rc.receipt_number LIKE ? OR CONCAT(tu.first_name, ' ', tu.last_name) LIKE ? OR un.unit_number LIKE ?)"; $l = "%$q%"; array_push($p, $l, $l, $l); }
    Http::ok(['items' => Db::rows("SELECT rc.receipt_id, rc.receipt_number, rc.amount, rc.balance_after, rc.issued_at, b.bill_type, un.unit_number, bd.name AS building_name, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name
      FROM payment_receipt rc JOIN payment p ON p.payment_id = rc.payment_id JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id
      JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id
      WHERE " . implode(' AND ', $w) . ' ORDER BY rc.issued_at DESC, rc.receipt_id DESC LIMIT 500', $p)]);
  }
  static function receiptDetail(array $b): void {
    $u = Auth::user(); [$c, $p] = Scope::cond($u, 'a.landlord_id', 'a.tenant_id');
    $r = Db::row("SELECT rc.receipt_id, rc.receipt_number, rc.amount, rc.balance_after, rc.issued_at, p.method, p.reference_number, p.paid_on, b.bill_type, b.period_start, b.period_end, b.amount_due,
        un.unit_number, bd.name AS building_name, bd.address_line, bd.city, bd.province, bd.region_code, bd.province_code, bd.city_code, bd.barangay_code, CONCAT(tu.first_name, ' ', tu.last_name) AS tenant_name, CONCAT(lu.first_name, ' ', lu.last_name) AS landlord_name, CONCAT(vu.first_name, ' ', vu.last_name) AS verified_by
      FROM payment_receipt rc JOIN payment p ON p.payment_id = rc.payment_id JOIN rental_bill b ON b.bill_id = p.bill_id JOIN rental_agreement a ON a.agreement_id = b.agreement_id JOIN unit un ON un.unit_id = a.unit_id
      JOIN building bd ON bd.building_id = un.building_id JOIN tenant_profile tp ON tp.tenant_id = a.tenant_id JOIN users tu ON tu.user_id = tp.user_id JOIN landlord_profile lp ON lp.landlord_id = a.landlord_id JOIN users lu ON lu.user_id = lp.user_id
      LEFT JOIN users vu ON vu.user_id = p.verified_by_user_id WHERE rc.receipt_id = ? AND $c", array_merge([(int)($_GET['id'] ?? 0)], $p));
    if (!$r) fail('Receipt not found.', 404);
    $r['location'] = LocationData::labels($r);
    Http::ok(['receipt' => $r]);
  }
}
