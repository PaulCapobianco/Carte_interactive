<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Support\Flash;
use PDO;

final class DeleteController extends UsersBaseController
{
    public function handle(array $input): void
    {
        $pdo   = $this->pdo();
        $actor = $this->actorInfo();
        $userId = (int)($input['user_id'] ?? 0);

        $error = $this->validate($userId, $actor['id'], $pdo);
        if ($error !== null) {
            Flash::set('error', $error);
            $this->redirectToList();
        }

        $this->performDelete($pdo, $userId, $actor);
    }

    private function validate(int $userId, int $actorId, PDO $pdo): ?string
    {
        if ($userId <= 0) {
            return "ID utilisateur invalide.";
        }
        if ($userId === $actorId) {
            return "Impossible de supprimer votre propre compte.";
        }
        if ($userId === 1) {
            return "Suppression de cet utilisateur non autorisée.";
        }
        return null;
    }

    private function performDelete(PDO $pdo, int $userId, array $actor): void
    {
        $stmt = $pdo->prepare("
            SELECT u.u_name, u.u_email, r.r_name AS role
            FROM users u
            JOIN roles r ON u.fk_r_id = r.r_id
            WHERE u.u_id = :id
        ");
        $stmt->execute([':id' => $userId]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$userRow) {
            Flash::set('error', "Utilisateur non trouvé.");
            $this->redirectToList();
        }

        $roleName = (string)($userRow['role'] ?? '');
        if ($this->isAdminRoleName($roleName) && !$this->hasMultipleAdmins($pdo, $userId)) {
            Flash::set('error', "Impossible de supprimer le dernier administrateur actif.");
            $this->redirectToList();
        }

        $this->logUserDelete(
            $actor['id'],
            $actor['name'],
            $userId,
            (string)($userRow['u_name'] ?? ''),
            $roleName
        );

        $pdo->prepare("DELETE FROM users WHERE u_id = :id")->execute([':id' => $userId]);

        $this->logSecurity('ADMIN_USER_DELETED', [
            'actor_id'     => $actor['id'] ?: null,
            'actor_email'  => $actor['email'],
            'target_id'    => $userId,
            'target_name'  => (string)($userRow['u_name'] ?? ''),
            'target_email' => (string)($userRow['u_email'] ?? ''),
            'old_role'     => $roleName,
            'ip'           => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $this->redirectWithMessage('ok', 'Utilisateur supprimé.', '&deleted=1');
    }
}
