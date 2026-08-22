<?php
/**
 * Mandi + crop page with history (brief §12, §13, §14).
 *
 * @var array<string,mixed> $state
 * @var array<string,mixed> $district
 * @var array<string,mixed> $market
 * @var array<string,mixed> $commodity
 * @var string|null $latestDate
 * @var string $freshness
 * @var list<array<string,mixed>> $todayRows
 * @var list<array<string,mixed>> $series
 * @var string $chart
 * @var \MandiUpdate\Helpers\Trend $trend
 * @var string $range
 * @var array<string,string> $ranges
 * @var string $baseUrl
 * @var list<array<string,mixed>> $otherCrops
 * @var string|null $adsense
 * @var \MandiUpdate\Core\View $view
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$stateSlug = (string) $state['slug'];
$districtSlug = (string) $district['slug'];
$marketSlug = (string) $market['slug'];
$marketName = (string) $market['name'];
$commodityName = (string) $commodity['name'];
$today = $series[0] ?? null;
?>
<h1><?= e($marketName) ?> मंडी <?= e($commodityName) ?> भाव आज</h1>
<p class="updated"><?= e($freshness) ?><?= empty($sourceName) ? '' : ' · अंग्रेज़ी में: ' . e((string) $sourceName) ?></p>

<?php if ($today !== null): ?>
<section class="price-summary">
  <div class="price-card">
    <span class="label">मॉडल भाव</span>
    <span class="value"><?= e(Format::rupees($today['modal_price'])) ?></span>
    <?php if ((int) $today['rows_count'] > 1): ?><span class="sub">औसत, <?= e((string) $today['rows_count']) ?> प्रविष्टियाँ</span><?php endif; ?>
  </div>
  <div class="price-card">
    <span class="label">न्यूनतम</span>
    <span class="value"><?= e(Format::rupees($today['min_price'])) ?></span>
  </div>
  <div class="price-card">
    <span class="label">अधिकतम</span>
    <span class="value"><?= e(Format::rupees($today['max_price'])) ?></span>
  </div>
  <div class="price-card <?= e($trend->cssClass()) ?>">
    <span class="label">पिछले उपलब्ध दिन की तुलना में</span>
    <span class="value"><?= e($trend->label()) ?></span>
    <span class="sub">
      <?= e($trend->formatted()) ?>
      <?php if ($trend->previousDate !== null): ?>
        · <?= e(Format::hindiDate($trend->previousDate)) ?>: <?= e(Format::rupees($trend->previous)) ?>
      <?php endif; ?>
    </span>
  </div>
</section>
<?php else: ?>
  <p class="empty">इस मंडी में <?= e($commodityName) ?> का कोई भाव अभी उपलब्ध नहीं है।</p>
<?php endif; ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'header', 'client' => $adsense]) ?>

<?php if ($todayRows !== []): ?>
<section>
  <h2>किस्म के अनुसार भाव — <?= e(Format::hindiDate($latestDate)) ?></h2>
  <?= $view->render('public.partials.price-table', ['prices' => $todayRows, 'showMarket' => false, 'showCommodity' => false]) ?>
</section>
<?php endif; ?>

<section>
  <div class="section-head">
    <h2>भाव इतिहास</h2>
    <nav class="range-nav" aria-label="अवधि चुनें">
      <?php foreach ($ranges as $days => $label): ?>
        <?php if ((string) $days === $range): ?>
          <strong><?= e($label) ?></strong>
        <?php else: ?>
          <a href="<?= e($baseUrl . '?range=' . $days) ?>"><?= e($label) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
  </div>

  <?php if (count($series) < 2): ?>
    <p class="empty">
      इस अवधि के लिए तुलना करने योग्य पर्याप्त डेटा अभी नहीं है। भाव इतिहास हर आयात के साथ बढ़ता है।
    </p>
  <?php else: ?>
    <?php if ($chart !== ''): ?>
      <figure class="chart-wrap">
        <?= $chart ?>
        <figcaption>मॉडल भाव (₹ प्रति क्विंटल) — <?= e($ranges[$range] ?? '') ?>। बिंदु पर माउस/टैप करने पर तिथि और भाव दिखते हैं।</figcaption>
      </figure>
    <?php endif; ?>
    <?php
    $showArrival = false;
    foreach ($series as $row) {
        if (($row['arrival'] ?? null) !== null) { $showArrival = true; break; }
    }
    ?>
    <div class="table-scroll">
      <table class="prices">
        <thead><tr><th>तिथि</th><th class="num">मॉडल</th><th class="num">न्यूनतम</th><th class="num">अधिकतम</th>
          <?php if ($showArrival): ?><th class="num">आवक</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($series as $row): ?>
          <tr>
            <td><?= e(Format::hindiDate((string) $row['price_date'])) ?></td>
            <td class="num strong"><?= e(Format::rupees($row['modal_price'])) ?>
              <?php if ((int) $row['rows_count'] > 1): ?><span class="sub">औसत</span><?php endif; ?>
            </td>
            <td class="num"><?= e(Format::rupees($row['min_price'])) ?></td>
            <td class="num"><?= e(Format::rupees($row['max_price'])) ?></td>
            <?php if ($showArrival): ?>
              <td class="num"><?= $row['arrival'] === null ? '—' : e(Format::indianNumber($row['arrival'], 2)) ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="table-note">
      जिस दिन एक ही फसल की कई किस्में दर्ज होती हैं, उस दिन का मॉडल भाव उन प्रविष्टियों का औसत है।
      ग्राफ़ और तालिका दोनों में वही आंकड़े हैं।
    </p>
  <?php endif; ?>
</section>

<?php if ($otherCrops !== []): ?>
<section>
  <h2><?= e($marketName) ?> मंडी की अन्य फसलें</h2>
  <div class="chip-row">
    <?php foreach ($otherCrops as $crop): ?>
      <?php if ((int) $crop['id'] === (int) $commodity['id']) { continue; } ?>
      <a class="chip" href="<?= e(Url::marketCommodity($stateSlug, $districtSlug, $marketSlug, (string) $crop['slug'])) ?>"><?= e((string) $crop['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<p class="backlink">
  <a href="<?= e(Url::market($stateSlug, $districtSlug, $marketSlug)) ?>">← <?= e($marketName) ?> मंडी के सभी भाव</a> ·
  <a href="<?= e(Url::commodity((string) $commodity['slug'])) ?>">सभी मंडियों में <?= e($commodityName) ?> का भाव →</a>
</p>
