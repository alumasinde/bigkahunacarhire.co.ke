<?php
declare(strict_types=1);

/** Admin: team members (staff logins), roles, and each person's own password. */
final class TeamAdminController
{
    private function seo(string $title): array
    {
        return ['title' => $title . ' | Admin', 'description' => '', 'keywords' => '', 'og_image' => '', 'robots' => 'noindex, nofollow'];
    }

    private function back(string $path = 'admin/team'): never
    {
        redirect($path);
    }

    private static function isOwner(): bool
    {
        return (Auth::user()['role'] ?? '') === 'super_admin';
    }

    /** Only owners may touch owner accounts. */
    private function guardOwnerTarget(?array $member): void
    {
        if ($member && $member['role_name'] === 'super_admin' && !self::isOwner()) {
            flash('error', 'Only an owner can change an owner account.');
            $this->back();
        }
    }

    private function guardPost(): void
    {
        Auth::requirePermission('users.manage');
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            $this->back();
        }
    }

    public function index(): void
    {
        Auth::requirePermission('users.manage');
        $team = TeamService::make();
        view('admin/team', [
            'seo' => $this->seo('Team'),
            'members' => $team->all(),
            'roles' => $team->roles(),
            'permissions' => $team->permissions(),
            'rolePerms' => $team->rolePermissionMap(),
            'alertEmails' => NotificationService::adminEmails(),
        ]);
    }

    public function form(?int $id = null): void
    {
        Auth::requirePermission('users.manage');
        $team = TeamService::make();
        $member = $id ? $team->find($id) : null;
        if ($id && !$member) {
            http_response_code(404);
            view('404', ['seo' => seo_for('home')]);
            return;
        }
        $old = $_SESSION['old_team'] ?? null;
        unset($_SESSION['old_team']);
        view('admin/team-form', [
            'seo' => $this->seo($id ? 'Edit Team Member' : 'Add Team Member'),
            'member' => $old ?? $member,
            'id' => $id,
            'roles' => $team->roles(),
            'gets_alerts' => $old ? !empty($old['gets_alerts']) : ($member ? in_array(strtolower($member['email']), NotificationService::adminEmails(), true) : true),
            'suggested_password' => TeamService::generatePassword(),
        ]);
    }

    public function save(): void
    {
        $this->guardPost();
        $team = TeamService::make();
        $id = !empty($_POST['id']) ? (int)$_POST['id'] : null;
        $before = $id ? $team->find($id) : null;
        if ($id && !$before) {
            flash('error', 'Team member not found.');
            $this->back();
        }

        $this->guardOwnerTarget($before);
        [$data, $errors] = $team->clean($_POST, $id);
        $role = $team->role((int)$data['role_id']);
        if (($role['name'] ?? '') === 'super_admin' && !self::isOwner()) {
            $errors[] = 'Only an owner can give someone owner access.';
        }

        // Never lock the business out: keep at least one active owner,
        // and nobody can demote or suspend themselves.
        if ($id && $id === Auth::id()) {
            if ($data['status'] !== 'active') $errors[] = 'You cannot suspend your own account.';
            if ((int)$data['role_id'] !== (int)$before['role_id']) $errors[] = 'You cannot change your own role. Ask another owner.';
        }
        if ($before && $before['role_name'] === 'super_admin'
            && (($role['name'] ?? '') !== 'super_admin' || $data['status'] !== 'active')
            && $team->activeSuperAdminCount($id) === 0) {
            $errors[] = 'This is the only active owner. Make someone else an owner first.';
        }

        if ($errors) {
            $_SESSION['old_team'] = array_diff_key($_POST, ['password' => 1, 'csrf_token' => 1]);
            flash('error', implode(' ', $errors));
            $this->back($id ? 'admin/team/' . $id . '/edit' : 'admin/team/new');
        }

        $savedId = $team->save($data, $id);
        try {
            TeamService::setAlertEmail($data['email'], !empty($_POST['gets_alerts']) && $data['status'] === 'active');
            if ($before && strtolower($before['email']) !== $data['email']) {
                TeamService::setAlertEmail($before['email'], false);
            }
        } catch (Throwable $e) {
            error_log('[TEAM ALERT EMAIL] ' . $e->getMessage());
        }

        $name = $data['first_name'] . ' ' . $data['last_name'];
        AuditService::make()->log($id ? 'team.updated' : 'team.created', ($id ? 'Updated' : 'Added') . " team member {$name} ({$data['email']}) as " . TeamService::roleLabel($role['name'] ?? '') . '.', null, 'user', $savedId);

        $msg = ($id ? 'Saved ' : 'Added ') . $name . '.';
        if ($data['password'] !== '') {
            $msg .= ' Their login: ' . $data['email'] . ' / ' . $data['password'] . ' at ' . base_url('admin/login') . '. Share it privately; they can change it under My Account.';
        }
        flash('success', $msg);
        $this->back();
    }

    public function status(int $id): void
    {
        $this->guardPost();
        $team = TeamService::make();
        $member = $team->find($id);
        if (!$member) $this->back();
        $this->guardOwnerTarget($member);
        $new = ($_POST['status'] ?? '') === 'suspended' ? 'suspended' : 'active';

        if ($new === 'suspended') {
            if ($id === Auth::id()) { flash('error', 'You cannot suspend your own account.'); $this->back(); }
            if ($member['role_name'] === 'super_admin' && $team->activeSuperAdminCount($id) === 0) {
                flash('error', 'This is the only active owner. Make someone else an owner first.');
                $this->back();
            }
        }
        $team->setStatus($id, $new);
        if ($new === 'suspended') {
            try { TeamService::setAlertEmail($member['email'], false); } catch (Throwable $e) { error_log('[TEAM ALERT EMAIL] ' . $e->getMessage()); }
        }
        $name = $member['first_name'] . ' ' . $member['last_name'];
        AuditService::make()->log('team.' . $new, ($new === 'suspended' ? 'Suspended ' : 'Re-activated ') . $name . '.', null, 'user', $id);
        flash('success', $new === 'suspended' ? "{$name} is suspended and signed out. They can no longer log in." : "{$name} can log in again.");
        $this->back();
    }

    public function resetPassword(int $id): void
    {
        $this->guardPost();
        $team = TeamService::make();
        $member = $team->find($id);
        if (!$member) $this->back();
        $this->guardOwnerTarget($member);
        $password = TeamService::generatePassword();
        $team->setPassword($id, $password);
        $name = $member['first_name'] . ' ' . $member['last_name'];
        AuditService::make()->log('team.password_reset', "Reset the password for {$name}.", null, 'user', $id);
        flash('success', "New password for {$name}: {$password} (login {$member['email']}). Share it privately; it is shown only once.");
        $this->back();
    }

    public function saveRole(int $roleId): void
    {
        $this->guardPost();
        $team = TeamService::make();
        $role = $team->role($roleId);
        if (!$role) $this->back();
        if (!self::isOwner()) {
            flash('error', 'Only an owner can change what roles may do.');
            $this->back('admin/team#roles');
        }
        if ($role['name'] === 'super_admin') {
            flash('error', 'Owners always have full access.');
            $this->back('admin/team#roles');
        }
        $valid = array_map(static fn($p) => (int)$p['id'], $team->permissions());
        $chosen = array_values(array_intersect($valid, array_map('intval', (array)($_POST['permissions'] ?? []))));
        $team->setRolePermissions($roleId, $chosen);
        AuditService::make()->log('team.role_updated', 'Changed what the ' . TeamService::roleLabel($role['name']) . ' role can do.', null, 'role', $roleId, ['permissions' => $chosen]);
        flash('success', TeamService::roleLabel($role['name']) . ' access saved. It applies on their next page load.');
        $this->back('admin/team#roles');
    }

    // ---- My account (any signed-in team member) ----

    public function account(): void
    {
        Auth::requireLogin();
        view('admin/account', [
            'seo' => $this->seo('My Account'),
            'me' => TeamService::make()->find((int)Auth::id()),
        ]);
    }

    public function changePassword(): void
    {
        Auth::requireLogin();
        if (!verify_csrf()) {
            flash('error', 'Session expired. Please try again.');
            redirect('admin/account');
        }
        $team = TeamService::make();
        $id = (int)Auth::id();
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        if (!$team->verifyPassword($id, $current)) {
            flash('error', 'Your current password is not correct.');
        } elseif ($new !== $confirm) {
            flash('error', 'The new passwords do not match.');
        } elseif ($problem = TeamService::passwordProblem($new)) {
            flash('error', $problem);
        } else {
            $team->setPassword($id, $new);
            AuditService::make()->log('team.password_changed', 'Changed their own password.', null, 'user', $id);
            flash('success', 'Password changed.');
        }
        redirect('admin/account');
    }
}
