<?php
// Backend settings. Override with environment variables or create config/config.local.php returning an array.
$cfg = [
  'db' => [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'name' => getenv('DB_NAME') ?: 'rentalsystem',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',   // XAMPP default is an empty password
  ],
  // Browser origins allowed to call the API with cookies (the React dev server).
  'allowed_origins' => [
    'http://localhost:5173', 'http://127.0.0.1:5173',
    'http://localhost:5174', 'http://127.0.0.1:5174',
    'http://localhost:5175', 'http://127.0.0.1:5175',
    'http://localhost:4173',
  ],
  'timezone' => 'Asia/Manila',
  'debug' => false,            // true shows exception messages in API responses
];
if (is_file(__DIR__ . '/config.local.php')) { $cfg = array_replace_recursive($cfg, require __DIR__ . '/config.local.php'); }
return $cfg;
