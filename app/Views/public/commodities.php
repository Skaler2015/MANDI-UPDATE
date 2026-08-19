<?php
/** @var list<array<string,mixed>> $commodities */

use MandiUpdate\Helpers\Url;
?>
<h1>फसल के अनुसार मंडी भाव</h1>

<?php if ($commodities === []): ?>
  <p class="empty">अभी किसी फसल का भाव उपलब्ध नहीं है।</p>
<?php else: ?>
  <p class="muted">पिछले 90 दिनों में जिन फसलों का भाव दर्ज हुआ है।</p>
  <ul class="link-grid">
    <?php foreach ($commodities as $commodity): ?>
      <li><a href="<?= e(Url::commodity((string) $commodity['slug'])) ?>"><?= e((string) $commodity['name']) ?></a></li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
