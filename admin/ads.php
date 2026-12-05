<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/Auth.php';
Auth::requireLogin();

require_once __DIR__ . '/../includes/AdminLayout.php';
require_once __DIR__ . '/../includes/Core/App.php';

use KaiMail\Core\App;
use KaiMail\Core\Logging\Logger;
use KaiMail\Core\Services\AdService;

$campaigns = [];
$summary = [
    'total' => 0,
    'active' => 0,
    'impressions' => 0,
    'clicks' => 0,
    'ctr' => 0.0,
];

try {
    /** @var AdService $adService */
    $adService = App::getService(AdService::class);
    $campaigns = $adService->listAllWithStats();
    $summary['total'] = count($campaigns);
    foreach ($campaigns as $c) {
        if ((int) ($c['is_active'] ?? 0) === 1) {
            $summary['active']++;
        }
        $summary['impressions'] += (int) ($c['impressions_total'] ?? 0);
        $summary['clicks'] += (int) ($c['clicks_total'] ?? 0);
    }
    $summary['ctr'] = $summary['impressions'] > 0
        ? round(($summary['clicks'] / $summary['impressions']) * 100, 2)
        : 0.0;
} catch (Throwable $e) {
    Logger::exception($e, 'Admin ads: load failed', [], Logger::LEVEL_WARNING);
}

$placementMeta = [
    'left_sidebar' => [
        'title' => 'Ảnh / GIF Trái',
        'scope' => 'Desktop',
        'hint' => 'Sidebar trái • 370×1040 px',
        'thumb_class' => 'is-vertical',
        'size_hint' => 'Chỉ hiện Desktop — Khuyên dùng ảnh/GIF dọc 370×1040 px (hoặc 320×900 px)',
    ],
    'right_sidebar' => [
        'title' => 'Ảnh / GIF Phải',
        'scope' => 'Desktop',
        'hint' => 'Sidebar phải • 370×1040 px',
        'thumb_class' => 'is-vertical',
        'size_hint' => 'Chỉ hiện Desktop — Khuyên dùng ảnh/GIF dọc 370×1040 px (hoặc 320×900 px)',
    ],
    'header_marquee' => [
        'title' => 'Chữ chạy dưới Header',
        'scope' => 'Desktop & Mobile',
        'hint' => 'Thanh thông báo chạy ngang',
        'thumb_class' => '',
        'size_hint' => 'Chạy ngang dưới Header trên cả Desktop & Mobile',
    ],
    'bottom_banner' => [
        'title' => 'Banner Ngang dưới Hộp thư',
        'scope' => 'Desktop & Mobile',
        'hint' => 'Banner ngang • 1640×320 px',
        'thumb_class' => 'is-wide',
        'size_hint' => 'Hiện cả Desktop & Mobile — Khuyên dùng banner ngang 1640×320 px (tỷ lệ 5:1)',
    ],
];

AdminLayout::begin('Quản lý quảng cáo', 'ads', 'admin');
?>
<header class="page-header">
    <div class="page-header-title">
        <h1>Quản lý Quảng cáo &amp; Tài trợ</h1>
        <p>Cố định 3 vị trí (Ảnh/GIF Trái, Ảnh/GIF Phải, Chữ chạy dưới Header) dùng chung cho Mail, 2FA và QR. Mặc định để trống.</p>
    </div>
</header>

<section class="stats-grid-4">
    <article class="stat-card stat-total">
        <div class="stat-icon ad-stat-icon-slate">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="14" rx="2"></rect>
                <path d="M7 14l3-3 3 3 4-5 2 2"></path>
                <line x1="8" y1="21" x2="16" y2="21"></line>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= number_format($summary['total']) ?></span>
            <span class="stat-label">Tổng chiến dịch</span>
        </div>
    </article>

    <article class="stat-card stat-admin">
        <div class="stat-icon ad-stat-icon-emerald">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= number_format($summary['active']) ?></span>
            <span class="stat-label">Đang bật</span>
        </div>
    </article>

    <article class="stat-card stat-api">
        <div class="stat-icon">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                <circle cx="12" cy="12" r="3"></circle>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= number_format($summary['impressions']) ?></span>
            <span class="stat-label">Tổng lượt hiển thị</span>
        </div>
    </article>

    <article class="stat-card stat-messages">
        <div class="stat-icon">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M15 3h6v6"></path>
                <path d="M10 14L21 3"></path>
                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
            </svg>
        </div>
        <div class="stat-info">
            <span class="stat-value"><?= number_format($summary['clicks']) ?> <span class="ad-stat-ctr">(<?= $summary['ctr'] ?>%)</span></span>
            <span class="stat-label">Tổng lượt bấm / CTR</span>
        </div>
    </article>
