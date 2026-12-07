<?php
// Optional: run daily (cron / Windows Task Scheduler)  ->  php backend/cron/run_billing.php
// The app also runs this automatically (throttled) whenever dashboards load, so cron is not required.
require __DIR__ . '/../src/bootstrap.php';
Billing::sync(true);
echo "Billing sync finished at " . date('c') . PHP_EOL;
