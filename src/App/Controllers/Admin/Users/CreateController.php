<?php
declare(strict_types=1);

namespace App\Controllers\Admin\Users;

use App\Support\Flash;
use PDO;

final class CreateController extends UsersBaseController
{
    public function handle(array $input): void
    {
        $pdo = $this->pdo();
        $roles = $this->loadRoles($pdo);

        $name     = \trim((string)($input['name'] ?? ''));
        $email    = \mb_strtolower(\trim((string)($input['email'] ?? '')), 'UTF-8');
        $roleName = \trim((string)($input['role'] ?? ''));
        $pwd1     = (string)($input['password'] ?? '');
        $pwd2     = (string)($input['password_confirm'] ?? '');

        $error = $this->validateInputs($name, $email, $roleName, $pwd1, $pwd2, $roles['map'], $pdo);
        if ($error !== null) {
            Flash::set('error', $error);
            $this->redirectToList();
        }

        $roleId = (int)$roles['map'][$roleName];
        $hash   = $this->makePwdHash($pwd1);
        try {
            $pdo->beginTransaction();
            $ins = $pdo->prepare("
              INSERT INTO users (u_name, u_email, u_password_hash, fk_r_id, email_verified_at, must_change_pwd)
              VALUES (:name, :email, :pwd, :role, NOW(), 1)
            ");
            $ins->execute([
                ':name'  => $name,
                ':email' => $email,
                ':pwd'   => $hash,
                ':role'  => $roleId,
            ]);
            $newUserId = (int)$pdo->lastInsertId();
            $pdo->commit();

            $actor = $this->actorInfo();
            $this->logSecurity('ADMIN_USER_CREATED', [
                'actor_id'     => $actor['id'] ?: null,
                'actor_email'  => $actor['email'],
                'target_id'    => $newUserId,
                'target_email' => $email,
                'target_role'  => $roleName,
                'ip'           => $_SERVER['REMOTE_ADDR'] ?? null,
            ]);

            $this->redirectToList('&created=1');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            \error_log('[Admin.Users.Create] ' . $e->getMessage());
            Flash::set('error', "Erreur lors de la création de l’utilisateur.");
            $this->redirectToList();
        }
    }

    private function validateInputs(
        string $name,
        string $email,
        string $roleName,
        string $pwd1,
        string $pwd2,
        array $roleMap,
        PDO $pdo
    ): ?string {
        if ($name === '' || $email === '' || $roleName === '' || $pwd1 === '' || $pwd2 === '') {
            return "Nom, email, rôle et mot de passe sont obligatoires.";
        }
        if (!$this->isValidUserName($name)) {
            return "Nom complet invalide (2 à 120 caractères, lettres, espaces, tirets, apostrophes).";
        }
        if (!\filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            return "Email invalide.";
        }
        if (!isset($roleMap[$roleName])) {
            return "Rôle inconnu.";
        }
        if ($pwd1 !== $pwd2) {
            return "Les mots de passe ne correspondent pas.";
        }
        if (
            \strlen($pwd1) < 12 ||
            !\preg_match('/[A-Z]/', $pwd1) ||
            !\preg_match('/[a-z]/', $pwd1) ||
            !\preg_match('/[0-9]/', $pwd1) ||
            !\preg_match('/[^a-zA-Z0-9]/', $pwd1)
        ) {
            return "Mot de passe trop faible (12+ caractères avec majuscule, minuscule, chiffre, spécial).";
        }
        $stmt = $pdo->prepare("SELECT 1 FROM users WHERE u_email = ? LIMIT 1");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            return "Un compte existe déjà avec cet email.";
        }
        return null;
    }
}
