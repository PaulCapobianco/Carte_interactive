<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Controllers\Admin\AdminBaseController;
use App\Support\PlainTextSanitizer;
use App\Support\SecurityLog;
use App\Support\Flash;
use App\Security\Auth;
use PDO;

abstract class UsersBaseController extends AdminBaseController
{
    use PlainTextSanitizer;

    protected function listUrl(): string
    {
        return $this->baseUrl() . '/index.php?route=/admin/users';
    }

    protected function loadRoles(PDO $pdo): array
    {
        $stmt = $pdo->query("SELECT r_id, r_name FROM roles ORDER BY r_name");
        $list = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        return [
            'list' => $list,
            'map'  => \array_flip($list),
        ];
    }

    protected function redirectWithMessage(string $type, string $message, string $suffix = ''): never
    {
        Flash::set($type, $message);
        \header('Location: ' . $this->listUrl() . $suffix);
        exit;
    }

    protected function isValidUserName(string $value): bool
    {
        return (bool)\preg_match('/^[\p{L}\p{N} \'\-\.]{2,120}$/u', $value);
    }

    protected function validName(string $value, int $maxLength): bool
    {
        if ($value === '' || \mb_strlen($value, 'UTF-8') > $maxLength) {
            return false;
        }
        return \preg_match('/^[\pL\pM\'\-\. ]+$/u', $value) === 1;
    }

    protected function isAdminRoleName(string $role): bool
    {
        return \mb_strtolower($role, 'UTF-8') === 'admin';
    }

    protected function hasMultipleAdmins(PDO $pdo, int $excludeId = 0): bool
    {
        $sql = "
            SELECT COUNT(*) FROM users u
            JOIN roles r ON u.fk_r_id = r.r_id
            WHERE LOWER(r.r_name) = 'admin'
        ";
        $params = [];
        if ($excludeId > 0) {
            $sql .= " AND u.u_id != ?";
            $params[] = $excludeId;
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $count = (int)$stmt->fetchColumn();
        return $count >= 1;
    }

    protected function sanitizePwd(string $pwd): string
    {
        return \trim($pwd);
    }

    protected function logSecurity(string $event, array $payload): void
    {
        SecurityLog::write($event, $payload);
    }

    protected function logRoleChange(
        int $actorId,
        ?string $actorLabel,
        int $targetId,
        ?string $targetName,
        string $oldRole,
        string $newRole
    ): void {
        Auth::logRoleChange($actorId ?: null, $actorLabel, $targetId, $targetName, $oldRole, $newRole);
    }

    protected function logUserDelete(
        int $actorId,
        ?string $actorLabel,
        int $targetId,
        string $name,
        string $role
    ): void {
        Auth::logUserDelete($actorId ?: null, $actorLabel, $targetId, $name, $role);
    }

    protected function makePwdHash(string $pwd): string
    {
        if (\defined('PASSWORD_ARGON2ID')) {
            return \password_hash($pwd, \PASSWORD_ARGON2ID, [
                'memory_cost' => 1 << 17,
                'time_cost'   => 3,
                'threads'     => 2,
            ]);
        }
        return \password_hash($pwd, \PASSWORD_DEFAULT);
    }

    protected function redirectToList(string $query = ''): never
    {
        \header('Location: ' . $this->listUrl() . $query);
        exit;
    }

    protected function actorInfo(): array
    {
        $user = Auth::currentUser();
        return [
            'id'    => (int)($user['id'] ?? 0),
            'email' => $user['email'] ?? $user['u_email'] ?? null,
            'name'  => $user['name'] ?? null,
        ];
    }
}
