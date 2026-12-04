<?php view('admin/layout-header', ['seo' => $seo]); ?>

<div class="card">
  <div class="card-header">
    <h2>Travel Guides (<?= count($guides) ?>)</h2>
    <a href="<?= base_url('admin/guides/new') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New Guide</a>
  </div>
  <p class="card-muted-text">Helpful articles bring visitors from Google and show off your local knowledge. Published guides appear at <a href="<?= base_url('guides') ?>" target="_blank" rel="noopener"><?= e(base_url('guides')) ?></a> and in the sitemap.</p>
  <?php if (empty($guides)): ?>
    <p class="card-muted-text">No guides yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Title</th><th>Status</th><th>Published</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($guides as $g):
            $live = GuideService::isLive($g);
            [$label, $class] = $g['status'] === 'draft' ? ['Draft', 'draft'] : ($live ? ['Published', 'active'] : ['Scheduled', 'pending']); ?>
            <tr>
              <td><strong><?= e($g['title']) ?></strong><br><small class="table-thumb">/guides/<?= e($g['slug']) ?></small></td>
              <td><span class="badge badge-<?= $class ?>"><?= $label ?></span></td>
              <td><?= $g['published_at'] ? e(date('d M Y, H:i', strtotime($g['published_at']))) : '—' ?></td>
              <td>
                <a href="<?= base_url('admin/guides/' . (int) $g['id'] . '/edit') ?>" class="btn btn-outline btn-sm">Edit</a>
                <a href="<?= base_url('guides/' . e($g['slug'])) ?>" class="btn btn-outline btn-sm" target="_blank" rel="noopener"><?= $live ? 'View' : 'Preview' ?></a>
                <form action="<?= base_url('admin/guides/' . (int) $g['id'] . '/delete') ?>" method="post" style="display:inline;" onsubmit="return confirm('Delete this guide? This cannot be undone.');">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-danger btn-sm" aria-label="Delete guide"><i class="fa-solid fa-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php view('admin/layout-footer'); ?>
