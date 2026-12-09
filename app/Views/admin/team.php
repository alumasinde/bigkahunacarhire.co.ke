<?php view('admin/layout-header', ['seo' => $seo]);
$amOwner = (Auth::user()['role'] ?? '') === 'super_admin';
$permLabels = [
    'cars.view'       => ['See the fleet', 'Cars, prices and availability'],
    'cars.manage'     => ['Manage the fleet', 'Add, edit and price cars'],
    'bookings.view'   => ['See bookings', 'Bookings, payments and calendar'],
    'bookings.manage' => ['Handle bookings', 'Status, quotes, handovers, verify payments'],
    'messages.view'   => ['Messages', 'Website and WhatsApp messages'],
    'seo.manage'      => ['Website content', 'SEO pages and travel guides'],
    'settings.manage' => ['Settings', 'Settings, promo codes, reviews'],
    'users.manage'    => ['Team', 'Add and manage team members'],
    'partners.manage' => ['Partners', 'Partner cars, statements and payouts'],
];
$roleCounts = [];
foreach ($members as $m) $roleCounts[$m['role_name']] = ($roleCounts[$m['role_name']] ?? 0) + 1;
$initials = static fn(array $m): string => mb_strtoupper(mb_substr($m['first_name'], 0, 1) . mb_substr($m['last_name'], 0, 1));
$active = count(array_filter($members, static fn($m) => $m['status'] === 'active'));
?>

<nav class="settings-tabs" role="tablist" aria-label="Team sections">
  <a href="#team" class="settings-tab" role="tab" data-settings-tab-link="team"><i class="fa-solid fa-users"></i> Team <span class="team-count"><?= count($members) ?></span></a>
  <a href="#roles" class="settings-tab" role="tab" data-settings-tab-link="roles"><i class="fa-solid fa-key"></i> Roles</a>
</nav>

<!-- ===== Team tab ===== -->
<section data-settings-tab="team" class="card team-card">
  <div class="team-head">
    <div>
      <h2>Team members</h2>
      <p><?= $active ?> active<?= count($members) > $active ? ' · ' . (count($members) - $active) . ' suspended' : '' ?> · sign in at <code><?= e(base_url('admin/login')) ?></code></p>
    </div>
    <a href="<?= base_url('admin/team/new') ?>" class="btn btn-primary"><i class="fa-solid fa-user-plus"></i> Add member</a>
  </div>

  <ul class="team-list">
    <?php foreach ($members as $m):
      $isMe = (int)$m['id'] === (int)Auth::id();
      $locked = $m['role_name'] === 'super_admin' && !$amOwner;
      $alerts = in_array(strtolower($m['email']), $alertEmails, true);
      $suspended = $m['status'] !== 'active'; ?>
      <li class="team-row<?= $suspended ? ' is-suspended' : '' ?>">
        <span class="team-avatar team-avatar--<?= e($m['role_name']) ?>"><?= e($initials($m)) ?></span>
        <div class="team-who">
          <strong><?= e($m['first_name'] . ' ' . $m['last_name']) ?><?= $isMe ? ' <span class="team-you">You</span>' : '' ?></strong>
          <span><?= e($m['email']) ?><?= $m['phone'] ? ' · ' . e($m['phone']) : '' ?></span>
        </div>
        <div class="team-meta">
          <span class="team-pill team-pill--<?= e($m['role_name']) ?>"><?= e(TeamService::roleLabel($m['role_name'])) ?></span>
          <?php if ($suspended): ?><span class="team-pill team-pill--off">Suspended</span><?php endif; ?>
          <?php if ($alerts && !$suspended): ?><span class="team-alert" title="Gets booking, payment and message emails"><i class="fa-solid fa-bell"></i></span><?php endif; ?>
        </div>
        <small class="team-seen"><?= $m['last_login_at'] ? 'Last in ' . e(date('d M, H:i', strtotime($m['last_login_at']))) : 'Never signed in' ?></small>
        <div class="team-actions">
          <?php if (!$locked): ?>
            <a href="<?= base_url('admin/team/' . (int)$m['id'] . '/edit') ?>" class="btn btn-outline btn-sm">Edit</a>
          <?php endif; ?>
          <?php if (!$isMe && !$locked): ?>
            <details class="team-menu">
              <summary class="btn btn-outline btn-sm" aria-label="More actions for <?= e($m['first_name']) ?>"><i class="fa-solid fa-ellipsis"></i></summary>
              <div class="team-menu-pop">
                <form action="<?= base_url('admin/team/' . (int)$m['id'] . '/password') ?>" method="post" onsubmit="return confirm('Create a new password for <?= e($m['first_name']) ?>? The old one stops working.');">
                  <?= csrf_field() ?>
                  <button type="submit"><i class="fa-solid fa-key"></i> Reset password</button>
                </form>
                <form action="<?= base_url('admin/team/' . (int)$m['id'] . '/status') ?>" method="post"<?= $suspended ? '' : ' onsubmit="return confirm(\'Suspend ' . e($m['first_name']) . '? They are signed out and cannot log in.\');"' ?>>
                  <?= csrf_field() ?>
                  <input type="hidden" name="status" value="<?= $suspended ? 'active' : 'suspended' ?>">
                  <button type="submit" class="<?= $suspended ? '' : 'is-danger' ?>"><i class="fa-solid <?= $suspended ? 'fa-circle-check' : 'fa-ban' ?>"></i> <?= $suspended ? 'Re-activate' : 'Suspend' ?></button>
                </form>
              </div>
            </details>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</section>

