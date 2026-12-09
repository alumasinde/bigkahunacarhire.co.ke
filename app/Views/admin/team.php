<?php view('admin/layout-header', ['seo' => $seo]);
$roleById = [];
foreach ($roles as $r) $roleById[(int)$r['id']] = $r;
$permLabels = [
    'cars.view' => 'See the fleet',
    'cars.manage' => 'Add, edit and price cars',
    'bookings.view' => 'See bookings, payments and the calendar',
    'bookings.manage' => 'Update bookings, quotes, handovers and verify payments',
    'messages.view' => 'Read and reply to website and WhatsApp messages',
    'seo.manage' => 'Edit SEO pages and travel guides',
    'settings.manage' => 'Change settings, promo codes, reviews and testimonials',
    'users.manage' => 'Manage the team (this page)',
];
?>

<div class="card">
  <div class="card-header">
    <h2>Team (<?= count($members) ?>)</h2>
    <a href="<?= base_url('admin/team/new') ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-user-plus"></i> Add Team Member</a>
  </div>
  <p class="card-muted-text">Everyone here can sign in at <code><?= e(base_url('admin/login')) ?></code>. What they can see depends on their role (see <a href="#roles">Roles</a> below). Suspended members are signed out immediately.</p>

  <div class="table-wrap">
    <table class="data-table">
      <thead><tr><th>Name</th><th>Role</th><th>Booking alerts</th><th>Last sign-in</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($members as $m):
        $isMe = (int)$m['id'] === (int)Auth::id();
        $alerts = in_array(strtolower($m['email']), $alertEmails, true); ?>
        <tr>
          <td><strong><?= e($m['first_name'] . ' ' . $m['last_name']) ?></strong><?= $isMe ? ' <small>(you)</small>' : '' ?><br><small class="table-thumb"><?= e($m['email']) ?><?= $m['phone'] ? ' · ' . e($m['phone']) : '' ?></small></td>
          <td><?= e(TeamService::roleLabel($m['role_name'])) ?></td>
          <td><?= $alerts ? '<i class="fa-solid fa-bell" title="Gets new booking and payment emails"></i> Email' : '<span style="color:var(--color-text-faint);">Off</span>' ?></td>
          <td><small><?= $m['last_login_at'] ? e(date('d M Y, H:i', strtotime($m['last_login_at']))) : 'Never' ?></small></td>
          <td><span class="badge badge-<?= $m['status'] === 'active' ? 'active' : 'inactive' ?>"><?= $m['status'] === 'active' ? 'Active' : 'Suspended' ?></span></td>
          <td style="white-space:nowrap;">
            <a href="<?= base_url('admin/team/' . (int)$m['id'] . '/edit') ?>" class="btn btn-outline btn-sm">Edit</a>
            <?php if (!$isMe): ?>
              <form action="<?= base_url('admin/team/' . (int)$m['id'] . '/password') ?>" method="post" style="display:inline;" onsubmit="return confirm('Create a new password for <?= e($m['first_name']) ?>? Their old password stops working.');">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline btn-sm" title="Reset password"><i class="fa-solid fa-key"></i></button>
              </form>
              <form action="<?= base_url('admin/team/' . (int)$m['id'] . '/status') ?>" method="post" style="display:inline;"<?= $m['status'] === 'active' ? ' onsubmit="return confirm(\'Suspend ' . e($m['first_name']) . '? They will be signed out and cannot log in.\');"' : '' ?>>
                <?= csrf_field() ?>
                <input type="hidden" name="status" value="<?= $m['status'] === 'active' ? 'suspended' : 'active' ?>">
                <button type="submit" class="btn btn-sm <?= $m['status'] === 'active' ? 'btn-danger' : 'btn-primary' ?>"><?= $m['status'] === 'active' ? 'Suspend' : 'Re-activate' ?></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card" id="roles">
  <div class="card-header"><h2>Roles: who can do what</h2></div>
  <p class="card-muted-text">Tick what each role may do, then save that role. Owners always have full access. Changes apply on the team member's next page load.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;">
    <?php foreach ($roles as $r):
      $isOwner = $r['name'] === 'super_admin' || (Auth::user()['role'] ?? '') !== 'super_admin';
      $granted = $rolePerms[(int)$r['id']] ?? []; ?>
      <form action="<?= base_url('admin/team/roles/' . (int)$r['id']) ?>" method="post" style="border:1px solid var(--color-border,#e2e1dc);border-radius:12px;padding:16px;">
        <?= csrf_field() ?>
        <h3 style="margin:0 0 4px;font-size:1rem;"><?= e(TeamService::roleLabel($r['name'])) ?></h3>
        <?php if (!empty($r['description'])): ?><p style="margin:0 0 10px;font-size:.82rem;color:var(--color-text-faint);"><?= e($r['description']) ?></p><?php endif; ?>
        <?php foreach ($permissions as $p): ?>
          <label style="display:flex;gap:8px;align-items:flex-start;font-size:.86rem;margin:6px 0;font-weight:400;">
            <input type="checkbox" name="permissions[]" value="<?= (int)$p['id'] ?>" <?= ($isOwner || in_array((int)$p['id'], $granted, true)) ? 'checked' : '' ?> <?= $isOwner ? 'disabled' : '' ?>>
            <span><?= e($permLabels[$p['name']] ?? ($p['description'] ?: $p['name'])) ?></span>
          </label>
        <?php endforeach; ?>
        <?php if (!$isOwner): ?><button type="submit" class="btn btn-primary btn-sm" style="margin-top:8px;">Save <?= e(TeamService::roleLabel($r['name'])) ?></button><?php endif; ?>
      </form>
    <?php endforeach; ?>
  </div>
</div>

<?php view('admin/layout-footer'); ?>
