<?php
declare(strict_types=1);

namespace App\Controllers\Auth;

use App\Core\Database;
use App\Security\Auth;
use PDO;

abstract class EmailChangeBaseController
{
    protected const MIN_INTERVAL   = 60;
    protected const WINDOW_SECONDS = 900;
    protected const MAX_ATTEMPTS   = 3;

    protected function requireLogin(): void
    {
        Auth::requireLogin();
    }

    protected function pdo(): PDO
    {
        return Database::getConnection();
    }

    protected function currentUserId(): int
    {
        $user = Auth::currentUser();
        return isset($user['id']) ? (int)$user['id'] : 0;
    }

    protected function redirectWithStatus(string $status): never
    {
        $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
        $dir    = \rtrim(\dirname($script), '/\\');
        if ($dir === '/' || $dir === '\\') {
            $dir = '';
        }
        $url = $dir . '/index.php?route=/profile&resent=' . \rawurlencode($status);
        \header('Location: ' . $url);
        exit;
    }
}
