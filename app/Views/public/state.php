<?php
/**
 * @var array<string,mixed> $state
 * @var string|null $latestDate
 * @var string $freshness
 * @var list<array<string,mixed>> $prices
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var list<array<string,mixed>> $districts
 * @var list<array<string,mixed>> $markets
 * @var list<array<string,mixed>> $commodities
 * @var string|null $adsense
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$stateSlug = (string) $state['slug'];
?>
<h1><?= e((string) $state['name']) ?> मंडी भाव आज</h1>
<p class="updated"><?= e($freshness) ?><?= empty($sourceName) ? '' : ' · अंग्रेज़ी में: ' . e((string) $sourceName) ?>
  <?php if ($districts !== []): ?> · <?= e((string) count($districts)) ?> जिले<?php endif; ?>
  <?php if ($total > 0): ?> · <?= e(Format::indianNumber($total)) ?> भाव<?php endif; ?>
</p>

<?php if ($markets !== []): ?>
<section>
  <h2>प्रमुख मंडियां</h2>
  <div class="chip-row">
    <?php foreach ($markets as $market): ?>
      <a class="chip" href="<?= e(Url::market($stateSlug, (string) $market['district_slug'], (string) $market['slug'])) ?>">
        <?= e((string) $market['name']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'header', 'client' => $adsense]) ?>

<section>
  <h2>आज के भाव</h2>
  <?= $view->render('public.partials.price-table', ['prices' => $prices, 'showMarket' => true, 'showCommodity' => true]) ?>
  <?= $view->render('public.partials.pagination', [
      'page' => $page, 'perPage' => $perPage, 'total' => $total,
      'baseUrl' => Url::state($stateSlug), 'params' => [],
  ]) ?>
</section>

<?php if ($commodities !== []): ?>
<section>
  <h2><?= e((string) $state['name']) ?> की प्रमुख फसलें</h2>
  <div class="chip-row">
    <?php foreach ($commodities as $commodity): ?>
      <a class="chip" href="<?= e(Url::commodity((string) $commodity['slug'])) ?>"><?= e((string) $commodity['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($districts !== []): ?>
<section>
  <h2>जिले</h2>
  <ul class="link-grid">
    <?php foreach ($districts as $district): ?>
      <li>
        <a href="<?= e(Url::district($stateSlug, (string) $district['slug'])) ?>"><?= e((string) $district['name']) ?></a>
        <span class="sub"><?= e((string) $district['market_count']) ?> मंडी</span>
      </li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
