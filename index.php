<?php
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/includes/UserLayout.php';

// Disable caching
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');

if (session_status() !== PHP_SESSION_ACTIVE) {
    if (defined('SESSION_NAME') && SESSION_NAME !== '') {
        session_name((string) SESSION_NAME);
    }

    $isHttps = function_exists('isHttpsRequest')
        ? isHttpsRequest()
        : ((strtolower((string) ($_SERVER['HTTPS'] ?? '')) !== '' && strtolower((string) ($_SERVER['HTTPS'] ?? '')) !== 'off')
            || ((string) ($_SERVER['SERVER_PORT'] ?? '')) === '443');

    session_set_cookie_params([
        'lifetime' => defined('SESSION_LIFETIME') ? (int) SESSION_LIFETIME : 86400,
        'path' => defined('SESSION_COOKIE_PATH') ? (string) SESSION_COOKIE_PATH : '/',
        'domain' => defined('SESSION_COOKIE_DOMAIN') ? (string) SESSION_COOKIE_DOMAIN : '',
        'secure' => (defined('SESSION_COOKIE_SECURE') ? (bool) SESSION_COOKIE_SECURE : false) && $isHttps,
        'httponly' => defined('SESSION_COOKIE_HTTP_ONLY') ? (bool) SESSION_COOKIE_HTTP_ONLY : true,
        'samesite' => defined('SESSION_COOKIE_SAMESITE') ? (string) SESSION_COOKIE_SAMESITE : 'Lax',
    ]);

    session_start();
}

if (empty($_SESSION['kaimail_web_ui_token']) || !is_string($_SESSION['kaimail_web_ui_token'])) {
    try {
        $_SESSION['kaimail_web_ui_token'] = bin2hex(random_bytes(32));
    } catch (Throwable $e) {
        $_SESSION['kaimail_web_ui_token'] = hash('sha256', uniqid('km_web_', true));
    }
}

$webUiToken = (string) $_SESSION['kaimail_web_ui_token'];
$isAdmin = !empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

// Release session lock early to keep API requests responsive.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if (!$isAdmin && !empty($_COOKIE['kaimail_admin_token'])) {
    require_once __DIR__ . '/includes/Auth.php';
    $isAdmin = Auth::isLoggedIn();
}

require_once __DIR__ . '/includes/Core/App.php';
$activeDomains = [];
try {
    $activeDomains = \KaiMail\Core\App::getService(\KaiMail\Core\Services\DomainService::class)->listActiveNames();
} catch (\Throwable $e) {
    \KaiMail\Core\Logging\Logger::exception($e, 'Public index: load active domains failed', [], \KaiMail\Core\Logging\Logger::LEVEL_WARNING);
    $activeDomains = ['kaishop.id.vn'];
}
$requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$requestPath = parse_url($requestUri, PHP_URL_PATH) ?? '/';

$isTwoFaRoute = (bool) preg_match('#/2fa/?$#i', $requestPath) || (($_GET['mode'] ?? '') === 'twofa');
$isDocsRoute = (bool) preg_match('#/(?:docs|user_docs)/?$#i', $requestPath) || (($_GET['mode'] ?? '') === 'docs');
$isQrRoute = (bool) preg_match('#/qr/?$#i', $requestPath) || (($_GET['mode'] ?? '') === 'qr');

if ($isDocsRoute) {
    $initialMode = 'docs';
} elseif ($isTwoFaRoute) {
    $initialMode = 'twofa';
} elseif ($isQrRoute) {
    $initialMode = 'qr';
} else {
    $initialMode = 'mail';
}

$siteUrl = rtrim(BASE_URL, '/');
$basePath = parse_url(BASE_URL, PHP_URL_PATH) ?? '';
$basePath = rtrim($basePath, '/');
$pathAfterBase = $requestPath;
if ($basePath !== '' && str_starts_with($pathAfterBase, $basePath)) {
    $pathAfterBase = substr($pathAfterBase, strlen($basePath));
}
$pathAfterBase = trim($pathAfterBase, '/');

$initialEmail = '';
if (!$isTwoFaRoute && !$isDocsRoute && !$isQrRoute) {
    if (str_contains($pathAfterBase, '@')) {
        $candidate = urldecode($pathAfterBase);
        if (!str_contains($candidate, '/') && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
            $initialEmail = strtolower($candidate);
        }
    } elseif (!empty($_GET['email']) && filter_var($_GET['email'], FILTER_VALIDATE_EMAIL)) {
        $initialEmail = strtolower((string) $_GET['email']);
    }
}