</section>

<section class="table-container">
    <table class="data-table ads-table">
        <thead>
            <tr>
                <th class="ads-col-preview">Xem trước</th>
                <th class="ads-col-type">Loại</th>
                <th class="ads-col-link">Link đích</th>
                <th class="ads-col-num">Click</th>
                <th class="ads-col-ctr">CTR</th>
                <th class="ads-col-status">Trạng thái</th>
                <th class="ads-col-actions">Thao tác</th>
            </tr>
        </thead>
        <tbody id="adsTableBody">
            <?php if (empty($campaigns)): ?>
                <tr>
                    <td colspan="7" class="ads-table-empty">
                        <div class="ads-empty-inner">
                            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="var(--slate-400)" stroke-width="1.5">
                                <rect x="3" y="4" width="18" height="14" rx="2"></rect>
                                <path d="M7 14l3-3 3 3 4-5 2 2"></path>
                                <line x1="8" y1="21" x2="16" y2="21"></line>
                            </svg>
                            <p>Chưa có vị trí quảng cáo nào trong hệ thống</p>
                        </div>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($campaigns as $ad): ?>
                    <?php
                        $adId = (int) $ad['id'];
                        $placement = (string) ($ad['placement'] ?? '');
                        $meta = $placementMeta[$placement] ?? [
                            'title' => $placement,
                            'scope' => '',
                            'hint' => '',
                            'thumb_class' => '',
                            'size_hint' => '',
                        ];
                        $isActive = (int) ($ad['is_active'] ?? 0) === 1;
                        $titleText = trim((string) ($ad['title'] ?? ''));
                        $imageUrl = trim((string) ($ad['image_url'] ?? ''));
                        $destUrl = trim((string) ($ad['destination_url'] ?? ''));
                    ?>
                    <tr data-ad-id="<?= $adId ?>">
                        <td class="ads-col-preview">
                            <?php if ($placement === 'header_marquee'): ?>
                                <?php if ($titleText !== ''): ?>
                                    <div class="ad-marquee-preview" title="<?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?>">
                                        <span class="ad-marquee-preview-text"><?= htmlspecialchars($titleText, ENT_QUOTES, 'UTF-8') ?></span>
                                    </div>
                                <?php else: ?>
                                    <span class="ad-empty-badge">Trống</span>
                                <?php endif; ?>
                            <?php elseif ($imageUrl !== ''): ?>
                                <a
                                    href="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ad-thumb-link <?= htmlspecialchars($meta['thumb_class'], ENT_QUOTES, 'UTF-8') ?>"
                                    title="Mở ảnh gốc trong tab mới"
                                >
                                    <img
                                        src="<?= htmlspecialchars($imageUrl, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="<?= htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8') ?>"
                                        class="ad-banner-thumb"
                                        loading="lazy"
                                    >
                                </a>
                            <?php else: ?>
                                <span class="ad-empty-badge">Trống</span>
                            <?php endif; ?>
                        </td>
                        <td class="ads-col-type">
                            <div class="ad-slot-title"><?= htmlspecialchars($meta['title'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php if ($meta['hint'] !== ''): ?>
                                <div class="ad-meta-sub"><?= htmlspecialchars($meta['hint'], ENT_QUOTES, 'UTF-8') ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="ads-col-link">
                            <?php if ($destUrl !== ''): ?>
                                <a
                                    href="<?= htmlspecialchars($destUrl, ENT_QUOTES, 'UTF-8') ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ad-link-preview"
                                    title="<?= htmlspecialchars($destUrl, ENT_QUOTES, 'UTF-8') ?>"
                                >
                                    <?= htmlspecialchars($destUrl, ENT_QUOTES, 'UTF-8') ?>
                                </a>
                            <?php else: ?>
                                <span class="ad-empty-text">Chưa gắn link</span>
                            <?php endif; ?>
                        </td>
                        <td class="ads-col-num"><strong><?= number_format((int) ($ad['clicks_total'] ?? 0)) ?></strong></td>
                        <td class="ads-col-ctr"><span class="ad-ctr-badge"><?= (float) ($ad['ctr_total'] ?? 0) ?>%</span></td>
                        <td class="ads-col-status">
                            <div class="ad-cell-center">
                                <label class="ios-switch" title="<?= $isActive ? 'Bấm để tắt quảng cáo' : 'Bấm để bật quảng cáo' ?>">
                                    <input type="checkbox" class="ad-toggle-switch" data-id="<?= $adId ?>" <?= $isActive ? 'checked' : '' ?>>
                                    <span class="ios-switch-slider"></span>
                                </label>
                            </div>
                        </td>
                        <td class="ads-col-actions">
                            <div class="row-actions-group ad-cell-center">
                                <button type="button" class="btn-icon btn-edit-ad" data-ad='<?= htmlspecialchars(json_encode($ad, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>' title="Chỉnh sửa vị trí này">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                    </svg>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</section>

<!-- Edit Ad Slot Modal -->
<div id="adModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="adModalTitle">
    <div class="modal-backdrop"></div>
    <div class="modal-content modal-md">
        <div class="modal-header">
            <h2 id="adModalTitle">Chỉnh sửa vị trí quảng cáo</h2>
            <button type="button" class="btn-close" data-modal-close="adModal" aria-label="Đóng">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>
        <div class="modal-body">
            <form id="adForm">
                <input type="hidden" id="adId" value="">

                <div class="form-group">
                    <label for="adPlacement">Vị trí cố định</label>
                    <select id="adPlacement" class="form-control" disabled>
                        <?php foreach ($placementMeta as $key => $meta): ?>
                            <option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>">
                                <?= htmlspecialchars($meta['title'] . ' (' . $meta['scope'] . ')', ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div id="adSizeHint" class="ad-size-hint"></div>
                </div>

                <div class="form-group" id="adImageSection">
                    <label for="adImageUrl">Ảnh / GIF Banner (PNG, JPG, WEBP, GIF)</label>
                    <div class="ad-upload-row">
                        <input type="text" id="adImageUrl" class="form-control" placeholder="Dán URL ảnh/GIF hoặc bấm Tải ảnh lên...">
                        <label class="btn secondary ad-upload-btn">
                            Tải ảnh / GIF
                            <input type="file" id="adImageFile" accept="image/png,image/jpeg,image/webp,image/gif" class="ad-file-input">
                        </label>
                    </div>
                    <div id="adImagePreviewWrap" class="ad-preview-wrap hidden">
                        <img id="adImagePreview" src="" alt="Preview">
                    </div>
                </div>

                <div class="form-group hidden" id="adMarqueeSection">
                    <label for="adMarqueeText">Nội dung chữ chạy</label>
                    <input type="text" id="adMarqueeText" class="form-control" placeholder="Ví dụ: KaiShop - Săn Deal Hot mỗi ngày, API Temp Mail siêu tốc!">
                </div>

                <div class="form-group">
                    <label for="adDestinationUrl" id="adDestLabel">Link đích khi click (Redirect URL)</label>
                    <input type="url" id="adDestinationUrl" class="form-control" placeholder="https://kaishop.id.vn">
                </div>

                <div class="form-actions">
                    <button type="button" class="btn secondary ad-clear-btn" id="clearAdBtn">Làm trống</button>
                    <button type="button" class="btn secondary" data-modal-close="adModal">Hủy</button>
                    <button type="submit" class="btn primary" id="saveAdBtn">Lưu thay đổi</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", () => {
    const bootAdsPage = () => {
        const core = window.adminCore;
        const baseUrl = document.documentElement.getAttribute("data-base-url") || "";
        const apiPath = "/api/admin/ads.php";
        const uploadUrl = `${baseUrl}${apiPath}?action=upload`;

        const sizeHints = <?= json_encode(
            array_map(static fn(array $m): string => $m['size_hint'], $placementMeta),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ) ?>;

        const modalTitle = document.getElementById("adModalTitle");
        const placementSelect = document.getElementById("adPlacement");
        const sizeHintEl = document.getElementById("adSizeHint");
        const imageSection = document.getElementById("adImageSection");
        const marqueeSection = document.getElementById("adMarqueeSection");
        const marqueeInput = document.getElementById("adMarqueeText");
        const imageUrlInput = document.getElementById("adImageUrl");
        const imageFileInput = document.getElementById("adImageFile");
        const destInput = document.getElementById("adDestinationUrl");
        const destLabel = document.getElementById("adDestLabel");
        const previewWrap = document.getElementById("adImagePreviewWrap");
        const previewImg = document.getElementById("adImagePreview");
        const form = document.getElementById("adForm");

        const showError = (msg) => {
            if (core && typeof core.showToast === "function") {
                core.showToast(msg, "error");
            } else {
                alert(msg);
            }
        };

        const syncPlacementFields = () => {
            const isMarquee = placementSelect.value === "header_marquee";
            if (sizeHintEl) {
                sizeHintEl.textContent = sizeHints[placementSelect.value] || "";
            }
            imageSection?.classList.toggle("hidden", isMarquee);
            marqueeSection?.classList.toggle("hidden", !isMarquee);
            if (destInput) destInput.required = false;
            if (destLabel) {
                destLabel.textContent = isMarquee
                    ? "Link đích khi click vào chữ chạy (tùy chọn)"
                    : "Link đích khi click (Redirect URL)";
            }
        };

        const updatePreview = (url) => {
            if (!previewImg || !previewWrap) return;
            const clean = String(url || "").trim();
            if (clean !== "") {
                previewImg.src = clean;
                previewWrap.classList.remove("hidden");
            } else {
                previewImg.src = "";
                previewWrap.classList.add("hidden");
            }
        };

        const openModal = (ad = null) => {
            document.getElementById("adId").value = ad ? String(ad.id) : "";
            placementSelect.value = ad ? ad.placement : "left_sidebar";
            marqueeInput.value = ad ? (ad.title || "") : "";
            imageUrlInput.value = ad ? (ad.image_url || "") : "";
            destInput.value = ad ? (ad.destination_url || "") : "";
            modalTitle.textContent = ad ? "Chỉnh sửa vị trí quảng cáo" : "Cấu hình quảng cáo";

            syncPlacementFields();
            updatePreview(ad ? ad.image_url : "");

            if (core && typeof core.openModal === "function") {
                core.openModal("adModal");
            } else {
                document.getElementById("adModal")?.classList.remove("hidden");
            }
        };

        document.getElementById("clearAdBtn")?.addEventListener("click", () => {
            marqueeInput.value = "";
            imageUrlInput.value = "";
            destInput.value = "";
            updatePreview("");
        });
        placementSelect?.addEventListener("change", syncPlacementFields);
        imageUrlInput?.addEventListener("input", () => updatePreview(imageUrlInput.value));

        imageFileInput?.addEventListener("change", async (e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            const fd = new FormData();
            fd.append("image", file);
            try {
                const res = await fetch(uploadUrl, { method: "POST", body: fd, credentials: "same-origin" });
                const data = await res.json();
                if (!res.ok || !data?.success) {
                    throw new Error(data?.message || data?.error || "Upload ảnh thất bại");
                }
                imageUrlInput.value = data.image_url;
                updatePreview(data.image_url);
            } catch (err) {
                showError(err?.message || "Upload ảnh thất bại");
            }
        });

        form?.addEventListener("submit", async (e) => {
            e.preventDefault();
            const id = document.getElementById("adId").value;
            const placement = placementSelect.value;
            const isMarquee = placement === "header_marquee";
            const payload = {
                id: id ? Number(id) : undefined,
                placement,
                title: isMarquee ? marqueeInput.value.trim() : "",
                image_url: isMarquee ? "" : imageUrlInput.value.trim(),
                destination_url: destInput.value.trim(),
                is_active: 1,
            };

            try {
                if (id) {
                    payload._method = "PUT";
                }
                const { ok, data } = await core.postJson(apiPath, payload);
                if (!ok || !data?.success) {
                    throw new Error(data?.message || data?.error || "Lưu quảng cáo thất bại");
                }
                window.location.reload();
            } catch (err) {
                showError(err?.message || "Lưu quảng cáo thất bại");
            }
        });

        document.querySelectorAll(".btn-edit-ad").forEach((btn) => {
            btn.addEventListener("click", () => {
                const ad = JSON.parse(btn.getAttribute("data-ad") || "{}");
                openModal(ad);
            });
        });

        document.querySelectorAll(".ad-toggle-switch").forEach((toggle) => {
            toggle.addEventListener("change", async () => {
                const id = Number(toggle.dataset.id || "0");
                const nextActive = toggle.checked ? 1 : 0;
                toggle.disabled = true;
                try {
                    const { ok, data } = await core.postJson(apiPath, {
                        _method: "PUT",
                        id,
                        is_active: nextActive,
                    });
                    if (!ok || !data?.success) {
                        toggle.checked = !toggle.checked;
                        showError(data?.message || data?.error || "Không thể cập nhật trạng thái");
                        return;
                    }
                    window.location.reload();
                } catch (err) {
                    toggle.checked = !toggle.checked;
                    showError("Lỗi kết nối máy chủ");
                } finally {
                    toggle.disabled = false;
                }
            });
        });
    };

    if (window.adminCore) {
        bootAdsPage();
    } else {
        window.addEventListener("admin-core-ready", bootAdsPage, { once: true });
    }
});
</script>
<?php AdminLayout::end(); ?>
