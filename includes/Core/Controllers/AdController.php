<?php
declare(strict_types=1);

namespace KaiMail\Core\Controllers;

use KaiMail\Core\Auth\AuthContext;
use KaiMail\Core\Auth\Gate;
use KaiMail\Core\Auth\Permission;
use KaiMail\Core\Http\ApiException;
use KaiMail\Core\Http\Request;
use KaiMail\Core\Http\Response;
use KaiMail\Core\Services\AdService;

/**
 * Unified Ad Controller:
 * - Public: GET /api/ads, POST /api/ads/events
 * - Admin: GET/POST/PUT/DELETE /api/admin/ads.php (+ multipart image/GIF upload)
 */
final class AdController
{
    private AdService $service;

    public function __construct(AdService $service)
    {
        $this->service = $service;
    }

    public function handle(Request $request, AuthContext $context): Response
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $isAdmin = str_contains($uri, '/api/admin/');

        if ($isAdmin) {
            Gate::authorize($context, Permission::AD_MANAGE);
            return match ($request->getMethod()) {
                'GET' => $this->handleAdminGet($request),
                'POST' => $this->handleAdminPost($request),
                'PUT' => $this->handleAdminPut($request),
                'DELETE' => $this->handleAdminDelete($request),
                default => throw ApiException::methodNotAllowed(),
            };
        }

        // Public endpoints
        if ($request->isMethod('GET')) {
            return $this->handlePublicGet($request);
        }

        if ($request->isMethod('POST')) {
            return $this->handlePublicEvent($request);
        }

        throw ApiException::methodNotAllowed();
    }

    private function handlePublicGet(Request $request): Response
    {
        $device = trim((string) $request->input('device', 'desktop'));
        $excludeRaw = trim((string) $request->input('exclude', ''));
        $excludeIds = $excludeRaw !== ''
            ? array_values(array_filter(array_map('intval', explode(',', $excludeRaw)), static fn(int $v): bool => $v > 0))
            : [];

        $placementsParam = trim((string) $request->input('placements', ''));
        $singlePlacement = trim((string) $request->input('placement', ''));

        if ($placementsParam !== '') {
            $requested = array_values(array_unique(array_filter(array_map('trim', explode(',', $placementsParam)))));
            $adsMap = [];
            foreach ($requested as $pl) {
                $eligible = $this->service->getEligibleCampaigns($pl, $device, $excludeIds);
                $adsMap[$pl] = [
                    'selected' => $this->service->pickWeighted($eligible),
                    'variants' => $eligible,
                ];
            }

            return Response::json([
                'success' => true,
                'ads' => $adsMap,
            ])->setNoCache();
        }

        $placement = $singlePlacement !== '' ? $singlePlacement : 'mail_empty';
        $eligible = $this->service->getEligibleCampaigns($placement, $device, $excludeIds);
        $selected = $this->service->pickWeighted($eligible);

        return Response::json([
            'success' => true,
            'placement' => $placement,
            'ad' => $selected,
            'variants' => $eligible,
        ])->setNoCache();
    }

    private function handlePublicEvent(Request $request): Response
    {
        $data = $request->body();
        $campaignId = (int) ($data['campaign_id'] ?? 0);
        $eventType = trim((string) ($data['event_type'] ?? ''));
        $placement = trim((string) ($data['placement'] ?? ''));
        $sessionHash = trim((string) ($data['session_hash'] ?? ''));

        if ($campaignId <= 0 || !in_array($eventType, AdService::VALID_EVENTS, true)) {
            throw ApiException::badRequest('campaign_id hoặc event_type không hợp lệ');
        }

        $recorded = $this->service->recordEvent($campaignId, $eventType, $placement, $sessionHash);
        return Response::json([
            'success' => $recorded,
        ], $recorded ? 201 : 404);
    }

    private function handleAdminGet(Request $request): Response
    {
        $days = (int) $request->input('days', 30);
        $campaigns = $this->service->listAllWithStats($days);

        return Response::json([
            'success' => true,
            'days' => max(1, min(365, $days)),
            'count' => count($campaigns),
            'campaigns' => $campaigns,
        ])->setNoCache();
    }

    private function handleAdminPost(Request $request): Response
    {
        // Multipart image/GIF upload endpoint: POST /api/admin/ads.php?action=upload
        $action = trim((string) $request->input('action', ''));
        if ($action === 'upload' || !empty($_FILES['image'])) {
            $file = $_FILES['image'] ?? null;
            if (!is_array($file)) {
                throw ApiException::badRequest('Không tìm thấy file ảnh tải lên');
            }
            $imageUrl = $this->service->handleImageUpload($file);
            return Response::json([
                'success' => true,
                'image_url' => $imageUrl,
            ], 201);
        }

        $data = $request->body();
        $campaign = $this->service->createCampaign($data);
        return Response::json([
            'success' => true,
            'campaign' => $campaign,
        ], 201);
    }

    private function handleAdminPut(Request $request): Response
    {
        $data = $request->body();
        $id = (int) ($data['id'] ?? $request->input('id', 0));
        if ($id <= 0) {
            throw ApiException::badRequest('Thiếu ID quảng cáo');
        }

        $campaign = $this->service->updateCampaign($id, $data);
        return Response::json([
            'success' => true,
            'campaign' => $campaign,
        ]);
    }

    private function handleAdminDelete(Request $request): Response
    {
        $data = $request->body();
        $id = (int) ($data['id'] ?? $request->input('id', 0));
        if ($id <= 0) {
            throw ApiException::badRequest('Thiếu ID quảng cáo');
        }

        $deleted = $this->service->deleteCampaign($id);
        if (!$deleted) {
            throw ApiException::notFound('Không tìm thấy quảng cáo để xóa');
        }

        return Response::json([
            'success' => true,
            'deleted_id' => $id,
        ]);
    }
}

