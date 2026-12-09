<?php
declare(strict_types=1);

/** Admin team: staff accounts, roles and what each role may do. */
final class TeamService
{
    public function __construct(private PDO $db) {}

    public static function make(): self
    {
        return new self(Database::connection());
    }

    public function all(): array
    {
        return $this->db->query(
            "SELECT u.id, u.first_name, u.last_name, u.email, u.phone, u.status, u.last_login_at, u.created_at,
                    u.role_id, r.name AS role_name
             FROM users u JOIN roles r ON r.id = u.role_id
             ORDER BY u.status = 'active' DESC, r.id, u.first_name"
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.name AS role_name FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function roles(): array
    {
        return $this->db->query('SELECT id, name, description FROM roles ORDER BY id')->fetchAll();
    }

    public function role(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT id, name, description FROM roles WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function permissions(): array
    {
        return $this->db->query('SELECT id, name, description FROM permissions ORDER BY id')->fetchAll();
    }

    /** @return array<int, list<int>> role_id => permission ids */
    public function rolePermissionMap(): array
    {
        $map = [];
        foreach ($this->db->query('SELECT role_id, permission_id FROM role_permissions')->fetchAll() as $row) {
            $map[(int)$row['role_id']][] = (int)$row['permission_id'];
        }
        return $map;
    }

    public function setRolePermissions(int $roleId, array $permissionIds): void
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare('DELETE FROM role_permissions WHERE role_id = :r')->execute([':r' => $roleId]);
            $ins = $this->db->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (:r, :p)');
            foreach (array_unique(array_map('intval', $permissionIds)) as $pid) {
                $ins->execute([':r' => $roleId, ':p' => $pid]);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function activeSuperAdminCount(?int $excludeUserId = null): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id
             WHERE r.name = 'super_admin' AND u.status = 'active' AND u.id <> :ex"
        );
        $stmt->execute([':ex' => $excludeUserId ?? 0]);
        return (int)$stmt->fetchColumn();
    }

    public function emailTaken(string $email, ?int $exceptId = null): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE email = :e AND id <> :id LIMIT 1');
        $stmt->execute([':e' => $email, ':id' => $exceptId ?? 0]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Validates the add/edit form.
     * @return array{0: array, 1: list<string>}
     */
    public function clean(array $in, ?int $id): array
    {
        $errors = [];
        $data = [
            'first_name' => mb_substr(trim(strip_tags((string)($in['first_name'] ?? ''))), 0, 100),
            'last_name'  => mb_substr(trim(strip_tags((string)($in['last_name'] ?? ''))), 0, 100),
            'email'      => strtolower(trim((string)($in['email'] ?? ''))),
            'phone'      => mb_substr(trim((string)($in['phone'] ?? '')), 0, 30),
            'role_id'    => (int)($in['role_id'] ?? 0),
            'status'     => ($in['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active',
        ];
        if ($data['first_name'] === '' || $data['last_name'] === '') $errors[] = 'First and last name are required.';
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
        elseif ($this->emailTaken($data['email'], $id)) $errors[] = 'Another team member already uses that email.';
        if (!$this->role($data['role_id'])) $errors[] = 'Choose a role.';

        $password = (string)($in['password'] ?? '');
        if (!$id && $password === '') $errors[] = 'Set a password (or use Generate).';
        if ($password !== '' && ($msg = self::passwordProblem($password))) $errors[] = $msg;
        $data['password'] = $password;

        return [$data, $errors];
    }

    public static function passwordProblem(string $password): ?string
    {
        if (mb_strlen($password) < 10) return 'Passwords need at least 10 characters.';
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) return 'Use letters and at least one number in the password.';
        return null;
    }

    public static function generatePassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        do {
            $p = '';
            for ($i = 0; $i < 12; $i++) $p .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        } while (self::passwordProblem($p) !== null);
        return $p;
    }

    public function save(array $data, ?int $id): int
    {
        if ($id) {
            $sql = 'UPDATE users SET first_name=:f, last_name=:l, email=:e, phone=:p, role_id=:r, status=:s'
                . ($data['password'] !== '' ? ', password_hash=:h' : '') . ' WHERE id=:id';
            $params = [':f' => $data['first_name'], ':l' => $data['last_name'], ':e' => $data['email'], ':p' => $data['phone'] ?: null,
                ':r' => $data['role_id'], ':s' => $data['status'], ':id' => $id];
            if ($data['password'] !== '') $params[':h'] = password_hash($data['password'], PASSWORD_DEFAULT);
            $this->db->prepare($sql)->execute($params);
            return $id;
        }
        $this->db->prepare(
            'INSERT INTO users (first_name, last_name, email, phone, password_hash, role_id, status)
             VALUES (:f, :l, :e, :p, :h, :r, :s)'
        )->execute([
            ':f' => $data['first_name'], ':l' => $data['last_name'], ':e' => $data['email'], ':p' => $data['phone'] ?: null,
            ':h' => password_hash($data['password'], PASSWORD_DEFAULT), ':r' => $data['role_id'], ':s' => $data['status'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->prepare('UPDATE users SET status = :s WHERE id = :id')
            ->execute([':s' => $status === 'suspended' ? 'suspended' : 'active', ':id' => $id]);
    }

    public function setPassword(int $id, string $password): void
    {
        $this->db->prepare('UPDATE users SET password_hash = :h WHERE id = :id')
            ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $id]);
    }

    public function verifyPassword(int $id, string $password): bool
    {
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $hash = (string)$stmt->fetchColumn();
        return $hash !== '' && password_verify($password, $hash);
    }

    /** Adds or removes $email from the team alert email list (Settings -> Notifications). */
    public static function setAlertEmail(string $email, bool $on): void
    {
        $emails = NotificationService::adminEmails();
        $email = strtolower($email);
        $emails = $on ? array_values(array_unique([...$emails, $email])) : array_values(array_filter($emails, static fn($e) => $e !== $email));
        SettingsService::make()->saveGroup('notifications', ['admin_notification_email' => implode(', ', $emails)]);
    }

    /** Plain-language label for a role name. */
    public static function roleLabel(string $name): string
    {
        return match ($name) {
            'super_admin' => 'Owner (full access)',
            'manager' => 'Manager',
            'staff' => 'Front desk',
            default => ucwords(str_replace('_', ' ', $name)),
        };
    }
}
