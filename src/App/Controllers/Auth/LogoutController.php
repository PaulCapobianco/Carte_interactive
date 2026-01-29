<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Security\Auth;

final class LogoutController extends BaseController
{
    public function logout(): void
    {
        if (\session_status() !== \PHP_SESSION_ACTIVE) {
            @\session_start();
        }

        $currentUserId = 0;
        if (isset($_SESSION['user']['id']) && \is_scalar($_SESSION['user']['id'])) {
            $currentUserId = (int)$_SESSION['user']['id'];
        }

        Auth::logLogout();

        if ($currentUserId > 0) {
            Auth::revokeUserSessions($currentUserId);
        }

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

        \header('Clear-Site-Data: "cache","cookies","storage"');

        $base = $this->baseUrl();
        \header('Location: ' . $base . '/index.php?route=/login&logout=1', true, 302);
        exit;
    }
}
