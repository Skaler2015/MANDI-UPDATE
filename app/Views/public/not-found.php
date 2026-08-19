<?php
/**
 * @var list<array<string,mixed>> $states
 * @var string $allPricesUrl
 */

use MandiUpdate\Helpers\Url;
?>
<h1>यह पेज नहीं मिला</h1>
<p class="muted">हो सकता है पता बदल गया हो, या इस मंडी/फसल का डेटा अभी उपलब्ध न हो।</p>

<p><a href="<?= e($allPricesUrl) ?>">सभी मंडी भाव देखें</a> · <a href="/">होम पेज</a></p>

<?php if (!empty($states)): ?>
<div class="chip-row">
  <?php foreach ($states as $state): ?>
    <a class="chip" href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
