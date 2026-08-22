<?php
/**
 * Mandi page (brief §11).
 *
 * @var array<string,mixed> $state
 * @var array<string,mixed> $district
 * @var array<string,mixed> $market
 * @var string|null $latestDate
 * @var string $freshness
 * @var list<array<string,mixed>> $prices
 * @var list<array<string,mixed>> $crops
 * @var list<array<string,mixed>> $recentDates
 * @var list<array<string,mixed>> $nearby
 * @var string|null $adsense
 * @var \MandiUpdate\Core\View $view
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$stateSlug = (string) $state['slug'];
$districtSlug = (string) $district['slug'];
$marketSlug = (string) $market['slug'];
$marketName = (string) $market['name'];
?>
<h1><?= e($marketName) ?> मंडी भाव आज</h1>
<p class="updated"><?= e($freshness) ?><?= empty($sourceName) ? '' : ' · अंग्रेज़ी में: ' . e((string) $sourceName) ?> ·
  <a href="<?= e(Url::district($stateSlug, $districtSlug)) ?>"><?= e((string) $district['name']) ?></a>,
  <a href="<?= e(Url::state($stateSlug)) ?>"><?= e((string) $state['name']) ?></a>
</p>

<?= $view->render('public.partials.ad-slot', ['slot' => 'header', 'client' => $adsense]) ?>

<section>
  <h2>आज का मंडी भाव</h2>
  <?= $view->render('public.partials.price-table', ['prices' => $prices, 'showMarket' => false, 'showCommodity' => true]) ?>
</section>

<?php if ($crops !== []): ?>
<section>
  <h2><?= e($marketName) ?> मंडी की प्रमुख फसलें</h2>
  <div class="table-scroll">
    <table class="prices">
      <thead><tr><th>फसल</th><th class="num">न्यूनतम</th><th class="num">अधिकतम</th><th class="num">मॉडल</th><th>भाव इतिहास</th></tr></thead>
      <tbody>
      <?php foreach ($crops as $crop): ?>
        <tr>
          <td><a href="<?= e(Url::marketCommodity($stateSlug, $districtSlug, $marketSlug, (string) $crop['slug'])) ?>"><?= e((string) $crop['name']) ?></a></td>
          <td class="num"><?= e(Format::rupees($crop['min_price'])) ?></td>
          <td class="num"><?= e(Format::rupees($crop['max_price'])) ?></td>
          <td class="num strong"><?= e(Format::rupees($crop['modal_price'])) ?>
            <?php if ((int) $crop['rows_count'] > 1): ?><span class="sub">औसत, <?= e((string) $crop['rows_count']) ?> किस्म</span><?php endif; ?>
          </td>
          <td><a href="<?= e(Url::marketCommodity($stateSlug, $districtSlug, $marketSlug, (string) $crop['slug'])) ?>">7 / 30 दिन →</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'in-content', 'client' => $adsense]) ?>

<?php if ($recentDates !== []): ?>
<section>
  <h2>उपलब्ध भाव तिथियाँ</h2>
  <p class="muted">इस मंडी के लिए संग्रहित हाल की तिथियाँ। किसी फसल का पूरा इतिहास देखने के लिए ऊपर फसल चुनें।</p>
  <ul class="date-list">
    <?php foreach ($recentDates as $entry): ?>
      <li><?= e(Format::hindiDate((string) $entry['price_date'])) ?>
        <span class="sub"><?= e((string) $entry['rows_count']) ?> भाव</span></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<?php if ($nearby !== []): ?>
<section>
  <h2>आसपास की मंडियां</h2>
  <div class="chip-row">
    <?php foreach ($nearby as $item): ?>
      <a class="chip" href="<?= e(Url::market((string) $item['state_slug'], (string) $item['district_slug'], (string) $item['slug'])) ?>">
        <?= e((string) $item['name']) ?><span class="sub"><?= e((string) $item['district_name']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="card">
  <h2>इस पेज के बारे में</h2>
  <p>
    इस पेज पर <?= e($marketName) ?> मंडी के वे भाव दिखाए जाते हैं जो सरकारी ओपन डेटा स्रोत से प्राप्त
    हुए हैं। भाव ₹ प्रति क्विंटल में हैं। आवक (मात्रा) वहीं दिखती है जहाँ स्रोत उसे प्रकाशित करता है —
    हर डेटासेट में यह जानकारी नहीं होती। किसी दिन मंडी बंद रहने या रिपोर्ट न होने पर उस दिन का
    डेटा उपलब्ध नहीं होता — ऐसी स्थिति में यहाँ नवीनतम उपलब्ध तिथि का भाव दिखाया जाता है।
  </p>
  <p class="disclaimer">
    भाव किस्म, ग्रेड, आवक और व्यापारिक परिस्थितियों के अनुसार बदल सकते हैं। लेन-देन से पहले मंडी से
    पुष्टि करें। <a href="/data-source/">डेटा स्रोत देखें</a>।
  </p>
</section>
