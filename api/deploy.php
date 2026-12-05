<?php
declare(strict_types=1);

/**
 * GitHub Auto-Deploy Webhook Endpoint.
 * URL: POST /api/deploy.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/Core/bootstrap.php';

use KaiMail\Core\Controllers\DeployController;
use KaiMail\Core\Http\Request;
use KaiMail\Core\Logging\Logger;

Logger::configure(
    defined('LOG_LEVEL') ? (string) LOG_LEVEL : Logger::LEVEL_INFO,
    defined('SYSTEM_LOG_FILE') ? (string) SYSTEM_LOG_FILE : null,
    defined('LOG_MAX_BYTES') ? (int) LOG_MAX_BYTES : null
);
Logger::registerGlobalHandlers();

$controller = new DeployController();
$controller->handle(Request::capture())->send();

