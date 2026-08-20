<?php
/**
 * @var string      $title
 * @var string      $content
 * @var string|null $activePage
 * @var array<string,mixed>|null $currentUser
 */
$activePage = $activePage ?? '';
$nav = [
    'dashboard'  => 'डैशबोर्ड',
    'imports'    => 'इम्पोर्ट लॉग',
    'api-health' => 'API हेल्थ',
    'api-test'   => 'API टेस्ट',
    'names'      => 'नाम',
    'seo'        => 'SEO',
    'system'     => 'सिस्टम',
];
?><!DOCTYPE html>
<html lang="hi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> — MandiUpdate Admin</title>
<link rel="stylesheet" href="<?= e(asset('/assets/css/admin.css')) ?>">
</head>
<body>
<header class="topbar">
  <div class="wrap topbar-inner">
    <a class="brand" href="/admin/">Mandi<span>Update</span> <small>Admin</small></a>
    <?php if (!empty($currentUser)): ?>
      <nav class="topnav">
        <?php foreach ($nav as $slug => $label): ?>
          <a class="<?= $activePage === $slug ? 'is-active' : '' ?>" href="/admin/?page=<?= e($slug) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="post" action="/admin/?page=logout" class="logout">
        <?= \MandiUpdate\Core\Csrf::field() ?>
        <span class="who"><?= e((string) $currentUser['name']) ?></span>
        <button type="submit">लॉगआउट</button>
      </form>
    <?php endif; ?>
  </div>
</header>

<main class="wrap">
<?= $content ?>
</main>

<footer class="wrap foot">
  <p>MandiUpdate Admin · <?= e(date('d M Y H:i')) ?> ·
     डेटा स्रोत: <a href="https://data.gov.in" rel="noopener noreferrer" target="_blank">data.gov.in</a></p>
</footer>
</body>
</html>
