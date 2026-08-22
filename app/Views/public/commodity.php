<?php
/**
 * @var array<string,mixed> $commodity
 * @var list<array<string,mixed>> $rows
 * @var string $freshness
 * @var string|null $adsense
 * @var \MandiUpdate\Core\View $view
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$name = (string) $commodity['name'];
?>
<h1><?= e($name) ?> मंडी भाव आज</h1>
<p class="updated"><?= e($freshness) ?><?= empty($sourceName) ? '' : ' · अंग्रेज़ी में: ' . e((string) $sourceName) ?> · हर मंडी की अपनी नवीनतम उपलब्ध तिथि का भाव</p>

<?= $view->render('public.partials.ad-slot', ['slot' => 'header', 'client' => $adsense]) ?>

<?php if ($rows === []): ?>
  <p class="empty"><?= e($name) ?> के लिए अभी कोई भाव उपलब्ध नहीं है।</p>
<?php else: ?>
<section>
  <h2>मंडी के अनुसार भाव</h2>
  <div class="table-scroll">
    <table class="prices">
      <thead>
        <tr><th>मंडी</th><th>जिला / राज्य</th><th>किस्म</th>
            <th class="num">न्यूनतम</th><th class="num">अधिकतम</th><th class="num">मॉडल</th><th>तिथि</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $row): ?>
        <tr>
          <td><a href="<?= e(Url::marketCommodity((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['market_slug'], (string) $row['commodity_slug'])) ?>"><?= e((string) $row['market_name']) ?></a></td>
          <td><a href="<?= e(Url::district((string) $row['state_slug'], (string) $row['district_slug'])) ?>"><?= e((string) $row['district_name']) ?></a>,
              <a href="<?= e(Url::state((string) $row['state_slug'])) ?>"><?= e((string) $row['state_name']) ?></a></td>
          <td><?= e((string) ($row['variety'] ?? '—')) ?></td>
          <td class="num"><?= e(Format::rupees($row['min_price'])) ?></td>
          <td class="num"><?= e(Format::rupees($row['max_price'])) ?></td>
          <td class="num strong"><?= e(Format::rupees($row['modal_price'])) ?></td>
          <td><?= e(Format::hindiDate((string) $row['price_date'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="table-note">
    हर पंक्ति उस मंडी की अपनी नवीनतम उपलब्ध तिथि दिखाती है, इसलिए तिथियाँ अलग-अलग हो सकती हैं।
    तुलना करते समय तिथि अवश्य देखें।
  </p>
</section>
<?php endif; ?>

<p class="backlink"><a href="/commodities/">← सभी फसलें</a></p>
