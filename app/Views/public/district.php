<?php
/**
 * @var array<string,mixed> $state
 * @var array<string,mixed> $district
 * @var string $freshness
 * @var list<array<string,mixed>> $prices
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var list<array<string,mixed>> $markets
 * @var list<array<string,mixed>> $commodities
 * @var string|null $adsense
 */

use MandiUpdate\Helpers\Url;

$stateSlug = (string) $state['slug'];
$districtSlug = (string) $district['slug'];
?>
<h1><?= e((string) $district['name']) ?> मंडी भाव आज</h1>
<p class="updated"><?= e($freshness) ?> · <?= e((string) $state['name']) ?></p>

<?php if ($markets !== []): ?>
<section>
  <h2>इस जिले की मंडियां</h2>
  <div class="chip-row">
    <?php foreach ($markets as $market): ?>
      <a class="chip" href="<?= e(Url::market($stateSlug, $districtSlug, (string) $market['slug'])) ?>"><?= e((string) $market['name']) ?></a>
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
      'baseUrl' => Url::district($stateSlug, $districtSlug), 'params' => [],
  ]) ?>
</section>

<?php if ($commodities !== []): ?>
<section>
  <h2>प्रमुख फसलें</h2>
  <div class="chip-row">
    <?php foreach ($commodities as $commodity): ?>
      <a class="chip" href="<?= e(Url::commodity((string) $commodity['slug'])) ?>"><?= e((string) $commodity['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<p class="backlink"><a href="<?= e(Url::state($stateSlug)) ?>">← <?= e((string) $state['name']) ?> के सभी मंडी भाव</a></p>
