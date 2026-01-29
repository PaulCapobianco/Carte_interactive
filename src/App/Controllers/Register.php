<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Auth\Register\RegisterController as InternalRegisterController;

final class Register extends BaseController
{
    public function index(): void
    {
        (new InternalRegisterController())->index();
    }
}