if ($isDocsRoute) {
    $pageUrl = $siteUrl . '/docs';
} elseif ($isTwoFaRoute) {
    $pageUrl = $siteUrl . '/2fa';
} elseif ($isQrRoute) {
    $pageUrl = $siteUrl . '/qr';
} elseif ($initialEmail !== '') {
    $pageUrl = $siteUrl . '/' . rawurlencode($initialEmail);
} else {
    $pageUrl = $siteUrl . '/';
}
$isIndexable = ($initialEmail === '');
$robotsMeta = $isIndexable
    ? 'index, follow, max-snippet:-1, max-image-preview:large, max-video-preview:-1'
    : 'noindex, nofollow, noarchive';
$canonicalUrl = $isIndexable ? $pageUrl : ($siteUrl . '/');

$kaishopUrl = 'https://kaishop.id.vn';
$telegramBotUrl = 'https://t.me/KaiHub_bot';

if ($isDocsRoute) {
    $seoTitle = 'Tài Liệu Free Temp Mail API cho Lập Trình Viên | KaiMail';
    $seoDescription = 'Tài liệu tích hợp Free Temp Mail API của KaiMail: tạo email tạm thời, đọc mã OTP tự động qua REST API và Long Polling cho bot automation, QA testing.';
    $seoKeywords = 'KaiMail API, Free Temp Mail API, Temp Mail API, docs api, tích hợp email tạm thời, api get mail, kaimail docs';
    $breadcrumbName = 'Tài liệu API';
} elseif ($isTwoFaRoute) {
    $seoTitle = 'Trình Xác Thực 2FA Online Miễn Phí (TOTP) | KaiMail';
    $seoDescription = 'Lấy mã OTP 2FA (TOTP) trực tuyến miễn phí theo chuẩn RFC 6238, xử lý 100% trên trình duyệt cho Facebook, Google, Telegram, TikTok, Discord. Nhanh và bảo mật.';
    $seoKeywords = '2fa online, lay ma 2fa, get 2fa otp, totp generator, trinh xac thuc 2fa, kaimail 2fa';
    $breadcrumbName = 'Trình xác thực 2FA';
} elseif ($isQrRoute) {
    $seoTitle = 'Tạo Mã QR Code Online Miễn Phí - Nhanh & Sắc Nét | KaiMail';
    $seoDescription = 'Công cụ tạo mã QR Code online miễn phí từ KaiMail: chuyển đổi văn bản, đường dẫn URL và mã voucher sang ảnh QR sắc nét, tải xuống tức thì.';
    $seoKeywords = 'tao ma qr, qr code generator, tao qr online, kaimail qr';
    $breadcrumbName = 'Tạo mã QR Code';
} else {
    $seoTitle = 'Free Temp Mail - Email Tạm Thời Miễn Phí Nhận OTP Tức Thì | KaiMail';
    $seoDescription = 'Free Temp Mail miễn phí từ KaiMail (KaiHub): tạo email tạm thời, mail ảo dùng một lần nhận mã OTP và link xác minh tức thì theo thời gian thực. Hỗ trợ tên miền riêng, không cần đăng ký.';
    $seoKeywords = 'free temp mail, temp mail, temp mail miễn phí, email tạm thời, mail ảo, mail 10 phút, nhận otp miễn phí, disposable email, get mail, kaimail, kaihub';
    $breadcrumbName = 'Free Temp Mail';
}

$seoImage = $siteUrl . '/assets/kaishop_favicon.png';
$seoImageAlt = 'KaiMail - Free Temp Mail & Hệ thống Get Mail thuộc KaiShop';
$organizationId = $siteUrl . '/#organization';
$websiteId = $siteUrl . '/#website';
$webpageId = $canonicalUrl . '#webpage';
$breadcrumbId = $canonicalUrl . '#breadcrumb';

$breadcrumbItems = [
    [
        '@type' => 'ListItem',
        'position' => 1,
        'name' => 'Free Temp Mail',
        'item' => $siteUrl . '/',
    ],
];
if ($initialMode !== 'mail') {
    $breadcrumbItems[] = [
        '@type' => 'ListItem',
        'position' => 2,
        'name' => $breadcrumbName,
        'item' => $canonicalUrl,
    ];
}

