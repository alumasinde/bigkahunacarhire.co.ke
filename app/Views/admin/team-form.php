<?php view('admin/layout-header', ['seo' => $seo]);
$m = $member ?? [];
$isMe = $id && (int)$id === (int)Auth::id();
?>

<div class="card">
  <form action="<?= base_url('admin/team/save') ?>" method="post" autocomplete="off">
    <?= csrf_field() ?>
    <?php if ($id): ?><input type="hidden" name="id" value="<?= (int)$id ?>"><?php endif; ?>

    <div class="form-row">
      <div class="form-group"><label for="first_name">First name</label><input type="text" id="first_name" name="first_name" value="<?= e($m['first_name'] ?? '') ?>" maxlength="100" required></div>
      <div class="form-group"><label for="last_name">Last name</label><input type="text" id="last_name" name="last_name" value="<?= e($m['last_name'] ?? '') ?>" maxlength="100" required></div>
    </div>
    <div class="form-row">
      <div class="form-group"><label for="email">Email (their login)</label><input type="email" id="email" name="email" value="<?= e($m['email'] ?? '') ?>" maxlength="150" required></div>
      <div class="form-group"><label for="phone">Phone <span style="font-weight:400;color:var(--color-text-faint);">optional</span></label><input type="tel" id="phone" name="phone" value="<?= e($m['phone'] ?? '') ?>" maxlength="30" placeholder="0712 345 678"></div>
    </div>
    <div class="form-row">
      <div class="form-group">
        <label for="role_id">Role</label>
        <select id="role_id" name="role_id" <?= $isMe ? 'disabled' : '' ?>>
          <?php foreach ($roles as $r): if ($r['name'] === 'super_admin' && (Auth::user()['role'] ?? '') !== 'super_admin' && (int)($m['role_id'] ?? 0) !== (int)$r['id']) continue; ?>
            <option value="<?= (int)$r['id'] ?>" <?= (int)($m['role_id'] ?? 0) === (int)$r['id'] || (!$m && $r['name'] === 'staff') ? 'selected' : '' ?>><?= e(TeamService::roleLabel($r['name'])) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if ($isMe): ?><input type="hidden" name="role_id" value="<?= (int)$m['role_id'] ?>"><small style="color:var(--color-text-faint);">You cannot change your own role.</small><?php else: ?>
        <small style="color:var(--color-text-faint);">Front desk: bookings only. Manager: bookings, fleet and messages. Owner: everything. Adjust under <a href="<?= base_url('admin/team#roles') ?>">Roles</a>.</small><?php endif; ?>
      </div>
      <div class="form-group">
        <label for="status">Status</label>
        <select id="status" name="status" <?= $isMe ? 'disabled' : '' ?>>
          <option value="active" <?= ($m['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="suspended" <?= ($m['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option>
        </select>
        <?php if ($isMe): ?><input type="hidden" name="status" value="active"><?php endif; ?>
      </div>
    </div>

    <div class="form-group">
      <label for="password"><?= $id ? 'New password' : 'Password' ?> <?php if ($id): ?><span style="font-weight:400;color:var(--color-text-faint);">leave empty to keep the current one</span><?php endif; ?></label>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <input type="text" id="password" name="password" minlength="10" autocomplete="new-password" spellcheck="false" style="flex:1 1 240px;font-family:monospace;" <?= $id ? '' : 'required' ?>>
        <button type="button" class="btn btn-outline btn-sm" onclick="document.getElementById('password').value='<?= e($suggested_password) ?>'"><i class="fa-solid fa-rotate"></i> Generate</button>
      </div>
      <small style="color:var(--color-text-faint);">At least 10 characters with letters and a number. After saving, the login details are shown once so you can send them privately.</small>
    </div>

    <label style="display:flex;gap:8px;align-items:center;font-weight:400;margin:6px 0 18px;">
      <input type="checkbox" name="gets_alerts" value="1" <?= !empty($gets_alerts) ? 'checked' : '' ?>>
      Email this person about new bookings, payments and website messages
    </label>

    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $id ? 'Save Changes' : 'Add Team Member' ?></button>
    <a href="<?= base_url('admin/team') ?>" class="btn btn-outline">Cancel</a>
  </form>
</div>

<?php view('admin/layout-footer'); ?>
