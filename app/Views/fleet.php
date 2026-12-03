<?php view('layouts/header', ['seo' => $seo]); ?>
<?php $w = static fn(string $key, string $default = ''): string => setting('website', $key, $default); ?>

<div class="bk-page-hero">
  <div class="container">
    <h1><?= e($w('fleet_title')) ?></h1>
    <p><?= e($w('fleet_intro')) ?></p>
    <div class="breadcrumb"><a href="<?= base_url('/') ?>">Home</a> / Fleet</div>
  </div>
</div>

<section style="padding-top:0">
  <div class="container">
    <form action="<?= base_url('fleet') ?>" method="get" class="bk-fleet-filter">
      <div class="form-group"><label for="f-category">Category</label><select id="f-category" name="category"><option value="">All categories</option><?php foreach ($categories as $cat): ?><option value="<?= e($cat['slug']) ?>" <?= $filters['category'] === $cat['slug'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option><?php endforeach; ?></select></div>
      <div class="form-group"><label for="f-transmission">Transmission</label><select id="f-transmission" name="transmission"><option value="">Any</option><option value="automatic" <?= $filters['transmission'] === 'automatic' ? 'selected' : '' ?>>Automatic</option><option value="manual" <?= $filters['transmission'] === 'manual' ? 'selected' : '' ?>>Manual</option></select></div>
      <div class="form-group"><label for="f-seats">Minimum seats</label><select id="f-seats" name="seats"><option value="">Any</option><?php foreach ([4,5,7,14] as $s): ?><option value="<?= $s ?>" <?= $filters['seats'] == $s ? 'selected' : '' ?>><?= $s ?>+</option><?php endforeach; ?></select></div>
      <div class="form-group"><label for="f-price">Maximum price / day</label><select id="f-price" name="max_price"><option value="">Any</option><?php foreach ([5000,10000,15000,20000] as $p): ?><option value="<?= $p ?>" <?= $filters['max_price'] == $p ? 'selected' : '' ?>>KES <?= number_format($p) ?></option><?php endforeach; ?></select></div>
      <button type="submit" class="btn btn-primary"><i class="fa-solid fa-filter"></i> <?= e($w('fleet_filter_button')) ?></button>
    </form>

    <?php if (empty($cars)): ?>
      <div class="empty-state"><i class="fa-solid fa-car-side"></i><p><?= e($w('fleet_empty_message')) ?></p><a href="<?= base_url('fleet') ?>" class="btn btn-dark mt-2"><?= e($w('fleet_clear_filters_label')) ?></a></div>
    <?php else: ?>
      <h2 class="visually-hidden">Available cars</h2>
      <div class="bk-fleet-grid" style="margin-top:42px">
        <?php foreach ($cars as $car): ?>
          <article class="bk-car-card" data-item-id="<?= (int) $car['id'] ?>">
            <a href="<?= base_url('fleet/' . e($car['slug'])) ?>" class="bk-car-media">
              <?php if (!empty($car['image_path'])): ?><?= car_image_picture($car['image_path'], $car['name'] . ' car hire in Kenya', ['sizes' => '(max-width: 720px) 100vw, 33vw']) ?><?php else: ?><div class="car-card-placeholder"><i class="fa-solid fa-car"></i></div><?php endif; ?>
              <?php if (!empty($car['featured'])): ?><span class="bk-car-badge">Featured</span><?php endif; ?>
            </a>
            <div class="bk-car-body">
              <p class="bk-car-cat"><?= e($car['category_name'] ?? '') ?></p>
              <h3><?= e($car['name']) ?></h3>
              <div class="bk-car-specs"><span><i class="fa-solid fa-users"></i><?= (int) $car['seats'] ?> seats</span><span><i class="fa-solid fa-gears"></i><?= e(ucfirst($car['transmission'])) ?></span><span><i class="fa-solid fa-location-dot"></i><?= e($car['location']) ?></span></div>
              <div class="bk-car-footer"><?php if (car_is_quote($car)): ?><div class="bk-car-price bk-car-price-quote"><small><?= e($w('price_quote_hint', 'Available for hire')) ?></small><strong><?= e($w('price_quote_label', 'Request a Quote')) ?></strong></div><?php else: ?><div class="bk-car-price"><small>From</small><strong><?= money($car['price_per_day']) ?></strong> <span>/ day</span></div><?php endif; ?><a href="<?= base_url('fleet/' . e($car['slug'])) ?>" class="btn btn-dark btn-sm">View Car</a></div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php view('layouts/footer'); ?>
<?php if (!empty($cars)): ?>
<script>
(function(){
  if(typeof window.bkTrack!=='function')return;
  var items=<?= json_encode(array_map(static fn(array $car): array => [
      'item_id' => (string) $car['id'],
      'item_name' => (string) $car['name'],
      'item_category' => 'car_rental',
      'price' => car_is_quote($car) ? 0.0 : (float) $car['price_per_day'],
      'quantity' => 1,
  ], $cars), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  window.bkTrack('view_item_list',{item_list_id:'fleet',item_list_name:'Fleet',items:items});
  document.querySelectorAll('.bk-fleet-grid .bk-car-card').forEach(function(card){
    var id=card.getAttribute('data-item-id');
    var item=items.filter(function(i){return i.item_id===id;})[0];
    if(!item)return;
    card.querySelectorAll('a').forEach(function(link){
      link.addEventListener('click',function(){
        window.bkTrack('select_item',{item_list_id:'fleet',item_list_name:'Fleet',items:[item]});
      });
    });
  });
})();
</script>
<?php endif; ?>
