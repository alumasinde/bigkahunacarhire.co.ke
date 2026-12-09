<?php view('admin/layout-header', ['seo' => $seo]); ?>

<div class="card" style="max-width:640px;">
  <div class="card-header"><h2>My account</h2></div>
  <?php if ($me): ?>
    <p style="margin:0 0 18px;"><strong><?= e($me['first_name'] . ' ' . $me['last_name']) ?></strong><br>
      <small style="color:var(--color-text-faint);"><?= e($me['email']) ?> · <?= e(TeamService::roleLabel($me['role_name'])) ?></small></p>
  <?php endif; ?>
  <h3 style="font-size:1rem;margin:0 0 10px;">Change password</h3>
  <form action="<?= base_url('admin/account/password') ?>" method="post">
    <?= csrf_field() ?>
    <div class="form-group"><label for="current_password">Current password</label><input type="password" id="current_password" name="current_password" autocomplete="current-password" required></div>
    <div class="form-row">
      <div class="form-group"><label for="new_password">New password</label><input type="password" id="new_password" name="new_password" minlength="10" autocomplete="new-password" required></div>
      <div class="form-group"><label for="confirm_password">Repeat new password</label><input type="password" id="confirm_password" name="confirm_password" minlength="10" autocomplete="new-password" required></div>
    </div>
    <small style="display:block;color:var(--color-text-faint);margin-bottom:14px;">At least 10 characters with letters and a number.</small>
    <button type="submit" class="btn btn-primary"><i class="fa-solid fa-key"></i> Change Password</button>
  </form>
</div>

<?php view('admin/layout-footer'); ?>
