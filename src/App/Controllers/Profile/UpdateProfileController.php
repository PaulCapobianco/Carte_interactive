<?php
declare(strict_types=1);

namespace App\Controllers\Profile;

use App\Security\Auth;
use PDO;

final class UpdateProfileController extends ProfileBaseController
{
    public function handle(PDO $pdo, array $user, string &$error, string &$ok): void
    {
        $newEmailRaw = \mb_strtolower($this->sanitizePlainText((string)($_POST['email'] ?? ''), 120), 'UTF-8');
        if ($newEmailRaw === '' || !\filter_var($newEmailRaw, \FILTER_VALIDATE_EMAIL)) {
            $error = "Email invalide.";
            return;
        }

        $stmt = $pdo->prepare("SELECT u_email, u_new_email, u_name FROM users WHERE u_id = ?");
        $stmt->execute([$user['id']]);
        $me = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$me) {
            \http_response_code(404);
            exit('Utilisateur introuvable.');
        }

        $currentEmail = (string)($me['u_email'] ?? '');
        $name         = (string)($me['u_name'] ?? ($_SESSION['user']['name'] ?? ''));

        if ($newEmailRaw === $currentEmail) {
            $ok = "Profil mis à jour.";
            return;
        }

        $q = $pdo->prepare("
          SELECT u_id FROM users
          WHERE (u_email = :e1 OR u_new_email = :e2)
            AND u_id <> :me
          LIMIT 1
        ");
        $q->execute([':e1' => $newEmailRaw, ':e2' => $newEmailRaw, ':me' => $user['id']]);
        if ($q->fetch()) {
            $error = "Cet email est déjà utilisé par un autre compte.";
            return;
        }

        require_once \dirname(__DIR__, 4) . '/config/mailer.php';

        $tokenPlain = \bin2hex(\random_bytes(32));
        $tokenHash  = \hash('sha256', $tokenPlain);
        $expires    = (new \DateTimeImmutable('+24 hours'))->format('Y-m-d H:i:s');
        $ipEff = \function_exists('client_ip') ? \client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $ua    = \substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        try {
            $pdo->beginTransaction();

            $pdo->prepare("
              UPDATE users SET u_new_email = :ne WHERE u_id = :id
            ")->execute([':ne' => $newEmailRaw, ':id' => $user['id']]);

            $pdo->prepare("
              UPDATE tokens SET consumed_at = NOW()
               WHERE user_id = :uid AND type = 'email_change' AND consumed_at IS NULL
            ")->execute([':uid' => $user['id']]);

            $pdo->prepare("
              INSERT INTO tokens
                (user_id, type, token_hash, issued_at, expires_at, max_attempts, new_email, meta_ua, meta_ip)
              VALUES (:uid, 'email_change', :hash, NOW(), :exp, :max_attempts, :new_email, :ua, INET6_ATON(:ip))
            ")->execute([
                ':uid'          => $user['id'],
                ':hash'         => $tokenHash,
                ':exp'          => $expires,
                ':max_attempts' => 5,
                ':new_email'    => $newEmailRaw,
                ':ua'           => $ua,
                ':ip'           => $ipEff,
            ]);

            $sent = \function_exists('send_email_change_verification')
                ? \send_email_change_verification($newEmailRaw, $name, $tokenPlain)
                : false;

            if ($sent) {
                $pdo->commit();
                $ok = "Profil mis à jour. Un email de confirmation a été envoyé à « {$newEmailRaw} ».";
            } else {
                $pdo->rollBack();
                $error = "Impossible d’envoyer l’email de confirmation pour le moment.";
            }
        } catch (\Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Une erreur est survenue lors de la préparation du changement d’email.";
        }
    }
}
