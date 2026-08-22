<?php
/**
 * Public page shell.
 *
 * @var string $title
 * @var string $description
 * @var string $canonical
 * @var string $content
 * @var list<array{label:string,url:string|null}> $breadcrumbs
 * @var string|null $robots
 * @var array<string,mixed> $site
 */

use MandiUpdate\Helpers\Url;

$breadcrumbs = $breadcrumbs ?? [];
$robots = $robots ?? 'index, follow';
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="robots" content="<?= e($robots) ?>">
<link rel="canonical" href="<?= e($canonical) ?>">

<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e((string) ($site['name'] ?? 'MandiUpdate')) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:locale" content="hi_IN">
<?php if (!empty($site['social_image'])): ?>
<meta property="og:image" content="<?= e((string) $site['social_image']) ?>">
<meta name="twitter:image" content="<?= e((string) $site['social_image']) ?>">
<?php endif; ?>
<meta name="twitter:card" content="<?= empty($site['social_image']) ? 'summary' : 'summary_large_image' ?>">
<meta name="twitter:title" content="<?= e($title) ?>">
<meta name="twitter:description" content="<?= e($description) ?>">

<?php if (!empty($site['search_console'])): ?>
<meta name="google-site-verification" content="<?= e((string) $site['search_console']) ?>">
<?php endif; ?>

<link rel="stylesheet" href="<?= e(asset('/assets/css/app.css')) ?>">

<?= $schema ?? '' ?>

<?php if (!empty($site['adsense_client'])): ?>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=<?= e((string) $site['adsense_client']) ?>" crossorigin="anonymous"></script>
<?php endif; ?>
</head>
<body>
<header class="site-header">
  <div class="wrap header-inner">
    <a class="brand" href="/">Mandi<span>Update</span></a>
    <p class="tagline"><?= e((string) ($site['tagline'] ?? 'आज का मंडी भाव, हर मंडी की अपडेट')) ?></p>
    <nav class="mainnav" aria-label="मुख्य मेन्यू">
      <a href="/">होम</a>
      <a href="<?= e(Url::allPrices()) ?>">मंडी भाव</a>
      <a href="/states/">राज्य</a>
      <a href="/commodities/">फसलें</a>
    </nav>
  </div>
</header>

<div class="searchbar">
  <div class="wrap">
    <form action="/search/" method="get" role="search" autocomplete="off">
      <input type="search" name="q" id="site-search" placeholder="मंडी, फसल या राज्य खोजें..."
             value="<?= e($site['query'] ?? '') ?>" aria-label="खोजें">
      <button type="submit">खोजें</button>
      <div id="search-suggestions" class="suggestions" hidden></div>
    </form>
  </div>
</div>

<?php if ($breadcrumbs !== []): ?>
<nav class="wrap breadcrumbs" aria-label="ब्रेडक्रम्ब">
  <?php foreach ($breadcrumbs as $index => $crumb): ?>
    <?php if ($crumb['url'] !== null && $index < count($breadcrumbs) - 1): ?>
      <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a><span class="sep">›</span>
    <?php else: ?>
      <span aria-current="page"><?= e($crumb['label']) ?></span>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<main class="wrap">
<?= $content ?>
</main>

<footer class="site-footer">
  <div class="wrap">
    <div class="foot-cols">
      <div>
        <h3>MandiUpdate</h3>
        <p>भारत की मंडियों के नवीनतम उपलब्ध कृषि भाव, सरकारी ओपन डेटा से।</p>
      </div>
      <div>
        <h3>पेज</h3>
        <ul>
          <li><a href="<?= e(Url::allPrices()) ?>">आज का मंडी भाव</a></li>
          <li><a href="/states/">राज्य</a></li>
          <li><a href="/commodities/">फसलें</a></li>
        </ul>
      </div>
      <div>
        <h3>जानकारी</h3>
        <ul>
          <li><a href="/about-us/">हमारे बारे में</a></li>
          <li><a href="/contact/">संपर्क</a></li>
          <li><a href="/data-source/">डेटा स्रोत</a></li>
        </ul>
      </div>
      <div>
        <h3>कानूनी</h3>
        <ul>
          <li><a href="/privacy-policy/">प्राइवेसी पॉलिसी</a></li>
          <li><a href="/terms-and-conditions/">नियम व शर्तें</a></li>
          <li><a href="/disclaimer/">अस्वीकरण</a></li>
        </ul>
      </div>
    </div>
    <?php if (!empty($site['footer_note'])): ?>
      <p class="foot-note"><?= e((string) $site['footer_note']) ?></p>
    <?php endif; ?>
    <p class="foot-note">
      डेटा स्रोत: भारत सरकार ओपन डेटा — <a href="https://data.gov.in" rel="noopener nofollow" target="_blank">data.gov.in</a> ·
      © <?= e(date('Y')) ?> <?= e((string) ($site['name'] ?? 'MandiUpdate')) ?>
    </p>
  </div>
</footer>

<script src="<?= e(asset('/assets/js/app.js')) ?>" defer></script>
<?php if (!empty($site['clarity_id'])): ?>
<!-- Microsoft Clarity loads only when an id is configured -->
<script <?= \MandiUpdate\Core\Security::nonceAttribute() ?>>
(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};
t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;
y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","<?= e((string) $site['clarity_id']) ?>");
</script>
<?php endif; ?>
<?php if (!empty($site['analytics_id'])): ?>
<!-- Analytics loads only when GOOGLE_ANALYTICS_ID is configured in .env -->
<script async <?= \MandiUpdate\Core\Security::nonceAttribute() ?> src="https://www.googletagmanager.com/gtag/js?id=<?= e((string) $site['analytics_id']) ?>"></script>
<script <?= \MandiUpdate\Core\Security::nonceAttribute() ?>>
window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}
gtag('js',new Date());gtag('config','<?= e((string) $site['analytics_id']) ?>');
</script>
<?php endif; ?>
</body>
</html>
