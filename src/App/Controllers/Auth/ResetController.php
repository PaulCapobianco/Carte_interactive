<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Security\Auth;
use App\Support\TokenGuard;
use DateTimeImmutable;
use PDO;
use Throwable;

final class ResetController extends ResetBaseController
{
    public function index(): void
    {
        $base    = $this->baseUrl();
        $logoPng = $base . '/img/logo-mroad.webp';
        $token   = $this->resolveToken();
        $isFirst = $this->isFirstRequest();
        $method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

        if ($token === '' || !\preg_match('/^[a-f0-9]{64}$/i', $token)) {
            $this->renderForm($base, $logoPng, $token, '', 'Lien invalide.', $isFirst);
            return;
        }

        $pdo      = $this->pdo();
        $hash     = \hash('sha256', $token);

        if ($method !== 'POST') {
            $row = $this->fetchTokenRow($pdo, $hash);
            $error = $this->tokenError($pdo, $row);
            if ($error !== '') {
                $this->renderForm($base, $logoPng, $token, '', $error, $isFirst);
                return;
            }

            $userName = (string)($row['u_name'] ?? '');
            $this->renderForm($base, $logoPng, $token, $userName, '', $isFirst);
            return;
        }

        if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
            \http_response_code(400);
            echo 'Requête invalide (CSRF).';
            return;
        }

        $row = $this->fetchTokenRow($pdo, $hash);
        $error = $this->tokenError($pdo, $row);
        if ($error !== '') {
            $this->renderForm($base, $logoPng, $token, (string)($row['u_name'] ?? ''), $error, $isFirst);
            return;
        }

        $new1 = (string)($_POST['new1'] ?? '');
        $new2 = (string)($_POST['new2'] ?? '');
        $pwdError = $this->validatePasswords($new1, $new2);
        if ($pwdError !== null) {
            $this->renderForm($base, $logoPng, $token, (string)($row['u_name'] ?? ''), $pwdError, $isFirst);
            return;
        }

        try {
            $pdo->beginTransaction();
            $hashPwd = $this->makePwdHash($new1);
            $update = $pdo->prepare("
                UPDATE users
                   SET u_password_hash = :hash,
                       must_change_pwd = 0
                 WHERE u_id = :uid
            ");
            $update->execute([
                ':hash' => $hashPwd,
                ':uid'  => (int)$row['user_id'],
            ]);

            $this->consumeToken($pdo, (int)$row['token_id']);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            \error_log('[ResetController] ' . $e->getMessage());
            $this->renderForm($base, $logoPng, $token, (string)($row['u_name'] ?? ''), 'Une erreur est survenue. Réessaie plus tard.', $isFirst);
            return;
        }

        \header('Location: ' . $base . '/index.php?route=/login&reset=ok');
        exit;
    }

    private function renderForm(string $base, string $logoPng, string $token, string $userName, string $error, bool $isFirst): void
    {
        $this->render('Reset', [
            'base'      => $base,
            'logoPng'   => $logoPng,
            'token'     => $token,
            'userName'  => $userName,
            'error'     => $error,
            'csrfToken' => Auth::csrfToken(),
            'isFirst'   => $isFirst,
        ]);
    }

    private function resolveToken(): string
    {
        return (string)($_POST['token'] ?? $_GET['token'] ?? '');
    }

    private function isFirstRequest(): bool
    {
        return isset($_REQUEST['first']) && $_REQUEST['first'] === '1';
    }

    private function fetchTokenRow(PDO $pdo, string $hash): ?array
    {
        $stmt = $pdo->prepare("
            SELECT
                t.id AS token_id,
                t.user_id,
                t.expires_at,
                t.consumed_at,
                t.locked_at,
                u.u_name
            FROM tokens t
            JOIN users u ON u.u_id = t.user_id
            WHERE t.token_hash = :hash
              AND t.type = 'password_reset'
            LIMIT 1
        ");
        $stmt->execute([':hash' => $hash]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function tokenError(PDO $pdo, ?array $row): string
    {
        if (!$row) {
            return 'Lien invalide ou expiré.';
        }

        if (TokenGuard::isLocked($row)) {
            return 'Ce lien a été verrouillé après trop de tentatives. Demande un nouveau mot de passe.';
        }

        if (!empty($row['consumed_at'])) {
            return 'Ce lien a déjà été utilisé.';
        }

        $now = new DateTimeImmutable('now');
        try {
            $expires = new DateTimeImmutable((string)($row['expires_at'] ?? ''));
            if ($expires < $now) {
                $this->consumeToken($pdo, (int)$row['token_id']);
                return 'Ce lien a expiré. Demande un nouveau mot de passe.';
            }
        } catch (Throwable $e) {
            return 'Lien invalide.';
        }

        return '';
    }

    private function validatePasswords(string $first, string $second): ?string
    {
        if ($first === '' || $second === '') {
            return 'Merci de renseigner les deux champs.';
        }

        if ($first !== $second) {
            return 'Les mots de passe ne correspondent pas.';
        }

        if (\strlen($first) < 12 ||
            !\preg_match('/[A-Z]/', $first) ||
            !\preg_match('/[a-z]/', $first) ||
            !\preg_match('/[0-9]/', $first) ||
            !\preg_match('/[^a-zA-Z0-9]/', $first)
        ) {
            return 'Mot de passe trop faible (12+ caractères avec majuscule, minuscule, chiffre et caractère spécial).';
        }

        return null;
    }

    private function consumeToken(PDO $pdo, int $tokenId): void
    {
        $stmt = $pdo->prepare('UPDATE tokens SET consumed_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $tokenId]);
    }
}
