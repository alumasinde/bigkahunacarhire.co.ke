<?php view('layouts/header', ['seo' => $seo]); ?>
<?php
$w = static fn(string $key, string $default = ''): string => setting('website', $key, $default);
$guideUrl = base_url('guides/' . $guide['slug']);
$schema = [
    '@context' => 'https://schema.org',
    '@type' => 'Article',
    'headline' => $guide['title'],
    'description' => $seo['description'],
    'mainEntityOfPage' => $guideUrl,
    'datePublished' => date('c', strtotime($guide['published_at'] ?? $guide['created_at'])),
    'dateModified' => date('c', strtotime($guide['updated_at'] ?? $guide['published_at'] ?? $guide['created_at'])),
    'author' => ['@type' => 'Organization', 'name' => setting('general', 'site_name', 'Big Kahuna Car Hire'), 'url' => base_url('/')],
    'publisher' => ['@type' => 'Organization', 'name' => setting('general', 'site_name', 'Big Kahuna Car Hire'), 'url' => base_url('/')],
];
if (!empty($guide['cover_image'])) $schema['image'] = base_url(ltrim($guide['cover_image'], '/'));
$breadcrumbs = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => base_url('/')],
    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Guides', 'item' => base_url('guides')],
    ['@type' => 'ListItem', 'position' => 3, 'name' => $guide['title'], 'item' => $guideUrl],
]];
?>
<?php if (!$isPreview): ?>
<script type="application/ld+json"><?= json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode($breadcrumbs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<?php endif; ?>

<?php if ($isPreview): ?>
<div class="bk-draft-preview" role="note"><div class="container"><i class="fa-solid fa-eye-slash"></i> <strong>Preview.</strong> This guide is not published, so only staff can see it. <a href="<?= base_url('admin/guides/' . (int) $guide['id'] . '/edit') ?>">Edit guide</a></div></div>
<?php endif; ?>

<div class="page-header">
  <div class="container">
    <h1><?= e($guide['title']) ?></h1>
    <div class="breadcrumb"><a href="<?= base_url('/') ?>"><?= e($w('nav_home_label', 'Home')) ?></a> / <a href="<?= base_url('guides') ?>">Guides</a> / <?= e($guide['title']) ?></div>
  </div>
</div>

<section>
  <div class="container guide-layout">
    <article class="guide-article">
      <p class="guide-meta"><?php if (!empty($guide['published_at'])): ?><?= e(date('d M Y', strtotime($guide['published_at']))) ?> · <?php endif; ?><?= GuideService::readingMinutes($guide['body']) ?> min read</p>
      <?php if (!empty($guide['cover_image'])): ?>
        <figure class="guide-cover"><?= car_image_picture($guide['cover_image'], $guide['title'], ['sizes' => '(max-width: 900px) 100vw, 760px', 'width' => 1200, 'height' => 675, 'loading' => 'eager', 'fetchpriority' => 'high']) ?></figure>
      <?php endif; ?>
      <?php if (!empty($guide['excerpt'])): ?><p class="guide-lead"><?= e($guide['excerpt']) ?></p><?php endif; ?>
      <div class="guide-body"><?= $bodyHtml ?></div>

      <div class="guide-cta">
        <div><strong>Planning this trip?</strong><span>Book online in a few minutes, or ask our Nairobi team for advice on the right car.</span></div>
        <a href="<?= base_url('book') ?>" class="btn btn-primary" data-analytics-cta>Book a car</a>
        <?php if ($wa = setting('general', 'whatsapp_number')): ?><a href="https://wa.me/<?= e($wa) ?>?text=<?= rawurlencode('Hi, I read your guide "' . $guide['title'] . '" and have a question.') ?>" class="btn btn-outline btn-on-light" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> Ask on WhatsApp</a><?php endif; ?>
      </div>
    </article>

    <aside class="guide-aside">
      <?php if ($cars): ?>
        <h2>Cars for this trip</h2>
        <?php foreach ($cars as $car): ?>
          <a class="guide-car" href="<?= base_url('fleet/' . e($car['slug'])) ?>">
            <?php if (!empty($car['image_path'])): ?><img src="<?= e(car_image_best_variant($car['image_path'], 480)) ?>" alt="" width="120" height="75" loading="lazy" decoding="async"><?php endif; ?>
            <span><strong><?= e($car['name']) ?></strong><small><?= car_is_quote($car) ? e($w('price_quote_label', 'Request a Quote')) : 'From ' . money($car['price_per_day']) . '/day' ?> · <?= (int) $car['seats'] ?> seats</small></span>
          </a>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php if ($more): ?>
        <h2>More guides</h2>
        <ul class="guide-more">
          <?php foreach ($more as $m): ?><li><a href="<?= base_url('guides/' . e($m['slug'])) ?>"><?= e($m['title']) ?></a></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </aside>
  </div>
</section>

<?php view('layouts/footer'); ?>
