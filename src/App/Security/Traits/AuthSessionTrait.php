<?php
declare(strict_types=1);

namespace App\Security\Traits;

/**
 * regroupe les helpers liés à la session (HTTPS, timeout, rotation ID).
 * Inclusions dans App\Security\Auth pour alléger la classe principale.
 */
trait AuthSessionTrait
{
    /**
     * Détermine si la requête est servie en HTTPS (directement ou via proxy).
     */
    private static function isHttpsLike(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    public static function isHttpsRequest(): bool
    {
        return self::isHttpsLike();
    }

    /**
     * Démarre une session PHP sécurisée (cookies, SameSite, HttpOnly…).
     */
    private static function startSecureSession(): void
    {
        if (\session_status() === \PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = self::isHttpsLike();
        \session_name(self::SESSION_NAME);

        \session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);

        \ini_set('session.use_strict_mode', '1');
        \ini_set('session.use_only_cookies', '1');
        \ini_set('session.cookie_httponly', '1');
        \ini_set('session.cookie_secure', $isHttps ? '1' : '0');
        \ini_set('session.cookie_samesite', 'Strict');
        @\ini_set('session.sid_length', '56');
        @\ini_set('session.sid_bits_per_character', '6');

        \session_start();

        if (!isset($_SESSION['__init'])) {
            $_SESSION['__init'] = \time();
            \session_regenerate_id(true);
        }
    }

    /**
     * URL absolue vers /login (utilisée lors des redirections).
     */
    private static function loginUrl(): string
    {
        $httpsLike = self::isHttpsLike();
        $scheme    = $httpsLike ? 'https' : 'http';
        $host      = $_SERVER['HTTP_HOST'] ?? 'localhost';

        $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $dir    = \rtrim(\str_replace('\\', '/', \dirname($script)), '/');
        if ($dir === '/' || $dir === '\\') {
            $dir = '';
        }
        $path = $dir . '/index.php';

        return $scheme . '://' . $host . $path . '?route=/login';
    }

    /**
     * Gère l’expiration pour inactivité (logs + purge + redirection).
     */
    private static function handleInactivityTimeout(): void
    {
        if (!isset($_SESSION['LAST_ACTIVITY'])) {
            $_SESSION['LAST_ACTIVITY'] = \time();
            return;
        }

        if (\time() - (int) $_SESSION['LAST_ACTIVITY'] <= self::INACTIVITY_TIMEOUT) {
            $_SESSION['LAST_ACTIVITY'] = \time();
            return;
        }

        $userId = null;
        $email  = null;

        if (isset($_SESSION['user']) && \is_array($_SESSION['user'])) {
            $name   = self::userLabelFromArray($_SESSION['user']);
            $email  = $_SESSION['user']['email'] ?? $_SESSION['user']['u_email'] ?? null;
            $label  = $email ? "$name ($email)" : $name;
            $userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;
        } else {
            $label = 'Utilisateur inconnu';
        }

        $ip = self::clientIp();
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? null;

        self::sessionLogEvent('Session expirée', $label, $ip);
        self::logAuthActivity('session_expired', $userId, $label, $email, $ip, $ua);

        $_SESSION = [];
        if (\ini_get('session.use_cookies')) {
            $params = \session_get_cookie_params();
            \setcookie(\session_name(), '', [
                'expires'  => \time() - 42000,
                'path'     => $params['path']   ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => self::isHttpsLike(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
        }
        \session_destroy();

        $loginUrl = self::loginUrl();
        $sep      = \str_contains($loginUrl, '?') ? '&' : '?';
        \header('Location: ' . $loginUrl . $sep . 'expired=1');
        exit;
    }

    /**
     * Rotation périodique du session_id pour limiter la fixation.
     */
    private static function maybeRegenerateSessionId(): void
    {
        if (!isset($_SESSION['REGEN_AT']) || $_SESSION['REGEN_AT'] < \time()) {
            \session_regenerate_id(true);
            $_SESSION['REGEN_AT'] = \time() + self::SESSION_REGEN_INTERVAL;
        }
    }
}
