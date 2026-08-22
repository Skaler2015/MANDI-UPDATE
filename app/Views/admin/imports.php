<?php
/**
 * @var list<array<string,mixed>> $logs
 * @var \MandiUpdate\Services\Import\ImportSummary|null $justRan
 * @var array<string,mixed> $schedule
 */

use MandiUpdate\Helpers\Format;

$statusPill = static function (string $status): string {
    return match ($status) {
        'success' => 'pill-ok',
        'partial' => 'pill-warn',
        'failed'  => 'pill-bad',
        default   => 'pill-muted',
    };
};
?>
<h1>इम्पोर्ट लॉग</h1>

<?php if ($justRan !== null): ?>
  <p class="alert <?= $justRan->ok() ? 'alert-warning' : 'alert-error' ?>">
    <?= e($justRan->line()) ?>
  </p>
<?php endif; ?>

<div class="card">
  <h2>शेड्यूल</h2>
  <table class="kv">
    <tr><th>कॉन्फ़िगर आवृत्ति</th><td>हर <?= e((string) $schedule['frequency_minutes']) ?> मिनट</td></tr>
    <tr><th>पिछली सफल इम्पोर्ट</th>
        <td><?= e($schedule['minutes_since'] === null ? 'कभी नहीं' : $schedule['minutes_since'] . ' मिनट पहले') ?></td></tr>
    <tr><th>अभी देय?</th>
        <td><span class="pill <?= $schedule['due'] ? 'pill-ok' : 'pill-muted' ?>"><?= $schedule['due'] ? 'YES' : 'NO' ?></span></td></tr>
  </table>

  <form method="post" action="/admin/?page=imports">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <input type="hidden" name="action" value="run">
    <label class="check"><input type="checkbox" name="force" value="1"> आवृत्ति गार्ड अनदेखा करें (Retry Now)</label>
    <label class="check"><input type="checkbox" name="dry_run" value="1"> Dry run — कुछ भी लिखा नहीं जाएगा</label>
    <div>
      <label for="max">अधिकतम रिकॉर्ड (खाली = सभी)</label>
      <input type="number" id="max" name="max" min="1" max="200000" placeholder="जैसे 2000" style="max-width:220px">
    </div>
    <button type="submit" class="btn btn-primary">अभी इम्पोर्ट चलाएँ</button>
  </form>
  <p class="hint">ब्राउज़र से चलाया गया इम्पोर्ट PHP की max_execution_time तक सीमित हो सकता है।
     पूरे भारत का डेटा CLI या cron से चलाना बेहतर है।</p>
</div>

<div class="card">
  <h2>पिछले रन</h2>
  <?php if ($logs === []): ?>
    <p class="muted">अभी तक कोई इम्पोर्ट नहीं चला।</p>
  <?php else: ?>
    <table class="data">
      <thead>
        <tr><th>#</th><th>शुरू</th><th>स्थिति</th><th>स्रोत</th><th>Fetched</th><th>Inserted</th>
            <th>Updated</th><th>Skipped</th><th>Failed</th><th>समय</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($logs as $log): ?>
        <tr>
          <td><?= e((string) $log['id']) ?></td>
          <td><?= e((string) $log['started_at']) ?></td>
          <td><span class="pill <?= $statusPill((string) $log['status']) ?>"><?= e(strtoupper((string) $log['status'])) ?></span></td>
          <td><?= e((string) $log['trigger_source']) ?></td>
          <td><?= e(number_format((int) $log['records_fetched'])) ?></td>
          <td><?= e(number_format((int) $log['records_inserted'])) ?></td>
          <td><?= e(number_format((int) $log['records_updated'])) ?></td>
          <td><?= e(number_format((int) $log['records_skipped'])) ?></td>
          <td class="<?= (int) $log['records_failed'] > 0 ? 'bad' : '' ?>"><?= e(number_format((int) $log['records_failed'])) ?></td>
          <td><?= e($log['duration_ms'] === null ? '—' : round(((int) $log['duration_ms']) / 1000, 1) . 's') ?></td>
          <td><a href="/admin/?page=import-detail&amp;id=<?= e((string) $log['id']) ?>">विवरण</a></td>
        </tr>
        <?php if (!empty($log['error_message'])): ?>
          <tr><td colspan="11" class="bad"><?= e(Format::e((string) $log['error_message'])) ?></td></tr>
        <?php endif; ?>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
