<?php
/**
 * @var int    $page
 * @var int    $perPage
 * @var int    $total
 * @var string $baseUrl
 * @var array<string,string> $params
 */
$totalPages = max(1, (int) ceil($total / max(1, $perPage)));
if ($totalPages <= 1) {
    return;
}

$link = static function (int $target) use ($baseUrl, $params, $perPage): string {
    $query = array_filter($params + ['page' => $target > 1 ? (string) $target : '', 'per' => (string) $perPage]);
    return $baseUrl . ($query === [] ? '' : '?' . http_build_query($query));
};
?>
<nav class="pagination" aria-label="पेज">
  <?php if ($page > 1): ?>
    <a rel="prev" href="<?= e($link($page - 1)) ?>">← पिछला</a>
  <?php endif; ?>

  <span class="page-info">पेज <?= e((string) $page) ?> / <?= e((string) $totalPages) ?></span>

  <?php if ($page < $totalPages): ?>
    <a rel="next" href="<?= e($link($page + 1)) ?>">अगला →</a>
  <?php endif; ?>

  <span class="per-page">
    प्रति पेज:
    <?php foreach ([20, 50, 100] as $option): ?>
      <?php if ($option === $perPage): ?>
        <strong><?= e((string) $option) ?></strong>
      <?php else: ?>
        <a href="<?= e($baseUrl . '?' . http_build_query(array_filter($params + ['per' => (string) $option]))) ?>"><?= e((string) $option) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </span>
</nav>
