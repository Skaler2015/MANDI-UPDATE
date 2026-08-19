<?php
/**
 * @var array<string,mixed>       $log
 * @var list<array<string,mixed>> $errors
 * @var int                       $errorCount
 */
?>
<h1>इम्पोर्ट #<?= e((string) $log['id']) ?></h1>
<p><a href="/admin/?page=imports">← सभी इम्पोर्ट</a></p>

<div class="card">
  <table class="kv">
    <tr><th>स्थिति</th><td><span class="pill <?= $log['status'] === 'success' ? 'pill-ok' : ($log['status'] === 'failed' ? 'pill-bad' : 'pill-warn') ?>"><?= e(strtoupper((string) $log['status'])) ?></span></td></tr>
    <tr><th>शुरू / समाप्त</th><td><?= e((string) $log['started_at']) ?> → <?= e((string) ($log['completed_at'] ?? '—')) ?></td></tr>
    <tr><th>स्रोत</th><td><?= e((string) $log['trigger_source']) ?></td></tr>
    <tr><th>फ़िल्टर</th><td><code><?= e((string) ($log['filters'] ?? '—')) ?></code></td></tr>
    <tr><th>API रिक्वेस्ट</th><td><?= e((string) $log['api_requests']) ?></td></tr>
    <tr><th>Fetched</th><td><?= e(number_format((int) $log['records_fetched'])) ?></td></tr>
    <tr><th>Inserted</th><td><?= e(number_format((int) $log['records_inserted'])) ?></td></tr>
    <tr><th>Updated</th><td><?= e(number_format((int) $log['records_updated'])) ?></td></tr>
    <tr><th>Skipped (duplicate)</th><td><?= e(number_format((int) $log['records_skipped'])) ?></td></tr>
    <tr><th>Failed</th><td class="<?= (int) $log['records_failed'] > 0 ? 'bad' : '' ?>"><?= e(number_format((int) $log['records_failed'])) ?></td></tr>
    <tr><th>अवधि</th><td><?= e($log['duration_ms'] === null ? '—' : round(((int) $log['duration_ms']) / 1000, 1) . ' सेकंड') ?></td></tr>
  </table>

  <?php if (!empty($log['error_message'])): ?>
    <p class="alert alert-error"><?= e((string) $log['error_message']) ?></p>
  <?php endif; ?>

  <?php if ($log['status'] === 'failed'): ?>
    <form method="post" action="/admin/?page=imports">
      <?= \MandiUpdate\Core\Csrf::field() ?>
      <input type="hidden" name="action" value="run">
      <input type="hidden" name="force" value="1">
      <button type="submit" class="btn btn-primary">Retry Now</button>
    </form>
  <?php endif; ?>
</div>

<div class="card">
  <h2>अस्वीकृत रिकॉर्ड (<?= e(number_format($errorCount)) ?>)</h2>
  <?php if ($errors === []): ?>
    <p class="muted">इस रन में कोई रिकॉर्ड अस्वीकृत नहीं हुआ।</p>
  <?php else: ?>
    <p class="muted">ये रिकॉर्ड हटाए नहीं गए — कारण सहित यहाँ संग्रहित हैं।</p>
    <?php foreach ($errors as $error): ?>
      <h3 class="bad"><?= e((string) $error['reason']) ?></h3>
      <pre class="raw"><?= e((string) json_encode(
          json_decode((string) $error['raw_record'], true),
          JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
      )) ?></pre>
    <?php endforeach; ?>
    <?php if ($errorCount > count($errors)): ?>
      <p class="muted">पहले <?= e((string) count($errors)) ?> दिखाए गए।</p>
    <?php endif; ?>
  <?php endif; ?>
</div>
