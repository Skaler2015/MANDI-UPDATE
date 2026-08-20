<?php
/**
 * Hindi name editor (brief §21).
 *
 * @var string $type
 * @var array<string,array{0:string,1:string}> $types
 * @var list<array<string,mixed>> $rows
 * @var string $search
 * @var int $page
 * @var int $perPage
 * @var int $total
 * @var int $missing
 * @var string|null $saved
 */

$pages = max(1, (int) ceil($total / $perPage));
$link = static fn (array $params): string => '/admin/?' . http_build_query(array_filter($params + [
    'page_no' => (string) $params['page_no'] ?? '',
]) + ['page' => 'names']);
?>
<h1>नाम (हिंदी)</h1>
<p class="muted">
  सरकारी फ़ीड मंडी, जिला, राज्य और फसल के नाम अंग्रेज़ी में देती है। यहाँ हिंदी नाम भरने पर
  वेबसाइट पर वही दिखेगा; जो नाम खाली रहेंगे वे अंग्रेज़ी में ही दिखते रहेंगे। खोज दोनों में काम करती है।
</p>

<?php if ($saved !== null): ?>
  <p class="alert alert-warning"><?= e($saved) ?></p>
<?php endif; ?>

<div class="card">
  <nav class="type-tabs">
    <?php foreach ($types as $key => [$table, $label]): ?>
      <?php if ($key === $type): ?>
        <strong><?= e($label) ?></strong>
      <?php else: ?>
        <a href="/admin/?page=names&amp;type=<?= e($key) ?>"><?= e($label) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <form method="get" action="/admin/" class="name-search">
    <input type="hidden" name="page" value="names">
    <input type="hidden" name="type" value="<?= e($type) ?>">
    <label for="q">नाम खोजें</label>
    <input type="text" id="q" name="q" value="<?= e($search) ?>" placeholder="Sikar / सीकर">
    <button type="submit" class="btn btn-primary">खोजें</button>
  </form>

  <p class="muted">
    कुल <?= e(number_format($total)) ?> ·
    <strong><?= e(number_format($missing)) ?></strong> के हिंदी नाम अभी बाकी हैं
  </p>
  <p class="hint">
    राज्यों और प्रमुख फसलों के नाम एक कमांड से भरे जा सकते हैं:
    <code>php bin/seed_hindi_names.php</code>
  </p>
</div>

<form method="post" action="/admin/?page=names&amp;type=<?= e($type) ?>">
  <?= \MandiUpdate\Core\Csrf::field() ?>
  <input type="hidden" name="action" value="save">
  <input type="hidden" name="q" value="<?= e($search) ?>">
  <input type="hidden" name="page_no" value="<?= e((string) $page) ?>">

  <div class="card">
    <?php if ($rows === []): ?>
      <p class="muted">इस खोज से कोई नाम नहीं मिला।</p>
    <?php else: ?>
      <table class="data name-table">
        <thead>
          <tr><th>अंग्रेज़ी नाम (स्रोत से)</th><th>संदर्भ</th><th>रिकॉर्ड</th><th>हिंदी नाम</th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= e((string) $row['name']) ?><br><span class="sub"><code><?= e((string) $row['slug']) ?></code></span></td>
            <td class="muted"><?= e((string) ($row['context'] ?? '')) ?></td>
            <td class="muted"><?= e(number_format((int) $row['record_count'])) ?></td>
            <td>
              <input type="text" name="name_hi[<?= e((string) $row['id']) ?>]"
                     value="<?= e((string) ($row['name_hi'] ?? '')) ?>"
                     placeholder="हिंदी में नाम" maxlength="150">
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>

      <button type="submit" class="btn btn-primary">इस पेज के नाम सहेजें</button>
    <?php endif; ?>
  </div>
</form>

<?php if ($pages > 1): ?>
<nav class="pagination">
  <?php if ($page > 1): ?>
    <a href="/admin/?page=names&amp;type=<?= e($type) ?>&amp;q=<?= e(urlencode($search)) ?>&amp;page_no=<?= e((string) ($page - 1)) ?>">← पिछला</a>
  <?php endif; ?>
  <span class="page-info">पेज <?= e((string) $page) ?> / <?= e((string) $pages) ?></span>
  <?php if ($page < $pages): ?>
    <a href="/admin/?page=names&amp;type=<?= e($type) ?>&amp;q=<?= e(urlencode($search)) ?>&amp;page_no=<?= e((string) ($page + 1)) ?>">अगला →</a>
  <?php endif; ?>
</nav>
<?php endif; ?>
