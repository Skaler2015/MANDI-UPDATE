<?php
/**
 * @var string $query
 * @var list<array<string,mixed>> $results
 * @var list<array<string,mixed>> $states
 * @var bool $throttled
 */

use MandiUpdate\Helpers\Url;

$typeLabel = static fn (string $type): string => match ($type) {
    'market'    => 'मंडी',
    'district'  => 'जिला',
    'commodity' => 'फसल',
    default     => 'राज्य',
};

$urlFor = static function (array $row): string {
    return match ((string) $row['type']) {
        'market'    => Url::market((string) $row['state_slug'], (string) $row['district_slug'], (string) $row['slug']),
        'district'  => Url::district((string) $row['state_slug'], (string) $row['slug']),
        'commodity' => Url::commodity((string) $row['slug']),
        default     => Url::state((string) $row['slug']),
    };
};
?>
<h1><?= $query === '' ? 'खोजें' : 'खोज परिणाम: ' . e($query) ?></h1>

<?php if (!empty($throttled)): ?>
  <p class="empty">बहुत अधिक खोज अनुरोध। कृपया एक मिनट बाद पुनः प्रयास करें।</p>
<?php elseif ($query === ''): ?>
  <p class="muted">ऊपर सर्च बॉक्स में मंडी, जिला, राज्य या फसल का नाम लिखें — जैसे “Sikar”, “Mustard”।</p>
<?php elseif ($results === []): ?>
  <p class="empty">
    “<?= e($query) ?>” से मेल खाता कुछ नहीं मिला। वर्तनी जाँचें, या अंग्रेज़ी नाम आज़माएँ —
    स्रोत डेटा में मंडी और फसल के नाम अंग्रेज़ी में प्रकाशित होते हैं।
  </p>
  <?php if ($states !== []): ?>
    <div class="chip-row">
      <?php foreach ($states as $state): ?>
        <a class="chip" href="<?= e(Url::state((string) $state['slug'])) ?>"><?= e((string) $state['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php else: ?>
  <ul class="results">
    <?php foreach ($results as $row): ?>
      <li>
        <a href="<?= e($urlFor($row)) ?>"><?= e((string) $row['name']) ?></a>
        <span class="badge"><?= e($typeLabel((string) $row['type'])) ?></span>
        <?php
        $context = trim(implode(', ', array_filter([
            $row['district_name'] ?? null,
            $row['state_name'] ?? null,
        ])), ', ');
        ?>
        <?php if ($context !== ''): ?><span class="sub"><?= e($context) ?></span><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>
