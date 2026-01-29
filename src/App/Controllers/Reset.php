<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Auth\ResetController;

final class Reset extends BaseController
{
    public function index(): void
    {
        (new ResetController())->index();
    }
}
