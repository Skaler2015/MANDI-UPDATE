<?php
/**
 * Price listing table (brief §7).
 *
 * @var list<array<string,mixed>> $prices
 * @var bool $showMarket
 * @var bool $showCommodity
 * @var bool $showDate
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$showMarket = $showMarket ?? true;
$showCommodity = $showCommodity ?? true;
$showDate = $showDate ?? false;

// The government feed does not publish an arrival quantity for every dataset,
// and a column of dashes helps nobody — so it appears only when at least one
// row actually has a value.
$showArrival = false;
foreach ($prices as $row) {
    if (($row['arrival'] ?? null) !== null) {
        $showArrival = true;
        break;
    }
}
?>
<?php if ($prices === []): ?>
  <p class="empty">इस चयन के लिए अभी कोई भाव उपलब्ध नहीं है।</p>
<?php else: ?>
<div class="table-scroll">
  <table class="prices">
    <thead>
      <tr>
        <?php if ($showMarket): ?><th>मंडी</th><?php endif; ?>
        <?php if ($showCommodity): ?><th>फसल</th><?php endif; ?>
        <th>किस्म</th>
        <th class="num">न्यूनतम भाव</th>
        <th class="num">अधिकतम भाव</th>
        <th class="num">मॉडल भाव</th>
        <?php if ($showArrival): ?><th class="num">आवक</th><?php endif; ?>
        <?php if ($showDate): ?><th>तिथि</th><?php endif; ?>
      </tr>
    </thead>
    <tbody>
    <?php foreach ($prices as $row): ?>
      <tr>
        <?php if ($showMarket): ?>
          <td><a href="<?= e(Url::market((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['market_slug'])) ?>"><?= e((string) $row['market_name']) ?></a>
              <span class="sub"><?= e((string) $row['district_name']) ?></span></td>
        <?php endif; ?>
        <?php if ($showCommodity): ?>
          <td><a href="<?= e(Url::marketCommodity((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['market_slug'], (string) $row['commodity_slug'])) ?>"><?= e((string) $row['commodity_name']) ?></a></td>
        <?php endif; ?>
        <td><?= e((string) ($row['variety'] ?? '—')) ?><?= empty($row['grade']) ? '' : ' <span class="sub">' . e((string) $row['grade']) . '</span>' ?></td>
        <td class="num"><?= e(Format::rupees($row['min_price'])) ?></td>
        <td class="num"><?= e(Format::rupees($row['max_price'])) ?></td>
        <td class="num strong"><?= e(Format::rupees($row['modal_price'])) ?></td>
        <?php if ($showArrival): ?>
          <td class="num"><?= $row['arrival'] === null ? '—' : e(Format::indianNumber($row['arrival'], 2)) ?></td>
        <?php endif; ?>
        <?php if ($showDate): ?><td><?= e(Format::hindiDate((string) $row['price_date'])) ?></td><?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p class="table-note">
  भाव ₹ प्रति क्विंटल में, जैसा स्रोत द्वारा प्रकाशित।
  <?php if ($showArrival): ?>आवक की इकाई स्रोत में लेबल नहीं है।<?php endif; ?>
</p>
<?php endif; ?>
