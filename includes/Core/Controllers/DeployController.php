<?php
declare(strict_types=1);

namespace KaiMail\Core\Controllers;

use KaiMail\Core\Http\Request;
use KaiMail\Core\Http\Response;
use KaiMail\Core\Logging\Logger;

/**
 * GitHub Webhook Auto-Deploy Controller.
 * Verifies X-Hub-Signature-256 (HMAC-SHA256), validates event/branch,
 * and delegates deployment to the canonical git_deploy.sh script.
 */
final class DeployController
{
    private string $projectRoot;
    private string $deployLogFile;

    public function __construct(?string $projectRoot = null)
    {
        $this->projectRoot = rtrim($projectRoot ?? dirname(__DIR__, 3), '/\\');
        $this->deployLogFile = $this->projectRoot . '/storage/logs/deploy.log';
    }

    public function handle(Request $request): Response
    {
        $method = $request->getMethod();
        $event = strtolower(trim($request->getHeader('X-GitHub-Event')));
        $ip = $request->getClientIp();

        if ($method !== 'POST') {
            $this->logDeploy('REJECT', 'method_not_allowed', ['ip' => $ip, 'method' => $method, 'event' => $event]);
            return Response::error('Method not allowed', 405);
        }

        $secret = trim((string) env('DEPLOY_WEBHOOK_SECRET', ''));
        if ($secret === '') {
            $this->logDeploy('ERROR', 'missing_deploy_secret', ['ip' => $ip]);
            return Response::error('DEPLOY_WEBHOOK_SECRET is not configured', 503);
        }

        $rawBody = $request->getRawBody();
        $signature = trim($request->getHeader('X-Hub-Signature-256'));
        if (!$this->verifySignature($rawBody, $secret, $signature)) {
            $this->logDeploy('REJECT', 'missing_or_invalid_signature_header', ['ip' => $ip, 'method' => $method, 'event' => $event]);
            return Response::error('Invalid webhook signature', 401);
        }

        if ($event === 'ping') {
            $this->logDeploy('INFO', 'webhook_ping_ok', ['ip' => $ip]);
            return Response::json([
                'ok' => true,
                'event' => 'ping',
                'message' => 'Webhook verified',
            ]);
        }

        if ($event !== 'push') {
            $this->logDeploy('INFO', 'ignored_event', ['ip' => $ip, 'event' => $event]);
            return Response::json([
                'ok' => true,
                'ignored' => true,
                'reason' => 'unsupported_event',
            ], 202);
        }

        $payload = $this->parsePayload($rawBody);
        $targetBranch = $this->resolveTargetBranch();
        $ref = (string) ($payload['ref'] ?? '');
        $expectedRef = 'refs/heads/' . $targetBranch;

        if ($ref !== $expectedRef) {
            $this->logDeploy('INFO', 'ignored_branch', ['ip' => $ip, 'ref' => $ref, 'expected' => $expectedRef]);
            return Response::json([
                'ok' => true,
                'ignored' => true,
                'reason' => 'branch_mismatch',
                'ref' => $ref,
            ], 202);
        }

        $scriptPath = $this->projectRoot . '/git_deploy.sh';
        if (!is_file($scriptPath)) {
            $this->logDeploy('ERROR', 'missing_deploy_script', ['path' => $scriptPath]);
            return Response::error('Deploy script not found', 500);
        }

        if (!function_exists('exec')) {
            $this->logDeploy('ERROR', 'exec_disabled', ['ip' => $ip]);
            return Response::error('PHP exec() is disabled on this server; configure Cron Job with git_deploy.sh', 500);
        }

        $cmd = sprintf(
            '/bin/bash %s --branch %s 2>&1',
            escapeshellarg($scriptPath),
            escapeshellarg($targetBranch)
        );
        $outputLines = [];
        $exitCode = 0;
        @exec($cmd, $outputLines, $exitCode);

        $commit = substr((string) ($payload['after'] ?? ''), 0, 8);
        if ($exitCode !== 0) {
            $this->logDeploy('ERROR', 'deploy_failed', [
                'branch' => $targetBranch,
                'commit' => $commit,
                'exit_code' => $exitCode,
            ]);
            return Response::json([
                'ok' => false,
                'branch' => $targetBranch,
                'commit' => $commit,
                'exit_code' => $exitCode,
                'output' => array_slice($outputLines, -15),
            ], 500);
        }

        $this->logDeploy('SUCCESS', 'deploy_completed', [
            'branch' => $targetBranch,
            'commit' => $commit,
        ]);

        return Response::json([
            'ok' => true,
            'branch' => $targetBranch,
            'commit' => $commit,
            'output' => array_slice($outputLines, -15),
        ]);
    }

    private function verifySignature(string $rawBody, string $secret, string $header): bool
    {
        if (!str_starts_with($header, 'sha256=')) {
            return false;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $header);
    }

    private function parsePayload(string $rawBody): array
    {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Fallback if GitHub webhook content type is application/x-www-form-urlencoded
        parse_str($rawBody, $form);
        if (isset($form['payload']) && is_string($form['payload'])) {
            $decodedForm = json_decode($form['payload'], true);
            if (is_array($decodedForm)) {
                return $decodedForm;
            }
        }

        return [];
    }

    private function resolveTargetBranch(): string
    {
        $branch = trim((string) env('DEPLOY_BRANCH', 'main'));
        if ($branch === '' || preg_match('/^[a-zA-Z0-9._\/-]+$/', $branch) !== 1) {
            return 'main';
        }
        return $branch;
    }

    private function logDeploy(string $tag, string $message, array $context = []): void
    {
        $dir = dirname($this->deployLogFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $context['request_id'] = Logger::getRequestId();
        $line = sprintf(
            "[%s] [%s] %s %s\n",
            date('Y-m-d H:i:s'),
            $tag,
            $message,
            json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        @file_put_contents($this->deployLogFile, $line, FILE_APPEND | LOCK_EX);
    }
}

