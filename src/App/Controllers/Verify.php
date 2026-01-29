<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Auth\VerifyController;

final class Verify extends BaseController
{
    public function index(): void
    {
        (new VerifyController())->index();
    }
}
