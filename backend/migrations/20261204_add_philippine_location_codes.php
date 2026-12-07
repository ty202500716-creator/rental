<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/src/bootstrap.php';

$columns = ['region_code', 'province_code', 'city_code', 'barangay_code'];
$tables = ['landlord_profile', 'tenant_profile', 'building'];
$pdo = Db::pdo();
$added = [];
foreach ($tables as $table) {
  foreach ($columns as $column) {
    $check = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $check->execute([$table, $column]);
    if ((int)$check->fetchColumn() !== 0) continue;
    $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` VARCHAR(10) NULL");
    $added[] = "$table.$column";
  }
}
echo $added ? "Added nullable location code columns: " . implode(', ', $added) . PHP_EOL : "All location code columns already exist; no schema changes needed." . PHP_EOL;
