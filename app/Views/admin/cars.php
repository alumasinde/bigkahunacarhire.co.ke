<?php view('admin/layout-header', ['seo' => $seo]); ?>

<div class="card">
  <div class="card-header">
    <h2>Fleet (<?= count($cars) ?>)</h2>
    <?php if (Auth::can('cars.manage')): ?>
      <a href="<?= base_url('admin/cars/new') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> Add Car</a>
    <?php endif; ?>
  </div>

  <?php if (empty($cars)): ?>
    <p style="color:var(--color-text-faint);">No cars added yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Car</th><th>Category</th><th>Price/Day</th><th>Status</th><th>On website</th><th>Featured</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($cars as $car): ?>
            <tr>
              <td><?= e($car['name']) ?><br><small style="color:var(--color-text-faint);"><?= e($car['plate_number'] ?? '') ?></small></td>
              <td><?= e($car['category_name'] ?? '—') ?></td>
              <td><?= car_is_quote($car) ? '<span class="badge badge-pending">Quote</span>' : money($car['price_per_day']) ?></td>
              <td><span class="badge badge-<?= e($car['status']) ?>"><?= e($car['status'] === 'booked' ? 'On hire' : ucfirst($car['status'])) ?></span><?php if ($car['status'] === 'draft'): ?><br><a href="<?= base_url('fleet/' . e($car['slug'])) ?>" target="_blank" rel="noopener" style="font-size:.78rem;">Preview</a><?php endif; ?></td>
              <td>
                <?php $live = !in_array($car['status'], ['draft', 'retired'], true); $canToggle = in_array($car['status'], ['available', 'draft'], true); ?>
                <?php if (Auth::can('cars.manage') && $canToggle): ?>
                  <form action="<?= base_url('admin/cars/' . (int) $car['id'] . '/visibility') ?>" method="post" class="car-visibility-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="car-visibility-switch" role="switch" aria-checked="<?= $live ? 'true' : 'false' ?>"
                      aria-label="<?= e($car['name']) ?> on website" title="<?= $live ? 'Live: click to hide (move to draft)' : 'Draft: click to put live' ?>">
                      <span class="car-visibility-track"><span class="car-visibility-knob"></span></span>
                      <span class="car-visibility-text"><?= $live ? 'Live' : 'Draft' ?></span>
                    </button>
                  </form>
                <?php else: ?>
                  <span class="car-visibility-switch is-locked<?= $live ? ' is-on' : '' ?>" title="<?= e($car['status'] === 'booked' ? 'On hire: the switch unlocks when the car is returned' : ($canToggle ? '' : 'Status is ' . $car['status'] . '; change it on the car page')) ?>">
                    <span class="car-visibility-track" aria-hidden="true"><span class="car-visibility-knob"></span></span>
                    <span class="car-visibility-text"><?= $live ? 'Live' : ($car['status'] === 'retired' ? 'Hidden' : 'Draft') ?></span>
                  </span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (Auth::can('cars.manage')): ?>
                  <form action="<?= base_url('admin/cars/' . (int) $car['id'] . '/featured') ?>" method="post" class="car-visibility-form">
                    <?= csrf_field() ?>
                    <button type="submit" class="car-visibility-switch is-featured" role="switch" aria-checked="<?= $car['featured'] ? 'true' : 'false' ?>"
                      aria-label="<?= e($car['name']) ?> featured on homepage" title="<?= $car['featured'] ? 'Featured: click to remove from the homepage' : 'Click to feature on the homepage' ?>">
                      <span class="car-visibility-track"><span class="car-visibility-knob"></span></span>
                      <span class="car-visibility-text"><?= $car['featured'] ? 'Yes' : 'No' ?></span>
                    </button>
                  </form>
                <?php else: ?>
                  <?= $car['featured'] ? '<i class="fa-solid fa-star" style="color:var(--color-accent-500);"></i>' : '—' ?>
                <?php endif; ?>
              </td>
              <td>
                <?php if (Auth::can('cars.manage')): ?>
                  <a href="<?= base_url('admin/cars/' . (int) $car['id'] . '/edit') ?>" class="btn btn-outline btn-sm">Edit</a>
                  <form action="<?= base_url('admin/cars/' . (int) $car['id'] . '/delete') ?>" method="post" style="display:inline;" onsubmit="return confirm('Delete this car?');">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php view('admin/layout-footer'); ?>
