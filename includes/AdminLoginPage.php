<?php
declare(strict_types=1);

final class AdminLoginPage
{
    private const ADMIN_AUTH_API_PATH = '/api/admin/auth.php';
    private const ADMIN_DASHBOARD_PATH = '/admin/';

    public function __construct(private readonly string $baseUrl)
    {
    }

    public function render(): void
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');

        $baseUrl = $this->escape($this->baseUrl);
        $authEndpoint = $this->escape(self::ADMIN_AUTH_API_PATH);
        $dashboardPath = $this->escape(self::ADMIN_DASHBOARD_PATH);
        $adminCssHref = $this->escape($this->buildVersionedAssetUrl('/css/admin.css'));
        $adminLoginJsHref = $this->escape($this->buildVersionedAssetUrl('/js/admin-login.js'));

        echo <<<HTML
<!DOCTYPE html>
<html lang="vi" data-base-url="{$baseUrl}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Đăng nhập Admin - KaiMail</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" href="{$baseUrl}/assets/kaishop_favicon.png">
    <link rel="shortcut icon" type="image/png" href="{$baseUrl}/assets/kaishop_favicon.png">
    <link rel="stylesheet" href="{$adminCssHref}">
</head>
<body class="login-page" data-auth-endpoint="{$authEndpoint}" data-admin-home="{$dashboardPath}">
    <main class="login-container">
        <section class="login-box" id="loginBox" aria-labelledby="adminLoginHeading">
            <div class="login-card-strip" aria-hidden="true"></div>

            <div class="login-header">
                <div class="login-logo-wrap">
                    <img src="{$baseUrl}/assets/logo.png" alt="KaiMail" class="login-logo" width="60" height="60">
                </div>
                <div class="login-chip">
                    <span class="login-chip-dot" aria-hidden="true"></span>
                    <span>Admin Portal</span>
                </div>
                <h1 id="adminLoginHeading">KaiMail Admin</h1>
                <p class="field-note">Nhập khóa quản trị hệ thống để tiếp tục</p>
            </div>

            <div id="loginStatus" class="status-message hidden" role="status" aria-live="polite"></div>
            <div id="errorMsg" class="error-message hidden" role="alert" aria-live="assertive"></div>

            <form id="loginForm" novalidate>
                <div class="form-group">
                    <label for="passwordInput" class="login-label">
                        <span>Khóa truy cập</span>
                        <span class="label-badge">ADMIN_ACCESS_KEY</span>
                    </label>
                    <div class="password-field-wrapper" id="pwdGroup">
                        <input
                            type="password"
                            id="passwordInput"
                            name="password"
                            class="password-input-styled"
                            placeholder="Nhập khóa truy cập..."
                            autocomplete="current-password"
                            autofocus
                            required
                        >
                        <span class="field-icon-left" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                        </span>
                        <button type="button" class="btn-toggle-pwd" id="btnTogglePwd" aria-label="Hiện mật khẩu" aria-pressed="false">
                            <svg class="eye-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <button type="submit" id="loginSubmitBtn" class="btn-login-cyber">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
                        <polyline points="10 17 15 12 10 7"></polyline>
                        <line x1="15" y1="12" x2="3" y2="12"></line>
                    </svg>
                    <span id="loginSubmitText">Đăng nhập quản trị</span>
                </button>
            </form>

            <div class="login-card-footer">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                <span>Phiên đăng nhập được bảo vệ bằng HttpOnly Cookie</span>
            </div>
        </section>
    </main>

    <script src="{$adminLoginJsHref}" defer></script>
</body>
</html>
HTML;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function buildVersionedAssetUrl(string $assetPath): string
    {
        return \KaiMail\Core\Services\AssetService::url($assetPath);
    }
}
