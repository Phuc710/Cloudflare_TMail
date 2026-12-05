<?php
declare(strict_types=1);

require_once __DIR__ . '/config/config.php';

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');

$siteUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');
if ($siteUrl === '') {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
    $siteUrl = $protocol . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

$lastmod = date('Y-m-d');
$urls = [
    [
        'loc' => $siteUrl . '/',
        'changefreq' => 'daily',
        'priority' => '1.0',
    ],
    [
        'loc' => $siteUrl . '/2fa',
        'changefreq' => 'weekly',
        'priority' => '0.9',
    ],
    [
        'loc' => $siteUrl . '/qr',
        'changefreq' => 'weekly',
        'priority' => '0.8',
    ],
    [
        'loc' => $siteUrl . '/docs',
        'changefreq' => 'weekly',
        'priority' => '0.8',
    ],
];

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($urls as $item) {
    $loc = htmlspecialchars($item['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo "    <url>\n";
    echo "        <loc>{$loc}</loc>\n";
    echo "        <lastmod>{$lastmod}</lastmod>\n";
    echo "        <changefreq>{$item['changefreq']}</changefreq>\n";
    echo "        <priority>{$item['priority']}</priority>\n";
    echo "    </url>\n";
}
echo "</urlset>\n";

