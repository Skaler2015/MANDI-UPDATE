<?php
/**
 * Homepage content (brief §6, §7, §56).
 *
 * @var string|null $latestDate
 * @var string $freshness
 * @var list<array<string,mixed>> $prices
 * @var list<array<string,mixed>> $states
 * @var list<array<string,mixed>> $commodities
 * @var array<string,mixed> $stats
 * @var string|null $adsense
 * @var string $allPricesUrl
 */

use MandiUpdate\Helpers\Format;
use MandiUpdate\Helpers\Url;

?>
<section class="hero">
  <h1>आज का मंडी भाव</h1>
  <p class="sub">भारत की प्रमुख मंडियों के ताजा कृषि भाव एक ही जगह</p>
  <p class="updated"><?= e($freshness) ?></p>
</section>

<?php if ($states !== []): ?>
<section class="quick-filters" aria-label="राज्य चुनें">
  <?php foreach ($states as $state): ?>
    <a class="chip" href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
  <?php endforeach; ?>
  <a class="chip chip-more" href="/states/">अन्य राज्य</a>
</section>
<?php endif; ?>

<?= $view->render('public.partials.ad-slot', ['slot' => 'header', 'client' => $adsense]) ?>

<section>
  <div class="section-head">
    <h2>ताजा मंडी भाव</h2>
    <?php if ($prices !== []): ?><a class="more" href="<?= e($allPricesUrl) ?>">सभी भाव देखें →</a><?php endif; ?>
  </div>

  <?php if ($prices === []): ?>
    <p class="empty">
      अभी कोई मंडी भाव उपलब्ध नहीं है। भाव तभी दिखाए जाते हैं जब सरकारी स्रोत से वास्तविक डेटा
      आयात हो जाता है — यहाँ कोई नमूना या अनुमानित भाव नहीं दिखाया जाता।
    </p>
  <?php else: ?>
    <?= $view->render('public.partials.price-table', ['prices' => $prices, 'showMarket' => true, 'showCommodity' => true]) ?>
  <?php endif; ?>
</section>

<?= $view->render('public.partials.ad-slot', ['slot' => 'in-content', 'client' => $adsense]) ?>

<?php if ($commodities !== []): ?>
<section>
  <h2>प्रमुख फसलें</h2>
  <div class="chip-row">
    <?php foreach ($commodities as $commodity): ?>
      <a class="chip" href="<?= e(Url::commodity((string) $commodity['slug'])) ?>"><?= e((string) $commodity['name']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="card seo-intro">
  <h2>मंडी भाव कैसे देखें</h2>
  <?php if (!empty($intro)): ?>
    <p><?= e((string) $intro) ?></p>
  <?php else: ?>
  <p>
    MandiUpdate पर विभिन्न राज्यों की मंडियों में उपलब्ध नवीनतम कृषि उपज के भाव देखें। ऊपर दिए गए
    सर्च बॉक्स में मंडी, फसल या राज्य का नाम लिखें, या राज्य चुनकर जिला और मंडी तक पहुँचें। हर मंडी
    पेज पर उस दिन उपलब्ध सभी फसलों के न्यूनतम, अधिकतम और मॉडल भाव दिए जाते हैं, और हर फसल पेज पर
    पिछले दिनों के भाव की तुलना की जा सकती है।
  </p>
  <?php endif; ?>
  <?php if ((int) $stats['total_records'] > 0): ?>
  <p class="muted">
    उपलब्ध डेटा: <strong><?= e(Format::indianNumber((int) $stats['total_records'])) ?></strong> भाव रिकॉर्ड ·
    <strong><?= e(Format::indianNumber((int) $stats['markets'])) ?></strong> मंडियां ·
    <strong><?= e(Format::indianNumber((int) $stats['commodities'])) ?></strong> फसलें ·
    <strong><?= e(Format::indianNumber((int) $stats['states'])) ?></strong> राज्य
  </p>
  <?php endif; ?>
  <p class="disclaimer">
    भाव मंडी, गुणवत्ता, किस्म, ग्रेड, आवक और व्यापारिक परिस्थितियों के अनुसार भिन्न हो सकते हैं।
    महत्वपूर्ण लेन-देन से पहले संबंधित मंडी से पुष्टि अवश्य करें।
    डेटा स्रोत: <a href="/data-source/">भारत सरकार ओपन डेटा</a>।
  </p>
</section>
