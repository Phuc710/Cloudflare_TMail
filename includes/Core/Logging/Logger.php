<?php
declare(strict_types=1);

namespace KaiMail\Core\Logging;

use Throwable;

/**
 * Standardized system & application logger with structured context,
 * secret redaction, size-based rotation, and global PHP error handlers.
 */
final class Logger
{
    public const LEVEL_DEBUG = 'DEBUG';
    public const LEVEL_INFO = 'INFO';
    public const LEVEL_WARNING = 'WARNING';
    public const LEVEL_ERROR = 'ERROR';
    public const LEVEL_CRITICAL = 'CRITICAL';

    private const LEVEL_PRIORITIES = [
        self::LEVEL_DEBUG => 100,
        self::LEVEL_INFO => 200,
        self::LEVEL_WARNING => 300,
        self::LEVEL_ERROR => 400,
        self::LEVEL_CRITICAL => 500,
    ];

    private const DEFAULT_MAX_BYTES = 5242880; // 5 MB
    private const DEFAULT_MAX_FILES = 3;

    private static ?string $requestId = null;
    private static array $sharedContext = [];
    private static ?string $minLevel = null;
    private static ?string $systemLogFile = null;
    private static ?int $maxBytes = null;
    private static bool $handlersRegistered = false;
    private static bool $isWriting = false;

    private string $channelName;

    private function __construct(string $channelName)
    {
        $this->channelName = self::sanitizeChannel($channelName);
    }

    public static function channel(string $channelName): self
    {
        return new self($channelName);
    }

    public static function configure(
        string $minLevel,
        ?string $systemLogFile = null,
        ?int $maxFileBytes = null
    ): void {
        $normalized = strtoupper(trim($minLevel));
        if (isset(self::LEVEL_PRIORITIES[$normalized])) {
            self::$minLevel = $normalized;
        }

        if ($systemLogFile !== null && trim($systemLogFile) !== '') {
            self::$systemLogFile = trim($systemLogFile);
        }

        if ($maxFileBytes !== null && $maxFileBytes > 0) {
            self::$maxBytes = $maxFileBytes;
        }

        if (self::$handlersRegistered) {
            self::syncPhpIniErrorLog();
        }
    }

    public static function getRequestId(): string
    {
        if (self::$requestId === null) {
            try {
                self::$requestId = bin2hex(random_bytes(6));
            } catch (Throwable) {
                self::$requestId = substr(hash('sha256', uniqid('km_req_', true)), 0, 12);
            }
        }
        return self::$requestId;
    }

    public static function setContext(array $context): void
    {
        self::$sharedContext = $context;
    }

    public static function addContext(array $context): void
    {
        self::$sharedContext = array_merge(self::$sharedContext, $context);
    }

    public static function clearContext(): void
    {
        self::$sharedContext = [];
    }

    public static function debug(string $message, array $context = []): void
    {
        self::log(self::LEVEL_DEBUG, $message, $context, 'system');
    }

    public static function info(string $message, array $context = []): void
    {
        self::log(self::LEVEL_INFO, $message, $context, 'system');
    }

    public static function warning(string $message, array $context = []): void
    {
        self::log(self::LEVEL_WARNING, $message, $context, 'system');
    }

    public static function error(string $message, array $context = []): void
    {
        self::log(self::LEVEL_ERROR, $message, $context, 'system');
    }

    public static function critical(string $message, array $context = []): void
    {
        self::log(self::LEVEL_CRITICAL, $message, $context, 'system');
    }

    public static function exception(
        Throwable $e,
        string $message = '',
        array $context = [],
        string $level = self::LEVEL_ERROR,
        string $channel = 'system'
    ): void {
        $label = trim($message) !== '' ? trim($message) : get_class($e);
        $includeTrace = in_array(strtoupper($level), [self::LEVEL_ERROR, self::LEVEL_CRITICAL], true);
        $exceptionContext = self::formatExceptionContext($e, $includeTrace);

        self::log($level, $label, array_merge($context, $exceptionContext), $channel);
    }

    public function logDebug(string $message, array $context = []): void
    {
        self::log(self::LEVEL_DEBUG, $message, $context, $this->channelName);
    }

    public function logInfo(string $message, array $context = []): void
    {
        self::log(self::LEVEL_INFO, $message, $context, $this->channelName);
    }

    public function logWarning(string $message, array $context = []): void
    {
        self::log(self::LEVEL_WARNING, $message, $context, $this->channelName);
    }

    public function logError(string $message, array $context = []): void
    {
        self::log(self::LEVEL_ERROR, $message, $context, $this->channelName);
    }

    public function logCritical(string $message, array $context = []): void
    {
        self::log(self::LEVEL_CRITICAL, $message, $context, $this->channelName);
    }

    public function logException(
        Throwable $e,
        string $message = '',
        array $context = [],
        string $level = self::LEVEL_ERROR
    ): void {
        self::exception($e, $message, $context, $level, $this->channelName);
    }

