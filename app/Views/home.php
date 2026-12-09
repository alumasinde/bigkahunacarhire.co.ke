<?php view('layouts/header', ['seo' => $seo]); ?>

<?php
$heroCar = !empty($featuredCars) ? $featuredCars[0] : null;
$featuredCount = count($featuredCars);
$heroImage = $heroCar && !empty($heroCar['image_path']) ? base_url($heroCar['image_path']) : null;
$heroImagePath = $heroCar['image_path'] ?? null;
$icons = ['economy' => 'fa-car-side', 'suv' => 'fa-truck-monster', 'luxury' => 'fa-gem', 'van-minibus' => 'fa-van-shuttle'];
$w = static fn(string $key, string $default = ''): string => setting('website', $key, $default);
?>

<section class="bk-hero">
  <?php if ($heroImage): ?>
    <div class="bk-hero-bg" aria-hidden="true"><?= car_image_picture($heroImagePath, 'Car hire in Nairobi - ' . ($heroCar['name'] ?? 'Big Kahuna rental car'), ['sizes' => '100vw', 'width' => 1600, 'height' => 900, 'loading' => 'eager', 'fetchpriority' => 'high']) ?></div>
  <?php endif; ?>
  <div class="container">
    <div class="bk-hero-grid">
      <div class="bk-hero-copy">
        <span class="bk-hero-eyebrow"><?= e($w('hero_eyebrow')) ?></span>
        <h1><?= e($w('hero_title')) ?><br><em><?= e($w('hero_title_accent')) ?></em></h1>
        <p class="bk-hero-lead"><?= e(setting('general', 'tagline')) ?> <?= e($w('hero_lead')) ?></p>
        <div class="bk-hero-actions">
          <a href="<?= base_url('book') ?>" class="btn btn-primary"><i class="fa-solid fa-calendar-check"></i> <?= e($w('hero_book_label')) ?></a>
          <a href="<?= base_url('fleet') ?>" class="btn btn-outline"><i class="fa-solid fa-car"></i> <?= e($w('hero_fleet_label')) ?></a>
        </div>
        <div class="bk-hero-proof">
          <span><i class="fa-solid fa-circle-check"></i> <?= e($w('hero_proof_1')) ?></span>
          <span><i class="fa-solid fa-circle-check"></i> <?= e($w('hero_proof_2')) ?></span>
          <span><i class="fa-solid fa-circle-check"></i> <?= e($w('hero_proof_3')) ?></span>
        </div>
      </div>

      <div class="bk-hero-search">
        <div class="bk-hero-search-head">
          <div>
            <span><?= e($w('search_eyebrow')) ?></span>
            <h2><?= e($w('search_title')) ?></h2>
          </div>
          <i class="fa-solid fa-car-side" style="color:var(--bk-gold-dark);font-size:1.3rem"></i>
        </div>
        <form action="<?= base_url('fleet') ?>" method="get" class="bk-search-form">
          <div class="form-group">
            <label for="qs-category"><?= e($w('search_category_label')) ?></label>
            <select id="qs-category" name="category">
              <option value=""><?= e($w('search_any_category_label')) ?></option>
              <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat['slug']) ?>"><?= e($cat['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="qs-transmission"><?= e($w('search_transmission_label')) ?></label>
            <select id="qs-transmission" name="transmission">
              <option value=""><?= e($w('search_any_transmission_label')) ?></option>
              <?php foreach ($transmissionOptions as $transmission): ?>
                <option value="<?= e($transmission) ?>"><?= e(ucfirst($transmission)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="qs-seats"><?= e($w('search_seats_label')) ?></label>
            <select id="qs-seats" name="seats">
              <option value=""><?= e($w('search_any_seats_label')) ?></option>
              <?php foreach ($seatOptions as $seats): ?>
                <option value="<?= (int) $seats ?>"><?= (int) $seats ?>+</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="qs-price"><?= e($w('search_price_label')) ?></label>
            <select id="qs-price" name="max_price">
              <option value=""><?= e($w('search_any_price_label')) ?></option>
              <?php foreach ($priceOptions as $price): ?>
                <option value="<?= e((string) $price) ?>"><?= money($price) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary bk-search-submit"><i class="fa-solid fa-magnifying-glass"></i> <?= e($w('search_button_label')) ?></button>
        </form>
        <p class="bk-search-note"><?= e($w('search_note')) ?></p>
      </div>
    </div>
  </div>
</section>

<section class="bk-trust-strip" aria-label="<?= e(setting('general', 'site_name')) ?>">
  <div class="container">
    <div class="bk-trust-grid">
      <div class="bk-trust-item"><span class="bk-trust-icon"><i class="fa-solid fa-shield-halved"></i></span><div><strong><?= e($w('trust_1_title')) ?></strong><span><?= e($w('trust_1_text')) ?></span></div></div>
      <div class="bk-trust-item"><span class="bk-trust-icon"><i class="fa-solid fa-tag"></i></span><div><strong><?= e($w('trust_2_title')) ?></strong><span><?= e($w('trust_2_text')) ?></span></div></div>
      <div class="bk-trust-item"><span class="bk-trust-icon"><i class="fa-solid fa-location-dot"></i></span><div><strong><?= e($w('trust_3_title')) ?></strong><span><?= e($w('trust_3_text')) ?></span></div></div>
      <div class="bk-trust-item"><span class="bk-trust-icon"><i class="fa-solid fa-headset"></i></span><div><strong><?= e($w('trust_4_title')) ?></strong><span><?= e($w('trust_4_text')) ?></span></div></div>
    </div>
  </div>
</section>

<section class="bk-section">
  <div class="container">
    <div class="bk-section-head center">
      <span class="section-eyebrow"><?= e($w('categories_eyebrow')) ?></span>
      <h2><?= e($w('categories_title')) ?></h2>
      <p><?= e($w('categories_text')) ?></p>
    </div>
    <div class="bk-category-grid">
      <?php foreach ($categories as $cat): ?>
        <a href="<?= base_url('fleet?category=' . e($cat['slug'])) ?>" class="bk-category-card">
          <div class="bk-category-icon"><i class="fa-solid <?= $icons[$cat['slug']] ?? 'fa-car' ?>"></i></div>
          <h3><?= e($cat['name']) ?></h3>
          <?php if (!empty($cat['description'])): ?><p><?= e($cat['description']) ?></p><?php else: ?><p><?= e(sprintf('Browse available %s vehicles.', strtolower($cat['name']))) ?></p><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="bk-section bk-featured-section" style="background:var(--bk-cream)">
  <div class="container">
    <div class="bk-section-head bk-featured-head">
      <span class="section-eyebrow"><?= e($w('featured_eyebrow')) ?></span>
      <h2><?= e($w('featured_title')) ?></h2>
      <p><?= e($w('featured_text')) ?></p>
    </div>
    <div class="bk-fleet-grid bk-fleet-grid--<?= $featuredCount >= 3 ? 'many' : ($featuredCount === 2 ? 'pair' : 'single') ?>">
      <?php foreach ($featuredCars as $car): ?>
        <article class="bk-car-card" data-item-id="<?= (int) $car['id'] ?>">
          <a href="<?= base_url('fleet/' . e($car['slug'])) ?>" class="bk-car-media">
            <?php if (!empty($car['image_path'])): ?>
              <?= car_image_picture($car['image_path'], $car['name'] . ' car hire in Kenya', ['sizes' => '(max-width: 720px) 100vw, 33vw']) ?>
            <?php else: ?>
              <div class="car-card-placeholder"><i class="fa-solid fa-car"></i></div>
            <?php endif; ?>
            <span class="bk-car-badge"><?= e($w('featured_badge')) ?></span>
          </a>
          <div class="bk-car-body">
            <p class="bk-car-cat"><?= e($car['category_name'] ?? '') ?></p>
            <h3><?= e($car['name']) ?></h3>
            <div class="bk-car-specs">
              <span><i class="fa-solid fa-users"></i><?= (int) $car['seats'] ?> <?= e($w('spec_seats_label')) ?></span>
              <span><i class="fa-solid fa-gears"></i><?= e(ucfirst($car['transmission'])) ?></span>
              <span><i class="fa-solid fa-gas-pump"></i><?= e(ucfirst($car['fuel_type'])) ?></span>
            </div>
            <div class="bk-car-footer">
              <?php if (car_is_quote($car)): ?><div class="bk-car-price bk-car-price-quote"><small><?= e($w('price_quote_hint', 'Available for hire')) ?></small><strong><?= e($w('price_quote_label', 'Request a Quote')) ?></strong></div><?php else: ?><div class="bk-car-price"><small><?= e($w('price_from_label')) ?></small><strong><?= money($car['price_per_day']) ?></strong> <span><?= e($w('price_day_label')) ?></span></div><?php endif; ?>
              <a href="<?= base_url('fleet/' . e($car['slug'])) ?>" class="btn btn-dark btn-sm"><?= e($w('featured_view_label')) ?></a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <div class="text-center mt-2"><a href="<?= base_url('fleet') ?>" class="btn btn-primary"><?= e($w('featured_all_label')) ?> <i class="fa-solid fa-arrow-right"></i></a></div>
  </div>
</section>

<section class="bk-section bk-section-dark">
  <div class="container">
    <div class="bk-section-head center">
      <span class="section-eyebrow"><?= e($w('services_eyebrow')) ?></span>
      <h2><?= e($w('services_title')) ?></h2>
      <p><?= e($w('services_text')) ?></p>
    </div>
    <div class="bk-service-grid">
      <div class="bk-service-card"><div class="bk-service-icon"><i class="fa-solid fa-car"></i></div><h3><?= e($w('service_1_title')) ?></h3><p><?= e($w('service_1_text')) ?></p></div>
      <div class="bk-service-card"><div class="bk-service-icon"><i class="fa-solid fa-user-tie"></i></div><h3><?= e($w('service_2_title')) ?></h3><p><?= e($w('service_2_text')) ?></p></div>
      <div class="bk-service-card"><div class="bk-service-icon"><i class="fa-solid fa-plane-arrival"></i></div><h3><?= e($w('service_3_title')) ?></h3><p><?= e($w('service_3_text')) ?></p></div>
      <div class="bk-service-card"><div class="bk-service-icon"><i class="fa-solid fa-building"></i></div><h3><?= e($w('service_4_title')) ?></h3><p><?= e($w('service_4_text')) ?></p></div>
    </div>
  </div>
</section>

<?php if ($heroImage): ?>
<section class="bk-section">
  <div class="container bk-why">
    <div class="bk-why-panel">
      <div class="bk-section-head">
        <span class="section-eyebrow"><?= e($w('why_eyebrow')) ?></span>
        <h2><?= e($w('why_title')) ?></h2>
        <p><?= e($w('why_text')) ?></p>
      </div>
      <div class="bk-why-list">
        <div class="bk-why-item"><span class="bk-why-check"><i class="fa-solid fa-check"></i></span><div><strong><?= e($w('why_1_title')) ?></strong><span><?= e($w('why_1_text')) ?></span></div></div>
        <div class="bk-why-item"><span class="bk-why-check"><i class="fa-solid fa-check"></i></span><div><strong><?= e($w('why_2_title')) ?></strong><span><?= e($w('why_2_text')) ?></span></div></div>
        <div class="bk-why-item"><span class="bk-why-check"><i class="fa-solid fa-check"></i></span><div><strong><?= e($w('why_3_title')) ?></strong><span><?= e($w('why_3_text')) ?></span></div></div>
        <div class="bk-why-item"><span class="bk-why-check"><i class="fa-solid fa-check"></i></span><div><strong><?= e($w('why_4_title')) ?></strong><span><?= e($w('why_4_text')) ?></span></div></div>
      </div>
    </div>
    <div class="bk-why-visual">
      <?= car_image_picture($heroImagePath, $heroCar['name'] ?? 'Big Kahuna vehicle', ['sizes' => '(max-width: 900px) 100vw, 50vw']) ?>
      <div class="bk-why-stat"><strong><?= (int) $stats['car_count'] ?></strong><span><?= e($w('why_vehicle_count_label')) ?></span></div>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="bk-section" style="background:var(--bk-cream)">
  <div class="container">
    <div class="bk-section-head">
      <span class="section-eyebrow"><?= e($w('hero_eyebrow')) ?></span>
      <h2><?= e($w('locations_title')) ?></h2>
      <p><?= e($w('locations_text')) ?></p>
    </div>
    <div class="bk-location-grid">
      <?php foreach ($seoLocations as $location): ?>
        <a href="<?= base_url($location['page_key']) ?>" class="bk-location-card"><span class="bk-location-icon"><i class="fa-solid fa-location-dot"></i></span><span><strong><?= e($location['name']) ?> <?= e($w('location_car_hire_suffix')) ?></strong><small><?= e($location['intro']) ?></small></span><i class="fa-solid fa-arrow-right"></i></a>
      <?php endforeach; ?>
      <?php foreach ($seoAirports as $airport): ?>
        <a href="<?= base_url($airport['page_key']) ?>" class="bk-location-card"><span class="bk-location-icon"><i class="fa-solid fa-plane-arrival"></i></span><span><strong><?= e($airport['name']) ?> <?= e($w('location_car_hire_suffix')) ?></strong><small><?= e($airport['intro']) ?></small></span><i class="fa-solid fa-arrow-right"></i></a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="bk-section bk-section-dark">
  <div class="container">
    <div class="bk-section-head center">
      <span class="section-eyebrow"><?= e($w('steps_eyebrow')) ?></span>
      <h2><?= e($w('steps_title')) ?></h2>
      <p><?= e($w('steps_text')) ?></p>
    </div>
    <div class="bk-steps">
      <div class="bk-step"><span class="bk-step-num">01</span><div class="bk-step-icon"><i class="fa-solid fa-magnifying-glass"></i></div><h3><?= e($w('step_1_title')) ?></h3><p><?= e($w('step_1_text')) ?></p></div>
      <div class="bk-step"><span class="bk-step-num">02</span><div class="bk-step-icon"><i class="fa-solid fa-calendar-check"></i></div><h3><?= e($w('step_2_title')) ?></h3><p><?= e($w('step_2_text')) ?></p></div>
      <div class="bk-step"><span class="bk-step-num">03</span><div class="bk-step-icon"><i class="fa-solid fa-key"></i></div><h3><?= e($w('step_3_title')) ?></h3><p><?= e($w('step_3_text')) ?></p></div>
    </div>
  </div>
</section>

<?php if (!empty($testimonials)): ?>
<section class="bk-section">
  <div class="container">
    <div class="bk-section-head center">
      <span class="section-eyebrow"><?= e($w('testimonials_eyebrow')) ?></span>
      <h2><?= e($w('testimonials_title')) ?></h2>
    </div>
    <div class="bk-testimonial-grid">
      <?php foreach ($testimonials as $t): ?>
        <article class="bk-testimonial-card">
          <div class="bk-testimonial-stars"><?php for ($i = 0; $i < (int) $t['rating']; $i++): ?><i class="fa-solid fa-star"></i><?php endfor; ?></div>
          <p class="bk-testimonial-quote">&ldquo;<?= e($t['message']) ?>&rdquo;</p>
          <div class="bk-testimonial-author"><?= e($t['client_name']) ?></div>
          <?php if (!empty($t['client_role'])): ?><div class="bk-testimonial-role"><?= e($t['client_role']) ?></div><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if (!empty($reviewsData['enabled']) && (!empty($reviewsData['reviews']) || !empty($reviewsData['links']['google']) || !empty($reviewsData['links']['tripadvisor']))): ?>
<section class="bk-section bk-reviews-section"><div class="container">
<div class="bk-section-head center"><span class="section-eyebrow"><?= e($w('reviews_eyebrow')) ?></span><h2><?= e($w('reviews_title')) ?></h2><p><?= e($w('reviews_text')) ?></p></div>
<?php $overall=$reviewsData['summary']['overall']??['rating'=>0,'count'=>0]; ?>
<div class="bk-review-summary"><div class="bk-review-score"><strong><?= $overall['rating']>0?e(number_format((float)$overall['rating'],1)):'—' ?></strong><span><?= e($w('reviews_out_of_label')) ?></span></div><div class="bk-review-summary-copy"><div class="bk-review-stars"><?php for($i=1;$i<=5;$i++): ?><i class="fa-solid fa-star <?= $i<=round((float)$overall['rating'])?'is-on':'' ?>"></i><?php endfor; ?></div><strong><?= (int)$overall['count'] ?> <?= e($w('reviews_published_label')) ?><?= (int)$overall['count']===1?'':'s' ?></strong><span><?= e($w('reviews_across_sources_label')) ?></span></div><div class="bk-review-source-pills"><?php foreach(['google'=>'Google','tripadvisor'=>'Tripadvisor'] as $k=>$label):if(!empty($reviewsData['summary'][$k])):?><span><strong><?= e($label) ?></strong> <?= number_format((float)$reviewsData['summary'][$k]['rating'],1) ?> ★ · <?= (int)$reviewsData['summary'][$k]['count'] ?></span><?php endif;endforeach; ?></div></div>
<?php if(!empty($reviewsData['reviews'])):?><div class="bk-testimonial-grid bk-external-review-grid"><?php foreach($reviewsData['reviews'] as $r): ?><article class="bk-testimonial-card bk-external-review-card"><div class="bk-testimonial-stars"><?php for($i=0;$i<(int)$r['rating'];$i++):?><i class="fa-solid fa-star"></i><?php endfor;?></div><?php if($r['title']!==''):?><h3><?=e($r['title'])?></h3><?php endif;?><p class="bk-testimonial-quote">&ldquo;<?=e($r['comment'])?>&rdquo;</p><div class="bk-external-review-meta"><strong><?=e($r['reviewer_name'])?></strong><span><?=e(ucfirst($r['source']))?> · <?=e(date('d M Y',strtotime($r['review_date'])))?></span></div></article><?php endforeach;?></div><?php endif; ?>
<div class="bk-review-actions"><?php if(!empty($reviewsData['links']['google'])):?><a class="btn btn-outline" href="<?=e($reviewsData['links']['google'])?>" target="_blank" rel="noopener"><i class="fa-brands fa-google"></i> <?= e($w('reviews_google_button')) ?></a><?php endif;?><?php if(!empty($reviewsData['links']['tripadvisor'])):?><a class="btn btn-outline" href="<?=e($reviewsData['links']['tripadvisor'])?>" target="_blank" rel="noopener"><i class="fa-solid fa-plane"></i> <?= e($w('reviews_tripadvisor_button')) ?></a><?php endif;?><a class="btn btn-primary" href="<?=base_url('reviews')?>"><?= e($w('reviews_read_all_button')) ?> <i class="fa-solid fa-arrow-right"></i></a></div>
</div></section>
<?php endif; ?>

<section class="bk-cta">
  <div class="container">
    <h2><?= e($w('cta_title')) ?></h2>
    <p><?= e($w('cta_text')) ?></p>
    <a href="<?= base_url('book') ?>" class="btn btn-dark"><?= e($w('cta_button_label')) ?> <i class="fa-solid fa-arrow-right"></i></a>
  </div>
</section>

<?php view('layouts/footer'); ?>
<?php if (!empty($featuredCars)): ?>
<script>
(function(){
  if(typeof window.bkTrack!=='function')return;
  var items=<?= json_encode(array_map(static fn(array $car): array => [
      'item_id' => (string) $car['id'],
      'item_name' => (string) $car['name'],
      'item_category' => 'car_rental',
      'price' => car_is_quote($car) ? 0.0 : (float) $car['price_per_day'],
      'quantity' => 1,
  ], $featuredCars), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  window.bkTrack('view_item_list',{item_list_id:'featured_fleet',item_list_name:'Featured fleet',items:items});
  document.querySelectorAll('.bk-featured-section .bk-car-card').forEach(function(card){
    var id=card.getAttribute('data-item-id');
    var item=items.filter(function(i){return i.item_id===id;})[0];
    if(!item)return;
    card.querySelectorAll('a').forEach(function(link){
      link.addEventListener('click',function(){
        window.bkTrack('select_item',{item_list_id:'featured_fleet',item_list_name:'Featured fleet',items:[item]});
      });
    });
  });
})();
</script>
<?php endif; ?>
