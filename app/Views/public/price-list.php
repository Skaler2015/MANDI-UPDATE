<?php
/**
 * @var list<array<string,mixed>> $prices
 * @var string|null $latestDate
 * @var string $freshness
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var list<array<string,mixed>> $states
 * @var string|null $adsense
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

?>
<h1>मंडी भाव आज</h1>
<p class="updated"><?= e($freshness) ?><?php if ($total > 0): ?> · कुल <?= e(Format::indianNumber($total)) ?> भाव<?php endif; ?></p>

<?php if ($states !== []): ?>
<section class="quick-filters" aria-label="राज्य चुनें">
  <?php foreach ($states as $state): ?>
    <a class="chip" href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?= $view->render('public.partials.price-table', ['prices' => $prices, 'showMarket' => true, 'showCommodity' => true, 'showDate' => true]) ?>

<?= $view->render('public.partials.pagination', [
    'page' => $page, 'perPage' => $perPage, 'total' => $total,
    'baseUrl' => Url::allPrices(), 'params' => [],
]) ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'footer', 'client' => $adsense]) ?>
