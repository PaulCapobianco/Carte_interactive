<?php
declare(strict_types=1);

namespace App\Controllers\Profile;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Security\Auth;
use App\Support\PlainTextSanitizer;
use PDO;

abstract class ProfileBaseController extends BaseController
{
    use PlainTextSanitizer;

    protected function requireLogin(): void
    {
        Auth::requireLogin();
    }

    protected function pdo(): PDO
    {
        return Database::getConnection();
    }

    protected function currentUser(): array
    {
        $user = Auth::currentUser();
        if (!$user || !isset($user['id'])) {
            \header('Location: ' . $this->baseUrl() . '/index.php?route=/login');
            exit;
        }
        return $user;
    }
}
