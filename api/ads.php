<?php
declare(strict_types=1);

/**
 * Public Ads API (GET /api/ads.php & POST /api/ads.php).
 */

require_once __DIR__ . '/../includes/Core/App.php';

use KaiMail\Core\App;
use KaiMail\Core\Controllers\AdController;

App::run(AdController::class);

