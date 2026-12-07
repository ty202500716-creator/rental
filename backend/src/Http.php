<?php
class ApiError extends Exception {
  public $status; public $errors; public $codeName;
  function __construct(string $m, int $status = 400, $errors = null, ?string $codeName = null) { parent::__construct($m); $this->status = $status; $this->errors = $errors; $this->codeName = $codeName; }
}
function fail(string $m, int $status = 400, $errors = null, ?string $code = null) { throw new ApiError($m, $status, $errors, $code); }

class Http {
  static function json($data, int $status = 200): void {
    http_response_code($status); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR); exit;
  }
  static function ok($data = []): void { self::json(['ok' => true] + (is_array($data) ? $data : ['data' => $data])); }
  static function cors(): void {
    $o = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($o && in_array($o, $GLOBALS['CFG']['allowed_origins'], true)) {
      header('Access-Control-Allow-Origin: ' . $o); header('Access-Control-Allow-Credentials: true'); header('Vary: Origin');
      header('Access-Control-Allow-Headers: Content-Type, X-Requested-With'); header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    }
    header('X-Content-Type-Options: nosniff');
  }
  static function body(): array {
    if (!empty($_POST)) return $_POST;
    $raw = file_get_contents('php://input');
    if ($raw !== '' && $raw !== false) { $j = json_decode($raw, true); if (is_array($j)) return $j; }
    return [];
  }
  static function ip(): string { return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45); }

  // $routes: 'METHOD route' => [handler, roles, flag]. roles: null = public, '*' = any logged-in user, or list of roles.
  // flag 'approved' = landlords must be Active + Verified.
  static function dispatch(array $routes): void {
    $method = $_SERVER['REQUEST_METHOD']; $r = trim((string)($_GET['r'] ?? ''), '/');
    $key = $method . ' ' . $r;
    if (!isset($routes[$key])) fail('Endpoint not found.', 404);
    [$handler, $roles, $flag] = $routes[$key] + [null, null, null];
    // CSRF: state-changing calls must carry a custom header (forces a CORS preflight for foreign sites).
    if ($method === 'POST' && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'ARS') fail('Invalid request origin.', 403);
    if ($roles !== null) {
      $u = Auth::user();
      if (!$u) fail('Please log in to continue.', 401, null, 'unauthenticated');
      if ($roles !== '*' && !in_array($u['role'], $roles, true)) fail('You do not have permission to do that.', 403);
      if ($flag === 'approved' && $u['role'] === 'Landlord' && !Auth::landlordApproved($u))
        fail('Your landlord account has not been approved yet.', 403, null, 'landlord_not_approved');
    }
    [$cls, $fn] = explode('::', $handler);
    $cls::$fn(Http::body());
  }
}

// Field-level validator collecting messages so forms can show errors beside fields.
class V {
  public $d; public $err = [];
  function __construct(array $d) { $this->d = $d; }
  function str(string $k, string $label, bool $req = true, int $max = 255, int $min = 0): ?string {
    $v = isset($this->d[$k]) && !is_array($this->d[$k]) ? trim((string)$this->d[$k]) : '';
    if ($v === '') { if ($req) $this->err[$k] = "$label is required."; return null; }
    if (mb_strlen($v) > $max) { $this->err[$k] = "$label must be at most $max characters."; return null; }
    if ($min && mb_strlen($v) < $min) { $this->err[$k] = "$label must be at least $min characters."; return null; }
    return $v;
  }
  function int(string $k, string $label, bool $req = true, ?int $min = null, ?int $max = null): ?int {
    $v = $this->d[$k] ?? null;
    if ($v === null || $v === '') { if ($req) $this->err[$k] = "$label is required."; return null; }
    if (!is_numeric($v) || (string)(int)$v !== (string)(int)$v || floor((float)$v) != (float)$v) { $this->err[$k] = "$label must be a whole number."; return null; }
    $v = (int)$v;
    if ($min !== null && $v < $min) { $this->err[$k] = "$label must be at least $min."; return null; }
    if ($max !== null && $v > $max) { $this->err[$k] = "$label must be at most $max."; return null; }
    return $v;
  }
  function money(string $k, string $label, bool $req = true, float $min = 0, float $max = 10000000): ?float {
    $v = $this->d[$k] ?? null;
    if ($v === null || $v === '') { if ($req) $this->err[$k] = "$label is required."; return null; }
    if (!is_numeric($v)) { $this->err[$k] = "$label must be a valid amount."; return null; }
    $v = round((float)$v, 2);
    if ($v < $min) { $this->err[$k] = "$label must be at least " . number_format($min, 2) . '.'; return null; }
    if ($v > $max) { $this->err[$k] = "$label is too large."; return null; }
    return $v;
  }
  function date(string $k, string $label, bool $req = true): ?string {
    $v = isset($this->d[$k]) ? trim((string)$this->d[$k]) : '';
    if ($v === '') { if ($req) $this->err[$k] = "$label is required."; return null; }
    $dt = DateTime::createFromFormat('Y-m-d', $v);
    if (!$dt || $dt->format('Y-m-d') !== $v) { $this->err[$k] = "$label must be a valid date."; return null; }
    return $v;
  }
  function enum(string $k, string $label, array $allowed, bool $req = true): ?string {
    $v = isset($this->d[$k]) ? trim((string)$this->d[$k]) : '';
    if ($v === '') { if ($req) $this->err[$k] = "$label is required."; return null; }
    if (!in_array($v, $allowed, true)) { $this->err[$k] = "$label is not valid."; return null; }
    return $v;
  }
  function email(string $k = 'email'): ?string {
    $v = $this->str($k, 'Email', true, 150); if ($v === null) return null;
    if (!filter_var($v, FILTER_VALIDATE_EMAIL)) { $this->err[$k] = 'Enter a valid email address.'; return null; }
    return strtolower($v);
  }
  function phone(string $k = 'contact_number', bool $required = true): ?string {
    $raw = isset($this->d[$k]) && !is_array($this->d[$k]) ? trim((string)$this->d[$k]) : '';
    if ($raw === '') { if ($required) $this->err[$k] = 'Contact number is required.'; return null; }
    if (!preg_match('/^[0-9+()\s.-]+$/', $raw)) { $this->err[$k] = 'Enter a valid Philippine mobile number.'; return null; }
    $digits = preg_replace('/\D/', '', $raw);
    if (substr($digits, 0, 2) === '63') $digits = substr($digits, 2);
    if (strlen($digits) === 11 && substr($digits, 0, 2) === '09') $digits = substr($digits, 1);
    if (!preg_match('/^9[0-9]{9}$/', $digits)) {
      $this->err[$k] = 'Enter 10 digits starting with 9 after the +63 country code.';
      return null;
    }
    return '+63' . $digits;
  }
  function ids(string $k): array {
    $v = $this->d[$k] ?? [];
    if (is_string($v)) { $j = json_decode($v, true); $v = is_array($j) ? $j : ($v === '' ? [] : explode(',', $v)); }
    if (!is_array($v)) return [];
    return array_values(array_unique(array_filter(array_map('intval', $v), fn($x) => $x > 0)));
  }
  function done(): void { if ($this->err) fail('Please correct the highlighted fields.', 422, $this->err); }
}
