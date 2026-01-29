<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Support\Flash;
use PDO;

final class UpdateNameController extends UsersBaseController
{
    private const NAME_PART_MAX = 80;
    private const NAME_UPDATED_QUERY = '&name_updated=1';

    public function handle(array $input): void
    {
        $pdo = $this->pdo();
        $actor = $this->actorInfo();

        $userId = (int)($input['user_id'] ?? 0);
        $firstName = $this->sanitizePlainText((string)($input['first_name'] ?? ''), self::NAME_PART_MAX);
        $lastName = $this->sanitizePlainText((string)($input['last_name'] ?? ''), self::NAME_PART_MAX);
        $fullName = $this->combineName($firstName, $lastName);

        $error = $this->validateInputs($userId, $firstName, $lastName, $fullName, $pdo);
        if ($error !== null) {
            Flash::set('error', $error);
            $this->redirectToList();
        }

        $this->applyNameUpdate($pdo, $userId, $fullName, $actor);
    }

    private function validateInputs(
        int $userId,
        string $firstName,
        string $lastName,
        string $fullName,
        PDO $pdo
    ): ?string {
        if ($userId <= 0) {
            return 'Utilisateur invalide.';
        }
        if (!$this->validName($firstName, self::NAME_PART_MAX)) {
            return 'Prénom invalide (lettres, espaces, tirets, apostrophes, 1 à 80 caractères).';
        }
        if ($lastName !== '' && !$this->validName($lastName, self::NAME_PART_MAX)) {
            return 'Nom invalide (lettres, espaces, tirets, apostrophes, 1 à 80 caractères).';
        }
        if (!$this->isValidUserName($fullName)) {
            return 'Nom complet invalide (2 à 120 caractères, lettres, espaces, tirets, apostrophes).';
        }

        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE u_id = :id');
        $stmt->execute([':id' => $userId]);
        if (!$stmt->fetchColumn()) {
            return 'Utilisateur introuvable.';
        }

        return null;
    }

    private function combineName(string $firstName, string $lastName): string
    {
        if ($lastName === '') {
            return $firstName;
        }
        return $firstName . ' ' . $lastName;
    }

    private function applyNameUpdate(PDO $pdo, int $userId, string $fullName, array $actor): void
    {
        $stmt = $pdo->prepare('SELECT u_name, u_email FROM users WHERE u_id = :id');
        $stmt->execute([':id' => $userId]);
        $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$userRow) {
            Flash::set('error', 'Utilisateur introuvable.');
            $this->redirectToList();
        }

        $oldName = trim((string)($userRow['u_name'] ?? ''));
        if ($oldName === $fullName) {
            $this->redirectWithMessage('ok', 'Nom mis à jour.', self::NAME_UPDATED_QUERY);
        }

        $pdo->prepare('UPDATE users SET u_name = :name WHERE u_id = :id')
            ->execute([':name' => $fullName, ':id' => $userId]);

        $this->logSecurity('ADMIN_USER_NAME_UPDATED', [
            'actor_id'        => $actor['id'] ?: null,
            'actor_email'     => $actor['email'],
            'target_id'       => $userId,
            'target_old_name' => $oldName !== '' ? $oldName : null,
            'target_new_name' => $fullName !== '' ? $fullName : null,
            'target_email'    => $userRow['u_email'] ?? null,
            'ip'              => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $this->redirectWithMessage('ok', 'Nom mis à jour.', self::NAME_UPDATED_QUERY);
    }
}
