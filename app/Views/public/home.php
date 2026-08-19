<?php
/**
 * @var array<string,mixed> $status
 */
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>MandiUpdate — आज का मंडी भाव, हर मंडी की अपडेट</title>
<meta name="description" content="भारत की मंडियों के नवीनतम उपलब्ध कृषि भाव — मंडी, जिला, राज्य और फसल के अनुसार।">
<meta name="robots" content="<?= $status['has_data'] ? 'index, follow' : 'noindex, follow' ?>">
<link rel="canonical" href="<?= e((string) $status['site_url']) ?>/">
<link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/">Mandi<span>Update</span></a>
    <p class="tagline">आज का मंडी भाव, हर मंडी की अपडेट</p>
  </div>
</header>

<main class="wrap">
  <section class="hero">
    <h1>आज का मंडी भाव</h1>
    <p class="sub">भारत की प्रमुख मंडियों के ताजा कृषि भाव एक ही जगह</p>
  </section>

  <?php if ($status['has_data']): ?>
    <section class="card">
      <h2>उपलब्ध डेटा</h2>
      <p>
        नवीनतम भाव तिथि: <strong><?= e(hindi_date((string) $status['latest_price_date'])) ?></strong><br>
        कुल रिकॉर्ड: <strong><?= e(number_format((int) $status['total_records'])) ?></strong> ·
        मंडियां: <strong><?= e(number_format((int) $status['markets'])) ?></strong> ·
        फसलें: <strong><?= e(number_format((int) $status['commodities'])) ?></strong>
      </p>
      <p class="muted">अंतिम अपडेट: <?= e($status['last_import'] === null ? '—' : hindi_datetime((string) $status['last_import'])) ?></p>
      <p class="muted">मंडी, जिला, राज्य और फसल पेज अगले चरण में जोड़े जा रहे हैं।</p>
    </section>
  <?php else: ?>
    <section class="card">
      <h2>तैयारी जारी है</h2>
      <p>
        यह इंस्टॉलेशन अभी सेटअप चरण में है। भाव तभी दिखाए जाएंगे जब सरकारी
        <a href="https://data.gov.in" rel="noopener noreferrer" target="_blank">data.gov.in</a> स्रोत से
        वास्तविक डेटा आयात हो जाएगा। यहाँ कोई नमूना या काल्पनिक भाव नहीं दिखाया जाता।
      </p>
    </section>
  <?php endif; ?>

  <section class="card">
    <h2>डेटा स्रोत</h2>
    <p>
      कृषि उपज भाव भारत सरकार के ओपन डेटा प्लेटफ़ॉर्म
      <a href="https://data.gov.in" rel="noopener noreferrer" target="_blank">data.gov.in</a>
      पर प्रकाशित मंडी मूल्य संसाधन से लिए जाते हैं।
    </p>
    <p class="disclaimer">
      भाव मंडी, गुणवत्ता, किस्म, ग्रेड, आवक और व्यापारिक परिस्थितियों के अनुसार भिन्न हो सकते हैं।
      महत्वपूर्ण लेन-देन से पहले संबंधित मंडी/स्रोत से पुष्टि अवश्य करें।
    </p>
  </section>
</main>

<footer class="site-footer">
  <div class="wrap">
    <p>© <?= e(date('Y')) ?> MandiUpdate</p>
  </div>
</footer>
</body>
</html>
