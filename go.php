<?php
declare(strict_types=1);

/**
 * Safe Internal Ad Click Redirect (/go/ad/{id}).
 * Records click event and redirects safely to destination_url.
 */

require_once __DIR__ . '/includes/Core/App.php';

use KaiMail\Core\App;
use KaiMail\Core\Services\AdService;

App::boot();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (preg_match('#/go/ad/([0-9]+)/?$#i', $path, $m)) {
        $id = (int) $m[1];
    }
}

$placement = trim((string) ($_GET['p'] ?? ''));
$sessionHash = trim((string) ($_GET['s'] ?? ''));

$baseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');
if ($baseUrl === '') {
    $baseUrl = '/';
}

if ($id <= 0) {
    header('Location: ' . $baseUrl, true, 302);
    exit;
}

/** @var AdService $adService */
$adService = App::getService(AdService::class);
$destination = $adService->resolveClickRedirect($id, $placement, $sessionHash);

if ($destination === null || $destination === '') {
    header('Location: ' . $baseUrl, true, 302);
    exit;
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('Location: ' . $destination, true, 302);
exit;

