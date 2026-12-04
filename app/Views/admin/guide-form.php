<?php view('admin/layout-header', ['seo' => $seo]);
$g = $guide ?? [];
$selected = GuideService::carIds((string) ($g['related_car_ids'] ?? ''));
$publishedAt = !empty($g['published_at']) ? date('Y-m-d\TH:i', strtotime($g['published_at'])) : '';
?>

<div class="card">
  <form action="<?= base_url('admin/guides/save') ?>" method="post" enctype="multipart/form-data" data-image-upload data-limits='<?= e(json_encode(upload_limits())) ?>'>
    <?= csrf_field() ?>
    <?php if ($id): ?><input type="hidden" name="id" value="<?= (int) $id ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group">
        <label for="title">Title</label>
        <input type="text" id="title" name="title" maxlength="190" required value="<?= e($g['title'] ?? '') ?>" placeholder="Nairobi to Maasai Mara by car: the complete guide">
      </div>
      <div class="form-group">
        <label for="slug">Web address</label>
        <input type="text" id="slug" name="slug" maxlength="190" value="<?= e($g['slug'] ?? '') ?>" placeholder="made from the title if empty">
        <small style="color:var(--color-text-faint);"><?= e(base_url('guides/')) ?><strong><?= e($g['slug'] ?? '…') ?></strong>. Changing it after publishing breaks old links.</small>
      </div>
    </div>

    <div class="form-group">
      <label for="excerpt">Summary <span style="font-weight:400;color:var(--color-text-faint);">shown on the guides list and under the title (max 300 characters)</span></label>
      <textarea id="excerpt" name="excerpt" maxlength="300" rows="2"><?= e($g['excerpt'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
      <label for="body">Guide text</label>
      <textarea id="body" name="body" rows="22" style="font-family:ui-monospace,Consolas,monospace;font-size:.9rem;"><?= e($g['body'] ?? '') ?></textarea>
      <small style="color:var(--color-text-faint);display:block;margin-top:6px;">Formatting: <code>## Heading</code>, <code>### Smaller heading</code>, <code>- bullet</code>, <code>1. numbered</code>, <code>**bold**</code>, <code>[link text](/fleet)</code> or <code>[text](https://…)</code>, <code>&gt; tip box</code>. Leave a blank line between paragraphs.</small>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="cover_image">Cover photo</label>
        <input type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp" data-compress>
          <p class="card-muted-text" role="status" aria-live="polite" data-upload-status hidden></p>
        <small style="color:var(--color-text-faint);">Landscape, at least 1200 px wide. Fast WebP versions are made automatically.</small>
        <?php if (!empty($g['cover_image'])): ?>
          <div style="margin-top:8px;"><img src="<?= e(car_image_url($g['cover_image'])) ?>" alt="" style="max-width:220px;border-radius:8px;"><br>
          <label style="font-weight:400;"><input type="checkbox" name="remove_cover" value="1" style="width:auto;"> Remove cover photo</label></div>
        <?php endif; ?>
      </div>
      <div class="form-group">
        <label for="related_car_ids">Cars to recommend <span style="font-weight:400;color:var(--color-text-faint);">up to 6; Ctrl/Cmd-click to pick several</span></label>
        <select id="related_car_ids" name="related_car_ids[]" multiple size="6">
          <?php foreach ($cars as $car): ?>
            <option value="<?= (int) $car['id'] ?>" <?= in_array((int) $car['id'], $selected, true) ? 'selected' : '' ?>><?= e($car['name']) ?> (<?= (int) $car['seats'] ?> seats)</option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="meta_title">Google title <span style="font-weight:400;color:var(--color-text-faint);">optional, about 60 characters</span></label>
        <input type="text" id="meta_title" name="meta_title" maxlength="190" value="<?= e($g['meta_title'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label for="meta_description">Google description <span style="font-weight:400;color:var(--color-text-faint);">optional, about 155 characters</span></label>
        <input type="text" id="meta_description" name="meta_description" maxlength="300" value="<?= e($g['meta_description'] ?? '') ?>">
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status">
          <option value="draft" <?= ($g['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft (hidden)</option>
          <option value="published" <?= ($g['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
        </select>
      </div>
      <div class="form-group">
        <label for="published_at">Publish date <span style="font-weight:400;color:var(--color-text-faint);">optional; a future date schedules it</span></label>
        <input type="datetime-local" id="published_at" name="published_at" value="<?= e($publishedAt) ?>">
      </div>
    </div>

    <button type="submit" class="btn btn-primary" data-save-button><i class="fa-solid fa-floppy-disk"></i> Save Guide</button>
    <?php if ($id && !empty($g['slug'])): ?><a href="<?= base_url('guides/' . e($g['slug'])) ?>" class="btn btn-outline" target="_blank" rel="noopener"><i class="fa-solid fa-eye"></i> Preview</a><?php endif; ?>
    <a href="<?= base_url('admin/guides') ?>" class="btn btn-outline">Back to guides</a>
  </form>
</div>

<script src="<?= asset('js/admin-image-upload.js') ?>"></script>
<?php view('admin/layout-footer'); ?>
