<?php
declare(strict_types=1);
// Single entry point:  index.php?r=<route>   (see src/routes.php)
require __DIR__ . '/../src/bootstrap.php';
Http::cors();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }
Http::dispatch(require __DIR__ . '/../src/routes.php');
