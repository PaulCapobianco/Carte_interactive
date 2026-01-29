<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Security\Auth;

final class EmailChangeController extends EmailChangeBaseController
{
    public function resend(): void
    {
        $this->requireLogin();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            \http_response_code(405);
            \header('Allow: POST');
            echo 'Méthode non autorisée.';
            return;
        }

        if (!Auth::csrfCheck($_POST['csrf'] ?? null)) {
            \http_response_code(400);
            echo 'Requête invalide (CSRF).';
            return;
        }

        require_once \dirname(__DIR__, 4) . '/config/mailer.php';

        $pdo    = $this->pdo();
        $userId = $this->currentUserId();
        if ($userId <= 0) {
            \http_response_code(403);
            echo 'Non autorisé.';
            return;
        }

        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }

        $now  = \time();
        $last = (int)($_SESSION['email_change_resent_last'] ?? 0);
        if ($now - $last < self::MIN_INTERVAL) {
            $this->redirectWithStatus('throttle');
        }

        $windowStart = (int)($_SESSION['email_change_window_started'] ?? 0);
        $attempts    = (int)($_SESSION['email_change_window_count'] ?? 0);
        if ($windowStart === 0 || $now - $windowStart > self::WINDOW_SECONDS) {
            $windowStart = $now;
            $attempts    = 0;
        }
        if ($attempts >= self::MAX_ATTEMPTS) {
            $_SESSION['email_change_window_started'] = $windowStart;
            $_SESSION['email_change_window_count']   = $attempts;
            $this->redirectWithStatus('throttle');
        }

        $stmt = $pdo->prepare("SELECT u_name, u_new_email FROM users WHERE u_id = ?");
        $stmt->execute([$userId]);
        $me = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$me || empty($me['u_new_email']) || !\filter_var($me['u_new_email'], \FILTER_VALIDATE_EMAIL)) {
            $this->redirectWithStatus('none');
        }

        $tokenPlain = \bin2hex(\random_bytes(32));
        $tokenHash  = \hash('sha256', $tokenPlain);
        $expires    = (new \DateTimeImmutable('+24 hours'))->format('Y-m-d H:i:s');

        $ipEff = \function_exists('client_ip')
            ? \client_ip()
            : (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $ua    = \substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);

        $pdo->prepare("
            UPDATE tokens
               SET consumed_at = NOW()
             WHERE user_id = :uid
               AND type = 'email_change'
               AND consumed_at IS NULL
        ")->execute([':uid' => $userId]);

        $ins = $pdo->prepare("
            INSERT INTO tokens (
                user_id, type, token_hash, issued_at, expires_at,
                max_attempts, new_email, meta_ua, meta_ip
            )
            VALUES (:uid, 'email_change', :hash, NOW(), :exp, :max_attempts, :new_email, :ua, INET6_ATON(:ip))
        ");
        $ins->execute([
            ':uid'          => $userId,
            ':hash'         => $tokenHash,
            ':exp'          => $expires,
            ':max_attempts' => 5,
            ':new_email'    => $me['u_new_email'],
            ':ua'           => $ua,
            ':ip'           => $ipEff,
        ]);

        $sent = false;
        if (\function_exists('send_email_change_verification')) {
            $sent = (bool)@\send_email_change_verification(
                (string)$me['u_new_email'],
                (string)($me['u_name'] ?? ''),
                $tokenPlain
            );
        }

        $_SESSION['email_change_resent_last']    = $now;
        $_SESSION['email_change_window_started'] = $windowStart;
        $_SESSION['email_change_window_count']   = $attempts + 1;

        $this->redirectWithStatus($sent ? 'ok' : 'fail');
    }
}