$structuredGraph = [
    [
        '@type' => 'Organization',
        '@id' => $organizationId,
        'name' => 'KaiHub',
        'url' => $kaishopUrl,
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $seoImage,
            'width' => 512,
            'height' => 512,
        ],
        'sameAs' => [$kaishopUrl, $telegramBotUrl],
    ],
    [
        '@type' => 'WebSite',
        '@id' => $websiteId,
        'name' => 'KaiMail - Free Temp Mail',
        'alternateName' => ['KaiMail', 'KaiHub Temp Mail'],
        'url' => $siteUrl . '/',
        'description' => $seoDescription,
        'inLanguage' => 'vi-VN',
        'publisher' => ['@id' => $organizationId],
        'isPartOf' => [
            '@type' => 'WebSite',
            'name' => 'KaiShop',
            'url' => $kaishopUrl,
        ],
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $breadcrumbId,
        'itemListElement' => $breadcrumbItems,
    ],
    [
        '@type' => 'WebPage',
        '@id' => $webpageId,
        'name' => $seoTitle,
        'url' => $canonicalUrl,
        'description' => $seoDescription,
        'inLanguage' => 'vi-VN',
        'isPartOf' => ['@id' => $websiteId],
        'breadcrumb' => ['@id' => $breadcrumbId],
        'primaryImageOfPage' => [
            '@type' => 'ImageObject',
            'url' => $seoImage,
        ],
    ],
];

if ($initialMode !== 'docs') {
    $appFeatures = $initialMode === 'twofa'
        ? ['Giải mã TOTP 6 số chuẩn RFC 6238', 'Xử lý 100% trên trình duyệt, không lưu khóa bí mật', 'Hỗ trợ Facebook, Google, Telegram, TikTok, Discord']
        : ($initialMode === 'qr'
            ? ['Tạo mã QR Code sắc nét miễn phí', 'Hỗ trợ URL, văn bản và mã voucher', 'Tải xuống ảnh QR tức thì']
            : ['Tạo email tạm thời miễn phí chỉ với 1 click', 'Nhận mã OTP và link xác minh theo thời gian thực', 'Hỗ trợ tùy chỉnh tên email và tên miền riêng qua Cloudflare', 'Tích hợp API và tạo mã QR mở nhanh hộp thư']);

    $structuredGraph[] = [
        '@type' => 'WebApplication',
        '@id' => $canonicalUrl . '#webapp',
        'name' => $seoTitle,
        'url' => $canonicalUrl,
        'description' => $seoDescription,
        'applicationCategory' => 'UtilitiesApplication',
        'operatingSystem' => 'All',
        'browserRequirements' => 'Requires JavaScript',
        'inLanguage' => 'vi-VN',
        'offers' => [
            '@type' => 'Offer',
            'price' => '0',
            'priceCurrency' => 'VND',
        ],
        'featureList' => $appFeatures,
        'publisher' => ['@id' => $organizationId],
    ];
}

if ($initialMode === 'mail' && $isIndexable) {
    $structuredGraph[] = [
        '@type' => 'FAQPage',
        '@id' => $siteUrl . '/#faq',
        'mainEntity' => [
            [
                '@type' => 'Question',
                'name' => 'Free Temp Mail tại KaiMail là gì?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Free Temp Mail của KaiMail là dịch vụ email tạm thời miễn phí giúp bạn tạo nhanh địa chỉ mail ảo dùng một lần để nhận mã OTP, link kích hoạt tài khoản mà không cần dùng email cá nhân.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'Nhận mã OTP trên KaiMail mất bao lâu?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Hộp thư KaiMail sử dụng công nghệ nhận thư thời gian thực (Long Polling & Cloudflare Email Routing) nên email chứa mã OTP thường hiển thị chỉ sau vài giây.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'Tôi có thể tùy chỉnh tên email hoặc thêm tên miền riêng không?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Có. Bạn có thể bấm nút Tùy chỉnh để chọn tiền tố và domain theo ý muốn, hoặc dùng tính năng Thêm Domain để kết nối tên miền riêng qua Cloudflare Email Routing hoàn toàn miễn phí.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'Dùng email tạm thời tại KaiMail có cần đăng ký tài khoản không?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Không cần đăng ký hay cung cấp thông tin cá nhân. Bạn chỉ cần mở trang chủ KaiMail, bấm Tạo mới hoặc Get Mail là có thể sử dụng ngay lập tức.',
                ],
            ],
            [
                '@type' => 'Question',
                'name' => 'KaiMail có hỗ trợ API cho lập trình viên và automation không?',
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => 'Có. KaiMail cung cấp đầy đủ REST API và tài liệu tích hợp tại mục Docs API để phục vụ kiểm thử QA, bot automation và hệ thống bên ngoài.',
                ],
            ],
        ],
    ];
}

