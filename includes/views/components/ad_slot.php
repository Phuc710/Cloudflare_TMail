<?php
declare(strict_types=1);

/**
 * Reusable Ad Slot Container.
 * Expected variables: $adPlacement (string), optional $adExtraClass (string).
 */
$placementAttr = htmlspecialchars((string) ($adPlacement ?? 'mail_empty'), ENT_QUOTES, 'UTF-8');
$extraClass = htmlspecialchars((string) ($adExtraClass ?? ''), ENT_QUOTES, 'UTF-8');
?>
<aside class="kaimail-ad-slot hidden <?= $extraClass ?>"
       data-ad-placement="<?= $placementAttr ?>"
       aria-label="Nội dung tài trợ">
</aside>

