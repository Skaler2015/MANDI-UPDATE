<?php
/**
 * @var array{namespaces:int,entries:int,bytes:int} $cache
 * @var list<array{name:string,path:string,bytes:int,created_at:int}> $backups
 * @var string|null $message
 * @var bool $messageIsError
 * @var array<string,mixed> $env
 */

use MandiUpdate\Helpers\Format;
?>
<h1>सिस्टम</h1>

<?php if ($message !== null): ?>
  <p class="alert <?= $messageIsError ? 'alert-error' : 'alert-warning' ?>"><?= e($message) ?></p>
<?php endif; ?>

<div class="card">
  <h2>कैश</h2>
  <table class="kv">
    <tr><th>स्थिति</th>
        <td><span class="pill <?= $env['page_cache_enabled'] ? 'pill-ok' : 'pill-muted' ?>">
            <?= $env['page_cache_enabled'] ? 'ENABLED' : 'DISABLED' ?></span>
            <span class="muted">TTL <?= e((string) $env['page_cache_ttl']) ?> सेकंड</span></td></tr>
    <tr><th>संग्रहित एंट्री</th><td><?= e(number_format($cache['entries'])) ?> (<?= e(Format::bytes($cache['bytes'])) ?>)</td></tr>
  </table>
  <p class="hint">
    नया डेटा आयात होते ही कैश स्वतः साफ़ हो जाता है। टेम्पलेट या सेटिंग बदलने के बाद इसे हाथ से साफ़ करें।
  </p>
  <form method="post" action="/admin/?page=system">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <input type="hidden" name="action" value="flush-cache">
    <button type="submit" class="btn btn-primary">कैश साफ़ करें</button>
  </form>
</div>

<div class="card">
  <h2>डेटाबेस बैकअप</h2>
  <p class="muted">
    बैकअप <code>storage/backups/</code> में बनते हैं — यह फ़ोल्डर वेब से पहुँच योग्य नहीं है।
    नवीनतम <?= e((string) $env['backup_keep']) ?> बैकअप रखे जाते हैं, पुराने अपने आप हट जाते हैं।
    इन फ़ाइलों की एक प्रति सर्वर से बाहर भी रखें।
  </p>

  <form method="post" action="/admin/?page=system">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <input type="hidden" name="action" value="backup">
    <button type="submit" class="btn btn-primary">Backup Database</button>
  </form>

  <?php if ($backups === []): ?>
    <p class="muted">अभी कोई बैकअप नहीं बना।</p>
  <?php else: ?>
    <table class="data">
      <thead><tr><th>फ़ाइल</th><th>आकार</th><th>बनाया गया</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($backups as $item): ?>
        <tr>
          <td><code><?= e($item['name']) ?></code></td>
          <td><?= e(Format::bytes($item['bytes'])) ?></td>
          <td><?= e(date('d-m-Y H:i', $item['created_at'])) ?></td>
          <td>
            <form method="post" action="/admin/?page=system" onsubmit="return confirm('यह बैकअप हटाएँ?');">
              <?= \MandiUpdate\Core\Csrf::field() ?>
              <input type="hidden" name="action" value="delete-backup">
              <input type="hidden" name="name" value="<?= e($item['name']) ?>">
              <button type="submit">हटाएँ</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>तैनाती जाँच</h2>
  <table class="kv">
    <tr><th>APP_ENV</th><td><code><?= e((string) $env['app_env']) ?></code></td></tr>
    <tr><th>APP_DEBUG</th>
        <td><span class="pill <?= $env['debug'] ? 'pill-bad' : 'pill-ok' ?>"><?= $env['debug'] ? 'ON' : 'OFF' ?></span>
        <?php if ($env['debug'] && $env['app_env'] === 'production'): ?>
          <span class="bad">प्रोडक्शन में डीबग बंद करें।</span>
        <?php endif; ?></td></tr>
    <tr><th>HTTPS</th><td><span class="pill <?= $env['https'] ? 'pill-ok' : 'pill-warn' ?>"><?= $env['https'] ? 'YES' : 'NO' ?></span></td></tr>
    <tr><th>PHP</th><td><?= e($env['php_version']) ?></td></tr>
  </table>
  <p class="hint">पूरी जाँच के लिए सर्वर पर चलाएँ: <code>php bin/security_check.php</code></p>
</div>
