<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Support\Flash;
use PDO;

final class RoleController extends UsersBaseController
{
    public function handle(array $input): void
    {
        $pdo   = $this->pdo();
        $actor = $this->actorInfo();
        $roles = $this->loadRoles($pdo);

        $userId  = (int)($input['user_id'] ?? 0);
        $newRole = \trim((string)($input['new_role'] ?? ''));

        $error = $this->validate($userId, $newRole, $actor['id'], $roles['list'], $roles['map'], $pdo);
        if ($error !== null) {
            Flash::set('error', $error);
            $this->redirectToList();
        }

        $this->applyChange($pdo, $userId, $newRole, $actor, $roles['list']);
    }

    private function validate(
        int $userId,
        string $newRole,
        int $currentUserId,
        array $rolesList,
        array $rolesMap,
        PDO $pdo
    ): ?string {
        if ($userId <= 0) {
            return "Utilisateur invalide.";
        }
        if ($userId === $currentUserId) {
            return "Impossible de modifier votre propre rôle.";
        }
        if ($newRole === '' || !\in_array($newRole, $rolesList, true)) {
            return "Rôle invalide.";
        }
        return null;
    }

    private function applyChange(PDO $pdo, int $userId, string $newRole, array $actor, array $rolesList): void
    {
        $stmt = $pdo->prepare("
            SELECT u.u_name, u.u_email, r.r_name AS role
            FROM users u
            JOIN roles r ON u.fk_r_id = r.r_id
            WHERE u.u_id = :id
        ");
        $stmt->execute([':id' => $userId]);
        $old = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$old) {
            Flash::set('error', "Utilisateur introuvable.");
            $this->redirectToList();
        }

        $oldRole = (string)($old['role'] ?? '');
        if ($oldRole === $newRole) {
            $this->redirectWithMessage('ok', 'Rôle modifié.', '&role_changed=1');
        }

        $roleIdStmt = $pdo->prepare("SELECT r_id FROM roles WHERE r_name = :name LIMIT 1");
        $roleIdStmt->execute([':name' => $newRole]);
        $roleRow = $roleIdStmt->fetch(PDO::FETCH_ASSOC);
        if (!$roleRow) {
            Flash::set('error', "Rôle inconnu.");
            $this->redirectToList();
        }

        $newRoleIsAdmin = $this->isAdminRoleName($newRole);
        $oldRoleIsAdmin = $this->isAdminRoleName($oldRole);
        if ($oldRoleIsAdmin && !$newRoleIsAdmin && !$this->hasMultipleAdmins($pdo, $userId)) {
            Flash::set('error', "Impossible de rétrograder le dernier administrateur actif.");
            $this->redirectToList();
        }

        $pdo->prepare("UPDATE users SET fk_r_id = :rid WHERE u_id = :id")
            ->execute([':rid' => (int)$roleRow['r_id'], ':id' => $userId]);

        $targetName = (string)($old['u_name'] ?? '');
        $this->logRoleChange(
            $actor['id'],
            $actor['name'],
            $userId,
            $targetName !== '' ? $targetName : null,
            $oldRole,
            $newRole
        );

        $this->logSecurity('ADMIN_USER_ROLE_CHANGE', [
            'actor_id'     => $actor['id'] ?: null,
            'actor_email'  => $actor['email'],
            'target_id'    => $userId,
            'target_name'  => $targetName !== '' ? $targetName : null,
            'target_email' => (string)($old['u_email'] ?? null),
            'old_role'     => $oldRole,
            'new_role'     => $newRole,
            'ip'           => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $this->redirectWithMessage('ok', 'Rôle modifié.', '&role_changed=1');
    }
}
