<?php
declare(strict_types=1);

/**
 * Temporary Hosting Capability Check for GitHub Webhook Auto-Deploy (Cách B).
 * Upload to public_html, visit ?token=check_host_2026, then DELETE immediately.
 */

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$token = (string) ($_GET['token'] ?? '');
if (!hash_equals('check_host_2026', $token)) {
    http_response_code(403);
    echo "403 Forbidden - Append ?token=check_host_2026\n";
    exit;
}

$disabledRaw = (string) ini_get('disable_functions');
$disabledList = array_filter(array_map('trim', explode(',', $disabledRaw)));

$checkFn = static function (string $fn) use ($disabledList): string {
    if (!function_exists($fn)) {
        return 'MISSING';
    }
    return in_array($fn, $disabledList, true) ? 'DISABLED' : 'OK';
};

$execOk = ($checkFn('exec') === 'OK');

echo "=== KAIMAIL HOSTING DEPLOY CHECK ===\n";
echo 'PHP_VERSION      : ' . PHP_VERSION . "\n";
echo 'PHP_SAPI         : ' . PHP_SAPI . "\n";
echo 'USER / WHOAMI    : ' . (function_exists('get_current_user') ? get_current_user() : 'unknown') . "\n";
echo 'CURRENT_DIR      : ' . __DIR__ . "\n";
echo 'HAS_.GIT_DIR     : ' . (is_dir(__DIR__ . '/.git') ? 'YES' : 'NO') . "\n";
echo 'HAS_GIT_DEPLOY   : ' . (is_file(__DIR__ . '/git_deploy.sh') ? 'YES' : 'NO') . "\n";
echo 'exec()           : ' . $checkFn('exec') . "\n";
echo 'shell_exec()     : ' . $checkFn('shell_exec') . "\n";
echo 'proc_open()      : ' . $checkFn('proc_open') . "\n";
echo 'disable_functions: ' . ($disabledRaw !== '' ? $disabledRaw : '(none)') . "\n";

$keyPath = dirname(__DIR__) . '/.ssh/kaimail_deploy';
echo 'SSH_KEY_CHECK    : ' . $keyPath . ' => ';
if (is_file($keyPath)) {
    $perms = substr(sprintf('%o', fileperms($keyPath)), -4);
    echo "EXISTS (perms={$perms})\n";
} else {
    echo "NOT_FOUND\n";
}

$hasBash = false;
$hasGit = false;
$hasSsh = false;

if ($execOk) {
    echo "\n--- CLI BINARIES ---\n";
    foreach (['bash', 'git', 'ssh', 'php'] as $bin) {
        $out = [];
        $code = 0;
        @exec('command -v ' . escapeshellarg($bin) . ' 2>&1', $out, $code);
        $path = ($code === 0 && !empty($out[0])) ? trim($out[0]) : '';
        echo str_pad(strtoupper($bin), 17) . ': ' . ($path !== '' ? $path : 'NOT_FOUND') . "\n";
        if ($bin === 'bash' && $path !== '') $hasBash = true;
        if ($bin === 'git' && $path !== '') $hasGit = true;
        if ($bin === 'ssh' && $path !== '') $hasSsh = true;
    }

    if ($hasGit) {
        $vOut = [];
        @exec('git --version 2>&1', $vOut);
        echo 'GIT_VERSION      : ' . ($vOut[0] ?? 'unknown') . "\n";
    }
}

echo "\n--- VERDICT ---\n";
if ($execOk && $hasBash && $hasGit && $hasSsh) {
    echo "OK: Hosting ho tro day du Cach B (tu chu qua /api/deploy.php + DEPLOY_WEBHOOK_SECRET)!\n";
} elseif (!$execOk) {
    echo "BLOCKED: exec() bi khoa tren PHP hosting -> Hay dung Cach A (DirectAdmin Git Webhook URL)!\n";
} else {
    echo "PARTIAL: exec() bat nhung thieu binary (bash/git/ssh) -> Nen dung Cach A (DirectAdmin Git Webhook URL).\n";
}

echo "\n[!] NHO XOA FILE NAY NGAY SAU KHI KIEM TRA XONG!\n";