<!-- ===== Roles tab ===== -->
<section data-settings-tab="roles" class="card team-card" hidden>
  <div class="team-head">
    <div>
      <h2>Roles</h2>
      <p><?= $amOwner ? 'Choose what each role can do. Changes apply on the next page load.' : 'What each role can do. Only owners can change this.' ?></p>
    </div>
  </div>

  <div class="role-grid">
    <?php foreach ($roles as $r):
      $isOwnerRole = $r['name'] === 'super_admin';
      $readOnly = $isOwnerRole || !$amOwner;
      $granted = $rolePerms[(int)$r['id']] ?? []; ?>
      <form action="<?= base_url('admin/team/roles/' . (int)$r['id']) ?>" method="post" class="role-card">
        <?= csrf_field() ?>
        <div class="role-card-head">
          <span class="team-avatar team-avatar--<?= e($r['name']) ?>"><i class="fa-solid <?= $isOwnerRole ? 'fa-crown' : ($r['name'] === 'manager' ? 'fa-user-tie' : 'fa-headset') ?>"></i></span>
          <div>
            <h3><?= e(TeamService::roleLabel($r['name'])) ?></h3>
            <small><?= (int)($roleCounts[$r['name']] ?? 0) ?> member<?= ($roleCounts[$r['name']] ?? 0) === 1 ? '' : 's' ?></small>
          </div>
        </div>
        <ul class="role-perms">
          <?php foreach ($permissions as $p):
            $on = $isOwnerRole || in_array((int)$p['id'], $granted, true);
            [$label, $hint] = $permLabels[$p['name']] ?? [$p['description'] ?: $p['name'], '']; ?>
            <li>
              <label class="role-switch<?= $readOnly ? ' is-readonly' : '' ?>">
                <input type="checkbox" name="permissions[]" value="<?= (int)$p['id'] ?>" <?= $on ? 'checked' : '' ?> <?= $readOnly ? 'disabled' : '' ?>>
                <span class="role-switch-ui" aria-hidden="true"></span>
                <span class="role-switch-text"><strong><?= e($label) ?></strong><?php if ($hint): ?><small><?= e($hint) ?></small><?php endif; ?></span>
              </label>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($isOwnerRole): ?>
          <p class="role-note"><i class="fa-solid fa-lock"></i> Owners always have full access.</p>
        <?php elseif ($amOwner): ?>
          <button type="submit" class="btn btn-primary btn-sm btn-block">Save <?= e(TeamService::roleLabel($r['name'])) ?></button>
        <?php endif; ?>
      </form>
    <?php endforeach; ?>
  </div>
</section>

<script>
(function(){
  // Same tab behaviour as Settings: the tab lives in the URL hash so saving
  // a role (which redirects to #roles) returns to the Roles tab.
  var links=[].slice.call(document.querySelectorAll('[data-settings-tab-link]'));
  var panes=[].slice.call(document.querySelectorAll('[data-settings-tab]'));
  var keys=links.map(function(l){return l.getAttribute('data-settings-tab-link');});
  function current(){var h=(location.hash||'').slice(1);return keys.indexOf(h)!==-1?h:keys[0];}
  function show(k){
    panes.forEach(function(p){p.hidden=p.getAttribute('data-settings-tab')!==k;});
    links.forEach(function(l){var on=l.getAttribute('data-settings-tab-link')===k;l.classList.toggle('is-active',on);l.setAttribute('aria-selected',on?'true':'false');});
  }
  links.forEach(function(l){l.addEventListener('click',function(e){e.preventDefault();var k=l.getAttribute('data-settings-tab-link');history.replaceState(null,'','#'+k);show(k);});});
  window.addEventListener('hashchange',function(){show(current());});
  // Close an open "more" menu when clicking elsewhere.
  document.addEventListener('click',function(e){document.querySelectorAll('.team-menu[open]').forEach(function(d){if(!d.contains(e.target))d.removeAttribute('open');});});
  show(current());
})();
</script>

<?php view('admin/layout-footer'); ?>
