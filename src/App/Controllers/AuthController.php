<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Auth\LoginController;
use App\Controllers\Auth\LogoutController;

/**
 * Façade historique conservant les routes /login et /logout.
 * Délègue désormais la logique détaillée à des contrôleurs spécialisés
 * (Auth\LoginController et Auth\LogoutController).
 */
final class AuthController extends BaseController
{
    public function login(): void
    {
        (new LoginController())->login();
    }

    public function logout(): void
    {
        (new LogoutController())->logout();
    }
}
