<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Security\Auth;
use DateTimeImmutable;
use PDO;

final class LoginController extends BaseController
{
    public function login(): void
    {
        $pdo  = $this->pdo();
        $base = $this->baseUrl();

        if (Auth::currentUser()) {
            \header('Location: ' . $base . '/index.php?route=/home');
            exit;
        }

        $error     = '';
        $flashInfo = '';
        $oldEmail  = (string)($_POST['email'] ?? '');

        if (isset($_GET['reset']) && $_GET['reset'] === 'ok') {
            $flashInfo = "Ton mot de passe a été mis à jour. Tu peux te connecter.";
        }
        if (isset($_GET['expired']) && $_GET['expired'] === '1') {
            $flashInfo = "Ta session a expiré pour cause d'inactivité. Merci de te reconnecter.";
        }
        if (isset($_GET['logout']) && $_GET['logout'] === '1') {
            $flashInfo = "Vous avez été déconnecté.";
        }
        if (isset($_GET['register']) && $_GET['register'] === 'disabled') {
            $flashInfo = "Les inscriptions publiques sont désactivées. Contactez un administrateur pour obtenir un compte.";
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            \usleep(\random_int(200000, 450000));

            if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
                \http_response_code(400);
                exit('Requête invalide (CSRF).');
            }

            $ip = \function_exists('client_ip')
                ? (string)\client_ip()
                : (($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '') !== ''
                    ? \trim(\explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0])
                    : ((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown')));
            $ua = \substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

            $email = $this->normalizeEmail($oldEmail);
            $pass  = (string)($_POST['password'] ?? '');

            if ($pass === '') {
                $error = "Merci de saisir un mot de passe. Les tentatives sans mot de passe ne sont pas comptées.";
            } else {
                $maxFails      = 3;
                $windowSeconds = 900;

                $failsBefore = $this->countRecentFailures($pdo, $email, $windowSeconds);
                if ($failsBefore >= $maxFails) {
                    \http_response_code(429);
                    $error = "Trop de tentatives. Réessaie dans quelques minutes.";
                } else {
                    $user = $this->findUserByEmail($pdo, $email);
                    $loginOk = false;

                    if ($user && \password_verify($pass, (string)$user['u_password_hash'])) {
                        if (!empty($user['email_verified_at'])) {
                            $loginOk = true;
                        }
                    }

                    if ($loginOk) {
                        $this->maybeRehashPassword($pdo, (string)$user['u_password_hash'], $pass, (int)$user['u_id']);
                        $this->establishSession($user, $email);

                        if (!empty($user['must_change_pwd'])) {
                            $tokenReset = $this->issueResetToken($pdo, (int)$user['u_id'], $ip, $ua);
                            \header('Location: ' . $base . '/index.php?route=/set-password&token=' . \rawurlencode($tokenReset) . '&first=1');
                            exit;
                        }

                        \header('Location: ' . $base . '/index.php?route=/home');
                        exit;
                    }

                    Auth::logLoginFailure($email, $ip);
                    $failsAfter = $this->countRecentFailures($pdo, $email, $windowSeconds);
                    if ($failsAfter >= $maxFails) {
                        \http_response_code(429);
                        $error = "Trop de tentatives. Réessaie dans 15 minutes.";
                    } else {
                        $remaining = $maxFails - $failsAfter;
                        $baseMsg   = 'Email ou mot de passe invalide.';
                        $error = $remaining === 1
                            ? $baseMsg . ' Attention : il vous reste 1 tentative avant un blocage de 15 minutes.'
                            : $baseMsg . ' Il vous reste ' . $remaining . ' tentatives avant un blocage de 15 minutes.';
                    }
                }
            }
        }

        $logoPng = $base . '/img/logo-mroad.webp';
        $this->render('Login', [
            'base'      => $base,
            'logoPng'   => $logoPng,
            'flashInfo' => $flashInfo,
            'error'     => $error,
            'csrfToken' => Auth::csrfToken(),
            'oldEmail'  => $oldEmail,
        ]);
    }

    private function findUserByEmail(PDO $pdo, string $email): ?array
    {
        $stmt = $pdo->prepare("
            SELECT u.u_id, u.u_name, u.u_email, u.u_password_hash,
                   r.r_name AS role,
                   u.email_verified_at,
                   u.must_change_pwd
            FROM users u
            LEFT JOIN roles r ON r.r_id = u.fk_r_id
            WHERE u.u_email = ?
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        return $user ?: null;
    }

    private function maybeRehashPassword(PDO $pdo, string $hash, string $plain, int $userId): void
    {
        if (!\password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            return;
        }
        try {
            $newHash = \password_hash($plain, PASSWORD_DEFAULT);
            $upd = $pdo->prepare("UPDATE users SET u_password_hash = ? WHERE u_id = ?");
            $upd->execute([$newHash, $userId]);
        } catch (\Throwable) {
            // ignore
        }
    }

    private function establishSession(array $user, string $fallbackEmail): void
    {
        $name        = \trim((string)($user['u_name'] ?? '')) ?: 'Utilisateur';
        $role        = $user['role'] ?? 'viewer';
        $emailStored = (string)($user['u_email'] ?? $fallbackEmail);

        Auth::loginSet((int)$user['u_id'], $name, $role, $emailStored);
        Auth::logLoginSuccess();
    }

    private function normalizeEmail(string $raw): string
    {
        $raw = \trim($raw);
        if ($raw === '') {
            return '';
        }
        $raw = \mb_strtolower($raw, 'UTF-8');
        $at  = \strrpos($raw, '@');
        if ($at === false) {
            return $raw;
        }
        $local  = \substr($raw, 0, $at);
        $domain = \substr($raw, $at + 1);

        if (\function_exists('idn_to_ascii')) {
            $converted = @\idn_to_ascii($domain, \IDNA_DEFAULT, \INTL_IDNA_VARIANT_UTS46);
            if (\is_string($converted) && $converted !== '') {
                $domain = $converted;
            }
        }

        return $local . '@' . $domain;
    }

    private function countRecentFailures(PDO $pdo, string $email, int $windowSeconds = 900): int
    {
        if ($email === '') {
            return 0;
        }
        try {
            $since = (new DateTimeImmutable('-' . $windowSeconds . ' seconds'))->format('Y-m-d H:i:s');
            $stmt = $pdo->prepare("
                SELECT COUNT(*) AS cnt
                FROM auth_activity
                WHERE event_type = 'login_failure'
                  AND email = :email
                  AND created_at >= :since
            ");
            $stmt->execute([':email' => $email, ':since' => $since]);
            return (int)$stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    private function issueResetToken(PDO $pdo, int $userId, string $ip, string $ua): string
    {
        $plain   = \bin2hex(\random_bytes(32));
        $hash    = \hash('sha256', $plain);
        $expires = (new DateTimeImmutable('+1 hour'))->format('Y-m-d H:i:s');

        $pdo->prepare("
          UPDATE tokens
             SET consumed_at = NOW()
           WHERE user_id = :uid
             AND type = 'password_reset'
             AND consumed_at IS NULL
        ")->execute([':uid' => $userId]);

        $stmt = $pdo->prepare("
          INSERT INTO tokens (user_id, type, token_hash, issued_at, expires_at, max_attempts, meta_ua, meta_ip)
          VALUES (:uid, 'password_reset', :th, NOW(), :exp, :max_attempts, :ua, INET6_ATON(:ip))
        ");
        $stmt->execute([
            ':uid'          => $userId,
            ':th'           => $hash,
            ':exp'          => $expires,
            ':max_attempts' => 10,
            ':ua'           => \substr($ua, 0, 255),
            ':ip'           => $ip,
        ]);

        return $plain;
    }
}
