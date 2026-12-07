<?php
// PDO wrapper. Every query is a prepared statement.
class Db {
  private static $pdo;
  static function pdo(): PDO {
    if (!self::$pdo) {
      $c = $GLOBALS['CFG']['db'];
      self::$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
      ]);
    }
    return self::$pdo;
  }
  static function q(string $sql, array $p = []): PDOStatement { $s = self::pdo()->prepare($sql); $s->execute($p); return $s; }
  static function rows(string $sql, array $p = []): array { return self::q($sql, $p)->fetchAll(); }
  static function row(string $sql, array $p = []): ?array { $r = self::q($sql, $p)->fetch(); return $r ?: null; }
  static function val(string $sql, array $p = []) { $r = self::q($sql, $p)->fetchColumn(); return $r === false ? null : $r; }
  static function id(): int { return (int)self::pdo()->lastInsertId(); }
  // Runs $fn inside a transaction; rolls back on any exception.
  static function tx(callable $fn) {
    $pdo = self::pdo(); $pdo->beginTransaction();
    try { $r = $fn(); $pdo->commit(); return $r; }
    catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
  }
}
