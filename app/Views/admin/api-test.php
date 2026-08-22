<?php
/**
 * @var \MandiUpdate\Services\DataGov\ApiTestReport|null $report
 * @var array<string,list<\MandiUpdate\Services\DataGov\FilterProbeOutcome>> $probes
 * @var array<string,string> $form
 * @var array<string,mixed>  $api
 * @var string|null          $savedSample
 * @var string|null          $markdown
 */

use MandiUpdate\Core\Redactor;
use MandiUpdate\Services\DataGov\FieldMap;
use MandiUpdate\Services\DataGov\NormalizationResult;
?>
<h1>API टेस्ट</h1>
<p class="muted">
  यह पेज data.gov.in पर असली रिक्वेस्ट भेजता है और वापस आए फ़ील्ड नाम दिखाता है।
  डेटाबेस में कुछ भी नहीं लिखा जाता — केवल preview बनता है।
</p>

<div class="card">
  <table class="kv">
    <tr><th>Endpoint</th><td><code><?= e((string) $api['endpoint']) ?></code></td></tr>
    <tr><th>API key</th><td><code><?= e((string) $api['key_masked']) ?></code>
      <?= $api['key_set'] ? '' : ' <span class="pill pill-bad">NOT SET</span>' ?></td></tr>
    <tr><th>Field map</th><td><?= $api['field_map_pinned']
        ? '<span class="pill pill-ok">PINNED</span> config/api.php'
        : '<span class="pill pill-warn">AUTO-DISCOVERY</span> प्रतिक्रिया से पहचाना जाएगा' ?></td></tr>
  </table>
</div>

<form method="post" action="/admin/?page=api-test" class="card">
  <?= \MandiUpdate\Core\Csrf::field() ?>
  <h2>टेस्ट रिक्वेस्ट</h2>
  <div class="grid-4">
    <div>
      <label for="limit">Limit (1–100)</label>
      <input type="number" id="limit" name="limit" min="1" max="100" value="<?= e($form['limit']) ?>">
    </div>
    <div>
      <label for="state">State filter</label>
      <input type="text" id="state" name="state" value="<?= e($form['state']) ?>" placeholder="Rajasthan">
    </div>
    <div>
      <label for="district">District filter</label>
      <input type="text" id="district" name="district" value="<?= e($form['district']) ?>" placeholder="Sikar">
    </div>
    <div>
      <label for="market">Market filter</label>
      <input type="text" id="market" name="market" value="<?= e($form['market']) ?>" placeholder="Sikar">
    </div>
    <div>
      <label for="commodity">Commodity filter</label>
      <input type="text" id="commodity" name="commodity" value="<?= e($form['commodity']) ?>" placeholder="Mustard">
    </div>
  </div>

  <label class="check"><input type="checkbox" name="probe" value="1" <?= $form['probe'] ? 'checked' : '' ?>>
    फ़िल्टर स्पेलिंग अलग-अलग जाँचें (हर फ़िल्टर के लिए एक अतिरिक्त रिक्वेस्ट)</label>
  <label class="check"><input type="checkbox" name="save" value="1" <?= $form['save'] ? 'checked' : '' ?>>
    कच्चा (redacted) रिस्पॉन्स storage/api-tests/ में सुरक्षित करें</label>

  <button type="submit" class="btn btn-primary">टेस्ट चलाएँ</button>
</form>

<?php if ($report === null): ?>
  <p class="muted">अभी तक कोई टेस्ट नहीं चलाया गया।</p>
<?php else: ?>

<div class="card">
  <h2>1. रिक्वेस्ट परिणाम</h2>
  <table class="kv">
    <tr><th>Status</th><td>
      <span class="pill <?= $report->ok() ? 'pill-ok' : 'pill-bad' ?>"><?= $report->ok() ? 'SUCCESS' : 'FAILED' ?></span></td></tr>
    <tr><th>HTTP</th><td><?= e((string) ($report->result->httpStatus ?? '—')) ?></td></tr>
    <tr><th>Attempts</th><td><?= e((string) $report->result->attempts) ?></td></tr>
    <tr><th>Response time</th><td><?= e((string) round($report->result->durationMs)) ?> ms</td></tr>
    <tr><th>Records</th><td><?= e((string) $report->recordCount()) ?></td></tr>
    <tr><th>URL</th><td><code class="break"><?= e($report->result->redactedUrl) ?></code></td></tr>
    <?php if (!$report->ok()): ?>
      <tr><th>Error</th><td class="bad"><?= e((string) $report->result->error) ?></td></tr>
    <?php endif; ?>
  </table>

  <?php if (!$report->ok() && $report->result->rawBodyExcerpt !== null && trim($report->result->rawBodyExcerpt) !== ''): ?>
    <h3>Response body (excerpt)</h3>
    <pre class="raw"><?= e(substr($report->result->rawBodyExcerpt, 0, 2000)) ?></pre>
  <?php endif; ?>
