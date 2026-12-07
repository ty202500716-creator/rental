<?php
class Auth {
  private static $u = false;
  static function user(): ?array {
    if (self::$u !== false) return self::$u;
    $id = $_SESSION['uid'] ?? null; if (!$id) return self::$u = null;
    $u = Db::row('SELECT u.*, lp.landlord_id, lp.verification_status, tp.tenant_id FROM users u
      LEFT JOIN landlord_profile lp ON lp.user_id = u.user_id LEFT JOIN tenant_profile tp ON tp.user_id = u.user_id WHERE u.user_id = ?', [$id]);
    if (!$u || !self::canLogin($u)) { unset($_SESSION['uid']); return self::$u = null; }
    return self::$u = $u;
  }
  // Pending/Rejected landlords may log in only to see their application status.
  static function canLogin(array $u): bool {
    if ($u['account_status'] === 'Active') return true;
    return $u['role'] === 'Landlord' && in_array($u['account_status'], ['Pending', 'Rejected'], true);
  }
  static function landlordApproved(array $u): bool { return $u['account_status'] === 'Active' && ($u['verification_status'] ?? '') === 'Verified'; }
  static function login(array $u): void {
    session_regenerate_id(true); $_SESSION['uid'] = (int)$u['user_id'];
    Db::q('UPDATE users SET last_login_at = NOW() WHERE user_id = ?', [$u['user_id']]); self::$u = false;
  }
  static function logout(): void { $_SESSION = []; if (session_status() === PHP_SESSION_ACTIVE) session_destroy(); self::$u = false; }
  static function safe(array $u): array {
    $app = null;
    if ($u['role'] === 'Landlord') $app = Db::row('SELECT status, decision_reason FROM landlord_application WHERE landlord_id = ?', [$u['landlord_id']]);
    return ['user_id' => (int)$u['user_id'], 'username' => $u['username'], 'email' => $u['email'], 'role' => $u['role'], 'account_status' => $u['account_status'],
      'first_name' => $u['first_name'], 'middle_name' => $u['middle_name'], 'last_name' => $u['last_name'], 'contact_number' => $u['contact_number'],
      'profile_photo' => $u['profile_photo'], 'landlord_id' => $u['landlord_id'] ? (int)$u['landlord_id'] : null, 'tenant_id' => $u['tenant_id'] ? (int)$u['tenant_id'] : null,
      'landlord_approved' => $u['role'] === 'Landlord' ? self::landlordApproved($u) : null, 'application' => $app];
  }
  static function hashOk(string $plain): bool { return strlen($plain) >= 8 && preg_match('/[A-Za-z]/', $plain) && preg_match('/[0-9]/', $plain); }
}

// Ownership/scope helpers: every query that returns business records is filtered through these.
class Scope {
  // returns [sqlCondition, params] restricting rows to what $u may see.
  static function cond(array $u, string $landlordCol, ?string $tenantCol = null): array {
    if ($u['role'] === 'Admin') return ['1=1', []];
    if ($u['role'] === 'Landlord') return ["$landlordCol = ?", [(int)$u['landlord_id']]];
    if ($tenantCol) return ["$tenantCol = ?", [(int)$u['tenant_id']]];
    return ['1=0', []];
  }
}

class Notify {
  static function user(int $uid, string $type, string $title, string $msg, ?string $link = null, ?string $dedupe = null): void {
    Db::q('INSERT IGNORE INTO notification (user_id, type, title, message, link, dedupe_key) VALUES (?,?,?,?,?,?)',
      [$uid, $type, mb_substr($title, 0, 150), mb_substr($msg, 0, 500), $link, $dedupe]);
  }
  static function admins(string $type, string $title, string $msg, ?string $link = null): void {
    foreach (Db::rows("SELECT user_id FROM users WHERE role = 'Admin' AND account_status = 'Active'") as $a) self::user((int)$a['user_id'], $type, $title, $msg, $link);
  }
  static function landlordUserOfUnit(int $unitId): ?int {
    $v = Db::val('SELECT lp.user_id FROM unit un JOIN building b ON b.building_id = un.building_id JOIN landlord_profile lp ON lp.landlord_id = b.landlord_id WHERE un.unit_id = ?', [$unitId]);
    return $v ? (int)$v : null;
  }
  static function tenantUser(int $tenantId): ?int { $v = Db::val('SELECT user_id FROM tenant_profile WHERE tenant_id = ?', [$tenantId]); return $v ? (int)$v : null; }
}

class Audit {
  static function log(string $action, string $entity, ?int $id = null, ?string $details = null): void {
    $u = Auth::user();
    Db::q('INSERT INTO audit_log (user_id, action, entity, entity_id, details, ip_address) VALUES (?,?,?,?,?,?)',
      [$u['user_id'] ?? null, $action, $entity, $id, $details ? mb_substr($details, 0, 500) : null, Http::ip()]);
  }
}

// Shared small formatters / lookups.
class Fmt {
  static function name(array $r, string $p = ''): string { return trim(($r[$p . 'first_name'] ?? '') . ' ' . ($r[$p . 'last_name'] ?? '')); }
  static function peso($n): string { return '₱' . number_format((float)$n, 2); }
}