    public static function log(
        string $level,
        string $message,
        array $context = [],
        string $channel = 'system'
    ): void {
        $normalizedLevel = strtoupper(trim($level));
        if (!isset(self::LEVEL_PRIORITIES[$normalizedLevel])) {
            $normalizedLevel = self::LEVEL_INFO;
        }

        if (!self::shouldLog($normalizedLevel)) {
            return;
        }

        $safeChannel = self::sanitizeChannel($channel);
        $filePath = self::resolveLogFile($safeChannel);
        $line = self::formatLine($normalizedLevel, $safeChannel, $message, $context);

        self::writeLine($filePath, $line);
    }

    /**
     * Register global PHP error, uncaught exception, and fatal shutdown handlers.
     */
    public static function registerGlobalHandlers(): void
    {
        if (self::$handlersRegistered) {
            return;
        }

        self::$handlersRegistered = true;
        self::syncPhpIniErrorLog();

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            // Respect @ error-suppression operator
            if (!(error_reporting() & $severity)) {
                return false;
            }

            $level = match ($severity) {
                E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR => self::LEVEL_ERROR,
                E_WARNING, E_CORE_WARNING, E_COMPILE_WARNING, E_USER_WARNING => self::LEVEL_WARNING,
                default => self::LEVEL_INFO,
            };

            self::log($level, $message, [
                'php_error' => self::severityLabel($severity),
                'file' => self::relativePath($file),
                'line' => $line,
            ], 'system');

            // Prevent PHP from echoing warning HTML into JSON responses
            return true;
        });

        set_exception_handler(static function (Throwable $e): void {
            self::exception($e, 'Uncaught exception', [], self::LEVEL_CRITICAL, 'system');

            if (PHP_SAPI === 'cli') {
                fwrite(STDERR, "[CRITICAL] " . $e->getMessage() . PHP_EOL);
                return;
            }

            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }

            $expose = defined('EXPOSE_ERROR_DETAILS') && EXPOSE_ERROR_DETAILS;
            $payload = [
                'error' => 'InternalServerError',
                'message' => $expose ? $e->getMessage() : 'Đã xảy ra lỗi hệ thống',
                'request_id' => self::getRequestId(),
            ];

            if ($expose) {
                $payload['exception'] = get_class($e);
                $payload['file'] = self::relativePath($e->getFile());
                $payload['line'] = $e->getLine();
            }

            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        });

        register_shutdown_function(static function (): void {
            $lastError = error_get_last();
            if (!is_array($lastError)) {
                return;
            }

            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            if (!in_array((int) ($lastError['type'] ?? 0), $fatalTypes, true)) {
                return;
            }

            self::log(self::LEVEL_CRITICAL, (string) ($lastError['message'] ?? 'Fatal PHP error'), [
                'php_error' => self::severityLabel((int) $lastError['type']),
                'file' => self::relativePath((string) ($lastError['file'] ?? '')),
                'line' => (int) ($lastError['line'] ?? 0),
            ], 'system');
        });
    }

    private static function syncPhpIniErrorLog(): void
    {
        $logFile = self::resolveLogFile('system');
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        @ini_set('log_errors', '1');
        @ini_set('error_log', $logFile);
    }

    private static function shouldLog(string $level): bool
    {
        $configured = self::$minLevel
            ?? (defined('LOG_LEVEL') ? strtoupper(trim((string) LOG_LEVEL)) : self::LEVEL_INFO);
        $minPriority = self::LEVEL_PRIORITIES[$configured] ?? 200;
        $eventPriority = self::LEVEL_PRIORITIES[$level] ?? 200;

        return $eventPriority >= $minPriority;
    }

    private static function resolveLogFile(string $channel): string
    {
        if ($channel === 'webhook') {
            return defined('WEBHOOK_LOG_FILE')
                ? (string) WEBHOOK_LOG_FILE
                : self::projectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'webhook.log';
        }

        if ($channel === 'system' || $channel === 'error' || $channel === 'app') {
            if (self::$systemLogFile !== null) {
                return self::$systemLogFile;
            }
            return defined('SYSTEM_LOG_FILE')
                ? (string) SYSTEM_LOG_FILE
                : self::projectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'error.log';
        }

        return self::projectRoot() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . $channel . '.log';
    }

    private static function formatLine(string $level, string $channel, string $message, array $context): string
    {
        $ts = date('c');
        $reqId = self::getRequestId();
        $cleanMessage = self::sanitizeText($message);

        $runtimeContext = [];
        if (PHP_SAPI === 'cli') {
            $runtimeContext['sapi'] = 'cli';
        } elseif (!empty($_SERVER['REQUEST_METHOD']) || !empty($_SERVER['REQUEST_URI'])) {
            $runtimeContext['method'] = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $runtimeContext['path'] = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        }

        $merged = array_merge($runtimeContext, self::$sharedContext, $context);
        $redacted = self::redactSensitive($merged);

        $contextJson = '';
        if (!empty($redacted)) {
            $encoded = json_encode($redacted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($encoded)) {
                $contextJson = ' ' . $encoded;
            }
        }

        return "[{$ts}] [{$level}] [{$channel}] [req:{$reqId}] {$cleanMessage}{$contextJson}\n";
    }

    private static function writeLine(string $filePath, string $line): void
    {
        if (self::$isWriting) {
            return;
        }

        self::$isWriting = true;
        try {
            $dir = dirname($filePath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            self::rotateIfNeeded($filePath);

            $written = @file_put_contents($filePath, $line, FILE_APPEND | LOCK_EX);
            if ($written === false) {
                @error_log(rtrim($line));
            }
        } finally {
            self::$isWriting = false;
        }
    }

    private static function rotateIfNeeded(string $filePath): void
    {
        $maxBytes = self::$maxBytes
            ?? (defined('LOG_MAX_BYTES') ? max(65536, (int) LOG_MAX_BYTES) : self::DEFAULT_MAX_BYTES);
        $maxFiles = defined('LOG_MAX_FILES') ? max(1, (int) LOG_MAX_FILES) : self::DEFAULT_MAX_FILES;

        if (!is_file($filePath)) {
            return;
        }

        clearstatcache(true, $filePath);
        $size = @filesize($filePath);
        if (!is_int($size) || $size < $maxBytes) {
            return;
        }

        for ($i = $maxFiles; $i >= 1; $i--) {
            $src = $i === 1 ? $filePath : "{$filePath}.{$i}";
            $prev = $i - 1;
            $from = $prev === 0 ? $filePath : "{$filePath}.{$prev}";

            if ($i === $maxFiles && is_file($src)) {
                @unlink($src);
            }

            if (is_file($from)) {
                @rename($from, "{$filePath}.{$i}");
            }
        }
    }

    private static function formatExceptionContext(Throwable $e, bool $includeTrace): array
    {
        $data = [
            'exception' => get_class($e),
            'code' => $e->getCode(),
            'error_message' => self::sanitizeText($e->getMessage()),
            'file' => self::relativePath($e->getFile()),
            'line' => $e->getLine(),
        ];

        if ($includeTrace) {
            $trace = self::formatTrace($e->getTrace());
            if ($trace !== '') {
                $data['trace'] = $trace;
            }
        }

        if ($e->getPrevious() !== null) {
            $prev = $e->getPrevious();
            $data['previous'] = [
                'exception' => get_class($prev),
                'message' => self::sanitizeText($prev->getMessage()),
                'file' => self::relativePath($prev->getFile()),
                'line' => $prev->getLine(),
            ];
        }

        return $data;
    }

    private static function formatTrace(array $frames): string
    {
        $lines = [];
        $limit = min(8, count($frames));
        for ($i = 0; $i < $limit; $i++) {
            $frame = $frames[$i];
            $file = isset($frame['file']) ? self::relativePath((string) $frame['file']) : '[internal]';
            $line = isset($frame['line']) ? ':' . (int) $frame['line'] : '';
            $call = ($frame['class'] ?? '') . ($frame['type'] ?? '') . ($frame['function'] ?? '');
            $lines[] = "#{$i} {$file}{$line} {$call}()";
        }
        return implode(' | ', $lines);
    }

    private static function redactSensitive(array $data): array
    {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $keyStr = (string) $key;
            if (self::isSensitiveKey($keyStr)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = self::redactSensitive($value);
            } elseif (is_string($value)) {
                $sanitized[$key] = self::sanitizeText($value);
            } elseif (is_object($value)) {
                $sanitized[$key] = '[object ' . get_class($value) . ']';
            } else {
                $sanitized[$key] = $value;
            }
        }
        return $sanitized;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        if (in_array($lower, ['key_prefix', 'token_id', 'token_name', 'auth_type', 'auth_role'], true)) {
            return false;
        }
        return preg_match('/(password|passwd|secret|token|signature|access_key|authorization|cookie)/i', $lower) === 1;
    }

    private static function sanitizeText(string $text): string
    {
        $clean = preg_replace('/[\r\n\t]+/', ' ', $text);
        return trim((string) $clean);
    }

    private static function sanitizeChannel(string $channel): string
    {
        $clean = strtolower(trim($channel));
        $clean = (string) preg_replace('/[^a-z0-9_-]/', '_', $clean);
        return $clean !== '' ? $clean : 'system';
    }

    private static function relativePath(string $path): string
    {
        $normPath = str_replace('\\', '/', $path);
        $normRoot = str_replace('\\', '/', self::projectRoot());
        if (str_starts_with($normPath, $normRoot . '/')) {
            return substr($normPath, strlen($normRoot) + 1);
        }
        return $normPath;
    }

    private static function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function severityLabel(int $severity): string
    {
        return match ($severity) {
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED',
            default => 'E_UNKNOWN_' . $severity,
        };
    }
}