$structuredData = [
    '@context' => 'https://schema.org',
    '@graph' => $structuredGraph,
];
?>
<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="keywords" content="<?= htmlspecialchars($seoKeywords, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="robots" content="<?= htmlspecialchars($robotsMeta, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="author" content="KaiMail">
    <meta name="application-name" content="KaiMail">
    <meta name="apple-mobile-web-app-title" content="KaiMail">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <meta name="format-detection" content="telephone=no">
    <meta name="theme-color" content="#ffffff">
    <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="alternate" hreflang="vi" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="alternate" hreflang="x-default" href="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="sitemap" type="application/xml" title="Sitemap" href="<?= htmlspecialchars($siteUrl . '/sitemap.xml', ENT_QUOTES, 'UTF-8') ?>">

    <meta property="og:locale" content="vi_VN">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="KaiMail - Free Temp Mail">
    <meta property="og:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:alt" content="<?= htmlspecialchars($seoImageAlt, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="512">
    <meta property="og:image:height" content="512">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($seoDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image:alt" content="<?= htmlspecialchars($seoImageAlt, ENT_QUOTES, 'UTF-8') ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700;800&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="<?= BASE_URL ?>/assets/kaishop_favicon.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/assets/kaishop_favicon.png">
    <link rel="stylesheet" href="<?= asset_url('/css/home.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/css/docs.css') ?>">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js"></script>
    <script src="https://unpkg.com/@lottiefiles/lottie-player@latest/dist/lottie-player.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <script type="application/ld+json">
        <?= json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) ?>
    </script>
    <script src="https://cdn.jsdelivr.net/npm/otpauth@9.3.1/dist/otpauth.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>

<body class="user-page-body">
    <div class="user-page-container">
        <?php UserLayout::renderTopbar($initialMode, true); ?>

        <!-- Header Marquee Ticker (Shared across Mail, 2FA, QR on Desktop & Mobile) -->
        <div class="kaimail-marquee-wrap <?= $initialMode === 'docs' ? 'hidden' : '' ?>" id="headerMarqueeWrap">
            <?php $adPlacement = 'header_marquee'; $adExtraClass = 'ad-header-marquee'; require __DIR__ . '/includes/views/components/ad_slot.php'; ?>
        </div>

        <!-- Main Stage Grid: Left Sidebar Ad + Main Shell + Right Sidebar Ad -->
        <div class="user-stage-grid <?= $initialMode === 'docs' ? 'is-docs' : '' ?>" id="userStageGrid">
            <?php $adPlacement = 'left_sidebar'; $adExtraClass = 'ad-sidebar-col ad-sidebar-left'; require __DIR__ . '/includes/views/components/ad_slot.php'; ?>

            <!-- Main Shell for Mail, 2FA & QR -->
            <main class="user-main <?= $initialMode === 'docs' ? 'hidden' : '' ?>" id="userMain">
                <!-- Mail Mode Content -->
                <?php require __DIR__ . '/includes/views/mail_view.php'; ?>

                <!-- 2FA Mode Content -->
                <?php require __DIR__ . '/includes/views/twofa_view.php'; ?>

                <!-- QR Mode Content -->
                <?php require __DIR__ . '/includes/views/qr_view.php'; ?>
            </main>

            <?php $adPlacement = 'right_sidebar'; $adExtraClass = 'ad-sidebar-col ad-sidebar-right'; require __DIR__ . '/includes/views/components/ad_slot.php'; ?>
        </div>

        <!-- Docs Mode Content (Direct Child of user-page-container for full 1440px grid) -->
        <div id="docsModeContent" class="<?= $initialMode === 'docs' ? '' : 'hidden' ?>">
            <?php
            $sampleDomain = !empty($activeDomains) ? $activeDomains[0] : 'kaishop.id.vn';
            require __DIR__ . '/includes/views/docs_view.php';
            ?>
        </div>

        <!-- Native Modals (Custom Email & Add Domain) -->
        <?php require __DIR__ . '/includes/views/modals_view.php'; ?>
    </div>

    <script>
        window.KAIMAIL_CONFIG = {
            baseUrl: "<?= BASE_URL ?>",
            userToken: "<?= htmlspecialchars($webUiToken, ENT_QUOTES, 'UTF-8') ?>",
            initialMode: "<?= $initialMode ?>",
            initialEmail: "<?= htmlspecialchars($initialEmail, ENT_QUOTES, 'UTF-8') ?>",
            isTwoFaRoute: <?= $isTwoFaRoute ? 'true' : 'false' ?>,
            isDocsRoute: <?= $isDocsRoute ? 'true' : 'false' ?>,
            isQrRoute: <?= $isQrRoute ? 'true' : 'false' ?>,
            domains: <?= json_encode($activeDomains, JSON_UNESCAPED_UNICODE) ?>
        };
    </script>
    <script src="<?= asset_url('/js/longPolling.js') ?>"></script>
    <script type="module" src="<?= asset_url('/js/src/app.js') ?>"></script>
</body>

</html>
