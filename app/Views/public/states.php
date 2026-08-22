<?php
/** @var list<array<string,mixed>> $states */

use MandiUpdate\Helpers\Url;
?>
<h1>राज्य के अनुसार मंडी भाव</h1>

<?php if ($states === []): ?>
  <p class="empty">अभी किसी राज्य का डेटा उपलब्ध नहीं है।</p>
<?php else: ?>
  <ul class="link-grid">
    <?php foreach ($states as $state): ?>
      <li>
        <a href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
        <span class="sub"><?= e((string) $state['market_count']) ?> मंडी</span>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
