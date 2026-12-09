<?php
/** @var array $seo */
$siteName = setting('general', 'site_name', 'Big Kahuna Car Hire');
$flashes = get_flashes();
$w = static fn(string $key, string $default = ''): string => setting('website', $key, $default);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<?php
// Google tag (GA4) with Consent Mode v2, placed high in <head> as Google
// recommends so its tag check can find it. Analytics cookies stay off
// (analytics_storage: denied) until the visitor accepts the banner; a stored
// "granted" choice is restored before the tag runs. The banner and events
// live in assets/js/analytics.js. Configure in Admin -> Settings.
$gaConfig = analytics_config();
if ($gaConfig): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($gaConfig['measurementId']) ?>"></script>
<script>
  window.bkAnalytics = <?= json_encode($gaConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  var bkGranted = !window.bkAnalytics.consentRequired;
  try { bkGranted = bkGranted || localStorage.getItem('bk_analytics_consent_v1') === 'granted'; } catch (e) {}
  gtag('consent', 'default', {
    analytics_storage: bkGranted ? 'granted' : 'denied',
    ad_storage: 'denied',
    ad_user_data: 'denied',
    ad_personalization: 'denied'
  });
  gtag('set', 'ads_data_redaction', true);
  gtag('js', new Date());
  gtag('config', window.bkAnalytics.measurementId);
</script>
<?php endif; ?>
<?php
// Meta (Facebook) Pixel. Pixel ID set in Admin -> Settings -> Integrations.
// With consent required, the Pixel loads but sends nothing until the visitor
// accepts the cookie banner (fbq consent revoke/grant, assets/js/analytics.js).
$pxConfig = meta_pixel_config();
if ($pxConfig): ?>
<script>
  window.bkPixel = <?= json_encode($pxConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
  (function(){
    var granted = !window.bkPixel.consentRequired;
    try { granted = granted || localStorage.getItem('bk_analytics_consent_v1') === 'granted'; } catch (e) {}
    if (!granted) fbq('consent', 'revoke');
    fbq('init', window.bkPixel.pixelId);
    fbq('track', 'PageView');
  })();
</script>
<?php if (!$pxConfig['consentRequired']): ?>
<noscript><img height="1" width="1" style="display:none" alt="" src="https://www.facebook.com/tr?id=<?= e($pxConfig['pixelId']) ?>&amp;ev=PageView&amp;noscript=1"></noscript>
<?php endif; ?>
<?php endif; ?>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($seo['title']) ?></title>
<meta name="description" content="<?= e($seo['description']) ?>">
<?php $robotsMeta = $seo['robots'] ?? 'index, follow';
// Let Google show large photo thumbnails for indexable pages.
if (!str_contains($robotsMeta, 'noindex') && !str_contains($robotsMeta, 'max-image-preview')) { $robotsMeta .= ', max-image-preview:large'; } ?>
<meta name="robots" content="<?= e($robotsMeta) ?>">
<link rel="canonical" href="<?= e(base_url(current_path())) ?>">

<!-- Open Graph -->
<meta property="og:site_name" content="<?= e($siteName) ?>">
<meta property="og:title" content="<?= e($seo['title']) ?>">
<meta property="og:description" content="<?= e($seo['description']) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="en_KE">
<meta property="og:url" content="<?= e(base_url(current_path())) ?>">
<?php if (!empty($seo['og_image'])): ?>
<?php
$ogRelative = ltrim((string) parse_url((string) $seo['og_image'], PHP_URL_PATH), '/');
$ogFile = APP_ROOT . '/public_html/' . $ogRelative;
$ogSize = is_file($ogFile) ? getimagesize($ogFile) : false;
?>
<meta property="og:image" content="<?= e(base_url($seo['og_image'])) ?>">
<meta property="og:image:alt" content="<?= e($seo['title']) ?>">
<?php if ($ogSize): ?><meta property="og:image:width" content="<?= (int) $ogSize[0] ?>"><meta property="og:image:height" content="<?= (int) $ogSize[1] ?>"><?php endif; ?>
<?php endif; ?>

<!-- Twitter Card -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($seo['title']) ?>">
<meta name="twitter:description" content="<?= e($seo['description']) ?>">
<?php if (!empty($seo['og_image'])): ?><meta name="twitter:image" content="<?= e(base_url($seo['og_image'])) ?>"><?php endif; ?>

<?php $gsv = setting('seo', 'google_site_verification'); if ($gsv): ?>
<meta name="google-site-verification" content="<?= e($gsv) ?>">
<?php endif; ?>

<?php if (!empty($seo['preload_image'])): ?>
<link rel="preload" as="image" href="<?= e($seo['preload_image']) ?>"<?php if (!empty($seo['preload_srcset'])): ?> imagesrcset="<?= e($seo['preload_srcset']) ?>" imagesizes="<?= e($seo['preload_sizes'] ?? '100vw') ?>"<?php endif; ?> fetchpriority="high">
<?php endif; ?>

<link rel="icon" type="image/png" href="<?= asset('images/favicon.png') ?>">
<link rel="apple-touch-icon" href="<?= asset('images/favicon-192.png') ?>">
<link rel="manifest" href="<?= base_url('site.webmanifest') ?>">

<!-- Font Awesome: self-hosted subset of the icons the site uses (~15 KB
     instead of ~370 KB from the CDN). Rebuild it if you add a new icon name. -->
<link rel="preload" href="<?= base_url('assets/vendor/fontawesome/webfonts/fa-solid-900.woff2') ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= asset('vendor/fontawesome/icons.min.css') ?>">

<?= style_links() ?>


<!-- Local business structured data -->
<script type="application/ld+json">
<?php
$businessSchema = [
  '@context'=>'https://schema.org',
  '@type'=>'AutoRental',
  '@id'=>base_url('').'#organization',
  'name'=>$siteName,
  'url'=>base_url(''),
  'telephone'=>setting('general','phone_primary'),
  'email'=>setting('general','email'),
  'description'=>setting('seo','default_meta_description'),
  'image'=>$seo['og_image'] ? base_url($seo['og_image']) : null,
  'address'=>[
    '@type'=>'PostalAddress',
    'streetAddress'=>setting('general','address'),
    'addressLocality'=>setting('general','address_locality','Nairobi'),
    'addressCountry'=>setting('general','address_country','KE')
  ],
  'areaServed'=>[
    ['@type'=>'City','name'=>'Nairobi'],
    ['@type'=>'City','name'=>'Mombasa'],
    ['@type'=>'Country','name'=>'Kenya']
  ],
  'priceRange'=>setting('general','price_range'),
  'openingHours'=>setting('general','opening_hours'),
  'sameAs'=>array_values(array_filter([
    setting('general','facebook_url'),
    setting('general','instagram_url'),
    setting('general','twitter_url')
  ]))
];
$lat = setting('general','latitude');
$lng = setting('general','longitude');
if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
  $businessSchema['geo'] = ['@type'=>'GeoCoordinates','latitude'=>(float)$lat,'longitude'=>(float)$lng];
}
$businessSchema = array_filter($businessSchema, fn($v)=>$v!==null && $v!=='' && $v!==[]);
echo json_encode($businessSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
?>
</script>
<script type="application/ld+json">
<?= json_encode([
  '@context'=>'https://schema.org',
  '@type'=>'WebSite',
  '@id'=>base_url('').'#website',
  'url'=>base_url(''),
  'name'=>$siteName,
  'publisher'=>['@id'=>base_url('').'#organization'],
  'inLanguage'=>'en-KE'
], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>
</script>
</head>
<body>

<a class="skip-link" href="#main">Skip to main content</a>

<div class="topbar" role="region" aria-label="Contact details">
  <div class="container">
    <div class="topbar-contact">
      <a href="<?= e(tel_href(setting('general', 'phone_primary'))) ?>"><i class="fa-solid fa-phone"></i> <?= e(setting('general', 'phone_primary')) ?></a>
      <a href="mailto:<?= e(setting('general', 'email')) ?>"><i class="fa-solid fa-envelope"></i> <?= e(setting('general', 'email')) ?></a>
      <span><i class="fa-solid fa-clock"></i> <?= e(setting('general', 'working_hours')) ?></span>
    </div>
    <div class="topbar-social">
      <?php if ($u = setting('general', 'facebook_url')): ?><a href="<?= e($u) ?>" aria-label="Facebook" target="_blank" rel="noopener"><i class="fa-brands fa-facebook"></i></a><?php endif; ?>
      <?php if ($u = setting('general', 'instagram_url')): ?><a href="<?= e($u) ?>" aria-label="Instagram" target="_blank" rel="noopener"><i class="fa-brands fa-instagram"></i></a><?php endif; ?>
      <?php if ($u = setting('general', 'twitter_url')): ?><a href="<?= e($u) ?>" aria-label="X (Twitter)" target="_blank" rel="noopener"><i class="fa-brands fa-x-twitter"></i></a><?php endif; ?>
    </div>
  </div>
</div>

<header class="site-header">
  <div class="container">
    <a href="<?= base_url('/') ?>" class="brand">
      <span class="brand-mark"><i class="fa-solid fa-water"></i></span>
      <span class="brand-text"><?= e($siteName) ?></span>
    </a>
    <button class="nav-toggle" aria-label="Toggle navigation" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
    <nav class="main-nav">
      <ul>
        <li><a href="<?= base_url('/') ?>" class="<?= current_path() === '' ? 'active' : '' ?>"><?= e($w('nav_home_label', 'Home')) ?></a></li>
        <li><a href="<?= base_url('fleet') ?>" class="<?= str_starts_with(current_path(), 'fleet') ? 'active' : '' ?>"><?= e($w('nav_fleet_label', 'Fleet')) ?></a></li>
        <li><a href="<?= base_url('about') ?>" class="<?= current_path() === 'about' ? 'active' : '' ?>"><?= e($w('nav_about_label', 'About')) ?></a></li>
        <li><a href="<?= base_url('contact') ?>" class="<?= current_path() === 'contact' ? 'active' : '' ?>"><?= e($w('nav_contact_label', 'Contact')) ?></a></li>
        <?php if (CustomerAuth::check()): ?>
        <li><a href="<?= base_url('account/dashboard') ?>" class="<?= str_starts_with(current_path(), 'account') ? 'active' : '' ?>"><i class="fa-solid fa-user"></i> <?= e($w('nav_bookings_label', 'My Bookings')) ?></a></li>
        <?php else: ?>
        <li><a href="<?= base_url('track') ?>" class="<?= current_path() === 'track' ? 'active' : '' ?>"><?= e($w('nav_track_label', 'Track Booking')) ?></a></li>
        <?php endif; ?>
        <li><a href="<?= base_url('book') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-calendar-check"></i> <?= e($w('nav_book_now_label', 'Book Now')) ?></a></li>
      </ul>
    </nav>
  </div>
</header>

<main id="main">
<?php if (!empty($flashes)): ?>
  <div class="container mt-2">
    <?php foreach ($flashes as $type => $msg): ?>
      <div class="alert alert-<?= e($type === 'error' ? 'error' : 'success') ?>">
        <i class="fa-solid <?= $type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i> <?= e($msg) ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
