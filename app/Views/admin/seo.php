<?php
/**
 * Admin SEO controls (brief §36).
 *
 * @var array<string,string> $settings
 * @var array<string,string> $templates
 * @var list<array<string,mixed>> $overrides
 * @var string|null $saved
 * @var string $sitemapUrl
 */
?>
<h1>SEO सेटिंग्स</h1>

<?php if ($saved !== null): ?>
  <p class="alert alert-warning"><?= e($saved) ?></p>
<?php endif; ?>

<form method="post" action="/admin/?page=seo">
  <?= \MandiUpdate\Core\Csrf::field() ?>
  <input type="hidden" name="action" value="save-settings">

  <div class="card">
    <h2>साइट पहचान</h2>
    <label for="site_name">साइट का नाम</label>
    <input type="text" id="site_name" name="site_name" value="<?= e($settings['site_name']) ?>">

    <label for="site_tagline">टैगलाइन</label>
    <input type="text" id="site_tagline" name="site_tagline" value="<?= e($settings['site_tagline']) ?>">

    <label for="seo_title_suffix">टाइटल सफ़िक्स (हर पेज के शीर्षक के अंत में)</label>
    <input type="text" id="seo_title_suffix" name="seo_title_suffix" value="<?= e($settings['seo_title_suffix']) ?>">

    <label for="seo_default_description">डिफ़ॉल्ट मेटा विवरण</label>
    <input type="text" id="seo_default_description" name="seo_default_description" maxlength="300" value="<?= e($settings['seo_default_description']) ?>">

    <label for="seo_social_image">सोशल इमेज URL (Open Graph)</label>
    <input type="text" id="seo_social_image" name="seo_social_image" value="<?= e($settings['seo_social_image']) ?>" placeholder="/assets/images/og.png">

    <label for="footer_note">फुटर टेक्स्ट</label>
    <input type="text" id="footer_note" name="footer_note" value="<?= e($settings['footer_note']) ?>">
  </div>

  <div class="card">
    <h2>शीर्षक टेम्पलेट</h2>
    <p class="muted">उपलब्ध प्लेसहोल्डर: <code>{state}</code> <code>{district}</code> <code>{market}</code> <code>{commodity}</code>।
       खाली छोड़ने पर डिफ़ॉल्ट टेम्पलेट उपयोग होगा।</p>
    <?php foreach ($templates as $key => $default): ?>
      <label for="<?= e($key) ?>"><code><?= e($key) ?></code></label>
      <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($settings[$key] ?? '') ?>" placeholder="<?= e($default) ?>">
    <?php endforeach; ?>
  </div>

  <div class="card">
    <h2>वेरिफ़िकेशन, एनालिटिक्स और विज्ञापन</h2>
    <p class="muted">खाली छोड़ने पर संबंधित स्क्रिप्ट पेज पर बिल्कुल नहीं भेजी जाती।</p>

    <label for="search_console">Google Search Console वेरिफ़िकेशन कोड</label>
    <input type="text" id="search_console" name="search_console" value="<?= e($settings['search_console']) ?>">

    <label for="analytics_id">Google Analytics ID</label>
    <input type="text" id="analytics_id" name="analytics_id" value="<?= e($settings['analytics_id']) ?>" placeholder="G-XXXXXXXXXX">

    <label for="clarity_id">Microsoft Clarity ID</label>
    <input type="text" id="clarity_id" name="clarity_id" value="<?= e($settings['clarity_id']) ?>">

    <label for="adsense_client">AdSense client ID</label>
    <input type="text" id="adsense_client" name="adsense_client" value="<?= e($settings['adsense_client']) ?>" placeholder="ca-pub-XXXXXXXXXXXXXXXX">
  </div>

  <div class="card">
    <h2>डेटा लाइसेंस</h2>
    <p class="muted">
      स्रोत लाइसेंस की पुष्टि करने के बाद ही यह URL भरें। भरा होने पर ही structured data में
      <code>license</code> जोड़ा जाता है — अपुष्ट लाइसेंस का दावा नहीं किया जाता।
    </p>
    <label for="data_license_url">लाइसेंस URL</label>
    <input type="text" id="data_license_url" name="data_license_url" value="<?= e($settings['data_license_url']) ?>" placeholder="https://data.gov.in/…">
  </div>

  <button type="submit" class="btn btn-primary">सेटिंग्स सहेजें</button>
