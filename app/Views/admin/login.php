<?php
/** @var string|null $error */
?>
<div class="card card-narrow">
  <h1>एडमिन लॉगिन</h1>

  <?php if (!empty($error)): ?>
    <p class="alert alert-error"><?= e($error) ?></p>
  <?php endif; ?>

  <form method="post" action="/admin/?page=login" autocomplete="off">
    <?= \MandiUpdate\Core\Csrf::field() ?>
    <label for="email">ईमेल</label>
    <input type="email" id="email" name="email" required autofocus>

    <label for="password">पासवर्ड</label>
    <input type="password" id="password" name="password" required>

    <button type="submit" class="btn btn-primary">लॉगिन</button>
  </form>

  <p class="hint">पहला एडमिन बनाने के लिए: <code>php bin/create_admin.php "Name" you@example.com</code></p>
</div>
