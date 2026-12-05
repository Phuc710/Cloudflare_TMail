<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: public, max-age=86400');

$siteUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');
if ($siteUrl === '') {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $siteUrl = $protocol . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Allow: /2fa\n";
echo "Allow: /qr\n";
echo "Allow: /docs\n";
echo "Disallow: /admin\n";
echo "Disallow: /api/\n";
echo "Disallow: /config/\n";
echo "Disallow: /includes/\n";
echo "Disallow: /scripts/\n";
echo "Disallow: /storage/\n";
echo "Disallow: /go/\n";
echo "Disallow: /*@*\n";
echo "\n";
echo "Sitemap: {$siteUrl}/sitemap.xml\n";

