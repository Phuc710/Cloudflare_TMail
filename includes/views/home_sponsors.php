<?php
$homeSponsors = [
    ['KaiShop', 'Khám phá các dịch vụ của KaiShop.', 'https://kaishop.id.vn/'],
    ['KaiHub Bot', 'Mở bot KaiHub trên Telegram.', 'https://t.me/KaiHub_bot'],
];
?>
<aside class="home-sponsors" aria-label="Liên kết tài trợ">
    <?php foreach ($homeSponsors as [$title, $description, $url]): ?>
        <a class="home-sponsor" href="<?= htmlspecialchars($url, ENT_QUOTES, 'UTF-8') ?>"
            target="_blank" rel="sponsored noopener noreferrer">
            <span class="home-sponsor-label">Tài trợ</span>
            <strong><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></strong>
            <span><?= htmlspecialchars($description, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="home-sponsor-cta">Mở trang ↗</span>
        </a>
    <?php endforeach; ?>
</aside>