</div>

<?php if ($report->ok() && $report->result->page !== null):
    $page = $report->result->page; ?>

<div class="card">
  <h2>2. रिस्पॉन्स envelope</h2>
  <table class="kv">
    <tr><th>Top-level keys</th><td><code><?= e(implode(', ', $page->envelopeKeys)) ?></code></td></tr>
    <tr><th>total</th><td><?= e((string) ($page->total ?? '— अनुपस्थित')) ?></td></tr>
    <tr><th>count</th><td><?= e((string) ($page->count ?? '—')) ?></td></tr>
    <tr><th>limit / offset</th><td><?= e((string) ($page->limit ?? '—')) ?> / <?= e((string) ($page->offset ?? '—')) ?></td></tr>
    <tr><th>status / message</th><td><?= e((string) ($page->status ?? '—')) ?> / <?= e((string) ($page->message ?? '—')) ?></td></tr>
    <tr><th>updated</th><td><?= e((string) ($page->updatedAt ?? '—')) ?></td></tr>
  </table>

  <?php if ($page->fieldDefinitions !== []): ?>
    <h3>API द्वारा घोषित field definitions</h3>
    <table class="data">
      <thead><tr><th>id</th><th>name</th><th>type</th></tr></thead>
      <tbody>
      <?php foreach ($page->fieldDefinitions as $definition): ?>
        <tr>
          <td><code><?= e((string) ($definition['id'] ?? '')) ?></code></td>
          <td><?= e((string) ($definition['name'] ?? '')) ?></td>
          <td><?= e((string) ($definition['type'] ?? '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<div class="card">
  <h2>3. रिकॉर्ड में मिले फ़ील्ड</h2>
  <p><code><?= e(implode(', ', $page->allRecordKeys())) ?></code></p>

  <?php if ($report->fieldMap !== null): $map = $report->fieldMap; ?>
    <h3>Canonical mapping</h3>
    <table class="data">
      <thead><tr><th>ऐप का फ़ील्ड</th><th>API फ़ील्ड</th><th>आवश्यक?</th></tr></thead>
      <tbody>
      <?php foreach (array_merge(FieldMap::REQUIRED, FieldMap::OPTIONAL) as $field): ?>
        <tr>
          <td><code><?= e($field) ?></code></td>
          <td><?= isset($map->mapping[$field])
                ? '<code>' . e($map->mapping[$field]) . '</code>'
                : '<span class="pill pill-bad">NOT FOUND</span>' ?></td>
          <td><?= in_array($field, FieldMap::REQUIRED, true) ? 'हाँ' : 'नहीं' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($map->missingRequired !== []): ?>
      <p class="alert alert-error">आवश्यक फ़ील्ड नहीं मिले: <code><?= e(implode(', ', $map->missingRequired)) ?></code>।
        मैपिंग सुलझने तक इम्पोर्टर चालू न करें।</p>
    <?php endif; ?>

    <?php if ($map->unmapped !== []): ?>
      <p class="muted">ऐप में उपयोग न होने वाले फ़ील्ड: <code><?= e(implode(', ', $map->unmapped)) ?></code></p>
    <?php endif; ?>

    <?php if ($map->suggestions !== []): ?>
      <p class="muted">संभावित मिलान (मैन्युअल पुष्टि आवश्यक):</p>
      <ul class="muted">
        <?php foreach ($map->suggestions as $field => $keys): ?>
          <li><code><?= e((string) $field) ?></code> → <code><?= e(implode(', ', $keys)) ?></code></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($map->isUsable()): ?>
      <h3>config/api.php में pin करने के लिए</h3>
      <pre class="raw"><?= e($api['pin_snippet']) ?></pre>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php if ($page->records !== []): ?>
<div class="card">
  <h2>4. पहला रिकॉर्ड (जैसा आया)</h2>
  <pre class="raw"><?= e((string) json_encode(
      Redactor::scrubArray((array) $page->records[0]),
      JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
  )) ?></pre>
</div>
<?php endif; ?>

<?php if ($report->normalized !== []): ?>
<div class="card">
  <h2>5. Normalisation</h2>
  <p><?= e((string) $report->validCount()) ?> / <?= e((string) count($report->normalized)) ?> रिकॉर्ड साफ़-सुथरे बने।</p>

  <?php
  $sample = null;
  foreach ($report->normalized as $item) {
      if ($item->valid && $item->price !== null) { $sample = $item->price; break; }
  }
  ?>
  <?php if ($sample !== null): ?>
    <h3>उदाहरण (जैसा संग्रहित होगा)</h3>
    <pre class="raw"><?= e((string) json_encode($sample->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></pre>
  <?php endif; ?>

  <?php $rejected = array_filter($report->normalized, static fn (NormalizationResult $r): bool => !$r->valid); ?>
  <?php if ($rejected !== []): ?>
    <h3>अस्वीकृत रिकॉर्ड</h3>
    <ul>
      <?php foreach (array_slice($rejected, 0, 10) as $item): ?>
        <li class="bad"><?= e($item->errorSummary()) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($report->preview !== [] || $report->previewNotes !== []): ?>
<div class="card">
  <h2>6. Database insert preview (dry run)</h2>
  <?php foreach ($report->previewNotes as $note): ?>
    <p class="alert alert-warning"><?= e($note) ?></p>
  <?php endforeach; ?>

  <?php if ($report->preview !== []): $counts = $report->previewCounts(); ?>
    <p>would insert: <strong><?= e((string) $counts['insert']) ?></strong> ·
       would update: <strong><?= e((string) $counts['update']) ?></strong> ·
       duplicate, would skip: <strong><?= e((string) $counts['skip']) ?></strong></p>
    <table class="data">
      <thead><tr><th>Action</th><th>मंडी</th><th>फसल</th><th>तिथि</th><th>Modal</th><th>कारण</th></tr></thead>
      <tbody>
      <?php foreach (array_slice($report->preview, 0, 20) as $outcome): ?>
        <tr>
          <td><span class="pill pill-<?= $outcome->isInsert() ? 'ok' : ($outcome->isUpdate() ? 'warn' : 'muted') ?>"><?= e(strtoupper($outcome->action)) ?></span></td>
          <td><?= e($outcome->price->market) ?></td>
          <td><?= e($outcome->price->commodity) ?></td>
          <td><?= e($outcome->price->priceDate) ?></td>
          <td><?= e(rupees($outcome->price->modalPrice)) ?></td>
          <td class="muted"><?= e($outcome->reason) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($probes !== []): ?>
<div class="card">
  <h2>7. फ़िल्टर व्यवहार</h2>
  <table class="data">
    <thead><tr><th>फ़ील्ड</th><th>पैरामीटर</th><th>मान</th><th>परिणाम</th><th>प्रभावी?</th></tr></thead>
    <tbody>
    <?php foreach ($probes as $field => $outcomes): ?>
      <?php foreach ($outcomes as $outcome): ?>
        <tr>
          <td><code><?= e((string) $field) ?></code></td>
          <td><code>filters[<?= e($outcome->parameter) ?>]</code></td>
          <td><?= e($outcome->value) ?></td>
          <td><?= e($outcome->summary()) ?></td>
          <td><span class="pill <?= $outcome->looksEffective() ? 'pill-ok' : 'pill-bad' ?>"><?= $outcome->looksEffective() ? 'YES' : 'NO' ?></span></td>
        </tr>
      <?php endforeach; ?>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php endif; /* ok */ ?>

<?php if (!empty($savedSample)): ?>
  <p class="muted">कच्चा नमूना सुरक्षित: <code><?= e($savedSample) ?></code></p>
<?php endif; ?>

<?php if (!empty($markdown)): ?>
<div class="card">
  <h2>Markdown रिपोर्ट</h2>
  <p class="muted">इसे कॉपी करके दस्तावेज़ में रखें — यही API की वास्तविक संरचना का रिकॉर्ड है।</p>
  <pre class="raw"><?= e($markdown) ?></pre>
</div>
<?php endif; ?>

<?php endif; /* report !== null */ ?>
