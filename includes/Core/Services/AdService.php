<?php
declare(strict_types=1);

namespace KaiMail\Core\Services;

use PDO;
use KaiMail\Core\Http\ApiException;

/**
 * Sponsored Ad & Analytics Service.
 * Handles campaign selection (weighted random), impression/click/dismiss tracking,
 * safe redirect resolution, image/GIF uploads, and admin reporting.
 */
final class AdService
{
    public const VALID_PLACEMENTS = [
        'left_sidebar',
        'right_sidebar',
        'header_marquee',
        'bottom_banner',
    ];

    public const VALID_RENDER_TYPES = ['image_only', 'marquee'];
    public const VALID_DEVICES = ['all', 'desktop', 'mobile'];
    public const VALID_EVENTS = ['impression', 'click', 'dismiss'];

    private static bool $schemaChecked = false;
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->ensureSchema();
        $this->ensureFixedSlots();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        $flagFile = dirname(__DIR__, 3) . '/storage/cache/ad_schema_v1.flag';
        if (is_file($flagFile)) {
            return;
        }

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS ad_campaigns (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL DEFAULT '',
                placement VARCHAR(40) NOT NULL DEFAULT 'mail_empty',
                render_type VARCHAR(20) NOT NULL DEFAULT 'card',
                title VARCHAR(160) NOT NULL DEFAULT '',
                description VARCHAR(300) NOT NULL DEFAULT '',
                cta_text VARCHAR(60) NOT NULL DEFAULT 'Truy cập website',
                image_url VARCHAR(500) NOT NULL DEFAULT '',
                destination_url VARCHAR(1000) NOT NULL,
                badge_text VARCHAR(40) NOT NULL DEFAULT 'Tài trợ',
                weight INT NOT NULL DEFAULT 10,
                device VARCHAR(20) NOT NULL DEFAULT 'all',
                starts_at DATETIME NULL DEFAULT NULL,
                ends_at DATETIME NULL DEFAULT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_ad_active_placement (is_active, placement, device)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS ad_events (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                campaign_id INT UNSIGNED NOT NULL,
                event_type VARCHAR(20) NOT NULL,
                placement VARCHAR(40) NOT NULL DEFAULT '',
                session_hash VARCHAR(64) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_ad_events_campaign (campaign_id, event_type, created_at),
                INDEX idx_ad_events_placement (placement, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        @mkdir(dirname($flagFile), 0775, true);
        @file_put_contents($flagFile, date('c'));
    }

    /**
     * Fetch eligible active campaigns for a placement & device.
     */
    public function getEligibleCampaigns(string $placement, string $device = 'desktop', array $excludeIds = []): array
    {
        if (!in_array($placement, self::VALID_PLACEMENTS, true)) {
            return [];
        }
        $device = in_array($device, ['desktop', 'mobile'], true) ? $device : 'desktop';

        $sql = "SELECT id, name, placement, render_type, title, description, cta_text, image_url,
                       destination_url, badge_text, weight, device
                FROM ad_campaigns
                WHERE is_active = 1
                  AND placement = :placement
                  AND (device = 'all' OR device = :device)
                  AND (starts_at IS NULL OR starts_at <= NOW())
                  AND (ends_at IS NULL OR ends_at >= NOW())
                ORDER BY weight DESC, id DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':placement' => $placement,
            ':device' => $device,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = array_values(array_filter($rows, static function (array $r): bool {
            if (($r['placement'] ?? '') === 'header_marquee') {
                return trim((string) ($r['title'] ?? '')) !== '';
            }
            return trim((string) ($r['image_url'] ?? '')) !== '';
        }));

        if (!empty($excludeIds)) {
            $excludeMap = array_flip(array_map('intval', $excludeIds));
            $rows = array_values(array_filter($rows, static fn(array $r): bool => !isset($excludeMap[(int) $r['id']])));
        }

        return array_map([$this, 'formatPublicCampaign'], $rows);
    }

    /**
     * Weighted random pick from eligible campaigns.
     */
    public function pickWeighted(array $campaigns): ?array
    {
        if (empty($campaigns)) {
            return null;
        }
        $totalWeight = 0;
        foreach ($campaigns as $c) {
            $totalWeight += max(1, (int) ($c['weight'] ?? 1));
        }

        $rand = random_int(1, $totalWeight);
        $running = 0;
        foreach ($campaigns as $c) {
            $running += max(1, (int) ($c['weight'] ?? 1));
            if ($rand <= $running) {
                return $c;
            }
        }

        return $campaigns[0];
    }

    /**
     * Record impression, click, or dismiss event.
     */
    public function recordEvent(int $campaignId, string $eventType, string $placement = '', string $sessionHash = ''): bool
    {
        if ($campaignId <= 0 || !in_array($eventType, self::VALID_EVENTS, true)) {
            return false;
        }

        $stmtCheck = $this->db->prepare("SELECT id FROM ad_campaigns WHERE id = ? LIMIT 1");
        $stmtCheck->execute([$campaignId]);
        if (!$stmtCheck->fetch()) {
            return false;
        }

        $safePlacement = in_array($placement, self::VALID_PLACEMENTS, true) ? $placement : 'unknown';
        $safeHash = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', $sessionHash), 0, 64);

        $stmt = $this->db->prepare("
            INSERT INTO ad_events (campaign_id, event_type, placement, session_hash)
            VALUES (?, ?, ?, ?)
        ");
        return $stmt->execute([$campaignId, $eventType, $safePlacement, $safeHash]);
    }

    /**
     * Resolve safe redirect URL and log click event for /go/ad/{id}.
     */
    public function resolveClickRedirect(int $campaignId, string $placement = '', string $sessionHash = ''): ?string
    {
        $stmt = $this->db->prepare("SELECT id, placement, destination_url, is_active FROM ad_campaigns WHERE id = ? LIMIT 1");
        $stmt->execute([$campaignId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $dest = $this->sanitizeDestinationUrl((string) $row['destination_url']);
        if ($dest === '') {
            return null;
        }

        $effectivePlacement = $placement !== '' ? $placement : (string) $row['placement'];
        $this->recordEvent($campaignId, 'click', $effectivePlacement, $sessionHash);

        return $dest;
    }

    /**
     * Ensure strictly 3 fixed placements exist (1 per placement, empty & inactive by default).
     */
    public function ensureFixedSlots(): void
    {
        static $slotsChecked = false;
        if ($slotsChecked) {
            return;
        }
        $slotsChecked = true;

        $allowed = ['left_sidebar', 'right_sidebar', 'header_marquee', 'bottom_banner'];
        $rowsStmt = $this->db->query("SELECT id, placement, image_url, title FROM ad_campaigns ORDER BY id ASC");
        $allRows = $rowsStmt ? ($rowsStmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];

        $keptByPlacement = [];
        $idsToDelete = [];
        foreach ($allRows as $row) {
            $pl = (string) ($row['placement'] ?? '');
            $id = (int) $row['id'];
            if (!in_array($pl, $allowed, true)) {
                $idsToDelete[] = $id;
                continue;
            }
            if (!isset($keptByPlacement[$pl])) {
                $keptByPlacement[$pl] = $row;
            } else {
                // Keep the one that has content if the first was empty
                $existingHasContent = trim((string) ($keptByPlacement[$pl]['image_url'] ?? '')) !== ''
                    || trim((string) ($keptByPlacement[$pl]['title'] ?? '')) !== '';
                $currentHasContent = trim((string) ($row['image_url'] ?? '')) !== ''
                    || trim((string) ($row['title'] ?? '')) !== '';
                if (!$existingHasContent && $currentHasContent) {
                    $idsToDelete[] = (int) $keptByPlacement[$pl]['id'];
                    $keptByPlacement[$pl] = $row;
                } else {
                    $idsToDelete[] = $id;
                }
            }
        }

        if (!empty($idsToDelete)) {
            $placeholders = implode(',', array_fill(0, count($idsToDelete), '?'));
            $this->db->prepare("DELETE FROM ad_events WHERE campaign_id IN ({$placeholders})")->execute($idsToDelete);
            $this->db->prepare("DELETE FROM ad_campaigns WHERE id IN ({$placeholders})")->execute($idsToDelete);
        }

        $defaults = [
            'left_sidebar' => ['render_type' => 'image_only', 'device' => 'desktop'],
            'right_sidebar' => ['render_type' => 'image_only', 'device' => 'desktop'],
            'header_marquee' => ['render_type' => 'marquee', 'device' => 'all'],
            'bottom_banner' => ['render_type' => 'image_only', 'device' => 'all'],
        ];

        $insertStmt = $this->db->prepare("
            INSERT INTO ad_campaigns (
                name, placement, render_type, title, description, cta_text,
                image_url, destination_url, badge_text, weight, device, is_active
            ) VALUES (?, ?, ?, '', '', '', '', '', 'Tài trợ', 10, ?, 0)
        ");

        foreach ($defaults as $placement => $meta) {
            if (!isset($keptByPlacement[$placement])) {
                $insertStmt->execute([$placement, $placement, $meta['render_type'], $meta['device']]);
            }
        }
    }

    /**
     * Admin: List the 3 fixed slots with all-time impression/click/CTR stats.
     */
    public function listAllWithStats(int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $sql = "
            SELECT
                c.*,
                COALESCE(SUM(CASE WHEN e.event_type = 'impression' AND e.created_at >= DATE_SUB(NOW(), INTERVAL :days1 DAY) THEN 1 ELSE 0 END), 0) AS impressions_period,
                COALESCE(SUM(CASE WHEN e.event_type = 'click' AND e.created_at >= DATE_SUB(NOW(), INTERVAL :days2 DAY) THEN 1 ELSE 0 END), 0) AS clicks_period,
                COALESCE(SUM(CASE WHEN e.event_type = 'dismiss' AND e.created_at >= DATE_SUB(NOW(), INTERVAL :days3 DAY) THEN 1 ELSE 0 END), 0) AS dismisses_period,
                COALESCE(SUM(CASE WHEN e.event_type = 'impression' THEN 1 ELSE 0 END), 0) AS impressions_total,
                COALESCE(SUM(CASE WHEN e.event_type = 'click' THEN 1 ELSE 0 END), 0) AS clicks_total
            FROM ad_campaigns c
            LEFT JOIN ad_events e ON e.campaign_id = c.id
            WHERE c.placement IN ('left_sidebar', 'right_sidebar', 'header_marquee', 'bottom_banner')
            GROUP BY c.id
            ORDER BY FIELD(c.placement, 'left_sidebar', 'right_sidebar', 'header_marquee', 'bottom_banner'), c.id ASC
        ";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':days1' => $days,
            ':days2' => $days,
            ':days3' => $days,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return array_map(static function (array $row): array {
            $imp = (int) $row['impressions_period'];
            $clk = (int) $row['clicks_period'];
            $impTotal = (int) $row['impressions_total'];
            $clkTotal = (int) $row['clicks_total'];
            $row['id'] = (int) $row['id'];
            $row['weight'] = (int) $row['weight'];
            $row['is_active'] = (int) $row['is_active'];
            $row['impressions_period'] = $imp;
            $row['clicks_period'] = $clk;
            $row['dismisses_period'] = (int) $row['dismisses_period'];
            $row['impressions_total'] = $impTotal;
            $row['clicks_total'] = $clkTotal;
            $row['ctr_period'] = $imp > 0 ? round(($clk / $imp) * 100, 2) : 0.0;
            $row['ctr_total'] = $impTotal > 0 ? round(($clkTotal / $impTotal) * 100, 2) : 0.0;
            return $row;
        }, $rows);
    }

    public function createCampaign(array $data): array
    {
        $normalized = $this->validateCampaignInput($data, true);

        $stmt = $this->db->prepare("
            INSERT INTO ad_campaigns (
                name, placement, render_type, title, description, cta_text,
                image_url, destination_url, badge_text, weight, device,
                starts_at, ends_at, is_active
            ) VALUES (
                :name, :placement, :render_type, :title, :description, :cta_text,
                :image_url, :destination_url, :badge_text, :weight, :device,
                :starts_at, :ends_at, :is_active
            )
        ");
        $stmt->execute($normalized);
        $id = (int) $this->db->lastInsertId();

        return $this->findCampaign($id) ?? [];
    }

    public function updateCampaign(int $id, array $data): array
    {
        $existing = $this->findCampaign($id);
        if (!$existing) {
            throw ApiException::notFound('Không tìm thấy quảng cáo');
        }

        $merged = array_merge($existing, $data);
        $normalized = $this->validateCampaignInput($merged, false);
        $normalized['id'] = $id;

        $stmt = $this->db->prepare("
            UPDATE ad_campaigns SET
                name = :name,
                placement = :placement,
                render_type = :render_type,
                title = :title,
                description = :description,
                cta_text = :cta_text,
                image_url = :image_url,
                destination_url = :destination_url,
                badge_text = :badge_text,
                weight = :weight,
                device = :device,
                starts_at = :starts_at,
                ends_at = :ends_at,
                is_active = :is_active
            WHERE id = :id
        ");
        $stmt->execute($normalized);

        return $this->findCampaign($id) ?? [];
    }

    public function deleteCampaign(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM ad_events WHERE campaign_id = ?");
        $stmt->execute([$id]);

        $stmt = $this->db->prepare("DELETE FROM ad_campaigns WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function findCampaign(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM ad_campaigns WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Handle banner image or animated GIF upload safely.
     */
    public function handleImageUpload(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw ApiException::badRequest('Tải ảnh lên thất bại (Upload error)');
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 5 * 1024 * 1024) {
            throw ApiException::badRequest('Dung lượng ảnh/GIF tối đa 5MB');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            throw ApiException::badRequest('File upload không hợp lệ');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpPath);
        $allowedMimes = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];
        if (!isset($allowedMimes[$mime])) {
            throw ApiException::badRequest('Chỉ hỗ trợ ảnh PNG, JPG, WEBP hoặc GIF');
        }

        $ext = $allowedMimes[$mime];
        $uploadDir = dirname(__DIR__, 3) . '/assets/ads';
        if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
            throw ApiException::internal('Không thể tạo thư mục lưu ảnh quảng cáo');
        }

        $filename = 'ad_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $targetPath = $uploadDir . '/' . $filename;
        if (!@move_uploaded_file($tmpPath, $targetPath)) {
            throw ApiException::internal('Không thể lưu file ảnh quảng cáo');
        }

        $baseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');
        return $baseUrl . '/assets/ads/' . $filename;
    }

    private function validateCampaignInput(array $data, bool $isCreate): array
    {
        $placement = trim((string) ($data['placement'] ?? 'left_sidebar'));
        if (!in_array($placement, self::VALID_PLACEMENTS, true)) {
            throw ApiException::badRequest('Vị trí quảng cáo không hợp lệ');
        }

        $isMarquee = ($placement === 'header_marquee');
        $renderType = $isMarquee ? 'marquee' : 'image_only';

        $title = trim((string) ($data['title'] ?? ''));
        $imageUrl = trim((string) ($data['image_url'] ?? ''));
        $rawDest = trim((string) ($data['destination_url'] ?? ''));
        $destinationUrl = $rawDest !== '' ? $this->sanitizeDestinationUrl($rawDest) : '';

        if ($rawDest !== '' && $destinationUrl === '') {
            throw ApiException::badRequest('Link đích phải bắt đầu bằng http:// hoặc https://');
        }

        if ($isMarquee) {
            $imageUrl = '';
            $hasContent = ($title !== '');
        } else {
            $hasContent = ($imageUrl !== '');
        }

        $device = ($isMarquee || $placement === 'bottom_banner') ? 'all' : 'desktop';
        $name = $title !== '' ? mb_substr($title, 0, 120) : $placement;
        $isActive = $hasContent
            ? (array_key_exists('is_active', $data) ? (!empty($data['is_active']) ? 1 : 0) : 1)
            : 0;

        return [
            'name' => $name,
            'placement' => $placement,
            'render_type' => $renderType,
            'title' => mb_substr($title, 0, 160),
            'description' => '',
            'cta_text' => '',
            'image_url' => mb_substr($imageUrl, 0, 500),
            'destination_url' => mb_substr($destinationUrl, 0, 1000),
            'badge_text' => 'Tài trợ',
            'weight' => 10,
            'device' => $device,
            'starts_at' => null,
            'ends_at' => null,
            'is_active' => $isActive,
        ];
    }

    private function sanitizeDestinationUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        return $url;
    }

    private function normalizeDatetime(mixed $value): ?string
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }

    private function formatPublicCampaign(array $row): array
    {
        $baseUrl = rtrim((string) (defined('BASE_URL') ? BASE_URL : ''), '/');
        $id = (int) $row['id'];
        $placement = (string) $row['placement'];
        $hasLink = trim((string) ($row['destination_url'] ?? '')) !== '';

        return [
            'id' => $id,
            'placement' => $placement,
            'render_type' => (string) $row['render_type'],
            'title' => (string) $row['title'],
            'image_url' => (string) $row['image_url'],
            'badge_text' => (string) $row['badge_text'],
            'weight' => (int) $row['weight'],
            'has_link' => $hasLink,
            'go_url' => $hasLink ? ($baseUrl . '/go/ad/' . $id . '?p=' . rawurlencode($placement)) : '',
        ];
    }
}

