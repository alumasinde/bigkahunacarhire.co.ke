<?php view('admin/layout-header', ['seo' => $seo]); ?>

<div class="card">
  <form action="<?= base_url('admin/cars/save') ?>" method="post" enctype="multipart/form-data" data-image-upload data-limits='<?= e(json_encode(upload_limits())) ?>'>
    <?= csrf_field() ?>
    <?php if ($car): ?>
      <input type="hidden" name="id" value="<?= (int) $car['id'] ?>">
      <input type="hidden" name="existing_image" value="<?= e($car['image_path'] ?? '') ?>">
    <?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="name">Car Name</label>
        <input type="text" id="name" name="name" value="<?= e($car['name'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id">
          <option value="">-- None --</option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= (int) $cat['id'] ?>" <?= ($car['category_id'] ?? null) == $cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="brand">Brand</label>
        <input type="text" id="brand" name="brand" value="<?= e($car['brand'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="model">Model</label>
        <input type="text" id="model" name="model" value="<?= e($car['model'] ?? '') ?>" required>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="year">Year</label>
        <input type="number" id="year" name="year" min="1990" max="2030" value="<?= e((string) ($car['year'] ?? '')) ?>">
      </div>
      <?php $pricingMode = ($car['pricing_mode'] ?? 'fixed') === 'quote' ? 'quote' : 'fixed'; ?>
      <div class="form-group">
        <label for="pricing_mode">Pricing</label>
        <select id="pricing_mode" name="pricing_mode">
          <option value="fixed" <?= $pricingMode === 'fixed' ? 'selected' : '' ?>>Fixed daily price (shown on the website)</option>
          <option value="quote" <?= $pricingMode === 'quote' ? 'selected' : '' ?>>Request a Quote (price hidden)</option>
        </select>
        <small style="color:var(--color-text-faint);">With "Request a Quote", customers send their trip details and you set the price on the booking before they pay.</small>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group" id="price-per-day-group">
        <label for="price_per_day">Price / Day (KES) <span id="price-optional" style="font-weight:400;color:var(--color-text-faint);"<?= $pricingMode === 'quote' ? '' : ' hidden' ?>>— optional, internal guide only</span></label>
        <input type="number" id="price_per_day" name="price_per_day" step="0.01" min="0" value="<?= e((string) ($car['price_per_day'] ?? '')) ?>" <?= $pricingMode === 'fixed' ? 'required' : '' ?>>
      </div>
    </div>
    <script>
    (function(){
      var mode=document.getElementById('pricing_mode'),price=document.getElementById('price_per_day'),hint=document.getElementById('price-optional');
      if(!mode||!price)return;
      mode.addEventListener('change',function(){var quote=mode.value==='quote';price.required=!quote;if(hint)hint.hidden=!quote;});
    })();
    </script>

    <?php if (Auth::can('partners.manage')):
      $partnerList = PartnerService::make()->all();
      $ownerId = (int)($car['partner_id'] ?? 0); ?>
    <div class="form-row">
      <div class="form-group">
        <label for="partner_id">Owner</label>
        <select id="partner_id" name="partner_id">
          <option value="">Big Kahuna (own car)</option>
          <?php foreach ($partnerList as $pp): if (!$pp['is_active'] && (int)$pp['id'] !== $ownerId) continue; ?>
            <option value="<?= (int)$pp['id'] ?>" data-commission="<?= e((string)$pp['default_commission_pct']) ?>" <?= $ownerId === (int)$pp['id'] ? 'selected' : '' ?>><?= e(PartnerService::fullName($pp)) ?> (partner)</option>
          <?php endforeach; ?>
        </select>
        <small style="color:var(--color-text-faint);">For a partner's car, the owner is paid their share from <a href="<?= base_url('admin/partners') ?>">Partners</a>. Customers never see the owner.</small>
      </div>
      <div class="form-group" id="partner-commission-group"<?= $ownerId ? '' : ' hidden' ?>>
        <label for="partner_commission_pct">Big Kahuna commission on this car (%)</label>
        <input type="number" id="partner_commission_pct" name="partner_commission_pct" min="0" max="100" step="0.5" value="<?= e((string)($car['partner_commission_pct'] ?? '')) ?>" placeholder="Partner default">
        <small style="color:var(--color-text-faint);">Leave empty to use the partner's default. Changes apply to bookings not yet completed; finished bookings keep their deal.</small>
      </div>
    </div>
    <script>
    (function(){
      var s=document.getElementById('partner_id'),g=document.getElementById('partner-commission-group'),i=document.getElementById('partner_commission_pct');
      if(!s)return;
      function sync(){var o=s.options[s.selectedIndex];g.hidden=!s.value;if(i)i.placeholder=s.value&&o.dataset.commission?('Partner default: '+o.dataset.commission+'%'):'Partner default';}
      s.addEventListener('change',sync);sync();
    })();
    </script>
    <?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="chauffeur_fee_per_day">Chauffeur Fee / Day (KES)</label>
        <input type="number" id="chauffeur_fee_per_day" name="chauffeur_fee_per_day" step="0.01" min="0" value="<?= e((string) ($car['chauffeur_fee_per_day'] ?? '')) ?>" placeholder="Leave blank to use the location rate / sitewide default">
        <small style="color:var(--color-text-faint);">Only applies when a customer books "With Chauffeur." Leave blank to fall back to this car's <a href="<?= base_url('admin/chauffeur-rates') ?>">location rate</a>, or the sitewide default.</small>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="transmission">Transmission</label>
        <select id="transmission" name="transmission">
          <option value="automatic" <?= ($car['transmission'] ?? '') === 'automatic' ? 'selected' : '' ?>>Automatic</option>
          <option value="manual" <?= ($car['transmission'] ?? '') === 'manual' ? 'selected' : '' ?>>Manual</option>
        </select>
      </div>
      <div class="form-group">
        <label for="fuel_type">Fuel Type</label>
        <select id="fuel_type" name="fuel_type">
          <?php foreach (['petrol','diesel','hybrid','electric'] as $fuel): ?>
            <option value="<?= $fuel ?>" <?= ($car['fuel_type'] ?? '') === $fuel ? 'selected' : '' ?>><?= ucfirst($fuel) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="seats">Seats</label>
        <input type="number" id="seats" name="seats" min="1" max="30" value="<?= e((string) ($car['seats'] ?? 4)) ?>" required>
      </div>
      <div class="form-group">
        <label for="doors">Doors</label>
        <input type="number" id="doors" name="doors" min="1" max="6" value="<?= e((string) ($car['doors'] ?? 4)) ?>">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="plate_number">Plate Number</label>
        <input type="text" id="plate_number" name="plate_number" value="<?= e($car['plate_number'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label for="location">Location</label>
        <input type="text" id="location" name="location" value="<?= e($car['location'] ?? 'Nairobi') ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="status">Status</label>
      <select id="status" name="status">
        <?php if (($car['status'] ?? '') === 'booked'): ?>
          <option value="booked" selected>On hire (set by handover)</option>
        <?php endif; ?>
        <?php
          // New cars start as drafts so they stay hidden until they're ready.
          $currentStatus = $car['status'] ?? 'draft';
          $statusLabels = ['draft' => 'Draft (hidden from the website)', 'available' => 'Available', 'maintenance' => 'Maintenance', 'retired' => 'Retired'];
        ?>
        <?php foreach ($statusLabels as $st => $label): ?>
          <option value="<?= $st ?>" <?= $currentStatus === $st ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if ($car && $car['status'] === 'draft'): ?>
        <small style="display:block;margin:6px 0;"><i class="fa-solid fa-eye-slash"></i> This car is a draft and customers can't see it. <a href="<?= base_url('fleet/' . e($car['slug'])) ?>" target="_blank" rel="noopener">Preview its page</a>, then set the status to Available to publish it.</small>
      <?php endif; ?>
      <small style="color:var(--color-text-faint);">"Draft" keeps a car off the website while you add photos and details. "On hire" is set automatically when you check a car out on the Handover screen, and cleared when you record its return. Customers can still book an on-hire car for other dates.</small>
    </div>

    <div class="form-group">
      <label><input type="checkbox" name="featured" value="1" style="width:auto;" <?= !empty($car['featured']) ? 'checked' : '' ?>> Feature this car on the homepage</label>
    </div>

    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description"><?= e($car['description'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="image">Cover Photo</label>
      <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" data-compress>
      <small style="color:var(--color-text-faint);">This is the main photo shown on fleet cards and listings.</small>
      <?php if (!empty($car['image_path'])): ?>
        <img src="<?= e(car_image_best_variant($car['image_path'], 480)) ?>" alt="" style="max-width:180px;border-radius:8px;margin-top:8px;">
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="gallery_images">Additional Gallery Photos</label>
      <input type="file" id="gallery_images" name="gallery_images[]" accept="image/jpeg,image/png,image/webp" data-compress multiple <?= !$car ? 'disabled title="Save the car first, then add gallery photos"' : '' ?>>
      <small style="color:var(--color-text-faint);">Select multiple photos to add them to this car's gallery, shown on its detail page. Phone and WhatsApp photos of any size are fine: they are compressed automatically before upload.</small>

      <?php if (!empty($gallery)): ?>
        <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:12px;">
          <?php foreach ($gallery as $img): ?>
            <div style="position:relative;">
              <img src="<?= e(car_image_best_variant($img['image_path'], 480)) ?>" alt="" style="width:110px;height:80px;object-fit:cover;border-radius:8px;">
              <button type="submit" form="delete-photo-<?= (int) $img['id'] ?>" class="btn btn-danger btn-sm" style="position:absolute;top:-8px;right:-8px;padding:2px 8px;border-radius:50%;" aria-label="Remove photo"><i class="fa-solid fa-xmark"></i></button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php elseif ($car): ?>
        <p style="color:var(--color-text-faint);font-size:0.85rem;margin-top:8px;">No extra gallery photos yet.</p>
      <?php endif; ?>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="meta_title">SEO Meta Title</label>
        <input type="text" id="meta_title" name="meta_title" value="<?= e($car['meta_title'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label for="meta_description">SEO Meta Description</label>
        <input type="text" id="meta_description" name="meta_description" value="<?= e($car['meta_description'] ?? '') ?>">
      </div>
    </div>

    <p id="car-upload-status" class="card-muted-text" role="status" aria-live="polite" data-upload-status hidden></p>
    <button type="submit" class="btn btn-primary" id="car-save-btn" data-save-button><i class="fa-solid fa-floppy-disk"></i> Save Car</button>
    <a href="<?= base_url('admin/cars') ?>" class="btn btn-outline">Cancel</a>
  </form>

  <?php /* Photo delete forms live outside the car form: forms cannot be nested. */ ?>
  <?php foreach ($gallery ?? [] as $img): ?>
    <form id="delete-photo-<?= (int) $img['id'] ?>" action="<?= base_url('admin/cars/images/' . (int) $img['id'] . '/delete') ?>" method="post" hidden onsubmit="return confirm('Remove this photo?');">
      <?= csrf_field() ?>
    </form>
  <?php endforeach; ?>
</div>
<script src="<?= asset('js/admin-image-upload.js') ?>"></script>

<?php view('admin/layout-footer'); ?>
