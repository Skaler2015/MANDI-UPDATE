<?php /** @var string $contactEmail */ ?>
<h1>संपर्क करें</h1>

<section class="card">
  <p>
    सुझाव, त्रुटि की सूचना, या किसी मंडी/फसल के भाव से जुड़ी जानकारी के लिए हमें लिखें।
    यदि किसी भाव में गड़बड़ी दिखे तो मंडी का नाम, फसल और तिथि जरूर बताएं — इससे जाँच आसान हो जाती है।
  </p>

  <?php if ($contactEmail !== ''): ?>
    <p><strong>ईमेल:</strong> <a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
  <?php else: ?>
    <p class="muted">
      संपर्क ईमेल अभी कॉन्फ़िगर नहीं किया गया है। साइट प्रशासक इसे <code>.env</code> फ़ाइल में
      <code>CONTACT_EMAIL</code> सेट करके जोड़ सकते हैं।
    </p>
  <?php endif; ?>
</section>

<section class="card">
  <h2>भाव सुधार का अनुरोध</h2>
  <p>
    भाव सीधे सरकारी स्रोत से आते हैं। यदि स्रोत में ही कोई त्रुटि है, तो हम उसे अपनी ओर से बदल नहीं
    सकते — ऐसी स्थिति में संबंधित मंडी समिति या
    <a href="https://data.gov.in" rel="noopener nofollow" target="_blank">data.gov.in</a> को सूचित करना
    सही रहता है। हमारी ओर से किया गया कोई भी सुधार रिकॉर्ड में दर्ज किया जाता है।
  </p>
</section>
