<?php
declare(strict_types=1);

namespace App\Controllers\Profile;

use App\Security\Auth;
use PDO;

final class UpdatePasswordController extends ProfileBaseController
{
    public function handle(PDO $pdo, array $user, string &$error, string &$ok): void
    {
        $current = (string)($_POST['current'] ?? '');
        $new1    = (string)($_POST['new1'] ?? '');
        $new2    = (string)($_POST['new2'] ?? '');

        $rowStmt = $pdo->prepare("SELECT u_password_hash FROM users WHERE u_id = ?");
        $rowStmt->execute([$user['id']]);
        $row = $rowStmt->fetch(PDO::FETCH_ASSOC);

        if (!$row || !\password_verify($current, (string)$row['u_password_hash'])) {
            $error = "Mot de passe actuel incorrect.";
            return;
        }

        if ($new1 !== $new2) {
            $error = "Les nouveaux mots de passe ne correspondent pas.";
            return;
        }
        if (!$this->passwordStrongEnough($new1)) {
            $error = "Mot de passe trop faible (12+ caractères, 1 majuscule, 1 minuscule, 1 chiffre, 1 spécial).";
            return;
        }

        $hash = \password_hash($new1, \PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE users SET u_password_hash = ? WHERE u_id = ?")
            ->execute([$hash, $user['id']]);

        Auth::revokeUserSessions((int)$user['id']);

        $_SESSION = [];
        $httpsLike = Auth::isHttpsRequest();
        if (\ini_get('session.use_cookies')) {
            $params = \session_get_cookie_params();
            \setcookie(\session_name(), '', [
                'expires'  => \time() - 42000,
                'path'     => $params['path']   ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => $httpsLike,
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
        \session_destroy();

        $base = $this->baseUrl();
        \header('Location: ' . $base . '/index.php?route=/login&pwd_changed=1');
        exit;
    }

    private function passwordStrongEnough(string $password): bool
    {
        return \strlen($password) >= 12
            && \preg_match('/[A-Z]/', $password)
            && \preg_match('/[a-z]/', $password)
            && \preg_match('/\d/', $password)
            && \preg_match('/[^A-Za-z0-9]/', $password);
    }
}
