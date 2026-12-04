<?php view('layouts/header', ['seo' => $seo]); ?>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>

<div class="page-header">
  <div class="container">
    <h1><?= e($w('guides_page_title', 'Kenya Travel Guides')) ?></h1>
    <div class="breadcrumb"><a href="<?= base_url('/') ?>"><?= e($w('nav_home_label', 'Home')) ?></a> / Guides</div>
  </div>
</div>

<section>
  <div class="container">
    <p class="guides-intro"><?= e($w('guides_page_intro', 'Routes, road conditions, rental requirements and practical tips from our Nairobi team, to help you plan the drive.')) ?></p>
    <?php if (empty($guides)): ?>
      <p class="guides-empty">New guides are on the way. In the meantime, <a href="<?= base_url('contact') ?>">ask us anything</a> about your trip.</p>
    <?php else: ?>
      <div class="guide-grid">
        <?php foreach ($guides as $g): ?>
          <article class="guide-card">
            <a href="<?= base_url('guides/' . e($g['slug'])) ?>" class="guide-card-media" tabindex="-1" aria-hidden="true">
              <?php if (!empty($g['cover_image'])): ?><?= car_image_picture($g['cover_image'], '', ['sizes' => '(max-width: 720px) 100vw, 33vw', 'width' => 800, 'height' => 450]) ?><?php else: ?><span class="guide-card-placeholder"><i class="fa-solid fa-route"></i></span><?php endif; ?>
            </a>
            <div class="guide-card-body">
              <small><?= e(date('d M Y', strtotime($g['published_at']))) ?> · <?= GuideService::readingMinutes($g['body']) ?> min read</small>
              <h2><a href="<?= base_url('guides/' . e($g['slug'])) ?>"><?= e($g['title']) ?></a></h2>
              <?php if (!empty($g['excerpt'])): ?><p><?= e($g['excerpt']) ?></p><?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php view('layouts/footer'); ?>
