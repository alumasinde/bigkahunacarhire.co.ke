<?php view('layouts/header', ['seo' => $seo]); ?>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>

<?php
// Per-car structured data — lets Google show price/availability directly
// in search results for this listing, not just the sitewide business info.
$isQuote = car_is_quote($car);
// The car's status says what it is doing *now* ('booked' = out on hire).
// Bookings are checked by date, so a car on hire can still be booked for
// other dates; only maintenance/retired cars cannot be booked at all.
$isBookable = in_array($car['status'], ['available', 'booked'], true);
$availabilitySchema = $isBookable ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
$carJsonLd = [
    '@context'               => 'https://schema.org',
    '@type'                  => 'Car',
    'name'                   => $car['name'],
    'brand'                  => ['@type' => 'Brand', 'name' => $car['brand']],
    'model'                  => $car['model'],
    'vehicleModelDate'       => (string) $car['year'],
    'vehicleTransmission'    => $car['transmission'],
    'fuelType'                => $car['fuel_type'],
    'vehicleSeatingCapacity' => (int) $car['seats'],
    'numberOfDoors'          => (int) $car['doors'],
    'description'            => $car['description'] ?: ($car['name'] . ' ' . $w('vehicle_default_description')),
    'offers'                 => [
        '@type'         => 'Offer',
        'priceCurrency' => setting('general', 'currency', 'KES'),
        'price'         => (string) $car['price_per_day'],
        'availability'  => $availabilitySchema,
        'url'           => base_url('fleet/' . $car['slug']),
    ],
];
if ($isQuote) {
    // No published price: an Offer without a price is invalid structured data.
    unset($carJsonLd['offers']);
}
if (!empty($car['image_path'])) {
    $carJsonLd['image'] = car_image_url($car['image_path']);
}
?>
<script type="application/ld+json"><?= json_encode($carJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>

<?php if (!empty($isDraftPreview)): ?>
<div class="bk-draft-preview" role="note">
  <div class="container"><i class="fa-solid fa-eye-slash"></i> <strong>Draft preview.</strong> Only signed-in staff can see this page. Customers get "not found" until you set the status to Available. <a href="<?= base_url('admin/cars/' . (int) $car['id'] . '/edit') ?>">Edit car</a></div>
</div>
<?php endif; ?>
<div class="bk-detail-hero">
  <div class="container">
    <div class="breadcrumb"><a href="<?= base_url('/') ?>"><?= e($w('nav_home_label','Home')) ?></a> <span aria-hidden="true">/</span> <a href="<?= base_url('fleet') ?>"><?= e($w('nav_fleet_label','Fleet')) ?></a> <span aria-hidden="true">/</span> <span><?= e($car['name']) ?></span></div>
    <h1><?= e($car['name']) ?></h1>
  </div>
</div>

<section>
  <div class="container bk-detail-grid">
    <div class="bk-detail-copy">
      <div class="bk-detail-main-photo">
        <?php if (!empty($car['image_path'])): ?>
          <img id="car-main-photo" src="<?= e(car_image_url($car['image_path'])) ?>" <?php $mainSrcset = car_image_srcset($car['image_path']); ?><?= ($mainSrcset !== '' ? 'srcset="' . e($mainSrcset) . '" sizes="(max-width: 900px) 100vw, 60vw" ' : '') ?>alt="<?= e($car['name']) ?> car hire in <?= e($car['location'] ?? 'Kenya') ?>" width="1200" height="750" fetchpriority="high" decoding="async">
        <?php else: ?>
          <div id="car-main-photo-placeholder" class="car-detail-placeholder"><i class="fa-solid fa-car"></i></div>
        <?php endif; ?>
      </div>

      <?php if (!empty($gallery)): ?>
        <div class="bk-detail-gallery">
          <?php if (!empty($car['image_path'])): ?><img src="<?= e(car_image_best_variant($car['image_path'], 480)) ?>" alt="" loading="lazy" decoding="async" class="car-gallery-thumb active" data-src="<?= e(car_image_url($car['image_path'])) ?>" data-srcset="<?= e(car_image_srcset($car['image_path'])) ?>"><?php endif; ?>
          <?php foreach ($gallery as $img): ?><img src="<?= e(car_image_best_variant($img['image_path'], 480)) ?>" alt="" loading="lazy" decoding="async" class="car-gallery-thumb" data-src="<?= e(car_image_url($img['image_path'])) ?>" data-srcset="<?= e(car_image_srcset($img['image_path'])) ?>"><?php endforeach; ?>
        </div>
        <script>
        document.querySelectorAll('.car-gallery-thumb').forEach(function (thumb) {
          thumb.addEventListener('click', function () {
            var main = document.getElementById('car-main-photo');
            if (main) { main.src = thumb.dataset.src; if (thumb.dataset.srcset) { main.srcset = thumb.dataset.srcset; } else { main.removeAttribute('srcset'); } }
            document.querySelectorAll('.car-gallery-thumb').forEach(function (t) { t.classList.remove('active'); });
            thumb.classList.add('active');
          });
        });
        </script>
      <?php endif; ?>

      <h2><?= e($w('vehicle_overview_title')) ?></h2>
      <p><?= nl2br(e($car['description'] ?: $w('vehicle_default_description'))) ?></p>

      <div class="bk-detail-specs">
        <div class="bk-detail-spec"><i class="fa-solid fa-users"></i><div><span>Seats</span><strong><?= (int) $car['seats'] ?></strong></div></div>
        <div class="bk-detail-spec"><i class="fa-solid fa-door-closed"></i><div><span>Doors</span><strong><?= (int) $car['doors'] ?></strong></div></div>
        <div class="bk-detail-spec"><i class="fa-solid fa-gears"></i><div><span>Transmission</span><strong><?= e(ucfirst($car['transmission'])) ?></strong></div></div>
        <div class="bk-detail-spec"><i class="fa-solid fa-gas-pump"></i><div><span>Fuel type</span><strong><?= e(ucfirst($car['fuel_type'])) ?></strong></div></div>
        <div class="bk-detail-spec"><i class="fa-solid fa-calendar"></i><div><span>Year</span><strong><?= e((string) $car['year']) ?></strong></div></div>
        <div class="bk-detail-spec"><i class="fa-solid fa-location-dot"></i><div><span>Location</span><strong><?= e($car['location']) ?></strong></div></div>
      </div>
    </div>

    <div class="bk-detail-booking">
      <p class="bk-car-cat"><?= e($car['category_name'] ?? '') ?></p>
      <?php if ($isQuote): ?>
        <div class="bk-detail-price bk-detail-price-quote"><small><?= e($w('vehicle_quote_title', 'Pricing on request')) ?></small><?= e($w('price_quote_label', 'Request a Quote')) ?></div>
        <p class="bk-detail-quote-text"><?= e($w('vehicle_quote_text', 'Rates depend on your dates, route and whether you need a chauffeur. Send your trip details and we will reply with a quotation.')) ?></p>
      <?php else: ?>
        <div class="bk-detail-price"><small><?= e($w('vehicle_daily_rate_label')) ?></small><?= money($car['price_per_day']) ?></div>
        <?php $chauffeurFee = CarService::make()->effectiveChauffeurFee($car); ?>
        <?php if ($chauffeurFee > 0): ?><p class="status-text"><i class="fa-solid fa-id-badge"></i> <?= e($w('vehicle_chauffeur_prefix')) ?> +<?= money($chauffeurFee) ?>/day</p><?php endif; ?>
        <?php $tiers = PricingService::make()->longRentalTiers(); if ($tiers): ?><p class="status-text bk-long-rental-note"><i class="fa-solid fa-tags"></i> <?= e(implode(' · ', array_map(static fn($t) => 'Save ' . rtrim(rtrim(number_format($t['percent'], 2), '0'), '.') . '% on ' . $t['min_days'] . '+ days', array_reverse($tiers)))) ?></p><?php endif; ?>
      <?php endif; ?>
      <div class="bk-status"><span><?= e($w('vehicle_availability_label')) ?></span><strong class="<?= $isBookable ? 'status-available' : 'status-unavailable' ?>"><?= e($isBookable ? 'Available to book' : 'Temporarily unavailable') ?></strong></div>
      <?php if ($car['status'] === 'booked'): ?><p class="status-text bk-status-note"><i class="fa-solid fa-circle-info"></i> Currently on hire — choose your dates to check availability.</p><?php endif; ?>
      <?php $waNumber = setting('general', 'whatsapp_number'); ?>
      <?php if ($isQuote): ?>
        <a href="<?= base_url('book?car=' . (int) $car['id']) ?>" class="btn btn-primary btn-block"><i class="fa-solid fa-calendar-check"></i> <?= e($w('vehicle_request_booking_button', 'Request a Booking')) ?></a>
        <?php if ($waNumber !== ''): ?>
          <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= urlencode($w('vehicle_quote_whatsapp_text', 'Hi, please send me a quote for the') . ' ' . $car['name'] . '.') ?>" target="_blank" rel="noopener" class="btn btn-outline btn-on-light btn-block mt-2"><i class="fa-solid fa-file-invoice"></i> <?= e($w('vehicle_quote_button', 'Get a Quote')) ?></a>
        <?php else: ?>
          <a href="<?= base_url('contact') ?>" class="btn btn-outline btn-on-light btn-block mt-2"><i class="fa-solid fa-file-invoice"></i> <?= e($w('vehicle_quote_button', 'Get a Quote')) ?></a>
        <?php endif; ?>
      <?php else: ?>
        <a href="<?= base_url('book?car=' . (int) $car['id']) ?>" class="btn btn-primary btn-block" id="car-book-link"><i class="fa-solid fa-calendar-check"></i> <?= e($w('vehicle_book_button')) ?></a>
        <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= urlencode($w('vehicle_whatsapp_interest') . ' ' . $car['name']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-on-light btn-block mt-2"><i class="fa-brands fa-whatsapp"></i> <?= e($w('vehicle_whatsapp_button')) ?></a>
      <?php endif; ?>
      <?php if (setting('booking', 'car_calendar_enabled', '0') === '1' && empty($isDraftPreview) && $car['status'] !== 'retired'): ?>
      <div class="car-calendar" id="car-calendar" data-url="<?= e((string) parse_url(base_url('fleet/' . $car['slug'] . '/availability'), PHP_URL_PATH)) ?>" data-book-url="<?= e(base_url('book?car=' . (int) $car['id'])) ?>" hidden>
        <div class="car-calendar-head">
          <button type="button" class="car-calendar-nav" data-cal-prev aria-label="Previous month"><i class="fa-solid fa-chevron-left"></i></button>
          <strong>Availability</strong>
          <button type="button" class="car-calendar-nav" data-cal-next aria-label="Next month"><i class="fa-solid fa-chevron-right"></i></button>
        </div>
        <div class="car-calendar-months" data-cal-months></div>
        <div class="car-calendar-legend"><span><i class="is-free"></i> Free</span><span><i class="is-partial"></i> Part day</span><span><i class="is-booked"></i> Booked</span></div>
        <small>Tap a free date to start your booking. Final availability is confirmed when you book.</small>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php
$vehicleUrl = base_url('fleet/' . $car['slug']);
$vehicleName = $car['name'];
$vehicleImage = !empty($car['image_path']) ? car_image_url($car['image_path']) : null;
$vehicleSchema = [
  '@context' => 'https://schema.org',
  '@type' => 'Product',
  '@id' => $vehicleUrl . '#product',
  'name' => $vehicleName,
  'description' => strip_tags((string)($car['description'] ?: $seo['description'])),
  'url' => $vehicleUrl,
  'image' => $vehicleImage,
  'brand' => ['@type'=>'Brand','name'=>setting('general','site_name')],
  'category' => $car['category_name'] ?? null,
  'offers' => [
    '@type' => 'Offer',
    'url' => $vehicleUrl,
    'priceCurrency' => setting('general','currency','KES'),
    'price' => (string)$car['price_per_day'],
    'availability' => $availabilitySchema,
    'itemCondition' => 'https://schema.org/UsedCondition',
  ],
  'additionalProperty' => array_values(array_filter([
    ['@type'=>'PropertyValue','name'=>'Seats','value'=>(string)$car['seats']],
    ['@type'=>'PropertyValue','name'=>'Transmission','value'=>(string)$car['transmission']],
    ['@type'=>'PropertyValue','name'=>'Fuel type','value'=>(string)$car['fuel_type']],
    ['@type'=>'PropertyValue','name'=>'Doors','value'=>(string)$car['doors']],
    !empty($car['year']) ? ['@type'=>'PropertyValue','name'=>'Year','value'=>(string)$car['year']] : null,
  ])),
];
if (!$vehicleImage) unset($vehicleSchema['image']);
if ($isQuote) unset($vehicleSchema['offers']);
if (!$vehicleSchema['category']) unset($vehicleSchema['category']);
?>
<?php if (!$isQuote): // Product rich results require an offer with a price ?><script type="application/ld+json"><?= json_encode($vehicleSchema, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?></script><?php endif; ?>

<script type="application/ld+json">
<?= json_encode([
  '@context'=>'https://schema.org',
  '@type'=>'BreadcrumbList',
  'itemListElement'=>[
    ['@type'=>'ListItem','position'=>1,'name'=>$w('nav_home_label','Home'),'item'=>base_url('')],
    ['@type'=>'ListItem','position'=>2,'name'=>$w('nav_fleet_label','Fleet'),'item'=>base_url('fleet')],
    ['@type'=>'ListItem','position'=>3,'name'=>$car['name'],'item'=>$vehicleUrl],
  ]
], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>
</script>
<?php if (setting('booking', 'car_calendar_enabled', '0') === '1' && empty($isDraftPreview)): ?><script src="<?= asset('js/car-calendar.js') ?>" defer></script><?php endif; ?>
<?php view('layouts/footer'); ?>
<script>
(function(){
  if(typeof window.bkTrack!=='function')return;
  window.bkTrack('view_item',{currency:<?= json_encode(setting('general','currency','KES')) ?>,value:<?= json_encode($isQuote ? 0.0 : (float)$car['price_per_day']) ?>,items:[{item_id:<?= json_encode((string)$car['id']) ?>,item_name:<?= json_encode((string)$car['name']) ?>,item_category:'car_rental',price:<?= json_encode($isQuote ? 0.0 : (float)$car['price_per_day']) ?>,quantity:1}]});
})();
</script>
