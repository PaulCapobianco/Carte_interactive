<?php
declare(strict_types=1);

namespace App\Controllers\Auth\Register;

use App\Controllers\Auth\RegisterBaseController;
use App\Security\Auth;

final class RegisterController extends RegisterBaseController
{
    public function index(): void
    {
        \header('X-Robots-Tag: noindex, nofollow', true);

        $user    = Auth::currentUser();
        $isAdmin = ($user['role'] ?? '') === 'admin';
        $baseUrl = $this->baseAssets();

        if (!$isAdmin) {
            \header('Location: ' . $baseUrl . '/index.php?route=/login&register=disabled');
            exit;
        }

        \header('Location: ' . $baseUrl . '/index.php?route=/admin/users&from=register');
        exit;
    }
}
