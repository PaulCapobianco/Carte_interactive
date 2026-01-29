<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Security\Auth;
use App\Support\TokenGuard;
use DateTimeImmutable;
use PDO;

final class VerifyController extends VerifyBaseController
{
    public function index(): void
    {
        \header('X-Robots-Tag: noindex, nofollow', true);

        $pdo     = $this->pdo();
        $base    = $this->baseUrl();
        $logoPng = $base . '/img/logo-mroad.webp';
        $token   = (string)($_GET['token'] ?? '');

        $title      = '';
        $msg        = '';
        $who        = '';
        $returnLink = $base . '/index.php?route=/login';

        if ($token === '' || !\preg_match('/^[a-f0-9]{64}$/i', $token)) {
            \http_response_code(400);
            $title = 'Lien invalide';
            $msg   = '❌ Lien de validation invalide.';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        $tokenHash = \hash('sha256', $token);
        $now       = new DateTimeImmutable('now');

        $stmt = $pdo->prepare("
          SELECT
            t.id AS token_id, t.user_id, t.type, t.expires_at, t.consumed_at,
            t.attempt_count, t.max_attempts, t.locked_at, t.new_email, t.meta_ip, t.meta_ua,
            u.u_id, u.u_name, u.u_email, u.u_new_email, u.is_verified, u.email_verified_at
          FROM tokens t
          JOIN users u ON u.u_id = t.user_id
          WHERE t.token_hash = :th
          LIMIT 1
        ");
        $stmt->execute([':th' => $tokenHash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            \http_response_code(404);
            $title = 'Lien invalide';
            $msg   = '❌ Ce lien n’est plus valide ou a déjà été utilisé.';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        if (TokenGuard::isLocked($row)) {
            \http_response_code(410);
            $title = 'Lien verrouillé';
            $msg   = '⛔ Ce lien a été verrouillé après trop de tentatives. Demande un nouvel email.';
            $who   = $row['u_name'] ?? '';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        $tokenId  = (int)$row['token_id'];
        $userId   = (int)$row['u_id'];
        $userName = (string)($row['u_name'] ?? '');
        $type     = (string)$row['type'];

        if (!empty($row['consumed_at'])) {
            \http_response_code(409);
            $title = 'Lien déjà utilisé';
            $msg   = '⚠️ Ce lien a déjà été utilisé.';
            $who   = $userName;
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        try {
            $exp = new DateTimeImmutable((string)$row['expires_at']);
            if ($exp < $now) {
                $this->consumeToken($pdo, $tokenId);
                $this->renderExpired($base, $logoPng, $type, $userName);
                return;
            }
        } catch (\Throwable $e) {
            $this->consumeToken($pdo, $tokenId);
            \http_response_code(410);
            $title = 'Lien invalide';
            $msg   = '⏰ Lien invalide/expiré. Merci de recommencer.';
            $who   = $userName;
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        if ($type === 'email_change') {
            $this->handleEmailChange($pdo, $row, $tokenId, $base, $logoPng);
            return;
        }

        if ($type === 'email_verify') {
            $this->handleEmailVerify($pdo, $row, $tokenId, $base, $logoPng);
            return;
        }

        $this->consumeToken($pdo, $tokenId);
        \http_response_code(400);
        $title = 'Lien invalide';
        $msg   = '⚠️ Type de lien inconnu.';
        $who   = $userName;
        $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
    }

    private function handleEmailChange(PDO $pdo, array $row, int $tokenId, string $base, string $logoPng): void
    {
        $newEmail = (string)($row['new_email'] ?: $row['u_new_email']);
        $userName = (string)($row['u_name'] ?? '');

        if ($newEmail === '') {
            $this->consumeToken($pdo, $tokenId);
            \http_response_code(400);
            $title      = 'Aucune adresse en attente';
            $msg        = '⚠️ Aucune nouvelle adresse en attente de confirmation.';
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/profile';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        $q = $pdo->prepare("SELECT u_id FROM users WHERE (u_email = :e1 OR u_new_email = :e2) AND u_id <> :id LIMIT 1");
        $q->execute([
            ':e1' => $newEmail,
            ':e2' => $newEmail,
            ':id' => $row['user_id'],
        ]);
        if ($q->fetch()) {
            $this->consumeToken($pdo, $tokenId);
            \http_response_code(409);
            $title      = 'Adresse déjà utilisée';
            $msg        = '⚠️ Cette adresse email est déjà utilisée.';
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/profile';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        $upd = $pdo->prepare("
            UPDATE users
               SET u_email = :newEmail,
                   u_new_email = NULL,
                   email_verified_at = NOW(),
                   is_verified = 1
             WHERE u_id = :id
        ");
        $upd->execute([':newEmail' => $newEmail, ':id' => $row['user_id']]);

        $this->consumeToken($pdo, $tokenId);

        try {
            Auth::revokeUserSessions((int)$row['user_id']);
        } catch (\Throwable $e) {
        }

        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }
        Auth::loginUnset();

        \http_response_code(200);
        $title      = 'Adresse confirmée';
        $msg        = '✅ Ton adresse email a été mise à jour. Reconnecte-toi avec ta nouvelle adresse.';
        $who        = $userName;
        $returnLink = $base . '/index.php?route=/login';
        $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
    }

    private function handleEmailVerify(PDO $pdo, array $row, int $tokenId, string $base, string $logoPng): void
    {
        $userName = (string)($row['u_name'] ?? '');
        if (!empty($row['email_verified_at'])) {
            $this->consumeToken($pdo, $tokenId);
            \http_response_code(200);
            $title      = 'Déjà confirmé';
            $msg        = 'ℹ️ Ton email est déjà confirmé.';
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/login';
            $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
            return;
        }

        $upd = $pdo->prepare("
            UPDATE users
               SET email_verified_at = NOW(),
                   is_verified = 1
             WHERE u_id = :id
        ");
        $upd->execute([':id' => $row['user_id']]);

        $this->consumeToken($pdo, $tokenId);

        \http_response_code(200);
        $title      = 'Email confirmé';
        $msg        = '✅ Merci ! Ton email est maintenant confirmé. Tu peux te connecter.';
        $who        = $userName;
        $returnLink = $base . '/index.php?route=/login';
        $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
    }

    private function consumeToken(PDO $pdo, int $tokenId): void
    {
        $stmt = $pdo->prepare("UPDATE tokens SET consumed_at = NOW() WHERE id = :id AND consumed_at IS NULL");
        $stmt->execute([':id' => $tokenId]);
    }

    private function renderExpired(string $base, string $logoPng, string $type, string $userName): void
    {
        if ($type === 'email_change') {
            $title      = 'Lien expiré';
            $msg        = "⏰ Ce lien de changement d’adresse email a expiré. Merci de recommencer la procédure.";
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/profile';
        } elseif ($type === 'email_verify') {
            $title      = 'Lien expiré';
            $msg        = "⏰ Ce lien de confirmation a expiré. Recommence l’inscription.";
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/register';
        } else {
            $title      = 'Lien expiré';
            $msg        = '⏰ Ce lien a expiré.';
            $who        = $userName;
            $returnLink = $base . '/index.php?route=/login';
        }

        $this->render('Verify', compact('base', 'logoPng', 'title', 'msg', 'who', 'returnLink'));
    }
}
