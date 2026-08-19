<?php
/**
 * @var array<string,mixed> $stats
 * @var list<string>        $warnings
 */
?>
<h1>डैशबोर्ड</h1>

<?php foreach ($warnings as $warning): ?>
  <p class="alert alert-warning"><?= e($warning) ?></p>
<?php endforeach; ?>

<div class="stat-grid">
  <div class="stat"><span class="stat-label">आज के रिकॉर्ड</span><span class="stat-value"><?= e(number_format((int) $stats['today_records'])) ?></span></div>
  <div class="stat"><span class="stat-label">आज इम्पोर्ट</span><span class="stat-value"><?= e(number_format((int) $stats['imported_today'])) ?></span></div>
  <div class="stat"><span class="stat-label">कुल रिकॉर्ड</span><span class="stat-value"><?= e(number_format((int) $stats['total_records'])) ?></span></div>
  <div class="stat"><span class="stat-label">मंडियां</span><span class="stat-value"><?= e(number_format((int) $stats['markets'])) ?></span></div>
  <div class="stat"><span class="stat-label">फसलें</span><span class="stat-value"><?= e(number_format((int) $stats['commodities'])) ?></span></div>
  <div class="stat"><span class="stat-label">जिले</span><span class="stat-value"><?= e(number_format((int) $stats['districts'])) ?></span></div>
  <div class="stat"><span class="stat-label">राज्य</span><span class="stat-value"><?= e(number_format((int) $stats['states'])) ?></span></div>
</div>

<div class="card">
  <h2>सिस्टम स्थिति</h2>
  <table class="kv">
    <tr>
      <th>डेटाबेस</th>
      <td><span class="pill <?= $stats['db_connected'] ? 'pill-ok' : 'pill-bad' ?>"><?= $stats['db_connected'] ? 'CONNECTED' : 'DISCONNECTED' ?></span></td>
    </tr>
    <tr>
      <th>माइग्रेशन</th>
      <td><span class="pill <?= $stats['schema_ready'] ? 'pill-ok' : 'pill-bad' ?>"><?= $stats['schema_ready'] ? 'READY' : 'PENDING' ?></span>
        <?php if (!$stats['schema_ready']): ?><code>php bin/migrate.php</code><?php endif; ?>
      </td>
    </tr>
    <tr>
      <th>API कुंजी</th>
      <td><span class="pill <?= $stats['api_key_set'] ? 'pill-ok' : 'pill-bad' ?>"><?= $stats['api_key_set'] ? 'CONFIGURED' : 'NOT SET' ?></span>
        <span class="muted"><?= e((string) $stats['api_key_masked']) ?></span></td>
    </tr>
    <tr>
      <th>Resource ID</th>
      <td><code><?= e((string) $stats['resource_id']) ?></code></td>
    </tr>
    <tr>
      <th>अंतिम सफल API कॉल</th>
      <td><?= e((string) ($stats['last_api_success'] ?? '—')) ?></td>
    </tr>
    <tr>
      <th>पिछला इम्पोर्ट</th>
      <td><?= $stats['last_import_status'] === null ? '—' : '<span class="pill ' .
            ($stats['last_import_status'] === 'success' ? 'pill-ok' : ($stats['last_import_status'] === 'failed' ? 'pill-bad' : 'pill-warn')) .
            '">' . e(strtoupper((string) $stats['last_import_status'])) . '</span>' ?>
          <a href="/admin/?page=imports">लॉग देखें</a></td>
    </tr>
    <tr>
      <th>अंतिम सफल इम्पोर्ट</th>
      <td><?= e((string) ($stats['last_import_success'] ?? '—')) ?></td>
    </tr>
    <tr>
      <th>अंतिम असफल इम्पोर्ट</th>
      <td><?= e((string) ($stats['last_import_failed'] ?? '—')) ?></td>
    </tr>
    <tr>
      <th>नवीनतम भाव तिथि</th>
      <td><?= e($stats['latest_price_date'] === null ? '—' : hindi_date((string) $stats['latest_price_date'])) ?></td>
    </tr>
  </table>
</div>

<div class="card">
  <h2>अगला कदम</h2>
  <p>यह इंस्टॉलेशन Phase&nbsp;1 पर है: स्ट्रक्चर, डेटाबेस स्कीमा, सुरक्षित API कॉन्फ़िगरेशन और API टेस्ट टूल तैयार हैं।
     इम्पोर्टर और सार्वजनिक पेज तभी सक्षम किए जाने चाहिए जब
     <a href="/admin/?page=api-test">API टेस्ट</a> सफल हो और फ़ील्ड मैपिंग सत्यापित हो जाए।</p>
</div>
