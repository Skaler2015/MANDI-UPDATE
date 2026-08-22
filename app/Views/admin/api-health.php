<?php
/**
 * @var array<string,mixed>       $health
 * @var list<array<string,mixed>> $checks
 */
?>
<h1>API हेल्थ</h1>

<?php if ($health['consecutive_failures'] >= 3): ?>
  <p class="alert alert-error">
    पिछली <?= e((string) $health['consecutive_failures']) ?> API कॉल लगातार असफल रहीं।
    कुंजी, resource id और नेटवर्क जाँचें। वेबसाइट पहले से संग्रहित डेटा दिखाती रहेगी।
  </p>
<?php endif; ?>

<div class="stat-grid">
  <div class="stat"><span class="stat-label">आज की API कॉल</span><span class="stat-value"><?= e(number_format((int) $health['requests_today'])) ?></span></div>
  <div class="stat"><span class="stat-label">आज सफल</span><span class="stat-value"><?= e(number_format((int) $health['successful_today'])) ?></span></div>
  <div class="stat"><span class="stat-label">आज संग्रहित रिकॉर्ड</span><span class="stat-value"><?= e(number_format((int) $health['records_today'])) ?></span></div>
  <div class="stat"><span class="stat-label">अंतिम रिस्पॉन्स</span><span class="stat-value"><?= e($health['last_response_ms'] === null ? '—' : $health['last_response_ms'] . ' ms') ?></span></div>
</div>

<div class="card">
  <table class="kv">
    <tr><th>स्थिति</th>
        <td><span class="pill <?= $health['connected'] ? 'pill-ok' : 'pill-bad' ?>"><?= $health['connected'] ? 'CONNECTED' : 'DISCONNECTED' ?></span></td></tr>
    <tr><th>अंतिम सफल कॉल</th><td><?= e((string) ($health['last_success_at'] ?? '—')) ?></td></tr>
    <tr><th>अंतिम त्रुटि</th><td class="bad"><?= e((string) ($health['last_error'] ?? '—')) ?></td></tr>
  </table>
  <p class="hint">कनेक्शन जाँचने के लिए <a href="/admin/?page=api-test">API टेस्ट</a> चलाएँ।</p>
</div>

<div class="card">
  <h2>हाल की कॉल</h2>
  <?php if ($checks === []): ?>
    <p class="muted">अभी तक कोई API कॉल दर्ज नहीं हुई।</p>
  <?php else: ?>
    <table class="data">
      <thead><tr><th>समय</th><th>संदर्भ</th><th>परिणाम</th><th>HTTP</th><th>समय</th><th>रिकॉर्ड</th><th>प्रयास</th><th>त्रुटि</th></tr></thead>
      <tbody>
      <?php foreach ($checks as $check): ?>
        <tr>
          <td><?= e((string) $check['checked_at']) ?></td>
          <td><?= e((string) $check['context']) ?></td>
          <td><span class="pill <?= (int) $check['success'] === 1 ? 'pill-ok' : 'pill-bad' ?>"><?= (int) $check['success'] === 1 ? 'OK' : 'FAIL' ?></span></td>
          <td><?= e((string) ($check['http_status'] ?? '—')) ?></td>
          <td><?= e((string) ($check['response_ms'] ?? '—')) ?> ms</td>
          <td><?= e((string) ($check['records_returned'] ?? '—')) ?></td>
          <td><?= e((string) $check['attempts']) ?></td>
          <td class="muted"><?= e((string) ($check['error_message'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