</form>

<div class="card">
  <h2>साइटमैप</h2>
  <p>
    साइटमैप स्वतः बनता है और नए डेटा के साथ अपडेट होता है:
    <a href="<?= e($sitemapUrl) ?>" target="_blank" rel="noopener"><?= e($sitemapUrl) ?></a>
  </p>
  <p class="muted">
    केवल वही पेज शामिल किए जाते हैं जिनमें वास्तविक भाव डेटा है। मंडी + फसल पेज पिछले 120 दिनों की
    गतिविधि तक सीमित हैं, ताकि निष्क्रिय पेजों की भरमार न हो।
  </p>
  <form method="post" action="/admin/?page=seo">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <input type="hidden" name="action" value="clear-sitemap">
    <button type="submit" class="btn btn-primary">साइटमैप कैश साफ़ करें</button>
  </form>
</div>

<div class="card">
  <h2>पेज-वार ओवरराइड</h2>
  <p class="muted">
    किसी एक पेज का शीर्षक/विवरण बदलना हो तो उसका पथ यहाँ जोड़ें — जैसे <code>/rajasthan/</code>।
    जो फ़ील्ड खाली छोड़ेंगे, उनके लिए स्वतः बना मेटाडेटा उपयोग होता रहेगा।
  </p>

  <form method="post" action="/admin/?page=seo">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <input type="hidden" name="action" value="save-override">
    <div class="grid-4">
      <div>
        <label for="path">पथ</label>
        <input type="text" id="path" name="path" placeholder="/rajasthan/" required>
      </div>
      <div>
        <label for="ov_title">शीर्षक</label>
        <input type="text" id="ov_title" name="title">
      </div>
      <div>
        <label for="ov_desc">मेटा विवरण</label>
        <input type="text" id="ov_desc" name="meta_description" maxlength="300">
      </div>
      <div>
        <label for="index_status">इंडेक्स</label>
        <select id="index_status" name="index_status">
          <option value="index">index</option>
          <option value="noindex">noindex</option>
        </select>
      </div>
    </div>
    <button type="submit" class="btn btn-primary">ओवरराइड सहेजें</button>
  </form>

  <?php if ($overrides !== []): ?>
    <table class="data">
      <thead><tr><th>पथ</th><th>शीर्षक</th><th>विवरण</th><th>इंडेक्स</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($overrides as $override): ?>
        <tr>
          <td><code><?= e((string) $override['path']) ?></code></td>
          <td><?= e((string) ($override['title'] ?? '')) ?></td>
          <td class="muted"><?= e((string) ($override['meta_description'] ?? '')) ?></td>
          <td><span class="pill <?= ($override['index_status'] ?? 'index') === 'index' ? 'pill-ok' : 'pill-warn' ?>"><?= e((string) ($override['index_status'] ?? 'index')) ?></span></td>
          <td>
            <form method="post" action="/admin/?page=seo" onsubmit="return confirm('हटाएँ?');">
              <?= \MandiUpdate\Core\Csrf::field() ?>
              <input type="hidden" name="action" value="delete-override">
              <input type="hidden" name="id" value="<?= e((string) $override['id']) ?>">
              <button type="submit">हटाएँ</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p class="muted">अभी कोई ओवरराइड नहीं — हर पेज स्वतः बना मेटाडेटा उपयोग कर रहा है।</p>
  <?php endif; ?>
</div>
