<?php
/**
 * @var list<array<string,mixed>> $prices
 * @var string|null $latestDate
 * @var string $freshness
 * @var int $total
 * @var int $page
 * @var int $perPage
 * @var list<array<string,mixed>> $states
 * @var list<array<string,mixed>> $commodities
 * @var array<string,mixed> $filters
 * @var string|null $adsense
 * @var \MandiUpdate\Core\View $view
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

$heading = 'मंडी भाव आज';
if ($filters['state_name'] !== '') {
    $heading = (string) $filters['state_name'] . ' मंडी भाव आज';
}
if ($filters['commodity_name'] !== '') {
    $heading = (string) $filters['commodity_name'] . ' ' . $heading;
}
?>
<h1><?= e($heading) ?></h1>
<p class="updated"><?= e($freshness) ?><?php if ($total > 0): ?> · कुल <?= e(Format::indianNumber($total)) ?> भाव<?php endif; ?></p>

<section class="filters">
  <form method="get" action="<?= e(Url::allPrices()) ?>">
    <div>
      <label for="filter-state">राज्य</label>
      <select id="filter-state" name="state">
        <option value="">सभी राज्य</option>
        <?php foreach ($states as $state): ?>
          <option value="<?= e((string) $state['slug']) ?>" <?= $filters['state'] === $state['slug'] ? 'selected' : '' ?>>
            <?= e((string) $state['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="filter-commodity">फसल</label>
      <select id="filter-commodity" name="commodity">
        <option value="">सभी फसलें</option>
        <?php foreach ($commodities as $commodity): ?>
          <option value="<?= e((string) $commodity['slug']) ?>" <?= $filters['commodity'] === $commodity['slug'] ? 'selected' : '' ?>>
            <?= e((string) $commodity['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="filter-actions">
      <button type="submit">फ़िल्टर लगाएँ</button>
      <?php if ($filters['active']): ?>
        <a class="reset" href="<?= e(Url::allPrices()) ?>">हटाएँ</a>
      <?php endif; ?>
    </div>
  </form>

  <?php if ($filters['active'] && $total === 0): ?>
    <p class="active-note">इस चयन के लिए कोई भाव नहीं मिला। कोई दूसरा राज्य या फसल आज़माएँ।</p>
  <?php endif; ?>
</section>

<?= $view->render('public.partials.price-table', ['prices' => $prices, 'showMarket' => true, 'showCommodity' => true, 'showDate' => true]) ?>

<?= $view->render('public.partials.pagination', [
    'page' => $page, 'perPage' => $perPage, 'total' => $total,
    'baseUrl' => Url::allPrices(), 'params' => (array) $filters['params'],
]) ?>

<?php if (!$filters['active'] && $states !== []): ?>
<section class="quick-filters" aria-label="राज्य चुनें">
  <?php foreach (array_slice($states, 0, 12) as $state): ?>
    <a class="chip" href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'footer', 'client' => $adsense]) ?>
