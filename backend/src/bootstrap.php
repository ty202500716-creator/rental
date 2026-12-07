<?php
declare(strict_types=1);
define('BASE', dirname(__DIR__));
define('PHOTO_DIR', BASE . '/storage/uploads/photos');
define('PRIVATE_DIR', BASE . '/storage/private');
$GLOBALS['CFG'] = require BASE . '/config/config.php';
date_default_timezone_set($GLOBALS['CFG']['timezone']);
foreach (['Db', 'Http', 'Upload', 'Services', 'Billing', 'LocationData', 'AccountController', 'PublicController', 'PropertyController',
          'BookingController', 'AgreementController', 'PaymentController', 'AdminController', 'ReportController'] as $f) {
  require __DIR__ . '/' . $f . '.php';
}
ini_set('display_errors', '0');
session_name('ARSSESSID');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();
set_exception_handler(function (Throwable $e) {
  if ($e instanceof ApiError) { Http::json(['ok' => false, 'error' => $e->getMessage(), 'errors' => $e->errors, 'code' => $e->codeName], $e->status); }
  error_log('[ARS] ' . $e);
  $msg = !empty($GLOBALS['CFG']['debug']) ? $e->getMessage() : 'Something went wrong on the server. Please try again.';
  Http::json(['ok' => false, 'error' => $msg], 500);
});
