<?php
declare(strict_types=1);

/**
 * Admin Ads API (CRUD, Image/GIF upload & CTR analytics).
 */

require_once __DIR__ . '/../../includes/Core/App.php';

use KaiMail\Core\App;
use KaiMail\Core\Controllers\AdController;

App::run(AdController::class);

