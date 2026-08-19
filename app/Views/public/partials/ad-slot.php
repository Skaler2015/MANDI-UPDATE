<?php
/**
 * AdSense placeholder (brief §33).
 *
 * Renders nothing at all unless ADSENSE_CLIENT_ID is configured, so a
 * development or freshly deployed site carries no ad markup and no layout
 * shift. Slot ids are supplied per placement once an AdSense account exists.
 *
 * @var string $slot   placement name: header | in-content | sidebar | footer
 * @var string|null $client
 */
if (empty($client)) {
    return;
}
?>
<div class="ad-slot ad-<?= e($slot) ?>" aria-label="विज्ञापन">
  <ins class="adsbygoogle"
       style="display:block"
       data-ad-client="<?= e((string) $client) ?>"
       data-ad-format="auto"
       data-full-width-responsive="true"></ins>
  <script <?= \MandiUpdate\Core\Security::nonceAttribute() ?>>(adsbygoogle = window.adsbygoogle || []).push({});</script>
</div>
